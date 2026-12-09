<?php

namespace App\Http\Controllers;

use App\Models\Component;
use App\Models\Disposal;
use App\Models\DisposalItem;
use App\Models\Location;
use App\Models\StockBalance;
use App\Models\Transaction;
use App\Models\TransactionItem;
use App\Services\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DisposalController extends Controller
{
    public function index(Request $request)
    {
        $query = Disposal::with(['requestedBy', 'approvedBy', 'items.component']);

        $statusFilter = $request->get('status', 'all');
        if ($statusFilter === 'pending') {
            $query->whereIn('status', ['submitted', 'approved_qc']);
        } elseif (in_array($statusFilter, ['submitted', 'approved_qc', 'approved_manager', 'completed', 'rejected'], true)) {
            $query->where('status', $statusFilter);
        }

        $typeFilter = $request->get('type', 'all');
        if (in_array($typeFilter, ['scrap_iron', 'damaged_part', 'expired_chemical', 'obsolete'], true)) {
            $query->where('disposal_type', $typeFilter);
        }

        if ($request->filled('search')) {
            $s = trim((string) $request->search);
            $query->where(function ($q) use ($s) {
                $q->where('disposal_number', 'like', "%{$s}%")
                  ->orWhere('reason', 'like', "%{$s}%")
                  ->orWhereHas('items.component', function ($compQuery) use ($s) {
                      $compQuery->where('part_number', 'like', "%{$s}%")
                                ->orWhere('name', 'like', "%{$s}%");
                  });
            });
        }

        $disposals = $query->latest()->paginate($this->resolvePerPage($request, 15))->withQueryString();

        // Single aggregate query untuk efisiensi KPI summary cards
        $statusCounts = Disposal::selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $summary = [
            'pending_count' => (int) ($statusCounts['submitted'] ?? 0) + (int) ($statusCounts['approved_qc'] ?? 0),
            'approved_count' => (int) ($statusCounts['approved_manager'] ?? 0),
            'completed_count' => (int) ($statusCounts['completed'] ?? 0),
            'rejected_count' => (int) ($statusCounts['rejected'] ?? 0),
            'total_count' => (int) $statusCounts->sum(),
        ];

        return view('disposals.index', compact('disposals', 'summary', 'statusFilter', 'typeFilter'))
            ->fragmentIf($request->boolean('_live'), 'results');
    }

    public function create(Request $request)
    {
        $components = Component::masterCatalog()
            ->where('is_active', true)
            ->withSum('stockBalances as total_stock_sum', 'quantity')
            ->orderBy('name')
            ->get();

        $stockBalances = StockBalance::with('location')
            ->where('quantity', '>', 0)
            ->orderByDesc('quantity')
            ->get();

        $stockOptionsByComponent = [];
        foreach ($stockBalances as $sb) {
            $locCode = $sb->specific_location_code
                ?: ($sb->location?->full_rack_code ?? $sb->location?->full_location_code ?? 'Lokasi #' . $sb->location_id);

            $stockOptionsByComponent[$sb->component_id][] = [
                'location_id' => $sb->location_id,
                'specific_location_code' => $sb->specific_location_code ?: '',
                'label' => $locCode . ' (Tersedia: ' . number_format((float) $sb->quantity, 0) . ')',
                'quantity' => (float) $sb->quantity,
            ];
        }

        $locations = Location::orderBy('zone_code')->orderBy('rack_number')->get();
        $selectedComponentId = $request->get('component_id');

        return view('disposals.create', compact(
            'components',
            'locations',
            'selectedComponentId',
            'stockOptionsByComponent'
        ));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'disposal_type' => 'required|in:scrap_iron,damaged_part,expired_chemical,obsolete',
            'reason' => 'required|string',
            'estimated_weight_kg' => 'nullable|numeric|min:0',
            'estimated_salvage_value' => 'nullable|numeric|min:0',
            'deactivate_obsolete' => 'nullable|boolean',
            'items' => 'required|array|min:1',
            'items.*.component_id' => 'required|exists:components,id',
            'items.*.from_location_id' => 'required|exists:locations,id',
            'items.*.specific_location_code' => 'nullable|string|max:100',
            'items.*.quantity' => 'required|numeric|min:0.01',
            'items.*.condition_description' => 'nullable|string',
            'items.*.photo' => 'nullable|image|max:5120',
        ]);

        return DB::transaction(function () use ($validated, $request) {
            foreach ($validated['items'] as $index => $itemData) {
                $balanceQuery = StockBalance::where('component_id', $itemData['component_id'])
                    ->where('location_id', $itemData['from_location_id']);

                if (!empty($itemData['specific_location_code'])) {
                    $balanceQuery->where('specific_location_code', trim((string) $itemData['specific_location_code']));
                }

                $availableQty = (float) $balanceQuery->sum('quantity');
                if ((float) $itemData['quantity'] > $availableQty) {
                    throw ValidationException::withMessages([
                        "items.{$index}.quantity" => "Jumlah disposal ({$itemData['quantity']}) melebihi stok tersedia di rak/slot yang dipilih ({$availableQty}).",
                    ]);
                }
            }

            $disposalNumber = 'DSP-' . date('Ym') . '-' . rand(100, 999);
            $deactivateObsolete = $validated['disposal_type'] === 'obsolete' && $request->boolean('deactivate_obsolete');

            $disposal = Disposal::create([
                'disposal_number' => $disposalNumber,
                'disposal_type' => $validated['disposal_type'],
                'reason' => $validated['reason'],
                'estimated_weight_kg' => $validated['estimated_weight_kg'] ?? 0,
                'estimated_salvage_value' => $validated['estimated_salvage_value'] ?? 0,
                'status' => 'submitted',
                'deactivate_obsolete' => $deactivateObsolete,
                'requested_by' => auth()->id(),
            ]);

            foreach ($validated['items'] as $index => $itemData) {
                $photoPath = null;
                if ($request->hasFile("items.{$index}.photo")) {
                    $file = $request->file("items.{$index}.photo");
                    $fileName = 'dsp_' . time() . '_' . $index . '.' . $file->getClientOriginalExtension();
                    $file->move(public_path('uploads/disposals'), $fileName);
                    $photoPath = 'uploads/disposals/' . $fileName;
                }

                DisposalItem::create([
                    'disposal_id' => $disposal->id,
                    'component_id' => $itemData['component_id'],
                    'from_location_id' => $itemData['from_location_id'],
                    'specific_location_code' => !empty($itemData['specific_location_code']) ? trim((string) $itemData['specific_location_code']) : null,
                    'quantity' => $itemData['quantity'],
                    'condition_description' => $itemData['condition_description'] ?? null,
                    'proof_photo_path' => $photoPath,
                ]);
            }

            ActivityLogger::log('disposal',
                'created',
                "Mengajukan disposal {$disposal->disposal_number} ({$disposal->disposal_type_label}).",
                $disposal
            );

            return redirect()->route('disposals.show', $disposal)
                ->with('success', "Pengajuan disposal {$disposal->disposal_number} berhasil dibuat dan menunggu persetujuan!");
        });
    }

    public function show(Disposal $disposal)
    {
        $disposal->load(['requestedBy', 'approvedBy', 'items.component', 'items.fromLocation']);
        return view('disposals.show', compact('disposal'));
    }

    public function approve(Request $request, Disposal $disposal)
    {
        if ($disposal->status !== 'submitted') {
            return back()->with('error', 'Pengajuan disposal ini sudah diproses sebelumnya.');
        }

        $request->validate([
            'approval_notes' => 'nullable|string|max:500',
        ]);

        $disposal->update([
            'status' => 'approved_manager',
            'approved_by' => auth()->id(),
            'approval_notes' => $request->approval_notes,
        ]);

        ActivityLogger::log('disposal',
            'approved',
            "Menyetujui pengajuan disposal {$disposal->disposal_number}.",
            $disposal
        );

        return redirect()->route('disposals.show', $disposal)
            ->with('success', "Pengajuan disposal {$disposal->disposal_number} telah disetujui!");
    }

    public function reject(Request $request, Disposal $disposal)
    {
        if (!in_array($disposal->status, ['submitted', 'approved_manager'], true)) {
            return back()->with('error', 'Pengajuan disposal ini sudah selesai atau ditolak sebelumnya.');
        }

        $validated = $request->validate([
            'approval_notes' => 'required|string|max:500',
        ], [
            'approval_notes.required' => 'Alasan penolakan disposal wajib diisi.',
        ]);

        $disposal->update([
            'status' => 'rejected',
            'approved_by' => auth()->id(),
            'approval_notes' => trim($validated['approval_notes']),
        ]);

        ActivityLogger::log('disposal',
            'rejected',
            "Menolak pengajuan disposal {$disposal->disposal_number}: {$validated['approval_notes']}",
            $disposal
        );

        return redirect()->route('disposals.show', $disposal)
            ->with('success', "Pengajuan disposal {$disposal->disposal_number} telah ditolak.");
    }

    public function complete(Request $request, Disposal $disposal)
    {
        if ($disposal->status !== 'approved_manager') {
            return back()->with('error', 'Disposal hanya dapat dieksekusi setelah disetujui dan belum pernah diselesaikan.');
        }

        $deactivatedNames = [];

        try {
            DB::transaction(function () use ($disposal, &$deactivatedNames) {
            $disposal->load('items.component');

            $trx = Transaction::create([
                'transaction_number' => 'TRX-DSP-' . date('YmdHis') . '-' . $disposal->id,
                'type' => 'outbound',
                'reference_document' => $disposal->disposal_number,
                'notes' => "[DISPOSAL] {$disposal->disposal_type_label}: {$disposal->reason}",
                'user_id' => auth()->id(),
                'transaction_date' => now()->toDateString(),
                'status' => 'completed',
            ]);

            foreach ($disposal->items as $item) {
                $balanceQuery = StockBalance::where('component_id', $item->component_id)
                    ->where('location_id', $item->from_location_id);

                if (!empty($item->specific_location_code)) {
                    $balanceQuery->where('specific_location_code', $item->specific_location_code);
                }

                $balance = $balanceQuery->lockForUpdate()->first();

                if (!$balance || (float) $balance->quantity < (float) $item->quantity) {
                    $available = $balance ? (float) $balance->quantity : 0;
                    $compName = $item->component?->part_number ?? ('#' . $item->component_id);
                    throw new \RuntimeException("Stok {$compName} di rak/slot asal tidak mencukupi (tersedia: {$available}, dibutuhkan: {$item->quantity}).");
                }

                $balance->quantity = max(0, (float) $balance->quantity - (float) $item->quantity);
                $balance->save();

                TransactionItem::create([
                    'transaction_id' => $trx->id,
                    'component_id' => $item->component_id,
                    'from_location_id' => $item->from_location_id,
                    'quantity' => $item->quantity,
                    'notes' => $item->specific_location_code
                        ? "Disposal dari {$item->specific_location_code}"
                        : 'Disposal material',
                ]);

                if ($disposal->deactivate_obsolete && $disposal->disposal_type === 'obsolete' && $item->component) {
                    $remainingTotal = (float) StockBalance::where('component_id', $item->component_id)->sum('quantity');
                    if ($remainingTotal <= 0) {
                        $item->component->update(['is_active' => false]);
                        $deactivatedNames[] = $item->component->part_number;
                    }
                }
            }

            $disposal->update([
                'status' => 'completed',
                'completed_at' => now(),
            ]);
            });
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        Cache::forget('dashboard_kpi_metrics');

        ActivityLogger::log('disposal',
            'completed',
            "Mengeksekusi disposal {$disposal->disposal_number} & memotong stok." . (!empty($deactivatedNames) ? ' Komponen dinonaktifkan: ' . implode(', ', $deactivatedNames) : ''),
            $disposal
        );

        $msg = "Disposal {$disposal->disposal_number} selesai diproses, stok telah dipotong dan tercatat di Riwayat Transaksi!";
        if (!empty($deactivatedNames)) {
            $msg .= ' Komponen obsolete dinonaktifkan: ' . implode(', ', $deactivatedNames) . '.';
        }

        return redirect()->route('disposals.show', $disposal)->with('success', $msg);
    }
}

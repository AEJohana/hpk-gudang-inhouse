<?php

namespace App\Http\Controllers;

use App\Models\Component;
use App\Models\Location;
use App\Models\StockBalance;
use App\Models\Transaction;
use App\Models\TransactionItem;
use App\Services\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class TransactionController extends Controller
{
    public function index(Request $request)
    {
        $query = Transaction::with(['user', 'items.component', 'items.fromLocation', 'items.toLocation', 'workRequest']);

        if ($request->filled('type')) {
            $this->applyTypeFilter($query, $request->type);
        }

        if ($request->filled('search')) {
            $this->applySearchFilter($query, $request->search);
        }

        $transactions = $query->latest('transaction_date')->latest('id')->paginate($this->resolvePerPage($request, 15))->withQueryString();

        return view('transactions.index', compact('transactions'))
            ->fragmentIf($request->boolean('_live'), 'results');
    }

    public function create(Request $request)
    {
        $defaultType = $request->get('type', 'inbound');
        $locations = Location::orderBy('zone_code')->orderBy('rack_number')->get();
        if ($locations->isEmpty()) {
            Location::ensureDefaultLocationExists();
            $locations = Location::orderBy('zone_code')->orderBy('rack_number')->get();
        }

        // Ultra-fast query builder aggregation (eliminates 5000 disk I/O file_exists calls and 613 N+1 queries)
        $components = DB::table('components')
            ->leftJoin('stock_balances', 'components.id', '=', 'stock_balances.component_id')
            ->where('components.is_active', true)
            ->groupBy('components.id', 'components.part_number', 'components.name', 'components.uom', 'components.minimum_stock', 'components.default_location_id')
            ->select(
                'components.id',
                'components.part_number',
                'components.name',
                'components.uom',
                'components.minimum_stock',
                'components.default_location_id',
                DB::raw('COALESCE(SUM(stock_balances.quantity), 0) as total_stock')
            )
            ->orderBy('components.name')
            ->get();

        $stockRows = StockBalance::where('quantity', '>', 0)
            ->orderByDesc('quantity')
            ->orderBy('id')
            ->get(['component_id', 'location_id', 'quantity']);

        $primaryStockLocations = $stockRows
            ->unique('component_id')
            ->pluck('location_id', 'component_id');

        $locationStocksByComponent = [];
        foreach ($stockRows as $row) {
            $cid = (int) $row->component_id;
            $lid = (string) $row->location_id;
            $locationStocksByComponent[$cid][$lid] = (float) (($locationStocksByComponent[$cid][$lid] ?? 0) + (float) $row->quantity);
        }

        foreach ($components as $comp) {
            $comp->primary_stock_location_id = $primaryStockLocations->get($comp->id);
            $comp->location_stocks = $locationStocksByComponent[(int) $comp->id] ?? new \stdClass();
        }

        return view('transactions.create', compact('defaultType', 'locations', 'components'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'type' => 'required|in:inbound,outbound,transfer,return',
            'spk_number' => 'nullable|string|max:100',
            'reference_document' => 'nullable|string|max:100',
            'transaction_date' => 'nullable|date',
            'notes' => 'nullable|string',
            'items' => 'required|array|min:1',
            'items.*.component_id' => 'required|exists:components,id',
            'items.*.from_location_id' => 'nullable|exists:locations,id',
            'items.*.to_location_id' => 'nullable|exists:locations,id',
            'items.*.quantity' => 'required|numeric|min:0.01',
            'items.*.full_relocation' => 'nullable|boolean',
            'items.*.notes' => 'nullable|string',
        ]);

        return DB::transaction(function () use ($validated) {
            $type = $validated['type'];
            $prefix = match ($type) {
                'inbound' => 'TRX-IN',
                'outbound' => 'TRX-OUT',
                'transfer' => 'TRX-TRF',
                'return' => 'TRX-RET',
                default => 'TRX',
            };

            $createdTransactions = [];

            foreach ($validated['items'] as $itemData) {
                do {
                    $txNumber = $prefix . '-' . date('Ym') . '-' . strtoupper(Str::random(4));
                } while (Transaction::where('transaction_number', $txNumber)->exists());

                $transaction = Transaction::create([
                    'transaction_number' => $txNumber,
                    'type' => $type,
                    'spk_number' => $validated['spk_number'] ?? null,
                    'reference_document' => $validated['reference_document'] ?? null,
                    'transaction_date' => now()->toDateString(),
                    'notes' => $validated['notes'] ?? null,
                    'user_id' => auth()->id(),
                    'status' => 'completed',
                ]);

                $componentId = (int) $itemData['component_id'];
                $qty = (float) $itemData['quantity'];

                // Normalize and guarantee non-null location IDs for stock_balances writes:
                // Inbound/return originate externally (no from_location_id).
                // Outbound goes to assembly/customer (no to_location_id).
                $requestedFromId = !empty($itemData['from_location_id']) ? (int) $itemData['from_location_id'] : null;
                $requestedToId = !empty($itemData['to_location_id']) ? (int) $itemData['to_location_id'] : null;

                $fromLocId = in_array($type, ['inbound', 'return'], true)
                    ? null
                    : $this->resolveOriginLocationId($componentId, $requestedFromId);

                $toLocId = $type === 'outbound'
                    ? null
                    : $this->resolveDestinationLocationId($componentId, $requestedToId);

                if (in_array($type, ['outbound', 'transfer'], true) && $fromLocId !== null) {
                    if ($type === 'transfer' && $toLocId !== null && $fromLocId === $toLocId) {
                        throw ValidationException::withMessages([
                            'items' => 'Rak asal dan rak tujuan tidak boleh sama pada transaksi Transfer Rak.',
                        ]);
                    }

                    $availableAtOrigin = (float) StockBalance::where('component_id', $componentId)
                        ->where('location_id', $fromLocId)
                        ->lockForUpdate()
                        ->sum('quantity');

                    if ($qty > $availableAtOrigin + 0.0001) {
                        $compName = Component::whereKey($componentId)->value('name') ?? 'Komponen';
                        $locCode = Location::whereKey($fromLocId)->value('rack_code') ?? "ID {$fromLocId}";
                        $availFormatted = rtrim(rtrim(number_format($availableAtOrigin, 2, '.', ''), '0'), '.');
                        $reqFormatted = rtrim(rtrim(number_format($qty, 2, '.', ''), '0'), '.');

                        throw ValidationException::withMessages([
                            'items' => "Stok {$compName} di rak {$locCode} tidak mencukupi (tersedia: {$availFormatted}, diminta: {$reqFormatted}).",
                        ]);
                    }
                }

                $isFullRelocation = $type === 'transfer' && !empty($itemData['full_relocation']);

                TransactionItem::create([
                    'transaction_id' => $transaction->id,
                    'component_id' => $componentId,
                    'from_location_id' => $fromLocId,
                    'to_location_id' => $toLocId,
                    'quantity' => $qty,
                    'notes' => $isFullRelocation
                        ? trim(($itemData['notes'] ?? '') . ' [Pindah Rak Sepenuhnya]')
                        : ($itemData['notes'] ?? null),
                ]);

                if ($fromLocId !== null) {
                    $this->deductStockFromLocation($componentId, $fromLocId, $qty);
                }

                if ($toLocId !== null) {
                    $this->addStockToLocation($componentId, $toLocId, $qty);
                }

                if ($isFullRelocation && $fromLocId !== null && $toLocId !== null) {
                    StockBalance::where('component_id', $componentId)
                        ->where('location_id', $fromLocId)
                        ->where('quantity', '<=', 0)
                        ->delete();

                    Component::whereKey($componentId)->update([
                        'default_location_id' => $toLocId,
                    ]);
                }

                ActivityLogger::transaction(
                    $type,
                    "Mencatat transaksi {$type} {$transaction->transaction_number} (SPK: " . ($transaction->spk_number ?: '-') . ") untuk 1 komponen.",
                    $transaction,
                    ['type' => $type, 'spk_number' => $transaction->spk_number, 'component_id' => $componentId, 'quantity' => $qty]
                );

                $createdTransactions[] = $transaction;
            }

            if (count($createdTransactions) === 1) {
                $single = $createdTransactions[0];
                return redirect()->route('transactions.show', $single)
                    ->with('success', "Transaksi {$single->transaction_number} berhasil diproses!");
            }

            $numbers = collect($createdTransactions)->pluck('transaction_number')->implode(', ');
            return redirect()->route('transactions.index')
                ->with('success', count($createdTransactions) . " transaksi berhasil diproses (1 komponen per kode transaksi): {$numbers}");
        });
    }

    /**
     * Resolve a non-null origin location ID for outbound / transfer stock deduction.
     */
    protected function resolveOriginLocationId(int $componentId, ?int $requestedLocationId): int
    {
        if ($requestedLocationId) {
            return $requestedLocationId;
        }

        $stockedLocationId = StockBalance::where('component_id', $componentId)
            ->where('quantity', '>', 0)
            ->orderByDesc('quantity')
            ->value('location_id');

        if ($stockedLocationId) {
            return (int) $stockedLocationId;
        }

        $defaultLocationId = Component::whereKey($componentId)->value('default_location_id');
        if ($defaultLocationId) {
            return (int) $defaultLocationId;
        }

        return Location::ensureUnassignedLocationExists()->id;
    }

    /**
     * Resolve a non-null destination location ID for inbound / return / transfer addition.
     */
    protected function resolveDestinationLocationId(int $componentId, ?int $requestedLocationId): int
    {
        if ($requestedLocationId) {
            return $requestedLocationId;
        }

        $defaultLocationId = Component::whereKey($componentId)->value('default_location_id');
        if ($defaultLocationId) {
            return (int) $defaultLocationId;
        }

        return Location::ensureUnassignedLocationExists()->id;
    }

    /**
     * Add positive stock quantity to the specified non-null location.
     */
    protected function addStockToLocation(int $componentId, int $locationId, float $qty): void
    {
        $balance = StockBalance::where('component_id', $componentId)
            ->where('location_id', $locationId)
            ->orderByDesc('quantity')
            ->first();

        if (!$balance) {
            $balance = new StockBalance([
                'component_id' => $componentId,
                'location_id' => $locationId,
                'quantity' => 0,
            ]);
        }

        $balance->quantity = (float) $balance->quantity + $qty;
        $balance->save();
    }

    /**
     * Deduct stock quantity cleanly from existing balance rows at the origin location.
     */
    protected function deductStockFromLocation(int $componentId, int $locationId, float $qty): void
    {
        $balances = StockBalance::where('component_id', $componentId)
            ->where('location_id', $locationId)
            ->orderByDesc('quantity')
            ->get();

        $remaining = $qty;
        foreach ($balances as $balance) {
            if ($remaining <= 0) {
                break;
            }
            $available = (float) $balance->quantity;
            $take = min($available, $remaining);
            $balance->quantity = max(0, $available - $take);
            $balance->save();
            $remaining -= $take;
        }
    }

    public function show(Transaction $transaction)
    {
        $transaction->load(['user', 'items.component', 'items.fromLocation', 'items.toLocation', 'workRequest']);
        return view('transactions.show', compact('transaction'));
    }

    /**
     * Cetak massal slip mutasi gudang (Hemat Kertas: 2 slip per lembar HVS/A4)
     */
    public function bulkPrint(Request $request)
    {
        $rawIds = $request->input('ids');
        if (is_string($rawIds)) {
            $ids = array_filter(explode(',', $rawIds));
        } elseif (is_array($rawIds)) {
            $ids = array_filter($rawIds);
        } else {
            $ids = [];
        }

        if (empty($ids)) {
            return redirect()->route('transactions.index')->with('error', 'Silakan pilih minimal 1 transaksi untuk dicetak.');
        }

        $transactions = Transaction::with(['user', 'items.component', 'items.fromLocation', 'items.toLocation', 'workRequest'])
            ->whereIn('id', $ids)
            ->latest('transaction_date')
            ->latest('id')
            ->get();

        if ($transactions->isEmpty()) {
            return redirect()->route('transactions.index')->with('error', 'Tidak ditemukan transaksi yang valid untuk dicetak.');
        }

        ActivityLogger::transaction(
            'printed',
            "Mencetak massal slip mutasi gudang: " . count($transactions) . " dokumen.",
            null,
            ['count' => count($transactions), 'transaction_numbers' => $transactions->pluck('transaction_number')->all()]
        );

        return view('transactions.print_sheet', compact('transactions'));
    }

    /**
     * Export Riwayat Transaksi Komponen ke file Excel (.xlsx) dengan breakdown per item komponen.
     */
    public function exportExcel(Request $request)
    {
        $scope = $request->get('scope', 'all');
        $query = Transaction::with(['user', 'items.component', 'items.fromLocation', 'items.toLocation', 'workRequest']);

        if ($scope === 'current_filter') {
            if ($request->filled('type')) {
                $this->applyTypeFilter($query, $request->type);
            }
            if ($request->filled('search')) {
                $this->applySearchFilter($query, $request->search);
            }
        } elseif ($scope === 'custom') {
            if ($request->filled('type') && $request->type !== 'all') {
                $this->applyTypeFilter($query, $request->type);
            }
            if ($request->filled('start_date')) {
                $query->whereDate('transaction_date', '>=', $request->start_date);
            }
            if ($request->filled('end_date')) {
                $query->whereDate('transaction_date', '<=', $request->end_date);
            }
        }

        $transactions = $query->latest('transaction_date')->latest('id')->get();

        $fileName = 'Transaksi_Komponen_' . date('Ymd_His') . '.xlsx';
        $tempPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'export_trx_' . uniqid() . '.xlsx';

        $writer = new \OpenSpout\Writer\XLSX\Writer();
        $writer->openToFile($tempPath);

        $headerStyle = (new \OpenSpout\Common\Entity\Style\Style())->setFontBold();
        $writer->addRow(\OpenSpout\Common\Entity\Row::fromValues([
            'No. Transaksi & Tgl',
            'Tipe Mutasi',
            'No. SPK / Referensi',
            'Item Komponen',
            'Petugas / Operator',
        ], $headerStyle));

        $rowCount = 0;
        foreach ($transactions as $tx) {
            $dateFormatted = $tx->transaction_date ? \Carbon\Carbon::parse($tx->transaction_date)->format('d/m/Y') : '-';
            $txAndDate = "{$tx->transaction_number} ({$dateFormatted})";
            $typeLabel = $this->formatMutationTypeLabel($tx);
            $refParts = array_filter([$tx->spk_number, $tx->reference_document]);
            $refText = !empty($refParts) ? implode(' / ', $refParts) : '-';
            $operator = $tx->user?->name ?? '-';

            if ($tx->items->isEmpty()) {
                $writer->addRow(\OpenSpout\Common\Entity\Row::fromValues([
                    $txAndDate,
                    $typeLabel,
                    $refText,
                    '-',
                    $operator,
                ]));
                $rowCount++;
                continue;
            }

            foreach ($tx->items as $item) {
                $pn = $item->component?->part_number ?: '-';
                $compName = $item->component?->name ?: 'Komponen Terhapus';
                $uom = $item->component?->uom ?: 'PCS';
                $qty = (float) $item->quantity;

                $fromCode = $item->fromLocation?->rack_code;
                $toCode = $item->toLocation?->rack_code;
                if ($fromCode && $toCode) {
                    $rackInfo = "Rak: {$fromCode} -> {$toCode}";
                } elseif ($toCode) {
                    $rackInfo = "Rak Tujuan: {$toCode}";
                } elseif ($fromCode) {
                    $rackInfo = "Rak Asal: {$fromCode}";
                } else {
                    $rackInfo = 'Rak: -';
                }

                $itemText = "[{$pn}] {$compName} - {$qty} {$uom} ({$rackInfo})";

                $writer->addRow(\OpenSpout\Common\Entity\Row::fromValues([
                    $txAndDate,
                    $typeLabel,
                    $refText,
                    $itemText,
                    $operator,
                ]));
                $rowCount++;
            }
        }

        $writer->close();

        ActivityLogger::transaction(
            'exported',
            "Mengekspor {$rowCount} baris data Transaksi Komponen ke Excel (scope: {$scope}).",
            null,
            ['scope' => $scope, 'transaction_count' => $transactions->count(), 'row_count' => $rowCount]
        );

        return response()->download($tempPath, $fileName, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    /**
     * Apply mutation type filter consistently across index and export.
     */
    protected function applyTypeFilter($query, string $type): void
    {
        if ($type === 'inbound_wr') {
            $query->where('type', 'inbound')
                  ->where(function ($q) {
                      $q->whereNotNull('work_request_id')
                        ->orWhere('reference_document', 'like', 'WRI%')
                        ->orWhere('transaction_number', 'like', '%IN-WRI%');
                  });
        } elseif ($type === 'inbound_manual') {
            $query->where('type', 'inbound')
                  ->whereNull('work_request_id')
                  ->where(function ($q) {
                      $q->where('reference_document', 'not like', 'WRI%')
                        ->orWhereNull('reference_document');
                  })
                  ->where('transaction_number', 'not like', '%IN-WRI%');
        } else {
            $query->where('type', $type);
        }
    }

    /**
     * Apply keyword search filter consistently across index and export.
     */
    protected function applySearchFilter($query, string $search): void
    {
        $query->where(function ($q) use ($search) {
            $q->where('transaction_number', 'like', "%{$search}%")
              ->orWhere('spk_number', 'like', "%{$search}%")
              ->orWhere('reference_document', 'like', "%{$search}%")
              ->orWhere('notes', 'like', "%{$search}%");
        });
    }

    /**
     * Format human-readable mutation type label for Excel export.
     */
    protected function formatMutationTypeLabel(Transaction $tx): string
    {
        if ($tx->type === 'inbound') {
            $isWri = $tx->work_request_id !== null
                || str_starts_with((string) $tx->reference_document, 'WRI')
                || str_contains((string) $tx->transaction_number, 'IN-WRI');
            return $isWri ? 'Penerimaan WRI (Inbound)' : 'Penerimaan (Inbound)';
        }

        return match ($tx->type) {
            'outbound' => 'Pengeluaran (Outbound)',
            'transfer' => 'Transfer Antar Rak',
            'return' => 'Retur Material',
            default => strtoupper((string) $tx->type),
        };
    }
}

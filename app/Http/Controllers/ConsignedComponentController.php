<?php

namespace App\Http\Controllers;

use App\Models\ConsignedComponent;
use App\Models\ConsignedComponentPickup;
use App\Services\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ConsignedComponentController extends Controller
{
    public function index(Request $request)
    {
        $query = ConsignedComponent::with(['creator', 'pickups.recorder']);

        $statusFilter = $request->get('status', 'all');
        if ($statusFilter === 'active') {
            $query->whereIn('status', ['stored', 'partial']);
        } elseif (in_array($statusFilter, ['stored', 'partial', 'picked_up'], true)) {
            $query->where('status', $statusFilter);
        }

        if ($request->filled('search')) {
            $s = trim((string) $request->search);
            $query->where(function ($q) use ($s) {
                $q->where('component_name', 'like', "%{$s}%")
                  ->orWhere('depositor_name', 'like', "%{$s}%")
                  ->orWhere('storage_note', 'like', "%{$s}%");
            });
        }

        $items = $query->latest('deposited_at')->latest('id')
            ->paginate($this->resolvePerPage($request, 15))
            ->withQueryString();

        $summary = [
            'active_count' => ConsignedComponent::whereIn('status', ['stored', 'partial'])->count(),
            'partial_count' => ConsignedComponent::where('status', 'partial')->count(),
            'picked_up_count' => ConsignedComponent::where('status', 'picked_up')->count(),
        ];

        return view('consigned_components.index', compact('items', 'summary', 'statusFilter'))
            ->fragmentIf($request->boolean('_live'), 'results');
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'component_name' => 'required|string|max:255',
            'initial_quantity' => 'required|numeric|min:0.01',
            'uom' => 'nullable|string|max:30',
            'storage_note' => 'nullable|string|max:255',
            'deposited_at' => 'required|date',
            'depositor_name' => 'required|string|max:120',
            'photo' => 'nullable|file|mimes:jpg,jpeg,png,webp,gif,pdf|max:10240',
            'photo_base64' => 'nullable|string',
            'signature_data' => 'required|string',
        ], [
            'component_name.required' => 'Nama komponen titipan wajib diisi.',
            'initial_quantity.required' => 'Jumlah (Qty) wajib diisi.',
            'depositor_name.required' => 'Nama PIC / yang menitipkan wajib diisi.',
            'photo.mimes' => 'Lampiran barang harus berupa gambar (JPG, PNG, WEBP, GIF) atau PDF.',
            'photo.max' => 'Ukuran file lampiran maksimal 10 MB.',
            'signature_data.required' => 'Tanda tangan digital penitip wajib diisi.',
        ]);

        $signaturePath = $this->storeBase64Signature($validated['signature_data'], 'dep');
        if (!$signaturePath) {
            return back()->withInput()->with('error', 'Format tanda tangan digital tidak valid. Silakan tanda tangan ulang.');
        }

        $photoPath = null;
        if ($request->hasFile('photo')) {
            $photoPath = $this->storePhoto($request->file('photo'));
        } elseif (!empty($validated['photo_base64'])) {
            $photoPath = $this->storeBase64Image($validated['photo_base64'], 'uploads/titipan/photos', 'cam', 'jpg');
        }

        $qty = (float) $validated['initial_quantity'];

        $record = DB::transaction(function () use ($validated, $qty, $photoPath, $signaturePath) {
            $consigned = ConsignedComponent::create([
                'component_name' => trim($validated['component_name']),
                'initial_quantity' => $qty,
                'remaining_quantity' => $qty,
                'uom' => strtoupper(trim($validated['uom'] ?? 'PCS')) ?: 'PCS',
                'storage_note' => !empty($validated['storage_note']) ? trim($validated['storage_note']) : null,
                'photo_path' => $photoPath,
                'depositor_name' => trim($validated['depositor_name']),
                'signature_path' => $signaturePath,
                'deposited_at' => $validated['deposited_at'],
                'status' => 'stored',
                'created_by' => auth()->id(),
            ]);

            ActivityLogger::transaction(
                'consigned_in',
                "Mencatat Komponen Titipan: {$consigned->component_name} ({$qty} {$consigned->uom}) dari PIC {$consigned->depositor_name}.",
                $consigned,
                ['consigned_id' => $consigned->id, 'qty' => $qty, 'depositor' => $consigned->depositor_name]
            );

            return $consigned;
        });

        return redirect()->route('consigned-components.index')
            ->with('success', "Komponen titipan \"{$record->component_name}\" berhasil dicatat.");
    }

    public function pickup(Request $request, ConsignedComponent $consignedComponent)
    {
        $validated = $request->validate([
            'quantity_taken' => 'required|numeric|min:0.01',
            'picker_name' => 'required|string|max:120',
            'signature_data' => 'required|string',
            'notes' => 'nullable|string|max:500',
        ], [
            'quantity_taken.required' => 'Jumlah yang diambil wajib diisi.',
            'picker_name.required' => 'Nama pengambil (PIC) wajib diisi.',
            'signature_data.required' => 'Tanda tangan digital pengambil wajib diisi.',
        ]);

        $signaturePath = $this->storeBase64Signature($validated['signature_data'], 'pick');
        if (!$signaturePath) {
            return back()->with('error', 'Format tanda tangan digital pengambil tidak valid. Silakan ulangi.');
        }

        try {
            DB::transaction(function () use ($consignedComponent, $validated, $signaturePath) {
                $locked = ConsignedComponent::whereKey($consignedComponent->id)->lockForUpdate()->firstOrFail();
                $qtyTaken = (float) $validated['quantity_taken'];
                $remaining = (float) $locked->remaining_quantity;

                if ($remaining <= 0 || $locked->status === 'picked_up') {
                    throw new \RuntimeException('Seluruh komponen titipan ini sudah diambil.');
                }

                if ($qtyTaken > $remaining + 0.0001) {
                    throw new \RuntimeException("Jumlah pengambilan ({$qtyTaken}) melebihi sisa titipan ({$remaining} {$locked->uom}).");
                }

                $newRemaining = max(0, round($remaining - $qtyTaken, 2));
                $newStatus = $newRemaining <= 0 ? 'picked_up' : 'partial';

                ConsignedComponentPickup::create([
                    'consigned_component_id' => $locked->id,
                    'quantity_taken' => $qtyTaken,
                    'picker_name' => trim($validated['picker_name']),
                    'signature_path' => $signaturePath,
                    'picked_up_at' => now(),
                    'notes' => !empty($validated['notes']) ? trim($validated['notes']) : null,
                    'recorded_by' => auth()->id(),
                ]);

                $locked->update([
                    'remaining_quantity' => $newRemaining,
                    'status' => $newStatus,
                ]);

                ActivityLogger::transaction(
                    'consigned_out',
                    "Pengambilan Komponen Titipan: {$locked->component_name} sejumlah {$qtyTaken} {$locked->uom} oleh {$validated['picker_name']} (Sisa: {$newRemaining} {$locked->uom}).",
                    $locked,
                    ['consigned_id' => $locked->id, 'qty_taken' => $qtyTaken, 'remaining' => $newRemaining, 'picker' => $validated['picker_name']]
                );
            });
        } catch (\RuntimeException $e) {
            @unlink(public_path($signaturePath));
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('consigned-components.index')
            ->with('success', "Pengambilan komponen \"{$consignedComponent->component_name}\" berhasil dicatat.");
    }

    /**
     * Store uploaded component photo into public/uploads/titipan/photos.
     */
    protected function storePhoto(\Illuminate\Http\UploadedFile $file): string
    {
        $dir = public_path('uploads/titipan/photos');
        if (!file_exists($dir)) {
            @mkdir($dir, 0775, true);
        }

        $ext = strtolower($file->getClientOriginalExtension() ?: 'jpg');
        $fileName = 'titip_' . date('YmdHis') . '_' . Str::random(6) . '.' . $ext;
        $file->move($dir, $fileName);

        return 'uploads/titipan/photos/' . $fileName;
    }

    /**
     * Decode base64 PNG signature from HTML5 Canvas and store into public/uploads/titipan/signatures.
     */
    protected function storeBase64Signature(string $base64Data, string $prefix = 'sig'): ?string
    {
        return $this->storeBase64Image($base64Data, 'uploads/titipan/signatures', $prefix, 'png');
    }

    /**
     * Decode base64 image data URI and store it into a relative public directory.
     */
    protected function storeBase64Image(string $base64Data, string $relativeDir, string $prefix, string $ext = 'png'): ?string
    {
        if (!str_contains($base64Data, ';base64,')) {
            return null;
        }

        [$meta, $encoded] = explode(';base64,', $base64Data, 2);
        $binary = base64_decode($encoded, true);
        if (!$binary || strlen($binary) < 50) {
            return null;
        }

        if (str_contains($meta, 'image/jpeg')) {
            $ext = 'jpg';
        } elseif (str_contains($meta, 'image/webp')) {
            $ext = 'webp';
        } elseif (str_contains($meta, 'image/png')) {
            $ext = 'png';
        }

        $dir = public_path($relativeDir);
        if (!file_exists($dir)) {
            @mkdir($dir, 0775, true);
        }

        $fileName = "{$prefix}_" . date('YmdHis') . '_' . Str::random(6) . '.' . $ext;
        file_put_contents($dir . DIRECTORY_SEPARATOR . $fileName, $binary);

        return trim($relativeDir, '/') . '/' . $fileName;
    }
}

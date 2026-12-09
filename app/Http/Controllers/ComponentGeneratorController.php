<?php

namespace App\Http\Controllers;

use App\Models\Component;
use App\Models\ComponentGeneratorBatch;
use App\Models\ComponentGeneratorItem;
use App\Models\Location;
use App\Services\ActivityLogger;
use App\Services\ComponentCodeGeneratorService;
use App\Services\ComponentPhotoStorageService;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ComponentGeneratorController extends Controller
{
    public function __construct(
        protected ComponentCodeGeneratorService $codeGenerator
    ) {
    }

    public function index(Request $request)
    {
        $query = ComponentGeneratorBatch::with(['requestedBy', 'engineeringCheckedBy', 'headApprovedBy', 'items']);

        $statusFilter = $request->get('status', 'all');
        if (in_array($statusFilter, ['submitted', 'pending_head_approval', 'approved_engineering', 'completed', 'closed_rejected'], true)) {
            $query->where('status', $statusFilter);
        }

        if ($request->filled('search')) {
            $s = trim((string) $request->search);
            $query->where(function ($q) use ($s) {
                $q->where('batch_number', 'like', "%{$s}%")
                  ->orWhere('title', 'like', "%{$s}%")
                  ->orWhere('notes', 'like', "%{$s}%")
                  ->orWhereHas('items', function ($itemQuery) use ($s) {
                      $itemQuery->where('requested_name', 'like', "%{$s}%")
                                ->orWhere('final_name', 'like', "%{$s}%")
                                ->orWhere('generated_code', 'like', "%{$s}%")
                                ->orWhere('final_code', 'like', "%{$s}%")
                                ->orWhere('material_type', 'like', "%{$s}%");
                  });
            });
        }

        $batches = $query->latest()->paginate($this->resolvePerPage($request, 15))->withQueryString();

        $statusCounts = ComponentGeneratorBatch::selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $summary = [
            'submitted_count' => (int) ($statusCounts['submitted'] ?? 0),
            'pending_head_count' => (int) ($statusCounts['pending_head_approval'] ?? 0),
            'approved_eng_count' => (int) ($statusCounts['approved_engineering'] ?? 0),
            'completed_count' => (int) ($statusCounts['completed'] ?? 0),
            'closed_rejected_count' => (int) ($statusCounts['closed_rejected'] ?? 0),
            'total_count' => (int) $statusCounts->sum(),
        ];

        return view('component_generators.index', compact('batches', 'summary', 'statusFilter'))
            ->fragmentIf($request->boolean('_live'), 'results');
    }

    public function create()
    {
        $materialSuggestions = ComponentCodeGeneratorService::materialSuggestions();

        return view('component_generators.create', compact('materialSuggestions'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'notes' => 'nullable|string|max:1000',
            'items' => 'required|array|min:1|max:50',
            'items.*.requested_name' => 'required|string|max:255',
            'items.*.material_type' => 'required|string|max:120',
            'items.*.length_mm' => 'nullable|string|max:100',
            'items.*.width_or_diameter_mm' => 'nullable|string|max:100',
            'items.*.thickness_or_height_mm' => 'nullable|string|max:100',
            'items.*.requester_notes' => 'nullable|string|max:500',
            'items.*.photo' => 'nullable|file|mimes:jpg,jpeg,png,webp,svg,pdf|max:15360',
        ], [
            'title.required' => 'Judul pengajuan batch komponen wajib diisi.',
            'items.required' => 'Minimal harus ada 1 komponen yang diajukan.',
            'items.*.requested_name.required' => 'Nama komponen pada setiap baris wajib diisi.',
            'items.*.material_type.required' => 'Jenis bahan pada setiap baris wajib diisi.',
            'items.*.photo.mimes' => 'Format foto/lampiran harus JPG, PNG, WEBP, SVG, atau PDF.',
            'items.*.photo.max' => 'Ukuran foto/lampiran maksimal 15MB per komponen.',
        ]);

        $batch = DB::transaction(function () use ($validated, $request) {
            $batchNumber = $this->generateNextBatchNumber();

            $createdBatch = ComponentGeneratorBatch::create([
                'batch_number' => $batchNumber,
                'title' => trim($validated['title']),
                'notes' => !empty($validated['notes']) ? trim((string) $validated['notes']) : null,
                'status' => 'submitted',
                'requested_by' => auth()->id(),
            ]);

            $reservedCodes = [];
            foreach ($validated['items'] as $index => $itemData) {
                $generatedCode = $this->codeGenerator->generateDefaultCode($itemData['material_type'], $reservedCodes);
                $reservedCodes[] = $generatedCode;

                $photoPath = null;
                if ($request->hasFile("items.{$index}.photo")) {
                    $photoPath = $this->storeStagingPhoto($request->file("items.{$index}.photo"), $createdBatch->id, $index);
                }

                ComponentGeneratorItem::create([
                    'batch_id' => $createdBatch->id,
                    'requested_name' => trim($itemData['requested_name']),
                    'material_type' => trim($itemData['material_type']),
                    'length_mm' => !empty($itemData['length_mm']) ? trim((string) $itemData['length_mm']) : null,
                    'width_or_diameter_mm' => !empty($itemData['width_or_diameter_mm']) ? trim((string) $itemData['width_or_diameter_mm']) : null,
                    'thickness_or_height_mm' => !empty($itemData['thickness_or_height_mm']) ? trim((string) $itemData['thickness_or_height_mm']) : null,
                    'requester_notes' => !empty($itemData['requester_notes']) ? trim((string) $itemData['requester_notes']) : null,
                    'generated_code' => $generatedCode,
                    'final_code' => $generatedCode,
                    'final_name' => trim($itemData['requested_name']),
                    'photo_path' => $photoPath,
                    'item_status' => 'pending_engineering',
                ]);
            }

            ActivityLogger::log(
                'generator_komponen',
                'created',
                "Mengajukan Generator Komponen {$createdBatch->batch_number} ({$createdBatch->title}) berisi " . count($validated['items']) . ' komponen.',
                $createdBatch,
                [
                    'batch_number' => $createdBatch->batch_number,
                    'item_count' => count($validated['items']),
                    'generated_codes' => $reservedCodes,
                ]
            );

            return $createdBatch;
        });

        return redirect()->route('component-generators.show', $batch)
            ->with('success', "Pengajuan Generator Komponen {$batch->batch_number} berhasil dibuat dan diteruskan ke Engineering!");
    }

    public function show(ComponentGeneratorBatch $batch)
    {
        $batch->load([
            'requestedBy',
            'engineeringCheckedBy',
            'headApprovedBy',
            'items.duplicateReferenceComponent.defaultLocation',
            'items.registeredComponent.defaultLocation',
            'items.defaultLocation',
            'items.finalizedBy',
        ]);

        $potentialDuplicatesByItem = [];
        if ($batch->status === 'submitted') {
            foreach ($batch->items as $item) {
                $potentialDuplicatesByItem[$item->id] = $this->codeGenerator->findPotentialDuplicates(
                    $item->effective_code,
                    $item->effective_name
                );
            }
        }

        $locations = Location::query()
            ->where(function ($q) {
                $q->whereNull('rack_code')->orWhere('rack_code', '!=', 'HOLDING');
            })
            ->orderBy('zone_code')
            ->orderBy('rack_number')
            ->orderBy('rack_code')
            ->get();

        $categories = [
            'subframe' => 'Subframe',
            'assy' => 'Assy',
            'accessories' => 'Aksesoris',
            'pto' => 'PTO',
            'potong_chassis' => 'Potong Chassis',
            'spo' => 'SPO',
        ];

        $uoms = ['Pcs', 'Set', 'Batang (6m)', 'Lembar', 'Kg', 'Liter', 'Box', 'Meter'];

        $erpBulkCopyText = $batch->items
            ->map(fn (ComponentGeneratorItem $i) => implode("\t", [
                $i->effective_code,
                $i->effective_name,
                $i->material_type,
                $i->dimensions_summary,
            ]))
            ->implode("\n");

        return view('component_generators.show', compact(
            'batch',
            'potentialDuplicatesByItem',
            'locations',
            'categories',
            'uoms',
            'erpBulkCopyText'
        ));
    }

    public function verifyItem(Request $request, ComponentGeneratorBatch $batch, ComponentGeneratorItem $item)
    {
        if ($item->batch_id !== $batch->id) {
            abort(404);
        }

        if ($batch->status !== 'submitted') {
            return redirect()->route('component-generators.show', $batch)
                ->with('error', 'Batch ini sudah melewati tahap verifikasi Engineering.');
        }

        $action = $request->input('action', 'verify');
        if (!in_array($action, ['verify', 'eliminate'], true)) {
            return back()->with('error', 'Aksi verifikasi tidak valid.');
        }

        if ($action === 'eliminate') {
            $validated = $request->validate([
                'engineering_notes' => 'required|string|min:5|max:1000',
                'duplicate_reference_component_id' => 'nullable|exists:components,id',
            ], [
                'engineering_notes.required' => 'Keterangan detail komponen eksisting wajib diisi saat mengeliminasi duplikat.',
                'engineering_notes.min' => 'Keterangan detail komponen eksisting minimal 5 karakter.',
            ]);

            $item->update([
                'item_status' => 'eliminated_duplicate',
                'duplicate_reference_component_id' => $validated['duplicate_reference_component_id'] ?? null,
                'engineering_notes' => trim($validated['engineering_notes']),
            ]);

            ActivityLogger::log(
                'generator_komponen',
                'eliminated',
                "Engineering mengeliminasi item \"{$item->requested_name}\" ({$item->effective_code}) pada {$batch->batch_number}: {$validated['engineering_notes']}",
                $batch,
                ['item_id' => $item->id, 'duplicate_reference_component_id' => $item->duplicate_reference_component_id]
            );

            return redirect()->route('component-generators.show', $batch)
                ->with('success', "Item \"{$item->requested_name}\" ditandai Dieliminasi (Sudah Ada di DB/ERP).");
        }

        // Action === 'verify' (Lolos Verifikasi Engineering)
        $validated = $request->validate([
            'final_code' => 'required|string|max:100',
            'final_name' => 'required|string|max:255',
            'material_type' => 'required|string|max:120',
            'length_mm' => 'nullable|string|max:100',
            'width_or_diameter_mm' => 'nullable|string|max:100',
            'thickness_or_height_mm' => 'nullable|string|max:100',
            'engineering_notes' => 'nullable|string|max:1000',
            'photo' => 'nullable|file|mimes:jpg,jpeg,png,webp,svg,pdf|max:15360',
            'camera_snapshot' => 'nullable|string',
        ], [
            'final_code.required' => 'Kode komponen final wajib diisi.',
            'final_name.required' => 'Nama standar komponen final wajib diisi.',
        ]);

        $finalCode = strtoupper(trim($validated['final_code']));

        // Cek unik di Master Komponen
        $existsInMaster = Component::where('part_number', $finalCode)->exists();
        if ($existsInMaster) {
            throw ValidationException::withMessages([
                'final_code' => "Kode komponen \"{$finalCode}\" sudah terdaftar di Master Komponen! Gunakan kode lain atau pilih aksi Eliminasi (Sudah Ada).",
            ]);
        }

        // Cek unik di item valid lain dalam batch yang sama
        $existsInBatch = ComponentGeneratorItem::where('batch_id', $batch->id)
            ->where('id', '!=', $item->id)
            ->whereNotIn('item_status', ['eliminated_duplicate', 'rejected_head'])
            ->where('final_code', $finalCode)
            ->exists();

        if ($existsInBatch) {
            throw ValidationException::withMessages([
                'final_code' => "Kode komponen \"{$finalCode}\" sudah dipakai oleh baris lain di dalam batch ini.",
            ]);
        }

        $photoPath = $item->photo_path;
        if ($request->hasFile('photo')) {
            $newPath = $this->storeStagingPhoto($request->file('photo'), $batch->id, $item->id);
            if ($photoPath && str_starts_with($photoPath, 'uploads/component_generator/')) {
                @unlink(public_path($photoPath));
            }
            $photoPath = $newPath;
        } elseif (!empty($validated['camera_snapshot'])) {
            $newPath = $this->storeStagingBase64Photo($validated['camera_snapshot'], $batch->id, $item->id);
            if ($newPath) {
                if ($photoPath && str_starts_with($photoPath, 'uploads/component_generator/')) {
                    @unlink(public_path($photoPath));
                }
                $photoPath = $newPath;
            }
        }

        $item->update([
            'final_code' => $finalCode,
            'final_name' => trim($validated['final_name']),
            'material_type' => trim($validated['material_type']),
            'length_mm' => !empty($validated['length_mm']) ? trim((string) $validated['length_mm']) : null,
            'width_or_diameter_mm' => !empty($validated['width_or_diameter_mm']) ? trim((string) $validated['width_or_diameter_mm']) : null,
            'thickness_or_height_mm' => !empty($validated['thickness_or_height_mm']) ? trim((string) $validated['thickness_or_height_mm']) : null,
            'photo_path' => $photoPath,
            'duplicate_reference_component_id' => null,
            'engineering_notes' => !empty($validated['engineering_notes']) ? trim((string) $validated['engineering_notes']) : null,
            'item_status' => 'verified_engineering',
        ]);

        ActivityLogger::log(
            'generator_komponen',
            'verified_item',
            "Engineering memverifikasi item {$finalCode} - {$item->final_name} pada {$batch->batch_number}.",
            $batch,
            ['item_id' => $item->id, 'final_code' => $finalCode]
        );

        return redirect()->route('component-generators.show', $batch)
            ->with('success', "Item \"{$finalCode} - {$item->final_name}\" berhasil diverifikasi Engineering.");
    }

    public function submitToHead(Request $request, ComponentGeneratorBatch $batch)
    {
        if ($batch->status !== 'submitted') {
            return redirect()->route('component-generators.show', $batch)
                ->with('error', 'Batch ini sudah diteruskan sebelumnya.');
        }

        $pendingCount = $batch->items()->where('item_status', 'pending_engineering')->count();
        if ($pendingCount > 0) {
            return redirect()->route('component-generators.show', $batch)
                ->with('error', "Masih ada {$pendingCount} komponen yang belum dicek Engineering. Verifikasi atau eliminasi seluruh baris terlebih dahulu.");
        }

        $batch->update([
            'status' => 'pending_head_approval',
            'engineering_checked_by' => auth()->id(),
            'engineering_checked_at' => now(),
        ]);

        ActivityLogger::log(
            'generator_komponen',
            'submitted_to_head',
            "Meneruskan batch {$batch->batch_number} ke Approval Kepala Engineering.",
            $batch
        );

        return redirect()->route('component-generators.show', $batch)
            ->with('success', "Batch {$batch->batch_number} berhasil diteruskan ke Approval Kepala Engineering!");
    }

    public function headDecision(Request $request, ComponentGeneratorBatch $batch)
    {
        if ($batch->status !== 'pending_head_approval') {
            return redirect()->route('component-generators.show', $batch)
                ->with('error', 'Batch ini tidak berada pada tahap Approval Kepala Engineering.');
        }

        $verifiedItems = $batch->items()->where('item_status', 'verified_engineering')->get();

        $rules = [
            'head_summary_notes' => 'nullable|string|max:1000',
        ];
        if ($verifiedItems->isNotEmpty()) {
            $rules['decisions'] = 'required|array';
            foreach ($verifiedItems as $vItem) {
                $rules["decisions.{$vItem->id}.decision"] = 'required|in:approve,reject';
                $rules["decisions.{$vItem->id}.notes"] = 'nullable|string|max:500';
            }
        }

        $validated = $request->validate($rules);

        // Wajib alasan jika ada item yang ditolak Kepala Engineering
        foreach ($verifiedItems as $vItem) {
            $dec = $validated['decisions'][$vItem->id]['decision'] ?? null;
            $note = trim((string) ($validated['decisions'][$vItem->id]['notes'] ?? ''));
            if ($dec === 'reject' && $note === '') {
                throw ValidationException::withMessages([
                    "decisions.{$vItem->id}.notes" => "Alasan penolakan untuk komponen \"{$vItem->effective_code}\" wajib diisi.",
                ]);
            }
        }

        $approvedCount = 0;
        $rejectedCount = 0;

        DB::transaction(function () use ($batch, $verifiedItems, $validated, &$approvedCount, &$rejectedCount) {
            foreach ($verifiedItems as $vItem) {
                $dec = $validated['decisions'][$vItem->id]['decision'];
                $note = trim((string) ($validated['decisions'][$vItem->id]['notes'] ?? ''));

                if ($dec === 'approve') {
                    $vItem->update([
                        'item_status' => 'approved_head',
                        'head_approval_notes' => $note !== '' ? $note : null,
                    ]);
                    $approvedCount++;
                } else {
                    $vItem->update([
                        'item_status' => 'rejected_head',
                        'head_approval_notes' => $note,
                    ]);
                    $rejectedCount++;
                }
            }

            $nextBatchStatus = $approvedCount > 0 ? 'approved_engineering' : 'closed_rejected';

            $batch->update([
                'status' => $nextBatchStatus,
                'head_approved_by' => auth()->id(),
                'head_approved_at' => now(),
                'head_summary_notes' => !empty($validated['head_summary_notes']) ? trim((string) $validated['head_summary_notes']) : null,
            ]);

            ActivityLogger::log(
                'generator_komponen',
                'head_decision',
                "Kepala Engineering menyelesaikan approval {$batch->batch_number}: {$approvedCount} disetujui, {$rejectedCount} ditolak.",
                $batch,
                [
                    'approved_count' => $approvedCount,
                    'rejected_count' => $rejectedCount,
                    'next_status' => $nextBatchStatus,
                ]
            );
        });

        $msg = $approvedCount > 0
            ? "Approval selesai ({$approvedCount} disetujui, {$rejectedCount} ditolak). Item yang disetujui kini masuk ke tahap Finalisasi Staff Gudang!"
            : "Approval selesai. Tidak ada item yang disetujui sehingga batch {$batch->batch_number} ditutup.";

        return redirect()->route('component-generators.show', $batch)->with('success', $msg);
    }

    public function finalizeItem(Request $request, ComponentGeneratorBatch $batch, ComponentGeneratorItem $item)
    {
        if ($item->batch_id !== $batch->id) {
            abort(404);
        }

        if ($batch->status !== 'approved_engineering' || $item->item_status !== 'approved_head') {
            return redirect()->route('component-generators.show', $batch)
                ->with('error', 'Item ini belum disetujui Kepala Engineering atau sudah terdaftar di Master Komponen.');
        }

        $validated = $request->validate([
            'category' => 'nullable|string|max:100',
            'uom' => 'required|string|max:30',
            'minimum_stock' => 'nullable|integer|min:0',
            'default_location_id' => 'nullable|exists:locations,id',
            'default_shelf_level' => 'nullable|string|max:15',
            'default_slot_number' => 'nullable|string|max:15',
            'warehouse_notes' => 'nullable|string|max:1000',
            'photo' => 'nullable|file|mimes:jpg,jpeg,png,webp,svg,pdf|max:15360',
        ], [
            'uom.required' => 'Satuan (UoM) komponen wajib diisi.',
        ]);

        $finalCode = $item->effective_code;
        if (Component::where('part_number', $finalCode)->exists()) {
            return redirect()->route('component-generators.show', $batch)
                ->with('error', "Gagal mendaftarkan: kode \"{$finalCode}\" ternyata sudah terdaftar di Master Komponen.");
        }

        $stagingPhotoPath = $item->photo_path;
        if ($request->hasFile('photo')) {
            $stagingPhotoPath = $this->storeStagingPhoto($request->file('photo'), $batch->id, $item->id);
        }

        $shelfLevel = null;
        $slotNumber = null;
        $newLocationId = !empty($validated['default_location_id']) ? (int) $validated['default_location_id'] : null;
        if ($newLocationId) {
            $rawShelf = strtoupper(trim((string) ($validated['default_shelf_level'] ?? '')));
            $shelfLevel = $rawShelf !== '' ? (str_starts_with($rawShelf, 'L') ? $rawShelf : 'L' . $rawShelf) : 'L1';
            $rawSlot = preg_replace('/\D/', '', (string) ($validated['default_slot_number'] ?? ''));
            $slotNumber = $rawSlot !== '' ? str_pad($rawSlot, 2, '0', STR_PAD_LEFT) : '01';
        }

        // Promote foto dari staging ke NAS & Mirror Master Komponen ({FINAL_CODE}.{ext})
        $masterImagePath = null;
        if ($stagingPhotoPath) {
            $masterImagePath = $this->promoteStagingPhotoToMaster($stagingPhotoPath, $finalCode);
        }

        $specParts = array_filter([
            'Bahan: ' . $item->material_type,
            !empty($validated['warehouse_notes']) ? trim((string) $validated['warehouse_notes']) : null,
        ]);

        $registeredComponent = DB::transaction(function () use ($batch, $item, $validated, $finalCode, $newLocationId, $shelfLevel, $slotNumber, $masterImagePath, $stagingPhotoPath, $specParts) {
            $component = Component::create([
                'part_number' => $finalCode,
                'name' => $item->effective_name,
                'category' => $validated['category'] ?? null,
                'uom' => trim($validated['uom']),
                'length_mm' => $item->length_mm,
                'width_or_diameter_mm' => $item->width_or_diameter_mm,
                'thickness_or_height_mm' => $item->thickness_or_height_mm,
                'specification' => implode(' | ', $specParts),
                'minimum_stock' => (int) ($validated['minimum_stock'] ?? 0),
                'default_location_id' => $newLocationId,
                'default_shelf_level' => $shelfLevel,
                'default_slot_number' => $slotNumber,
                'image_path' => $masterImagePath,
                'is_active' => true,
                'source' => 'master',
            ]);

            $item->update([
                'photo_path' => $stagingPhotoPath,
                'category' => $validated['category'] ?? null,
                'uom' => trim($validated['uom']),
                'minimum_stock' => (int) ($validated['minimum_stock'] ?? 0),
                'default_location_id' => $newLocationId,
                'default_shelf_level' => $shelfLevel,
                'default_slot_number' => $slotNumber,
                'warehouse_notes' => !empty($validated['warehouse_notes']) ? trim((string) $validated['warehouse_notes']) : null,
                'finalized_by' => auth()->id(),
                'finalized_at' => now(),
                'registered_component_id' => $component->id,
                'item_status' => 'registered',
            ]);

            $remainingToFinalize = $batch->items()->where('item_status', 'approved_head')->count();
            if ($remainingToFinalize === 0) {
                $batch->update(['status' => 'completed']);
            }

            ActivityLogger::log(
                'generator_komponen',
                'finalized_to_master',
                "Staff Gudang mengesahkan {$component->part_number} - {$component->name} dari {$batch->batch_number} ke Master Komponen.",
                $component,
                [
                    'batch_number' => $batch->batch_number,
                    'item_id' => $item->id,
                    'component_id' => $component->id,
                    'part_number' => $component->part_number,
                ]
            );

            return $component;
        });

        Cache::forget('dashboard_kpi_metrics');

        return redirect()->route('component-generators.show', $batch)
            ->with('success', "Komponen {$registeredComponent->part_number} - {$registeredComponent->name} resmi terdaftar di Master Komponen!");
    }

    protected function generateNextBatchNumber(): string
    {
        $prefix = 'CG-' . date('Ym') . '-';
        $latest = ComponentGeneratorBatch::where('batch_number', 'like', $prefix . '%')
            ->lockForUpdate()
            ->orderByDesc('id')
            ->value('batch_number');

        $nextSeq = 1;
        if ($latest && preg_match('/-(\d+)$/', $latest, $m)) {
            $nextSeq = ((int) $m[1]) + 1;
        }

        $candidate = $prefix . str_pad((string) $nextSeq, 3, '0', STR_PAD_LEFT);
        while (ComponentGeneratorBatch::where('batch_number', $candidate)->exists()) {
            $nextSeq++;
            $candidate = $prefix . str_pad((string) $nextSeq, 3, '0', STR_PAD_LEFT);
        }

        return $candidate;
    }

    protected function storeStagingPhoto(UploadedFile $file, int $batchId, int $index): string
    {
        $dir = public_path('uploads/component_generator');
        if (!file_exists($dir)) {
            @mkdir($dir, 0775, true);
        }

        $ext = strtolower($file->getClientOriginalExtension() ?: 'jpg');
        $fileName = "cg_{$batchId}_{$index}_" . date('YmdHis') . '_' . Str::random(4) . '.' . $ext;
        $file->move($dir, $fileName);

        return 'uploads/component_generator/' . $fileName;
    }

    protected function storeStagingBase64Photo(string $base64Data, int $batchId, int $itemId): ?string
    {
        if (!str_contains($base64Data, ';base64,')) {
            return null;
        }

        [$meta, $encoded] = explode(';base64,', $base64Data, 2);
        $binary = base64_decode($encoded, true);
        if (!$binary || strlen($binary) < 50) {
            return null;
        }

        $ext = 'jpg';
        if (str_contains($meta, 'image/png')) {
            $ext = 'png';
        } elseif (str_contains($meta, 'image/webp')) {
            $ext = 'webp';
        }

        $dir = public_path('uploads/component_generator');
        if (!file_exists($dir)) {
            @mkdir($dir, 0775, true);
        }

        $fileName = "cg_cam_{$batchId}_{$itemId}_" . date('YmdHis') . '_' . Str::random(4) . '.' . $ext;
        file_put_contents($dir . DIRECTORY_SEPARATOR . $fileName, $binary);

        return 'uploads/component_generator/' . $fileName;
    }

    protected function promoteStagingPhotoToMaster(string $stagingRelativePath, string $finalPartNumber): ?string
    {
        $sourcePath = public_path($stagingRelativePath);
        if (!is_file($sourcePath)) {
            return null;
        }

        $ext = strtolower(pathinfo($sourcePath, PATHINFO_EXTENSION));
        if (!in_array($ext, ComponentPhotoStorageService::SUPPORTED_EXTENSIONS, true)) {
            return null;
        }

        $tmpCopy = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'cg_promote_' . Str::random(8) . '.' . $ext;
        if (!@copy($sourcePath, $tmpCopy)) {
            return $stagingRelativePath;
        }

        try {
            /** @var ComponentPhotoStorageService $storageService */
            $storageService = app(ComponentPhotoStorageService::class);
            $uploaded = new UploadedFile($tmpCopy, basename($sourcePath), null, null, true);
            $storedPath = $storageService->storeUploadedFile($uploaded, $finalPartNumber);

            return $storedPath ?: $stagingRelativePath;
        } catch (\Throwable $e) {
            return $stagingRelativePath;
        } finally {
            @unlink($tmpCopy);
        }
    }
}

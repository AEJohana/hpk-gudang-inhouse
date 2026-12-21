<?php

namespace App\Http\Controllers;

use App\Models\BomCodeMaster;
use App\Models\Component;
use App\Models\ComponentCategory;
use App\Models\ComponentGeneratorBatch;
use App\Models\ComponentGeneratorItem;
use App\Models\GeneratorUnitType;
use App\Models\Location;
use App\Models\SubAssemblyType;
use App\Services\ActivityLogger;
use App\Services\BomCodeGeneratorService;
use App\Services\ComponentCodeGeneratorService;
use App\Services\ComponentPhotoStorageService;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ComponentGeneratorController extends Controller
{
    public function __construct(
        protected ComponentCodeGeneratorService $codeGenerator,
        protected BomCodeGeneratorService $bomGenerator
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
                                ->orWhere('material_type', 'like', "%{$s}%")
                                ->orWhere('category', 'like', "%{$s}%")
                                ->orWhere('sub_assembly_type', 'like', "%{$s}%")
                                ->orWhere('unit_type', 'like', "%{$s}%");
                  });
            });
        }

        $batches = $query->latest()->paginate($this->resolvePerPage($request, 15))->withQueryString();
        $summary = $this->buildSummary();
        $materialSuggestions = $this->loadMaterialSuggestions();
        $categories = $this->loadActiveCategories();
        $subAssemblyTypes = $this->loadActiveSubAssemblyTypes();
        $unitTypes = $this->loadActiveUnitTypes();

        return view('component_generators.index', compact(
            'batches',
            'summary',
            'statusFilter',
            'materialSuggestions',
            'categories',
            'subAssemblyTypes',
            'unitTypes'
        ))
            ->fragmentIf($request->boolean('_live'), 'results');
    }

    public function create()
    {
        session()->reflash();

        return redirect()->route('component-generators.index', ['open_create' => 1]);
    }

    /**
     * Endpoint AJAX real-time Tahap 1 untuk memeriksa kemiripan Nama, Dimensi (P×L×T sama & mirip),
     * serta Jenis Bahan terhadap Master Komponen resmi (masterCatalog) dan antrean batch Generator aktif lain.
     */
    public function checkSimilar(Request $request)
    {
        $validated = $request->validate([
            'name' => 'nullable|string|max:255',
            'material_type' => 'nullable|string|max:120',
            'length_mm' => 'nullable|string|max:100',
            'width_or_diameter_mm' => 'nullable|string|max:100',
            'thickness_or_height_mm' => 'nullable|string|max:100',
        ]);

        $result = $this->codeGenerator->findSimilarComponents(
            name: (string) ($validated['name'] ?? ''),
            lengthMm: $validated['length_mm'] ?? null,
            widthMm: $validated['width_or_diameter_mm'] ?? null,
            thicknessMm: $validated['thickness_or_height_mm'] ?? null,
            code: '',
            limit: 8,
            includePending: true,
            excludeBatchId: null,
            materialType: $validated['material_type'] ?? null
        );

        return response()->json([
            'ok' => true,
            'master_matches' => $result['master_matches'],
            'pending_matches' => $result['pending_matches'],
            'dimension_query_display' => $result['dimension_query_display'],
            'total_matches' => count($result['master_matches']) + count($result['pending_matches']),
        ]);
    }

    /**
     * Endpoint AJAX validasi & generate ID Number BoM 15 karakter (standar PT Hydraxle Perkasa)
     * lengkap dengan pengecekan Running Number (0–9) terhadap Master Komponen & antrean aktif.
     */
    public function previewBomCode(Request $request)
    {
        $validated = $request->validate([
            'level_code' => 'required|string|in:A,S,C,a,s,c',
            'sub_assembly_code' => 'nullable|string|max:20',
            'segments' => 'nullable|array',
            'auto_running' => 'nullable|boolean',
            'exclude_item_id' => 'nullable|integer|min:1',
        ], [
            'level_code.required' => 'Level BoM (A / S / C) wajib dipilih.',
            'level_code.in' => 'Level BoM harus A, S, atau C.',
        ]);

        $result = $this->bomGenerator->validateAndAssemble(
            levelCode: strtoupper((string) $validated['level_code']),
            subAssemblyCode: $validated['sub_assembly_code'] ?? null,
            inputs: is_array($validated['segments'] ?? null) ? $validated['segments'] : [],
            autoRunning: (bool) ($validated['auto_running'] ?? false),
            excludeItemId: isset($validated['exclude_item_id']) ? (int) $validated['exclude_item_id'] : null
        );

        return response()->json([
            'ok' => true,
            'result' => $result,
        ]);
    }

    public function store(Request $request)
    {
        if ($uploadError = $this->detectPhpUploadError($request)) {
            return $this->respondModalError($request, null, $uploadError, 422);
        }

        $validated = $request->validate([
            'title' => 'nullable|string|max:255',
            'notes' => 'nullable|string|max:1000',
            'items' => 'required|array|min:1|max:50',
            'items.*.requested_name' => 'required|string|max:255',
            'items.*.category' => 'required|string|max:100',
            'items.*.sub_assembly_type' => 'required|string|max:120',
            'items.*.unit_type' => 'required|string|max:120',
            'items.*.material_type' => 'required|string|max:120',
            'items.*.length_mm' => 'required|string|max:100',
            'items.*.width_or_diameter_mm' => 'required|string|max:100',
            'items.*.thickness_or_height_mm' => 'required|string|max:100',
            'items.*.requester_notes' => 'nullable|string|max:500',
            'items.*.photo' => 'required|file|mimes:jpg,jpeg,png,webp,svg,pdf|max:15360',
        ], [
            'items.required' => 'Minimal harus ada 1 komponen yang diajukan.',
            'items.*.requested_name.required' => 'Nama komponen pada setiap baris wajib diisi.',
            'items.*.category.required' => 'Kategori komponen pada setiap baris wajib dipilih.',
            'items.*.sub_assembly_type.required' => 'Tipe Sub Assembly pada setiap baris wajib dipilih.',
            'items.*.unit_type.required' => 'Tipe Unit (Untuk Unit) pada setiap baris wajib dipilih.',
            'items.*.material_type.required' => 'Jenis bahan pada setiap baris wajib diisi.',
            'items.*.length_mm.required' => 'Dimensi Panjang (mm) pada setiap baris wajib diisi.',
            'items.*.width_or_diameter_mm.required' => 'Dimensi Diameter / Lebar (mm) pada setiap baris wajib diisi.',
            'items.*.thickness_or_height_mm.required' => 'Dimensi Tebal / Tinggi (mm) pada setiap baris wajib diisi.',
            'items.*.photo.required' => 'Foto / Sketsa / PDF komponen pada setiap baris wajib dilampirkan.',
            'items.*.photo.file' => 'Lampiran foto/dokumen pada setiap baris harus berupa berkas yang valid.',
            'items.*.photo.mimes' => 'Format foto/lampiran harus JPG, PNG, WEBP, SVG, atau PDF.',
            'items.*.photo.max' => 'Ukuran foto/lampiran maksimal 15MB per komponen.',
        ]);

        $autoTitle = trim((string) ($validated['title'] ?? ''));
        if ($autoTitle === '') {
            $autoTitle = $this->buildAutoBatchTitle($validated['items']);
        }

        [$batch, $createdItems] = Cache::lock('component_generator_store_lock', 10)->block(5, function () use ($validated, $autoTitle) {
            $maxAttempts = 3;
            for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
                try {
                    return DB::transaction(function () use ($validated, $autoTitle) {
                        $batchNumber = $this->generateNextBatchNumber();

                        $createdBatch = ComponentGeneratorBatch::create([
                            'batch_number' => $batchNumber,
                            'title' => $autoTitle,
                            'notes' => !empty($validated['notes']) ? trim((string) $validated['notes']) : null,
                            'status' => 'submitted',
                            'requested_by' => auth()->id(),
                        ]);

                        $reservedCodes = [];
                        $itemsMap = [];
                        foreach ($validated['items'] as $index => $itemData) {
                            $generatedCode = $this->codeGenerator->generateDefaultCode($itemData['material_type'], $reservedCodes);
                            $reservedCodes[] = $generatedCode;

                            $itemsMap[$index] = ComponentGeneratorItem::create([
                                'batch_id' => $createdBatch->id,
                                'requested_name' => trim($itemData['requested_name']),
                                'category' => trim($itemData['category']),
                                'sub_assembly_type' => trim($itemData['sub_assembly_type']),
                                'unit_type' => trim($itemData['unit_type']),
                                'material_type' => trim($itemData['material_type']),
                                'length_mm' => trim((string) $itemData['length_mm']),
                                'width_or_diameter_mm' => trim((string) $itemData['width_or_diameter_mm']),
                                'thickness_or_height_mm' => trim((string) $itemData['thickness_or_height_mm']),
                                'requester_notes' => !empty($itemData['requester_notes']) ? trim((string) $itemData['requester_notes']) : null,
                                'generated_code' => $generatedCode,
                                'final_code' => $generatedCode,
                                'final_name' => trim($itemData['requested_name']),
                                'photo_path' => null,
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

                        return [$createdBatch, $itemsMap];
                    });
                } catch (QueryException $e) {
                    if ($attempt < $maxAttempts && $this->isUniqueConstraintViolation($e)) {
                        continue;
                    }
                    throw $e;
                }
            }

            throw new \RuntimeException('Gagal membuat kode unik Generator Komponen setelah beberapa percobaan.');
        });

        // Simpan file staging SETELAH transaksi DB sukses commit agar aman saat retry dan tidak menghasilkan orphan file
        foreach ($validated['items'] as $index => $itemData) {
            if ($request->hasFile("items.{$index}.photo") && isset($createdItems[$index])) {
                $photoPath = $this->storeStagingPhoto($request->file("items.{$index}.photo"), $batch->id, $index);
                $createdItems[$index]->update(['photo_path' => $photoPath]);
            }
        }

        return $this->respondModalSuccess(
            $request,
            $batch,
            'detail',
            "Pengajuan Generator Komponen {$batch->batch_number} berhasil dibuat dan diteruskan ke Engineering!",
            201
        );
    }

    public function show(ComponentGeneratorBatch $batch)
    {
        session()->reflash();

        return redirect()->route('component-generators.index', ['open_batch' => $batch->id]);
    }

    public function modal(Request $request, ComponentGeneratorBatch $batch, string $mode)
    {
        if (!in_array($mode, ['detail', 'verify', 'approve', 'finalize'], true)) {
            abort(404);
        }

        $user = $request->user();
        if ($mode === 'verify' && (!$user || !$user->can('generator-komponen.verify'))) {
            abort(403, 'Anda tidak memiliki izin verifikasi Engineering.');
        }
        if ($mode === 'approve' && (!$user || !$user->can('generator-komponen.approve'))) {
            abort(403, 'Anda tidak memiliki izin approval Kepala Engineering.');
        }
        if ($mode === 'finalize' && (!$user || !$user->can('generator-komponen.finalize'))) {
            abort(403, 'Anda tidak memiliki izin finalisasi Master Komponen.');
        }

        $effectiveMode = $mode;
        $notice = null;
        if ($mode === 'verify' && $batch->status !== 'submitted') {
            $effectiveMode = 'detail';
            $notice = 'Batch ini sudah melewati tahap verifikasi Engineering.';
        } elseif ($mode === 'approve' && $batch->status !== 'pending_head_approval') {
            $effectiveMode = 'detail';
            $notice = 'Batch ini tidak berada pada tahap Approval Kepala Engineering.';
        } elseif ($mode === 'finalize' && $batch->status !== 'approved_engineering') {
            $effectiveMode = 'detail';
            $notice = 'Batch ini belum berada pada tahap Finalisasi Gudang atau sudah selesai.';
        }

        return response()->json([
            'ok' => true,
            'mode' => $effectiveMode,
            'requested_mode' => $mode,
            'notice' => $notice,
            'batch_id' => $batch->id,
            'batch_number' => $batch->batch_number,
            'batch_status' => $batch->status,
            'html' => $this->renderModalHtml($batch, $effectiveMode, $notice),
            'summary' => $this->buildSummary(),
        ]);
    }

    public function verifyItem(Request $request, ComponentGeneratorBatch $batch, ComponentGeneratorItem $item)
    {
        if ($item->batch_id !== $batch->id) {
            abort(404);
        }

        if ($batch->status !== 'submitted') {
            return $this->respondModalError($request, $batch, 'Batch ini sudah melewati tahap verifikasi Engineering.', 409);
        }

        $action = $request->input('action', 'verify');
        if (!in_array($action, ['verify', 'eliminate'], true)) {
            return $this->respondModalError($request, $batch, 'Aksi verifikasi tidak valid.', 422);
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

            return $this->respondModalSuccess(
                $request,
                $batch,
                'verify',
                "Item \"{$item->requested_name}\" ditandai Dieliminasi (Sudah Ada di DB/ERP)."
            );
        }

        if ($uploadError = $this->detectPhpUploadError($request, 'photo')) {
            return $this->respondModalError($request, $batch, $uploadError, 422);
        }

        // Action === 'verify' (Lolos Verifikasi Engineering)
        $validated = $request->validate([
            'final_code' => 'required|string|max:100',
            'final_name' => 'required|string|max:255',
            'category' => 'nullable|string|max:100',
            'sub_assembly_type' => 'nullable|string|max:120',
            'unit_type' => 'nullable|string|max:120',
            'bom_level' => 'nullable|string|in:A,S,C',
            'bom_sub_assembly_code' => 'nullable|string|max:20',
            'bom_segments_payload' => 'nullable|string|max:4000',
            'material_type' => 'required|string|max:120',
            'length_mm' => 'nullable|string|max:100',
            'width_or_diameter_mm' => 'nullable|string|max:100',
            'thickness_or_height_mm' => 'nullable|string|max:100',
            'engineering_notes' => 'nullable|string|max:1000',
            'photo' => 'nullable|file|mimes:jpg,jpeg,png,webp,svg,pdf|max:15360',
        ], [
            'final_code.required' => 'Kode komponen final wajib diisi.',
            'final_name.required' => 'Nama standar komponen final wajib diisi.',
        ]);

        $finalCode = strtoupper(trim($validated['final_code']));

        $bomPayloadDecoded = null;
        if (!empty($validated['bom_segments_payload'])) {
            $decoded = json_decode((string) $validated['bom_segments_payload'], true);
            if (is_array($decoded)) {
                $bomPayloadDecoded = $decoded;
            }
        }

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

        $oldPhotoPath = $item->photo_path;
        $newPhotoPath = null;
        if ($request->hasFile('photo')) {
            $newPhotoPath = $this->storeStagingPhoto($request->file('photo'), $batch->id, $item->id);
        }

        try {
            $updateData = [
                'final_code' => $finalCode,
                'final_name' => trim($validated['final_name']),
                'category' => !empty($validated['category']) ? trim((string) $validated['category']) : $item->category,
                'sub_assembly_type' => !empty($validated['sub_assembly_type']) ? trim((string) $validated['sub_assembly_type']) : $item->sub_assembly_type,
                'unit_type' => !empty($validated['unit_type']) ? trim((string) $validated['unit_type']) : $item->unit_type,
                'material_type' => trim($validated['material_type']),
                'length_mm' => !empty($validated['length_mm']) ? trim((string) $validated['length_mm']) : null,
                'width_or_diameter_mm' => !empty($validated['width_or_diameter_mm']) ? trim((string) $validated['width_or_diameter_mm']) : null,
                'thickness_or_height_mm' => !empty($validated['thickness_or_height_mm']) ? trim((string) $validated['thickness_or_height_mm']) : null,
                'photo_path' => $newPhotoPath ?? $oldPhotoPath,
                'duplicate_reference_component_id' => null,
                'engineering_notes' => !empty($validated['engineering_notes']) ? trim((string) $validated['engineering_notes']) : null,
                'item_status' => 'verified_engineering',
            ];

            if (Schema::hasColumn('component_generator_items', 'bom_level')) {
                if (!empty($validated['bom_level'])) {
                    $updateData['bom_level'] = strtoupper((string) $validated['bom_level']);
                    $updateData['bom_sub_assembly_code'] = !empty($validated['bom_sub_assembly_code'])
                        ? strtoupper(trim((string) $validated['bom_sub_assembly_code']))
                        : null;
                    $updateData['bom_segments_payload'] = $bomPayloadDecoded;
                }
            }

            $item->update($updateData);
        } catch (\Throwable $e) {
            if ($newPhotoPath) {
                $this->deleteStagingPhoto($newPhotoPath);
            }
            throw $e;
        }

        if ($newPhotoPath && $oldPhotoPath && $oldPhotoPath !== $newPhotoPath) {
            $this->deleteStagingPhoto($oldPhotoPath);
        }

        ActivityLogger::log(
            'generator_komponen',
            'verified_item',
            "Engineering memverifikasi item {$finalCode} - {$item->final_name} pada {$batch->batch_number}.",
            $batch,
            ['item_id' => $item->id, 'final_code' => $finalCode]
        );

        return $this->respondModalSuccess(
            $request,
            $batch,
            'verify',
            "Item \"{$finalCode} - {$item->final_name}\" berhasil diverifikasi Engineering."
        );
    }

    public function submitToHead(Request $request, ComponentGeneratorBatch $batch)
    {
        if ($batch->status !== 'submitted') {
            return $this->respondModalError($request, $batch, 'Batch ini sudah diteruskan sebelumnya.', 409);
        }

        $pendingCount = $batch->items()->where('item_status', 'pending_engineering')->count();
        if ($pendingCount > 0) {
            return $this->respondModalError(
                $request,
                $batch,
                "Masih ada {$pendingCount} komponen yang belum dicek Engineering. Verifikasi atau eliminasi seluruh baris terlebih dahulu.",
                422
            );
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

        return $this->respondModalSuccess(
            $request,
            $batch,
            'detail',
            "Batch {$batch->batch_number} berhasil diteruskan ke Approval Kepala Engineering!"
        );
    }

    public function headDecision(Request $request, ComponentGeneratorBatch $batch)
    {
        if ($batch->status !== 'pending_head_approval') {
            return $this->respondModalError($request, $batch, 'Batch ini tidak berada pada tahap Approval Kepala Engineering.', 409);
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
        $stagingPathsToDelete = [];

        DB::transaction(function () use ($batch, $verifiedItems, $validated, &$approvedCount, &$rejectedCount, &$stagingPathsToDelete) {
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

            // Kumpulkan & bersihkan referensi foto staging untuk seluruh item final yang ditolak / dieliminasi
            $discardedItemsQuery = $batch->items()
                ->whereIn('item_status', ['eliminated_duplicate', 'rejected_head'])
                ->whereNotNull('photo_path');

            $stagingPathsToDelete = (clone $discardedItemsQuery)->pluck('photo_path')->all();
            if (!empty($stagingPathsToDelete)) {
                $discardedItemsQuery->update(['photo_path' => null]);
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

        // Hapus file fisik staging untuk item yang ditolak/dieliminasi SETELAH transaksi DB sukses commit
        foreach ($stagingPathsToDelete as $discardedPath) {
            $this->deleteStagingPhoto($discardedPath);
        }

        $msg = $approvedCount > 0
            ? "Approval selesai ({$approvedCount} disetujui, {$rejectedCount} ditolak). Item yang disetujui kini masuk ke tahap Finalisasi Staff Gudang!"
            : "Approval selesai. Tidak ada item yang disetujui sehingga batch {$batch->batch_number} ditutup.";

        return $this->respondModalSuccess($request, $batch, 'detail', $msg);
    }

    public function finalizeItem(Request $request, ComponentGeneratorBatch $batch, ComponentGeneratorItem $item)
    {
        if ($item->batch_id !== $batch->id) {
            abort(404);
        }

        if ($batch->status !== 'approved_engineering' || $item->item_status !== 'approved_head') {
            return $this->respondModalError(
                $request,
                $batch,
                'Item ini belum disetujui Kepala Engineering atau sudah terdaftar di Master Komponen.',
                409
            );
        }

        if ($uploadError = $this->detectPhpUploadError($request, 'photo')) {
            return $this->respondModalError($request, $batch, $uploadError, 422);
        }

        $validated = $request->validate([
            'category' => 'nullable|string|max:100',
            'sub_assembly_type' => 'nullable|string|max:120',
            'unit_type' => 'nullable|string|max:120',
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
            return $this->respondModalError(
                $request,
                $batch,
                "Gagal mendaftarkan: kode \"{$finalCode}\" ternyata sudah terdaftar di Master Komponen.",
                422
            );
        }

        $previousStagingPath = $item->photo_path;

        $shelfLevel = null;
        $slotNumber = null;
        $newLocationId = !empty($validated['default_location_id']) ? (int) $validated['default_location_id'] : null;
        if ($newLocationId) {
            $rawShelf = strtoupper(trim((string) ($validated['default_shelf_level'] ?? '')));
            $shelfLevel = $rawShelf !== '' ? (str_starts_with($rawShelf, 'L') ? $rawShelf : 'L' . $rawShelf) : 'L1';
            $rawSlot = preg_replace('/\D/', '', (string) ($validated['default_slot_number'] ?? ''));
            $slotNumber = $rawSlot !== '' ? str_pad($rawSlot, 2, '0', STR_PAD_LEFT) : '01';
        }

        $finalCategory = !empty($validated['category']) ? trim((string) $validated['category']) : ($item->category ?: null);
        $finalSubAssembly = !empty($validated['sub_assembly_type']) ? trim((string) $validated['sub_assembly_type']) : ($item->sub_assembly_type ?: null);
        $finalUnitType = !empty($validated['unit_type']) ? trim((string) $validated['unit_type']) : ($item->unit_type ?: null);
        $resolvedCategoryId = $this->resolveCategoryId($finalCategory);

        $specParts = array_filter([
            'Bahan: ' . $item->material_type,
            $finalSubAssembly ? ('Sub Assembly: ' . $finalSubAssembly) : null,
            $finalUnitType ? ('Unit: ' . $finalUnitType) : null,
            !empty($validated['warehouse_notes']) ? trim((string) $validated['warehouse_notes']) : null,
        ]);

        // 1. Transaksi DB terlebih dahulu (cepat, tanpa I/O NAS/Mirror) agar bebas orphan file saat rollback
        $registeredComponent = DB::transaction(function () use ($batch, $item, $validated, $finalCode, $newLocationId, $shelfLevel, $slotNumber, $previousStagingPath, $specParts, $finalCategory, $finalSubAssembly, $finalUnitType, $resolvedCategoryId) {
            $componentPayload = [
                'part_number' => $finalCode,
                'name' => $item->effective_name,
                'category' => $finalCategory,
                'component_category_id' => $resolvedCategoryId,
                'uom' => trim($validated['uom']),
                'length_mm' => $item->length_mm,
                'width_or_diameter_mm' => $item->width_or_diameter_mm,
                'thickness_or_height_mm' => $item->thickness_or_height_mm,
                'specification' => implode(' | ', $specParts),
                'minimum_stock' => (int) ($validated['minimum_stock'] ?? 0),
                'default_location_id' => $newLocationId,
                'default_shelf_level' => $shelfLevel,
                'default_slot_number' => $slotNumber,
                'image_path' => $previousStagingPath,
                'is_active' => true,
                'source' => 'master',
            ];
            if (Schema::hasColumn('components', 'sub_assembly_type')) {
                $componentPayload['sub_assembly_type'] = $finalSubAssembly;
            }
            if (Schema::hasColumn('components', 'unit_type')) {
                $componentPayload['unit_type'] = $finalUnitType;
            }

            $component = Component::create($componentPayload);

            $item->update([
                'photo_path' => $previousStagingPath,
                'category' => $finalCategory,
                'sub_assembly_type' => $finalSubAssembly,
                'unit_type' => $finalUnitType,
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

        // 2. Setelah DB commit sukses: proses upload baru (jika ada), promote ke NAS & Mirror, lalu hapus staging
        $activeStagingPath = $previousStagingPath;
        if ($request->hasFile('photo')) {
            $uploadedNewStagingPath = $this->storeStagingPhoto($request->file('photo'), $batch->id, $item->id);
            $activeStagingPath = $uploadedNewStagingPath;

            // Update fallback sementara agar tidak menunjuk ke file lama sebelum promote selesai
            $registeredComponent->update(['image_path' => $activeStagingPath]);
            $item->update(['photo_path' => $activeStagingPath]);

            if ($previousStagingPath && $previousStagingPath !== $uploadedNewStagingPath) {
                $this->deleteStagingPhoto($previousStagingPath);
            }
        }

        if ($activeStagingPath) {
            $masterImagePath = $this->promoteStagingPhotoToMaster($activeStagingPath, $finalCode);
            if ($masterImagePath !== null) {
                $registeredComponent->update(['image_path' => $masterImagePath]);
                $item->update(['photo_path' => $masterImagePath]);
                $this->deleteStagingPhoto($activeStagingPath);
            } else {
                Log::warning("ComponentGeneratorController: gagal mempromosikan foto staging [{$activeStagingPath}] ke Master untuk part [{$finalCode}]. File staging dipertahankan sebagai fallback.");
            }
        }

        Cache::forget('dashboard_kpi_metrics');

        $batch->refresh();
        $nextMode = $batch->status === 'completed' ? 'detail' : 'finalize';

        return $this->respondModalSuccess(
            $request,
            $batch,
            $nextMode,
            "Komponen {$registeredComponent->part_number} - {$registeredComponent->name} resmi terdaftar di Master Komponen!"
        );
    }

    protected function buildSummary(): array
    {
        $statusCounts = ComponentGeneratorBatch::selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return [
            'submitted_count' => (int) ($statusCounts['submitted'] ?? 0),
            'pending_head_count' => (int) ($statusCounts['pending_head_approval'] ?? 0),
            'approved_eng_count' => (int) ($statusCounts['approved_engineering'] ?? 0),
            'completed_count' => (int) ($statusCounts['completed'] ?? 0),
            'closed_rejected_count' => (int) ($statusCounts['closed_rejected'] ?? 0),
            'total_count' => (int) $statusCounts->sum(),
        ];
    }

    protected function renderModalHtml(ComponentGeneratorBatch $batch, string $mode, ?string $notice = null): string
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
        $bomBuilderConfig = null;
        $bomPrefillByItem = [];
        $bomPreviewUrl = route('component-generators.bom.preview');
        if ($mode === 'verify' && $batch->status === 'submitted') {
            $bomBuilderConfig = $this->bomGenerator->getBuilderConfigPayload();
            foreach ($batch->items as $item) {
                $potentialDuplicatesByItem[$item->id] = $this->codeGenerator->findPotentialDuplicates(
                    $item->effective_code,
                    $item->effective_name,
                    5,
                    $item->length_mm,
                    $item->width_or_diameter_mm,
                    $item->thickness_or_height_mm,
                    $item->material_type
                );
                $bomPrefillByItem[$item->id] = $this->bomGenerator->buildPrefillFromItem($item);
            }
        }

        $locations = collect();
        $categories = $this->loadActiveCategories();
        $subAssemblyTypes = $this->loadActiveSubAssemblyTypes();
        $unitTypes = $this->loadActiveUnitTypes();
        $uoms = ['Pcs', 'Set', 'Batang (6m)', 'Lembar', 'Kg', 'Liter', 'Box', 'Meter'];

        if ($mode === 'finalize') {
            $locations = Location::query()
                ->where(function ($q) {
                    $q->whereNull('rack_code')->orWhere('rack_code', '!=', 'HOLDING');
                })
                ->orderBy('zone_code')
                ->orderBy('rack_number')
                ->orderBy('rack_code')
                ->get();
        }

        $erpBulkCopyText = $batch->items
            ->map(function (ComponentGeneratorItem $i) use ($bomPrefillByItem) {
                $codeForCopy = ($i->item_status === 'pending_engineering' && !empty($bomPrefillByItem[$i->id]['auto_generated_code']))
                    ? (string) $bomPrefillByItem[$i->id]['auto_generated_code']
                    : $i->effective_code;

                return implode("\t", [
                    $codeForCopy,
                    $i->effective_name,
                    $i->material_type,
                    $i->dimensions_summary,
                ]);
            })
            ->implode("\n");

        $availableAction = $batch->getAvailableActionForUser(auth()->user());

        return view("component_generators.partials._modal_{$mode}", compact(
            'batch',
            'potentialDuplicatesByItem',
            'bomBuilderConfig',
            'bomPrefillByItem',
            'bomPreviewUrl',
            'locations',
            'categories',
            'subAssemblyTypes',
            'unitTypes',
            'uoms',
            'erpBulkCopyText',
            'availableAction',
            'notice'
        ))->render();
    }

    /**
     * Muat daftar kategori komponen aktif secara dinamis dari tabel component_categories
     * dengan fallback aman 6 kategori standar HPK jika tabel belum terisi.
     *
     * @return array<string, string>
     */
    protected function loadActiveCategories(): array
    {
        if (Schema::hasTable('component_categories')) {
            $rows = ComponentCategory::where('is_active', true)
                ->orderBy('order')
                ->orderBy('name')
                ->get(['code', 'name']);

            if ($rows->isNotEmpty()) {
                $map = [];
                foreach ($rows as $row) {
                    $code = trim((string) $row->code);
                    if ($code !== '') {
                        $map[$code] = trim((string) $row->name);
                    }
                }
                if (!empty($map)) {
                    return $map;
                }
            }
        }

        return [
            'subframe' => 'Subframe',
            'assy' => 'Assy',
            'accessories' => 'Aksesoris',
            'pto' => 'PTO',
            'potong_chassis' => 'Potong Chassis',
            'spo' => 'SPO',
        ];
    }

    /**
     * Muat daftar Tipe Sub Assembly aktif dari Single Source of Truth (bom_code_masters grup sub_assembly).
     * Key = nama bersih untuk disimpan di DB, Value = label tampil "[KODE] Nama".
     *
     * @return array<string, string>
     */
    protected function loadActiveSubAssemblyTypes(): array
    {
        if (Schema::hasTable('bom_code_masters')) {
            $rows = BomCodeMaster::active()->forGroup('sub_assembly')->get(['code', 'name']);
            if ($rows->isNotEmpty()) {
                $map = [];
                foreach ($rows as $row) {
                    $name = trim((string) $row->name);
                    $code = strtoupper(trim((string) $row->code));
                    if ($name !== '') {
                        $map[$name] = $code !== '' ? "[{$code}] {$name}" : $name;
                    }
                }
                if (!empty($map)) {
                    return $map;
                }
            }
        }

        if (Schema::hasTable('sub_assembly_types')) {
            $names = SubAssemblyType::active()->pluck('name')->all();
            $map = [];
            foreach ($names as $n) {
                $clean = trim((string) $n);
                if ($clean !== '') {
                    $map[$clean] = $clean;
                }
            }

            return $map;
        }

        return [];
    }

    /**
     * Muat daftar Tipe Unit ("Untuk Unit") aktif dari Single Source of Truth (bom_code_masters grup karoseri)
     * ditambah opsi "Umum / Universal" untuk part lintas unit.
     *
     * @return array<string, string>
     */
    protected function loadActiveUnitTypes(): array
    {
        if (Schema::hasTable('bom_code_masters')) {
            $rows = BomCodeMaster::active()->forGroup('karoseri')->get(['code', 'name']);
            if ($rows->isNotEmpty()) {
                $map = [];
                foreach ($rows as $row) {
                    $name = trim((string) $row->name);
                    $code = strtoupper(trim((string) $row->code));
                    if ($name === '') {
                        continue;
                    }
                    if ($code === 'SP' && strcasecmp($name, 'SPO') === 0) {
                        $map[$name] = '[SP] SPO (Trailer / Wing Box / Cargo / Flat Deck / dll.)';
                    } else {
                        $map[$name] = $code !== '' ? "[{$code}] {$name}" : $name;
                    }
                }
                if (!array_key_exists('Umum / Universal', $map)) {
                    $map['Umum / Universal'] = 'Umum / Universal (Lintas Unit)';
                }

                return $map;
            }
        }

        if (Schema::hasTable('generator_unit_types')) {
            $names = GeneratorUnitType::active()->pluck('name')->all();
            $map = [];
            foreach ($names as $n) {
                $clean = trim((string) $n);
                if ($clean !== '') {
                    $map[$clean] = $clean;
                }
            }

            return $map;
        }

        return ['Umum / Universal' => 'Umum / Universal (Lintas Unit)'];
    }

    /**
     * Muat daftar saran Jenis Bahan untuk combobox Tahap 1 Gudang:
     * 22 material resmi Tabel G (bom_code_masters grup material) + bahan operasional non-baja pelengkap.
     *
     * @return array<int, string>
     */
    protected function loadMaterialSuggestions(): array
    {
        if (Schema::hasTable('bom_code_masters')) {
            $official = BomCodeMaster::active()
                ->forGroup('material')
                ->pluck('name')
                ->map(fn ($n) => trim((string) $n))
                ->filter()
                ->values()
                ->all();

            if (!empty($official)) {
                $extras = [
                    'Aluminium',
                    'Karet / Seal',
                    'Baut / Fastener',
                    'Komponen Hidrolik',
                    'Komponen Elektrikal',
                ];
                $seen = array_flip(array_map('strtolower', $official));
                foreach ($extras as $ex) {
                    if (!isset($seen[strtolower($ex)])) {
                        $official[] = $ex;
                        $seen[strtolower($ex)] = true;
                    }
                }

                return $official;
            }
        }

        return ComponentCodeGeneratorService::materialSuggestions();
    }

    /**
     * Resolusi component_category_id berdasarkan code/nama kategori.
     */
    protected function resolveCategoryId(?string $categoryCode): ?int
    {
        $clean = trim((string) ($categoryCode ?? ''));
        if ($clean === '' || !Schema::hasTable('component_categories')) {
            return null;
        }

        $lower = strtolower($clean);
        $id = ComponentCategory::whereRaw('LOWER(code) = ?', [$lower])
            ->orWhereRaw('LOWER(name) = ?', [$lower])
            ->value('id');

        return $id ? (int) $id : null;
    }

    /**
     * Bangkitkan judul batch otomatis dari daftar nama komponen Tahap 1
     * (setelah seksi manual "1. Informasi Batch Pengajuan" dihapus).
     */
    protected function buildAutoBatchTitle(array $items): string
    {
        $normalizedItems = array_values($items);
        $firstName = trim((string) ($normalizedItems[0]['requested_name'] ?? 'Pengajuan Komponen Baru'));
        if ($firstName === '') {
            $firstName = 'Pengajuan Komponen Baru';
        }

        $total = count($items);
        if ($total <= 1) {
            return Str::limit($firstName, 240, '...');
        }

        $extra = $total - 1;
        $suffix = " (+{$extra} komponen lainnya)";
        $maxBase = max(20, 250 - strlen($suffix));

        return Str::limit($firstName, $maxBase, '...') . $suffix;
    }

    protected function respondModalSuccess(
        Request $request,
        ComponentGeneratorBatch $batch,
        string $mode,
        string $message,
        int $status = 200
    ) {
        if ($request->expectsJson()) {
            $batch->refresh();

            return response()->json([
                'ok' => true,
                'message' => $message,
                'mode' => $mode,
                'batch_id' => $batch->id,
                'batch_number' => $batch->batch_number,
                'batch_status' => $batch->status,
                'html' => $this->renderModalHtml($batch, $mode),
                'summary' => $this->buildSummary(),
            ], $status);
        }

        return redirect()->route('component-generators.show', $batch)->with('success', $message);
    }

    protected function respondModalError(
        Request $request,
        ?ComponentGeneratorBatch $batch,
        string $message,
        int $status = 422
    ) {
        if ($request->expectsJson()) {
            return response()->json([
                'ok' => false,
                'message' => $message,
            ], $status);
        }

        if ($batch) {
            return redirect()->route('component-generators.show', $batch)->with('error', $message);
        }

        return back()->with('error', $message);
    }

    protected function detectPhpUploadError(Request $request, ?string $singleField = null): ?string
    {
        $contentLength = (int) $request->server('CONTENT_LENGTH', 0);
        if ($contentLength > 0 && empty($request->all()) && empty($request->files->all())) {
            $maxPost = ini_get('post_max_size') ?: '8M';

            return "Total ukuran data & foto yang dikirim melebihi batas upload server ({$maxPost}). Kurangi ukuran atau jumlah lampiran foto.";
        }

        $filesToInspect = [];
        if ($singleField !== null) {
            $filesToInspect[] = ['label' => 'foto/PDF', 'file' => $request->files->get($singleField)];
        } else {
            $itemsFiles = $request->files->get('items', []);
            if (is_array($itemsFiles)) {
                foreach ($itemsFiles as $idx => $rowFiles) {
                    if (is_array($rowFiles) && isset($rowFiles['photo'])) {
                        $rowNumber = is_numeric($idx) ? ((int) $idx + 1) : $idx;
                        $filesToInspect[] = ['label' => "foto Komponen #{$rowNumber}", 'file' => $rowFiles['photo']];
                    }
                }
            }
        }

        foreach ($filesToInspect as $entry) {
            $rawFile = $entry['file'];
            if ($rawFile instanceof \Symfony\Component\HttpFoundation\File\UploadedFile && !$rawFile->isValid()) {
                $errCode = $rawFile->getError();
                if ($errCode !== UPLOAD_ERR_NO_FILE) {
                    $maxPhpUpload = ini_get('upload_max_filesize') ?: '2M';
                    $label = $entry['label'];

                    return match ($errCode) {
                        UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => "Ukuran {$label} melebihi batas upload PHP server ({$maxPhpUpload}). Gunakan file lebih kecil atau naikkan batas upload server.",
                        UPLOAD_ERR_PARTIAL => "Pengunggahan {$label} terputus sebelum selesai. Silakan unggah ulang.",
                        UPLOAD_ERR_NO_TMP_DIR, UPLOAD_ERR_CANT_WRITE => "Server gagal menyimpan file sementara untuk {$label}. Hubungi admin server.",
                        default => "File {$label} gagal diterima server (kode error PHP: {$errCode}).",
                    };
                }
            }
        }

        return null;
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

    protected function deleteStagingPhoto(?string $relativePath): void
    {
        if (!$relativePath) {
            return;
        }

        $normalized = ltrim(str_replace('\\', '/', trim($relativePath)), '/');
        if (!str_starts_with($normalized, 'uploads/component_generator/')) {
            return;
        }

        $fullPath = public_path($normalized);
        if (is_file($fullPath)) {
            @unlink($fullPath);
        }
    }

    protected function isUniqueConstraintViolation(QueryException $e): bool
    {
        $sqlState = (string) ($e->errorInfo[0] ?? $e->getCode());
        $driverCode = (int) ($e->errorInfo[1] ?? 0);

        return $sqlState === '23000'
            || $driverCode === 1062
            || $driverCode === 19
            || str_contains(strtolower($e->getMessage()), 'unique constraint')
            || str_contains(strtolower($e->getMessage()), 'duplicate entry');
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
            return null;
        }

        try {
            /** @var ComponentPhotoStorageService $storageService */
            $storageService = app(ComponentPhotoStorageService::class);
            $uploaded = new UploadedFile($tmpCopy, basename($sourcePath), null, null, true);
            $storedPath = $storageService->storeUploadedFile($uploaded, $finalPartNumber);

            return ($storedPath && str_starts_with($storedPath, 'uploads/components/')) ? $storedPath : null;
        } catch (\Throwable $e) {
            Log::warning("ComponentGeneratorController::promoteStagingPhotoToMaster error [{$finalPartNumber}]: " . $e->getMessage());

            return null;
        } finally {
            @unlink($tmpCopy);
        }
    }
}

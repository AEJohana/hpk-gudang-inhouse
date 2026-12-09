<?php

namespace App\Http\Controllers;

use App\Models\Component;
use App\Models\Ecr;
use App\Models\StockBalance;
use App\Models\WorkRequest;
use App\Services\ActivityLogger;
use App\Services\ComponentPhotoStorageService;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class EcrController extends Controller
{
    public function index(Request $request)
    {
        $query = Ecr::with(['component', 'replacementComponent', 'requestedBy', 'approvedBy']);

        $statusFilter = $request->get('status', 'all');
        if (in_array($statusFilter, ['pending', 'submitted'], true)) {
            $query->where('status', 'submitted');
        } elseif (in_array($statusFilter, ['approved', 'rejected'], true)) {
            $query->where('status', $statusFilter);
        }

        $revisionTypeFilter = $request->get('revision_type', 'all');
        if (in_array($revisionTypeFilter, ['spec_change', 'part_replacement', 'discontinue'], true)) {
            $query->where('revision_type', $revisionTypeFilter);
        }

        if ($request->filled('search')) {
            $s = trim((string) $request->search);
            $query->where(function ($q) use ($s) {
                $q->where('ecr_number', 'like', "%{$s}%")
                  ->orWhere('title', 'like', "%{$s}%")
                  ->orWhere('reason', 'like', "%{$s}%")
                  ->orWhere('new_name', 'like', "%{$s}%")
                  ->orWhereHas('component', function ($compQuery) use ($s) {
                      $compQuery->where('part_number', 'like', "%{$s}%")
                                ->orWhere('name', 'like', "%{$s}%");
                  });
            });
        }

        $ecrs = $query->latest()->paginate($this->resolvePerPage($request, 15))->withQueryString();

        // Single aggregate query untuk efisiensi KPI summary cards (1 tahap tanpa QC)
        $statusCounts = Ecr::selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $summary = [
            'pending_count' => (int) ($statusCounts['submitted'] ?? 0),
            'approved_count' => (int) ($statusCounts['approved'] ?? 0),
            'rejected_count' => (int) ($statusCounts['rejected'] ?? 0),
            'total_count' => (int) $statusCounts->sum(),
        ];

        return view('ecrs.index', compact('ecrs', 'summary', 'statusFilter', 'revisionTypeFilter'))
            ->fragmentIf($request->boolean('_live'), 'results');
    }

    public function create(Request $request)
    {
        $componentOptions = $this->loadMasterComponentOptions();
        $selectedComponentId = $request->get('component_id');

        return view('ecrs.create', compact('componentOptions', 'selectedComponentId'));
    }

    /**
     * Endpoint JSON real-time untuk analisis dampak stok & WR aktif suatu komponen.
     */
    public function componentImpact(Component $component)
    {
        return response()->json($this->buildComponentImpactData($component));
    }

    public function store(Request $request)
    {
        $validated = $this->validateEcrRequest($request);
        $component = Component::findOrFail($validated['component_id']);

        $this->assertMeaningfulChange($validated, $component, $request->hasFile('document'));

        $documentPath = $request->hasFile('document')
            ? $this->storeEcrDocument($request->file('document'), $validated['title'])
            : null;

        $oldDimensions = $this->extractComponentDimensions($component);
        $newDimensions = $validated['revision_type'] === 'spec_change'
            ? $this->buildNormalizedNewDimensions($validated, $oldDimensions)
            : null;

        $impact = $this->buildComponentImpactData($component);

        $ecr = DB::transaction(function () use ($validated, $component, $documentPath, $oldDimensions, $newDimensions, $impact, $request) {
            $ecrNumber = $this->generateNextEcrNumber();

            $created = Ecr::create([
                'ecr_number' => $ecrNumber,
                'component_id' => $component->id,
                'title' => trim($validated['title']),
                'revision_type' => $validated['revision_type'],
                'old_name' => $component->name,
                'new_name' => $validated['revision_type'] === 'spec_change' && !empty(trim((string) ($validated['new_name'] ?? '')))
                    ? trim((string) $validated['new_name'])
                    : null,
                'old_dimensions' => $oldDimensions,
                'new_dimensions' => $newDimensions,
                'reason' => trim($validated['reason']),
                'document_path' => $documentPath,
                'old_document_path' => $component->image_path,
                'apply_document_to_master' => $validated['revision_type'] === 'spec_change'
                    && $documentPath !== null
                    && $request->boolean('apply_document_to_master'),
                'replacement_component_id' => $validated['revision_type'] === 'part_replacement'
                    ? ($validated['replacement_component_id'] ?? null)
                    : null,
                'stock_policy' => $validated['stock_policy'],
                'impact_snapshot' => [
                    'total_stock' => $impact['total_stock'],
                    'stock_locations' => $impact['stock_locations'],
                    'active_wr_count' => count($impact['active_work_requests']),
                    'active_wr_numbers' => collect($impact['active_work_requests'])->pluck('wri_number')->values()->all(),
                    'captured_at' => now()->toDateTimeString(),
                ],
                'status' => 'submitted',
                'requested_by' => auth()->id(),
            ]);

            ActivityLogger::log(
                'ecr',
                'created',
                "Mengajukan ECR {$created->ecr_number} ({$created->revision_type_label}) untuk komponen {$component->part_number} - {$component->name}.",
                $created,
                [
                    'ecr_number' => $created->ecr_number,
                    'component_id' => $component->id,
                    'part_number' => $component->part_number,
                    'revision_type' => $created->revision_type,
                    'stock_policy' => $created->stock_policy,
                ]
            );

            return $created;
        });

        return redirect()->route('ecrs.show', $ecr)
            ->with('success', "ECR {$ecr->ecr_number} berhasil diajukan dan menunggu persetujuan!");
    }

    public function edit(Ecr $ecr)
    {
        if ($ecr->status !== 'submitted') {
            return redirect()->route('ecrs.show', $ecr)
                ->with('error', 'ECR yang sudah disetujui atau ditolak tidak dapat diedit lagi.');
        }

        if (!$this->canModifyPendingEcr($ecr)) {
            abort(403, 'Anda tidak berwenang mengubah pengajuan ECR ini.');
        }

        $ecr->load(['component', 'replacementComponent']);
        $componentOptions = $this->loadMasterComponentOptions();

        return view('ecrs.edit', compact('ecr', 'componentOptions'));
    }

    public function update(Request $request, Ecr $ecr)
    {
        if ($ecr->status !== 'submitted') {
            return redirect()->route('ecrs.show', $ecr)
                ->with('error', 'ECR yang sudah diproses tidak dapat diperbarui.');
        }

        if (!$this->canModifyPendingEcr($ecr)) {
            abort(403, 'Anda tidak berwenang mengubah pengajuan ECR ini.');
        }

        $validated = $this->validateEcrRequest($request);
        $component = Component::findOrFail($validated['component_id']);

        $hasDocument = $request->hasFile('document') || !empty($ecr->document_path);
        $this->assertMeaningfulChange($validated, $component, $hasDocument);

        $documentPath = $ecr->document_path;
        if ($request->hasFile('document')) {
            $newDocPath = $this->storeEcrDocument($request->file('document'), $validated['title']);
            if ($documentPath && str_starts_with($documentPath, 'uploads/ecr_docs/')) {
                @unlink(public_path($documentPath));
            }
            $documentPath = $newDocPath;
        }

        $oldDimensions = $this->extractComponentDimensions($component);
        $newDimensions = $validated['revision_type'] === 'spec_change'
            ? $this->buildNormalizedNewDimensions($validated, $oldDimensions)
            : null;
        $impact = $this->buildComponentImpactData($component);

        $ecr->update([
            'component_id' => $component->id,
            'title' => trim($validated['title']),
            'revision_type' => $validated['revision_type'],
            'old_name' => $component->name,
            'new_name' => $validated['revision_type'] === 'spec_change' && !empty(trim((string) ($validated['new_name'] ?? '')))
                ? trim((string) $validated['new_name'])
                : null,
            'old_dimensions' => $oldDimensions,
            'new_dimensions' => $newDimensions,
            'reason' => trim($validated['reason']),
            'document_path' => $documentPath,
            'old_document_path' => $component->image_path,
            'apply_document_to_master' => $validated['revision_type'] === 'spec_change'
                && $documentPath !== null
                && $request->boolean('apply_document_to_master'),
            'replacement_component_id' => $validated['revision_type'] === 'part_replacement'
                ? ($validated['replacement_component_id'] ?? null)
                : null,
            'stock_policy' => $validated['stock_policy'],
            'impact_snapshot' => [
                'total_stock' => $impact['total_stock'],
                'stock_locations' => $impact['stock_locations'],
                'active_wr_count' => count($impact['active_work_requests']),
                'active_wr_numbers' => collect($impact['active_work_requests'])->pluck('wri_number')->values()->all(),
                'captured_at' => now()->toDateTimeString(),
            ],
        ]);

        ActivityLogger::log(
            'ecr',
            'updated',
            "Memperbarui pengajuan ECR {$ecr->ecr_number} sebelum persetujuan.",
            $ecr
        );

        return redirect()->route('ecrs.show', $ecr)
            ->with('success', "Pengajuan ECR {$ecr->ecr_number} berhasil diperbarui.");
    }

    public function destroy(Ecr $ecr)
    {
        if ($ecr->status !== 'submitted') {
            return redirect()->route('ecrs.show', $ecr)
                ->with('error', 'Hanya ECR berstatus Menunggu Persetujuan yang dapat dibatalkan.');
        }

        if (!$this->canModifyPendingEcr($ecr)) {
            abort(403, 'Anda tidak berwenang membatalkan pengajuan ECR ini.');
        }

        $ecrNumber = $ecr->ecr_number;
        $docPath = $ecr->document_path;

        ActivityLogger::log(
            'ecr',
            'cancelled',
            "Membatalkan / menarik kembali pengajuan ECR {$ecrNumber}.",
            $ecr
        );

        $ecr->delete();

        if ($docPath && str_starts_with($docPath, 'uploads/ecr_docs/')) {
            @unlink(public_path($docPath));
        }

        return redirect()->route('ecrs.index')
            ->with('success', "Pengajuan ECR {$ecrNumber} telah dibatalkan.");
    }

    public function show(Ecr $ecr)
    {
        $ecr->load([
            'component.defaultLocation',
            'component.stockBalances.location',
            'replacementComponent',
            'requestedBy',
            'approvedBy',
        ]);

        $liveImpact = $ecr->component
            ? $this->buildComponentImpactData($ecr->component)
            : null;

        $canModifyPending = $ecr->status === 'submitted' && $this->canModifyPendingEcr($ecr);

        return view('ecrs.show', compact('ecr', 'liveImpact', 'canModifyPending'));
    }

    public function print(Ecr $ecr)
    {
        $ecr->load([
            'component.defaultLocation',
            'component.stockBalances.location',
            'replacementComponent',
            'requestedBy',
            'approvedBy',
        ]);

        return view('ecrs.print', compact('ecr'));
    }

    public function approve(Request $request, Ecr $ecr)
    {
        if ($ecr->status !== 'submitted') {
            return redirect()->route('ecrs.show', $ecr)
                ->with('error', "ECR {$ecr->ecr_number} sudah diproses sebelumnya.");
        }

        $validated = $request->validate([
            'approval_notes' => 'nullable|string|max:1000',
        ]);

        $masterChanges = [];

        DB::transaction(function () use ($ecr, $validated, &$masterChanges) {
            $lockedEcr = Ecr::whereKey($ecr->id)->lockForUpdate()->firstOrFail();
            if ($lockedEcr->status !== 'submitted') {
                return;
            }

            $component = Component::whereKey($lockedEcr->component_id)->lockForUpdate()->first();
            $approvedCount = Ecr::where('component_id', $lockedEcr->component_id)
                ->where('status', 'approved')
                ->count();
            $revisionCode = 'Rev.' . ($approvedCount + 1);

            if ($component) {
                $updates = ['current_revision' => $revisionCode];

                if ($lockedEcr->revision_type === 'spec_change') {
                    if (!empty($lockedEcr->new_name) && $lockedEcr->new_name !== $component->name) {
                        $updates['name'] = $lockedEcr->new_name;
                        $masterChanges['name'] = ['from' => $component->name, 'to' => $lockedEcr->new_name];
                    }

                    $newDims = is_array($lockedEcr->new_dimensions) ? $lockedEcr->new_dimensions : [];
                    foreach (['length_mm', 'width_or_diameter_mm', 'thickness_or_height_mm'] as $dimKey) {
                        if (array_key_exists($dimKey, $newDims) && $newDims[$dimKey] !== null && $newDims[$dimKey] !== '') {
                            if ((string) $newDims[$dimKey] !== (string) ($component->{$dimKey} ?? '')) {
                                $updates[$dimKey] = $newDims[$dimKey];
                                $masterChanges[$dimKey] = [
                                    'from' => $component->{$dimKey},
                                    'to' => $newDims[$dimKey],
                                ];
                            }
                        }
                    }

                    if ($lockedEcr->apply_document_to_master && !empty($lockedEcr->document_path)) {
                        $appliedPhotoPath = $this->applyEcrDocumentToMasterComponent($lockedEcr->document_path, $component->part_number);
                        if ($appliedPhotoPath) {
                            $updates['image_path'] = $appliedPhotoPath;
                            $masterChanges['image_path'] = ['from' => $component->image_path, 'to' => $appliedPhotoPath];
                        }
                    }
                } elseif ($lockedEcr->revision_type === 'part_replacement' && $lockedEcr->replacement_component_id) {
                    $updates['replaced_by_component_id'] = $lockedEcr->replacement_component_id;
                    $masterChanges['replaced_by_component_id'] = $lockedEcr->replacement_component_id;
                } elseif ($lockedEcr->revision_type === 'discontinue') {
                    $remainingStock = (float) StockBalance::where('component_id', $component->id)->sum('quantity');
                    if ($remainingStock <= 0) {
                        $updates['is_active'] = false;
                        $masterChanges['is_active'] = ['from' => true, 'to' => false];
                    }
                }

                $component->update($updates);
                if (isset($masterChanges['image_path'])) {
                    $component->touch();
                }
            }

            $lockedEcr->update([
                'status' => 'approved',
                'revision_code' => $revisionCode,
                'approved_by' => auth()->id(),
                'approved_at' => now(),
                'approval_notes' => isset($validated['approval_notes']) ? trim((string) $validated['approval_notes']) : null,
            ]);

            ActivityLogger::log(
                'ecr',
                'approved',
                "Menyetujui ECR {$lockedEcr->ecr_number} ({$revisionCode}) untuk komponen " . ($component?->part_number ?? '#') . '.',
                $lockedEcr,
                [
                    'ecr_number' => $lockedEcr->ecr_number,
                    'revision_code' => $revisionCode,
                    'master_changes' => $masterChanges,
                    'approval_notes' => $validated['approval_notes'] ?? null,
                ]
            );
        });

        Cache::forget('dashboard_kpi_metrics');

        return redirect()->route('ecrs.show', $ecr)
            ->with('success', "ECR {$ecr->ecr_number} telah disetujui dan perubahan diterapkan ke Master Komponen!");
    }

    public function reject(Request $request, Ecr $ecr)
    {
        if ($ecr->status !== 'submitted') {
            return redirect()->route('ecrs.show', $ecr)
                ->with('error', "ECR {$ecr->ecr_number} sudah diproses sebelumnya.");
        }

        $validated = $request->validate([
            'approval_notes' => 'required|string|max:1000',
        ], [
            'approval_notes.required' => 'Alasan penolakan ECR wajib diisi.',
        ]);

        $ecr->update([
            'status' => 'rejected',
            'approved_by' => auth()->id(),
            'approved_at' => now(),
            'approval_notes' => trim($validated['approval_notes']),
        ]);

        ActivityLogger::log(
            'ecr',
            'rejected',
            "Menolak ECR {$ecr->ecr_number}: {$validated['approval_notes']}",
            $ecr,
            ['approval_notes' => $validated['approval_notes']]
        );

        return redirect()->route('ecrs.show', $ecr)
            ->with('error', "ECR {$ecr->ecr_number} telah ditolak.");
    }

    protected function validateEcrRequest(Request $request): array
    {
        return $request->validate([
            'component_id' => 'required|exists:components,id',
            'title' => 'required|string|max:255',
            'revision_type' => 'required|in:spec_change,part_replacement,discontinue',
            'new_name' => 'nullable|string|max:255',
            'new_length_mm' => 'nullable|string|max:100',
            'new_width_or_diameter_mm' => 'nullable|string|max:100',
            'new_thickness_or_height_mm' => 'nullable|string|max:100',
            'replacement_component_id' => 'nullable|exists:components,id|different:component_id',
            'reason' => 'required|string',
            'stock_policy' => 'required|in:run_out,immediate_scrap,rework',
            'apply_document_to_master' => 'nullable|boolean',
            'document' => 'nullable|file|mimes:pdf,jpg,jpeg,png,webp,dwg,zip|max:15360',
        ], [
            'component_id.required' => 'Komponen target revisi wajib dipilih.',
            'title.required' => 'Judul permohonan ECR wajib diisi.',
            'reason.required' => 'Alasan & latar belakang perubahan wajib diisi.',
            'replacement_component_id.different' => 'Komponen pengganti tidak boleh sama dengan komponen target.',
            'document.mimes' => 'Format lampiran harus PDF, JPG, PNG, WEBP, DWG, atau ZIP.',
            'document.max' => 'Ukuran dokumen lampiran maksimal 15MB.',
        ]);
    }

    protected function assertMeaningfulChange(array $validated, Component $component, bool $hasDocument): void
    {
        if ($validated['revision_type'] === 'part_replacement' && empty($validated['replacement_component_id'])) {
            throw ValidationException::withMessages([
                'replacement_component_id' => 'Pilih komponen pengganti dari Master Komponen untuk jenis Pergantian Part Alternatif.',
            ]);
        }

        if ($validated['revision_type'] === 'spec_change') {
            $newName = trim((string) ($validated['new_name'] ?? ''));
            $nameChanged = $newName !== '' && $newName !== (string) $component->name;

            $dimChanged = false;
            $dimMap = [
                'new_length_mm' => 'length_mm',
                'new_width_or_diameter_mm' => 'width_or_diameter_mm',
                'new_thickness_or_height_mm' => 'thickness_or_height_mm',
            ];
            foreach ($dimMap as $inputKey => $compCol) {
                $val = trim((string) ($validated[$inputKey] ?? ''));
                if ($val !== '' && $val !== (string) ($component->{$compCol} ?? '')) {
                    $dimChanged = true;
                    break;
                }
            }

            if (!$nameChanged && !$dimChanged && !$hasDocument) {
                throw ValidationException::withMessages([
                    'title' => 'Isi minimal satu perubahan (Nama Komponen baru, Dimensi P/L/T baru, atau unggah Lampiran Gambar/CAD baru).',
                ]);
            }
        }
    }

    protected function extractComponentDimensions(Component $component): array
    {
        return [
            'length_mm' => $component->length_mm,
            'width_or_diameter_mm' => $component->width_or_diameter_mm,
            'thickness_or_height_mm' => $component->thickness_or_height_mm,
        ];
    }

    protected function buildNormalizedNewDimensions(array $validated, array $oldDimensions): array
    {
        $newLen = trim((string) ($validated['new_length_mm'] ?? ''));
        $newWid = trim((string) ($validated['new_width_or_diameter_mm'] ?? ''));
        $newThk = trim((string) ($validated['new_thickness_or_height_mm'] ?? ''));

        return [
            'length_mm' => $newLen !== '' ? $newLen : ($oldDimensions['length_mm'] ?? null),
            'width_or_diameter_mm' => $newWid !== '' ? $newWid : ($oldDimensions['width_or_diameter_mm'] ?? null),
            'thickness_or_height_mm' => $newThk !== '' ? $newThk : ($oldDimensions['thickness_or_height_mm'] ?? null),
        ];
    }

    protected function generateNextEcrNumber(): string
    {
        $prefix = 'ECR-' . date('Ym') . '-';
        $latest = Ecr::where('ecr_number', 'like', $prefix . '%')
            ->lockForUpdate()
            ->orderByDesc('id')
            ->value('ecr_number');

        $nextSeq = 1;
        if ($latest && preg_match('/-(\d+)$/', $latest, $matches)) {
            $nextSeq = ((int) $matches[1]) + 1;
        }

        $candidate = $prefix . str_pad((string) $nextSeq, 3, '0', STR_PAD_LEFT);
        while (Ecr::where('ecr_number', $candidate)->exists()) {
            $nextSeq++;
            $candidate = $prefix . str_pad((string) $nextSeq, 3, '0', STR_PAD_LEFT);
        }

        return $candidate;
    }

    protected function storeEcrDocument(UploadedFile $file, string $title): string
    {
        $dir = public_path('uploads/ecr_docs');
        if (!file_exists($dir)) {
            @mkdir($dir, 0775, true);
        }

        $ext = strtolower($file->getClientOriginalExtension() ?: 'pdf');
        $slug = Str::limit(Str::slug($title), 40, '');
        $fileName = 'ecr_' . date('YmdHis') . '_' . Str::random(4) . ($slug ? '_' . $slug : '') . '.' . $ext;
        $file->move($dir, $fileName);

        return 'uploads/ecr_docs/' . $fileName;
    }

    protected function applyEcrDocumentToMasterComponent(string $ecrDocRelativePath, string $partNumber): ?string
    {
        $sourcePath = public_path($ecrDocRelativePath);
        if (!is_file($sourcePath)) {
            return null;
        }

        $ext = strtolower(pathinfo($sourcePath, PATHINFO_EXTENSION));
        if (!in_array($ext, ComponentPhotoStorageService::SUPPORTED_EXTENSIONS, true)) {
            return null;
        }

        $tmpCopy = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'ecr_apply_' . Str::random(8) . '.' . $ext;
        if (!@copy($sourcePath, $tmpCopy)) {
            return $ecrDocRelativePath;
        }

        try {
            /** @var ComponentPhotoStorageService $storageService */
            $storageService = app(ComponentPhotoStorageService::class);
            $uploaded = new UploadedFile($tmpCopy, basename($sourcePath), null, null, true);
            $storedPath = $storageService->storeUploadedFile($uploaded, $partNumber);

            return $storedPath ?: $ecrDocRelativePath;
        } catch (\Throwable $e) {
            return $ecrDocRelativePath;
        } finally {
            @unlink($tmpCopy);
        }
    }

    protected function canModifyPendingEcr(Ecr $ecr): bool
    {
        $user = auth()->user();
        if (!$user) {
            return false;
        }

        return (int) $ecr->requested_by === (int) $user->id
            || $user->hasAnyRole(['admin_gudang', 'supervisor']);
    }

    protected function loadMasterComponentOptions(): array
    {
        return Component::masterCatalog()
            ->where('is_active', true)
            ->with('defaultLocation')
            ->withSum('stockBalances as stock_sum', 'quantity')
            ->orderBy('part_number')
            ->get()
            ->map(function (Component $comp) {
                $rack = $comp->defaultLocation
                    ? $comp->defaultLocation->formatSpecificCode($comp->default_shelf_level, $comp->default_slot_number)
                    : 'HOLDING';

                return [
                    'id' => $comp->id,
                    'part_number' => $comp->part_number,
                    'name' => $comp->name,
                    'uom' => $comp->uom ?? 'PCS',
                    'stock' => (float) ($comp->stock_sum ?? 0),
                    'rack' => $rack,
                    'current_revision' => $comp->current_revision,
                    'length_mm' => $comp->length_mm ?? '',
                    'width_or_diameter_mm' => $comp->width_or_diameter_mm ?? '',
                    'thickness_or_height_mm' => $comp->thickness_or_height_mm ?? '',
                    'image_url' => $comp->image_url,
                    'is_pdf_drawing' => $comp->is_pdf_drawing,
                ];
            })
            ->values()
            ->all();
    }

    protected function buildComponentImpactData(Component $component): array
    {
        $component->loadMissing(['defaultLocation', 'stockBalances.location']);

        $stockLocations = $component->stockBalances
            ->filter(fn ($sb) => (float) $sb->quantity > 0)
            ->map(function ($sb) {
                $code = $sb->specific_location_code
                    ?: ($sb->location?->full_rack_code ?? $sb->location?->code ?? 'HOLDING');
                return [
                    'code' => $code,
                    'quantity' => (float) $sb->quantity,
                ];
            })
            ->values()
            ->all();

        $totalStock = (float) $component->stockBalances->sum('quantity');

        $activeWrs = WorkRequest::where('component_id', $component->id)
            ->where('is_final', false)
            ->latest()
            ->limit(10)
            ->get(['id', 'wri_number', 'status', 'dept_penerima', 'quantity_requested'])
            ->map(fn ($wr) => [
                'id' => $wr->id,
                'wri_number' => $wr->wri_number,
                'status' => $wr->status,
                'dept_penerima' => $wr->dept_penerima,
                'quantity_requested' => (float) $wr->quantity_requested,
                'url' => route('work-requests.show', $wr->id),
            ])
            ->values()
            ->all();

        $previousEcrCount = Ecr::where('component_id', $component->id)->count();

        return [
            'component' => [
                'id' => $component->id,
                'part_number' => $component->part_number,
                'name' => $component->name,
                'uom' => $component->uom ?? 'PCS',
                'current_revision' => $component->current_revision,
                'length_mm' => $component->length_mm ?? '',
                'width_or_diameter_mm' => $component->width_or_diameter_mm ?? '',
                'thickness_or_height_mm' => $component->thickness_or_height_mm ?? '',
                'image_url' => $component->image_url,
                'is_pdf_drawing' => $component->is_pdf_drawing,
            ],
            'total_stock' => $totalStock,
            'stock_locations' => $stockLocations,
            'active_work_requests' => $activeWrs,
            'previous_ecr_count' => $previousEcrCount,
        ];
    }
}

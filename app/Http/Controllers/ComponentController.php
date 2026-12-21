<?php

namespace App\Http\Controllers;

use App\Models\Component;
use App\Models\Location;
use App\Models\StockBalance;
use App\Models\Transaction;
use App\Models\TransactionItem;
use App\Services\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Activity;

class ComponentController extends Controller
{
    public function index(Request $request)
    {
        $query = Component::masterCatalog()->with(['defaultLocation', 'stockBalances.location']);

        if ($request->filled('search')) {
            $s = $request->search;
            $query->where(function ($q) use ($s) {
                $q->where('part_number', 'like', "%{$s}%")
                  ->orWhere('name', 'like', "%{$s}%")
                  ->orWhere('specification', 'like', "%{$s}%");
            });
        }

        if ($request->filled('category')) {
            $query->where('category', $request->category);
        }

        if ($request->filled('uncategorized')) {
            $query->whereNull('category');
        }

        if ($request->filled('unallocated')) {
            $query->whereNull('default_location_id');
        }

        if ($request->filled('low_stock')) {
            $query->lowStock();
        }

        $components = $query->latest()->paginate($this->resolvePerPage($request, 15))->withQueryString();

        $unallocatedCount = Cache::remember('components_unallocated_count', 30, fn() => Component::masterCatalog()->whereNull('default_location_id')->count());
        $uncategorizedCount = Cache::remember('components_uncategorized_count', 30, fn() => Component::masterCatalog()->whereNull('category')->count());

        $categories = [
            'subframe' => 'Subframe',
            'assy' => 'Assy',
            'accessories' => 'Aksesoris',
            'pto' => 'PTO',
            'potong_chassis' => 'Potong Chassis',
            'spo' => 'SPO',
        ];

        return view('master_components.index', compact('components', 'categories', 'unallocatedCount', 'uncategorizedCount'))
            ->fragmentIf($request->boolean('_live'), 'results');
    }

    public function create()
    {
        $locations = $this->loadAssignableLocations();

        if ($locations->isEmpty()) {
            Location::ensureDefaultLocationExists();
            $locations = $this->loadAssignableLocations();
        }

        return view('master_components.create', compact('locations'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'part_number' => 'required|string|max:50|unique:components,part_number',
            'name' => 'required|string|max:255',
            'category' => 'nullable|string',
            'uom' => 'required|string|max:20',
            'length_mm' => 'nullable|string|max:100',
            'width_or_diameter_mm' => 'nullable|string|max:100',
            'thickness_or_height_mm' => 'nullable|string|max:100',
            'specification' => 'nullable|string',
            'minimum_stock' => 'nullable|integer|min:0',
            'default_location_id' => 'nullable|exists:locations,id',
            'default_shelf_level' => 'nullable|string|max:15',
            'default_slot_number' => 'nullable|string|max:15',
            'initial_stock' => 'nullable|numeric|min:0',
            'image' => 'nullable|file|mimes:jpg,jpeg,png,webp,svg,pdf|max:15360', // max 15MB gambar atau dokumen CAD PDF
            'camera_snapshot' => 'nullable|string', // base64 string from camera
        ], [
            'part_number.required' => 'Kode Komponen wajib diisi sesuai pengesahan Engineering HPK.',
            'part_number.unique' => 'Kode Komponen ini sudah terdaftar di sistem.',
            'name.required' => 'Nama lengkap komponen wajib diisi sesuai standar Engineering.',
            'image.mimes' => 'Format file harus berupa gambar (JPG, PNG, WEBP, SVG) atau dokumen CAD (PDF).',
            'image.max' => 'Ukuran file gambar teknik / foto maksimal 15MB.',
        ]);

        // Handle file upload or camera snapshot via unified storage service (D:\Ali Magang\KOMPONEN)
        $imagePath = null;
        /** @var \App\Services\ComponentPhotoStorageService $storageService */
        $storageService = app(\App\Services\ComponentPhotoStorageService::class);

        if ($request->hasFile('image')) {
            $imagePath = $storageService->storeUploadedFile($request->file('image'), $validated['part_number']);
        } elseif (!empty($request->camera_snapshot)) {
            $imagePath = $storageService->storeBase64($request->camera_snapshot, $validated['part_number']);
        }

        $locationId = !empty($validated['default_location_id']) ? (int) $validated['default_location_id'] : null;
        [$shelfLevel, $slotNumber] = $locationId
            ? $this->normalizeShelfAndSlot($validated['default_shelf_level'] ?? null, $validated['default_slot_number'] ?? null)
            : [null, null];

        $component = Component::create([
            'part_number' => $validated['part_number'],
            'name' => $validated['name'],
            'category' => $validated['category'] ?? null,
            'uom' => $validated['uom'],
            'length_mm' => $validated['length_mm'] ?? null,
            'width_or_diameter_mm' => $validated['width_or_diameter_mm'] ?? null,
            'thickness_or_height_mm' => $validated['thickness_or_height_mm'] ?? null,
            'specification' => $validated['specification'] ?? null,
            'minimum_stock' => $validated['minimum_stock'] ?? 0,
            'maximum_stock' => null,
            'default_location_id' => $locationId,
            'default_shelf_level' => $shelfLevel,
            'default_slot_number' => $slotNumber,
            'image_path' => $imagePath,
            'qr_code_payload' => 'HPK-PART|' . $validated['part_number'],
            'is_active' => true,
            'source' => 'master',
        ]);

        // Create initial stock balance if provided
        $initialStock = (float) ($request->initial_stock ?? 0);
        if ($initialStock > 0) {
            if ($locationId) {
                $targetLoc = Location::find($locationId);
                StockBalance::create([
                    'component_id' => $component->id,
                    'location_id' => $locationId,
                    'quantity' => $initialStock,
                    'shelf_level' => $shelfLevel,
                    'slot_number' => $slotNumber,
                    'specific_location_code' => $targetLoc
                        ? $targetLoc->formatSpecificCode($shelfLevel, $slotNumber)
                        : null,
                    'batch_lot_number' => 'LOT-' . date('Ym') . '-INIT',
                ]);
            } else {
                $holdingLoc = Location::ensureUnassignedLocationExists();
                StockBalance::create([
                    'component_id' => $component->id,
                    'location_id' => $holdingLoc->id,
                    'quantity' => $initialStock,
                    'shelf_level' => 'L1',
                    'slot_number' => '01',
                    'specific_location_code' => 'HOLDING-TRANSIT',
                    'batch_lot_number' => 'LOT-' . date('Ym') . '-INIT',
                ]);
            }
        }

        ActivityLogger::component(
            'created',
            "Menambahkan master komponen baru: {$component->name} [{$component->part_number}].",
            $component,
            ['part_number' => $component->part_number, 'category' => $component->category]
        );

        return redirect()->route('components.show', $component)->with('success', "Komponen {$component->name} ({$component->part_number}) berhasil ditambahkan!");
    }

    public function show(Component $component)
    {
        $relations = ['defaultLocation', 'stockBalances.location'];
        if (Schema::hasColumn('components', 'replaced_by_component_id')) {
            $relations[] = 'replacedByComponent';
        }
        if (Schema::hasTable('ecrs')) {
            $relations['ecrs'] = fn ($q) => $q->latest('id')->with(['requestedBy', 'approvedBy']);
        }
        $component->load($relations);

        $transactionItems = collect();
        if (Schema::hasTable('transaction_items') && Schema::hasTable('transactions')) {
            $transactionItems = TransactionItem::with([
                'transaction.user',
                'transaction.workRequest',
                'fromLocation',
                'toLocation',
            ])
                ->where('component_id', $component->id)
                ->latest('id')
                ->limit(100)
                ->get();
        }

        $rackMovements = collect();
        if (Schema::hasTable('activity_log')) {
            $rackLogs = Activity::with('causer')
                ->where('subject_type', Component::class)
                ->where('subject_id', $component->id)
                ->where('event', 'rack_moved')
                ->latest('id')
                ->limit(100)
                ->get()
                ->map(function ($act) {
                    $props = $act->properties?->toArray() ?? [];
                    return [
                        'timestamp' => $act->created_at?->timestamp ?? 0,
                        'date_label' => $act->created_at?->format('d M Y H:i') ?? '-',
                        'from_location' => $props['from_location'] ?? '-',
                        'to_location' => $props['to_location'] ?? '-',
                        'moved_qty' => (float) ($props['moved_qty'] ?? 0),
                        'source' => $props['source'] ?? 'Edit Komponen',
                        'user_name' => $act->causer?->name ?? 'Sistem',
                        'user_role' => $act->causer?->role ?? null,
                    ];
                });
            $rackMovements = $rackMovements->concat($rackLogs);
        }

        if ($transactionItems->isNotEmpty()) {
            $transferMoves = $transactionItems
                ->filter(fn ($ti) => $ti->transaction && $ti->transaction->type === 'transfer' && $ti->transaction->reference_document !== 'EDIT-KOMPONEN')
                ->map(function ($ti) {
                    $tx = $ti->transaction;
                    return [
                        'timestamp' => $tx->created_at?->timestamp ?? 0,
                        'date_label' => ($tx->transaction_date?->format('d M Y') ?? '-') . ' ' . ($tx->created_at?->format('H:i') ?? ''),
                        'from_location' => $ti->fromLocation?->full_rack_code ?? '-',
                        'to_location' => $ti->toLocation?->full_rack_code ?? '-',
                        'moved_qty' => (float) $ti->quantity,
                        'source' => 'Transaksi Transfer Rak (' . $tx->transaction_number . ')',
                        'user_name' => $tx->user?->name ?? 'Sistem',
                        'user_role' => $tx->user?->role ?? null,
                    ];
                });
            $rackMovements = $rackMovements->concat($transferMoves);
        }

        $rackMovements = $rackMovements->sortByDesc('timestamp')->values();

        return view('master_components.show', [
            'component' => $component,
            'componentItem' => $component,
            'masterComponent' => $component,
            'transactionItems' => $transactionItems,
            'rackMovements' => $rackMovements,
        ]);
    }

    public function edit(Component $component)
    {
        $locations = $this->loadAssignableLocations();

        $categories = [
            'subframe' => 'Subframe',
            'assy' => 'Assy',
            'accessories' => 'Aksesoris',
            'pto' => 'PTO',
            'potong_chassis' => 'Potong Chassis',
            'spo' => 'SPO',
        ];

        return view('master_components.edit', [
            'component' => $component,
            'componentItem' => $component,
            'masterComponent' => $component,
            'locations' => $locations,
            'categories' => $categories,
        ]);
    }

    public function update(Request $request, Component $component)
    {
        $user = auth()->user();
        $isAdmin = $user && $user->hasRole('admin_gudang');
        $isAdminTypoOverride = $isAdmin && $request->boolean('admin_typo_override');
        $hasExistingPhoto = !empty($component->image_path);

        $rules = [
            'category' => 'nullable|string',
            'uom' => 'required|string|max:20',
            'specification' => 'nullable|string',
            'minimum_stock' => 'nullable|integer|min:0',
            'default_location_id' => 'nullable|exists:locations,id',
            'default_shelf_level' => 'nullable|string|max:15',
            'default_slot_number' => 'nullable|string|max:15',
            'image' => 'nullable|file|mimes:jpg,jpeg,png,webp,svg,pdf|max:15360',
            'camera_snapshot' => 'nullable|string',
            'admin_typo_override' => 'nullable|boolean',
            'correction_reason' => 'nullable|string|max:500',
        ];

        if ($isAdminTypoOverride) {
            $rules['name'] = 'required|string|max:255';
            $rules['length_mm'] = 'nullable|string|max:100';
            $rules['width_or_diameter_mm'] = 'nullable|string|max:100';
            $rules['thickness_or_height_mm'] = 'nullable|string|max:100';
            $rules['correction_reason'] = 'required|string|min:5|max:500';
        } else {
            $rules['name'] = 'nullable|string|max:255';
            $rules['length_mm'] = 'nullable|string|max:100';
            $rules['width_or_diameter_mm'] = 'nullable|string|max:100';
            $rules['thickness_or_height_mm'] = 'nullable|string|max:100';
        }

        $validated = $request->validate($rules, [
            'name.required' => 'Nama lengkap komponen wajib diisi sesuai standar Engineering.',
            'correction_reason.required' => 'Alasan koreksi data awal (typo) wajib diisi saat Mode Koreksi Admin aktif.',
            'correction_reason.min' => 'Alasan koreksi data awal minimal 5 karakter.',
            'image.mimes' => 'Format file harus berupa gambar (JPG, PNG, WEBP, SVG) atau dokumen CAD (PDF).',
            'image.max' => 'Ukuran file gambar teknik / foto maksimal 15MB.',
        ]);

        // Opsi 1A: Penggantian foto/CAD yang sudah ada dikontrol ECR, kecuali komponen belum punya foto atau Admin Typo Override
        $canUpdatePhoto = !$hasExistingPhoto || $isAdminTypoOverride;
        $imagePath = $component->image_path;
        /** @var \App\Services\ComponentPhotoStorageService $storageService */
        $storageService = app(\App\Services\ComponentPhotoStorageService::class);

        $photoUpdated = false;
        if ($canUpdatePhoto) {
            if ($request->hasFile('image')) {
                $imagePath = $storageService->storeUploadedFile($request->file('image'), $component->part_number);
                $photoUpdated = true;
            } elseif (!empty($request->camera_snapshot)) {
                $newPath = $storageService->storeBase64($request->camera_snapshot, $component->part_number);
                if ($newPath) {
                    $imagePath = $newPath;
                    $photoUpdated = true;
                }
            }
        }

        $oldLocationId = $component->default_location_id;
        $oldShelfLevel = $component->default_shelf_level;
        $oldSlotNumber = $component->default_slot_number;
        $newLocationId = !empty($validated['default_location_id']) ? (int) $validated['default_location_id'] : null;
        [$shelfLevel, $slotNumber] = $newLocationId
            ? $this->normalizeShelfAndSlot($validated['default_shelf_level'] ?? null, $validated['default_slot_number'] ?? null)
            : [null, null];

        // Server-side enforcement Opsi 1A: field teknis hanya berubah via Admin Typo Override (selain ECR)
        $updatePayload = [
            'category' => $validated['category'] ?? null,
            'uom' => $validated['uom'],
            'specification' => $validated['specification'] ?? null,
            'minimum_stock' => $validated['minimum_stock'] ?? 0,
            'default_location_id' => $newLocationId,
            'default_shelf_level' => $shelfLevel,
            'default_slot_number' => $slotNumber,
            'image_path' => $imagePath,
        ];

        $typoChanges = [];
        if ($isAdminTypoOverride) {
            $techFields = [
                'name' => $validated['name'],
                'length_mm' => $validated['length_mm'] ?? null,
                'width_or_diameter_mm' => $validated['width_or_diameter_mm'] ?? null,
                'thickness_or_height_mm' => $validated['thickness_or_height_mm'] ?? null,
            ];
            foreach ($techFields as $field => $newVal) {
                if ((string) ($component->{$field} ?? '') !== (string) ($newVal ?? '')) {
                    $typoChanges[$field] = ['from' => $component->{$field}, 'to' => $newVal];
                }
                $updatePayload[$field] = $newVal;
            }
        }

        $component->update($updatePayload);

        // Ensure updated_at always advances when photo is replaced (even if image_path string stays identical)
        if ($photoUpdated) {
            $component->touch();
        }

        $oldLoc = $oldLocationId ? Location::find($oldLocationId) : null;
        $newLoc = $newLocationId ? Location::find($newLocationId) : null;
        $specificCode = $newLoc
            ? $newLoc->formatSpecificCode($shelfLevel, $slotNumber)
            : null;

        $oldFullCode = $oldLoc
            ? $oldLoc->formatSpecificCode($oldShelfLevel ?: 'L1', $oldSlotNumber ?: '01')
            : 'HOLDING (Belum Ditempatkan)';
        $newFullCode = $newLoc
            ? $newLoc->formatSpecificCode($shelfLevel, $slotNumber)
            : 'HOLDING (Belum Ditempatkan)';

        $movedQty = 0.0;
        $fromLocForTx = null;

        // Pindahkan saldo dari HOLDING ke rak/lantai/slot baru & bersihkan label HOLDING-TRANSIT
        if (!$oldLocationId && $newLoc) {
            $holdingLoc = Location::where('rack_code', 'HOLDING')->first();
            if ($holdingLoc) {
                $movedQty = (float) StockBalance::where('component_id', $component->id)
                    ->where('location_id', $holdingLoc->id)
                    ->sum('quantity');
                $fromLocForTx = $holdingLoc->id;
                StockBalance::where('component_id', $component->id)
                    ->where('location_id', $holdingLoc->id)
                    ->update([
                        'location_id' => $newLocationId,
                        'shelf_level' => $shelfLevel,
                        'slot_number' => $slotNumber,
                        'specific_location_code' => $specificCode,
                    ]);
            }
        } elseif ($oldLocationId && $newLoc) {
            // Jika hanya ada 1 baris saldo di rak default lama, sinkronkan alamat rak/lantai/slot-nya
            $oldBalances = StockBalance::where('component_id', $component->id)
                ->where('location_id', $oldLocationId)
                ->get();
            if ($oldBalances->count() === 1) {
                $movedQty = (float) $oldBalances->first()->quantity;
                $fromLocForTx = $oldLocationId;
                $oldBalances->first()->update([
                    'location_id' => $newLocationId,
                    'shelf_level' => $shelfLevel,
                    'slot_number' => $slotNumber,
                    'specific_location_code' => $specificCode,
                ]);
            }
        }

        $rackChanged = ((int) $oldLocationId !== (int) $newLocationId) || ($oldFullCode !== $newFullCode);
        if ($rackChanged) {
            if ($movedQty > 0 && $newLoc && $fromLocForTx && (int) $fromLocForTx !== (int) $newLocationId && Schema::hasTable('transactions') && Schema::hasTable('transaction_items')) {
                $tx = Transaction::create([
                    'transaction_number' => 'TRX-TRF-ED-' . date('YmdHis') . '-' . strtoupper(Str::random(4)),
                    'type' => 'transfer',
                    'reference_document' => 'EDIT-KOMPONEN',
                    'notes' => "Pindah rak via Edit Komponen: {$oldFullCode} -> {$newFullCode}",
                    'user_id' => auth()->id(),
                    'transaction_date' => now()->toDateString(),
                    'status' => 'completed',
                ]);
                TransactionItem::create([
                    'transaction_id' => $tx->id,
                    'component_id' => $component->id,
                    'from_location_id' => $fromLocForTx,
                    'to_location_id' => $newLocationId,
                    'quantity' => $movedQty,
                ]);
            }

            ActivityLogger::component(
                'rack_moved',
                "Memindahkan lokasi rak komponen {$component->name} [{$component->part_number}] dari {$oldFullCode} ke {$newFullCode}.",
                $component,
                [
                    'part_number' => $component->part_number,
                    'from_location' => $oldFullCode,
                    'to_location' => $newFullCode,
                    'moved_qty' => $movedQty,
                    'source' => 'Edit Komponen',
                ]
            );
        }

        if ($isAdminTypoOverride) {
            ActivityLogger::component(
                'admin_typo_correction',
                "Koreksi data awal (Admin) pada {$component->name} [{$component->part_number}]: " . trim((string) ($validated['correction_reason'] ?? '')),
                $component,
                [
                    'part_number' => $component->part_number,
                    'correction_reason' => trim((string) ($validated['correction_reason'] ?? '')),
                    'changes' => $typoChanges,
                    'photo_updated' => $photoUpdated,
                ]
            );
        }

        ActivityLogger::component(
            'updated',
            "Memperbarui data komponen {$component->name} [{$component->part_number}].",
            $component,
            ['part_number' => $component->part_number]
        );

        return redirect()->route('components.show', $component)->with('success', 'Data komponen berhasil diperbarui!');
    }

    public function printQrLabel(Component $component)
    {
        return view('master_components.qr-label', compact('component'));
    }

    /**
     * Stream foto komponen dari folder lokal D:\ atau NAS secara aman ke browser klien (HP/Laptop)
     */
    public function photoStream(Request $request, Component $component)
    {
        $filePath = $component->local_photo_file_path;

        if ($filePath && file_exists($filePath)) {
            // Deteksi MIME type aktual dari berkas biner (misal file PNG yang dinamai .jpg)
            $mimeType = @mime_content_type($filePath);
            if (!$mimeType || (!str_starts_with($mimeType, 'image/') && $mimeType !== 'application/pdf')) {
                $ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
                $mimeType = match($ext) {
                    'png' => 'image/png',
                    'webp' => 'image/webp',
                    'svg' => 'image/svg+xml',
                    'pdf' => 'application/pdf',
                    default => 'image/jpeg',
                };
            }

            $ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
            $fileSize = @filesize($filePath);
            $fileMtime = @filemtime($filePath) ?: 1;
            $etag = '"' . md5("{$filePath}_{$fileMtime}_{$fileSize}") . '"';

            // Dukungan HTTP 304 Not Modified dengan revalidasi ringan agar perubahan fisik langsung di NAS tetap terdeteksi
            if ($request->headers->get('If-None-Match') === $etag) {
                return response('', 304, [
                    'Cache-Control' => 'public, max-age=300, must-revalidate',
                    'ETag' => $etag,
                ]);
            }

            $headers = [
                'Content-Type' => $mimeType,
                'Cache-Control' => 'public, max-age=300, must-revalidate',
                'ETag' => $etag,
            ];

            if ($ext === 'pdf') {
                $cleanPn = preg_replace('/[^a-zA-Z0-9_-]/', '-', $component->part_number);
                $headers['Content-Disposition'] = 'inline; filename="drawing-' . $cleanPn . '.pdf"';
            }

            if ($fileSize) {
                $headers['Content-Length'] = $fileSize;
            }

            return response()->stream(function () use ($filePath) {
                $stream = @fopen($filePath, 'rb');
                if ($stream) {
                    fpassthru($stream);
                    fclose($stream);
                }
            }, 200, $headers);
        }

        // Fallback: jika berupa URL eksternal (Google Drive), hanya redirect jika fallback diizinkan (.env)
        $enableGdriveFallback = config('services.components.enable_gdrive_fallback', false);
        if ($enableGdriveFallback && $component->image_path && (str_starts_with($component->image_path, 'http://') || str_starts_with($component->image_path, 'https://'))) {
            return redirect()->away($component->image_url);
        }

        // Default placeholder jika file tidak ditemukan fisik (JANGAN DI-CACHE BROWSER KLIEN)
        $placeholder = public_path('images/placeholder_part.svg');
        if (file_exists($placeholder)) {
            return response()->file($placeholder, [
                'Content-Type' => 'image/svg+xml',
                'Cache-Control' => 'no-cache, no-store, must-revalidate, max-age=0',
                'Pragma' => 'no-cache',
                'Expires' => '0',
            ]);
        }

        return abort(404);
    }

    /**
     * Search API for Camera Scanner, Barcode Gun, and Autocomplete Input
     */
    public function searchApi(Request $request)
    {
        $code = trim($request->get('q', ''));
        
        // Strip common prefix if scanned as legacy payload
        $cleanCode = str_replace('HPK-PART|', '', $code);

        // Parse composite QR payload: 2-in-1 "Nama Komponen;Kode Komponen" & backward-compatible 3-in-1 "Nama;Kode;Rak"
        $tokens = [];
        $searchCandidates = [$code, $cleanCode];
        if (str_contains($cleanCode, ';')) {
            $tokens = array_values(array_filter(array_map('trim', explode(';', $cleanCode))));
            $searchCandidates = array_unique(array_merge($searchCandidates, $tokens));
        }

        $masterOnly = $request->boolean('master_only');
        $hasSourceCol = Schema::hasColumn('components', 'source');

        $baseQuery = function () use ($masterOnly, $hasSourceCol) {
            $query = Component::with(['defaultLocation', 'stockBalances.location']);
            if ($masterOnly) {
                $query->where('is_active', true);
                if ($hasSourceCol) {
                    $query->masterCatalog();
                }
            }
            return $query;
        };

        $exactCandidates = array_values(array_unique(array_filter(array_merge(
            $searchCandidates,
            array_map('strtoupper', $searchCandidates)
        ), fn ($c) => $c !== '')));

        // Prioritas 1: Exact match pada part_number (instan via index & akurat untuk QR 2-in-1 "Nama;Kode" maupun 3-in-1 lama)
        $component = !empty($exactCandidates)
            ? $baseQuery()->whereIn('part_number', $exactCandidates)->first()
            : null;

        // Prioritas 2: Fallback pencarian nama hanya bila tidak ada exact match part_number
        if (!$component) {
            $nameCandidates = array_values(array_filter($searchCandidates, fn ($c) => strlen($c) >= 3));
            if (!empty($nameCandidates)) {
                $component = $baseQuery()
                    ->where(function ($q) use ($nameCandidates) {
                        foreach ($nameCandidates as $candidate) {
                            $q->orWhere('name', 'like', "%{$candidate}%");
                        }
                    })
                    ->first();
            }
        }

        if ($component) {
            $slotDetails = $this->resolveComponentSlotDetails($component);

            return response()->json([
                'success' => true,
                'data' => [
                    'id' => $component->id,
                    'part_number' => $component->part_number,
                    'name' => $component->name,
                    'category' => $component->category,
                    'category_label' => $component->category_label,
                    'uom' => $component->uom,
                    'specification' => $component->specification,
                    'total_stock' => $component->total_stock,
                    'default_location' => $slotDetails['display_location'],
                    'default_slot_code' => $slotDetails['default_slot_code'],
                    'default_location_id' => $component->default_location_id,
                    'primary_stock_location_id' => $slotDetails['primary_stock_location_id'],
                    'primary_stock_slot_code' => $slotDetails['primary_stock_slot_code'],
                    'slot_locations' => $slotDetails['slot_locations'],
                    'dimension_formatted' => $component->dimension_formatted,
                    'image_url' => $component->image_url,
                    'is_pdf_drawing' => $component->is_pdf_drawing,
                    'is_low_stock' => $component->is_low_stock,
                    'is_wr_adhoc' => $hasSourceCol ? (($component->source ?? 'master') === 'wr_adhoc') : false,
                ]
            ]);
        }

        if ($masterOnly && $hasSourceCol) {
            $adhocMatch = Component::wrAdhoc()
                ->whereIn('part_number', $searchCandidates)
                ->first(['part_number', 'name']);

            if ($adhocMatch) {
                return response()->json([
                    'success' => false,
                    'message' => "Komponen \"{$adhocMatch->part_number}\" adalah komponen sementara dari Work Request (Non-Master) dan tidak dapat diproses pada Barang Masuk / Transfer Rak.",
                    'suggestions' => [],
                ]);
            }
        }

        // Try fuzzy matching list
        $listQuery = Component::where(function ($q) use ($code) {
            $q->where('name', 'like', "%{$code}%")
              ->orWhere('part_number', 'like', "%{$code}%");
        });

        if ($masterOnly) {
            $listQuery->where('is_active', true);
            if ($hasSourceCol) {
                $listQuery->masterCatalog();
            }
        }

        $list = $listQuery
            ->take(8)
            ->get()
            ->map(function ($c) {
                return [
                    'id' => $c->id,
                    'part_number' => $c->part_number,
                    'name' => $c->name,
                    'category_label' => $c->category_label,
                    'uom' => $c->uom,
                    'total_stock' => $c->total_stock,
                    'image_url' => $c->image_url,
                    'is_pdf_drawing' => $c->is_pdf_drawing,
                ];
            });

        return response()->json([
            'success' => false,
            'message' => 'Komponen tidak ditemukan secara spesifik',
            'suggestions' => $list
        ]);
    }

    /**
     * Resolve specific slot code (e.g. R6-L2-05, Floor 1A, HOLDING) and active stocked slot list
     * from already eager-loaded defaultLocation & stockBalances without extra DB queries.
     */
    protected function resolveComponentSlotDetails(Component $component): array
    {
        $slotsByCode = [];
        $primaryStockLocationId = null;
        $primaryStockSlotCode = null;
        $primaryStockQty = -1.0;

        $positiveBalances = $component->stockBalances
            ->filter(fn ($sb) => (float) $sb->quantity > 0)
            ->sortByDesc(fn ($sb) => (float) $sb->quantity);

        foreach ($positiveBalances as $sb) {
            $qty = (float) $sb->quantity;
            if ($primaryStockLocationId === null && $sb->location_id) {
                $primaryStockLocationId = (int) $sb->location_id;
            }

            $loc = $sb->location;
            if (!$loc) {
                continue;
            }

            $slotCode = $this->formatPureSlotCodeFromBalance($sb, $loc);
            if ($slotCode === null) {
                continue;
            }

            if ($qty > $primaryStockQty) {
                $primaryStockQty = $qty;
                $primaryStockSlotCode = $slotCode;
            }

            if (!isset($slotsByCode[$slotCode])) {
                $slotsByCode[$slotCode] = [
                    'code' => $slotCode,
                    'location_id' => (int) $loc->id,
                    'quantity' => 0.0,
                    'is_default' => false,
                ];
            }
            $slotsByCode[$slotCode]['quantity'] += $qty;
        }

        $defaultSlotCode = null;
        $defLoc = $component->defaultLocation;
        if ($defLoc) {
            if (strtoupper((string) $defLoc->rack_code) === 'HOLDING') {
                $defaultSlotCode = 'HOLDING';
            } elseif ($defLoc->is_pallet) {
                $defaultSlotCode = $defLoc->clean_rack_code;
            } elseif (!empty($component->default_shelf_level) || !empty($component->default_slot_number)) {
                $defaultSlotCode = $defLoc->formatSpecificCode(
                    $component->default_shelf_level ?: 'L1',
                    $component->default_slot_number ?: '01'
                );
            } else {
                // Data lama tanpa default_shelf_level: prioritaskan slot fisik berstok aktual di rak yang sama (jangan menebak L1-01)
                $sameRackSlot = collect($slotsByCode)
                    ->where('location_id', (int) $defLoc->id)
                    ->sortByDesc('quantity')
                    ->first();
                $defaultSlotCode = $sameRackSlot ? $sameRackSlot['code'] : $defLoc->clean_rack_code;
            }
        }

        $slotLocations = [];
        foreach ($slotsByCode as $entry) {
            $entry['is_default'] = $defaultSlotCode !== null && strcasecmp($entry['code'], $defaultSlotCode) === 0;
            $slotLocations[] = [
                'code' => $entry['code'],
                'quantity' => $entry['quantity'],
                'is_default' => $entry['is_default'],
            ];
        }

        usort($slotLocations, function (array $a, array $b) {
            if ($a['is_default'] !== $b['is_default']) {
                return $a['is_default'] ? -1 : 1;
            }
            if ($a['quantity'] !== $b['quantity']) {
                return $b['quantity'] <=> $a['quantity'];
            }
            return strnatcasecmp($a['code'], $b['code']);
        });

        $displayLocation = $defaultSlotCode ?: ($primaryStockSlotCode ?: 'Belum Ditentukan');

        return [
            'display_location' => $displayLocation,
            'default_slot_code' => $defaultSlotCode,
            'primary_stock_location_id' => $primaryStockLocationId,
            'primary_stock_slot_code' => $primaryStockSlotCode,
            'slot_locations' => $slotLocations,
        ];
    }

    protected function formatPureSlotCodeFromBalance($row, Location $loc): ?string
    {
        if (strtoupper((string) $loc->rack_code) === 'HOLDING') {
            return 'HOLDING';
        }
        if ($loc->is_pallet) {
            return $loc->clean_rack_code;
        }

        $rawSpecific = trim((string) ($row->specific_location_code ?? ''));
        if ($rawSpecific !== '') {
            if (strcasecmp($rawSpecific, 'HOLDING-TRANSIT') === 0) {
                return 'HOLDING';
            }
            $cleanRack = $loc->clean_rack_code;
            if (preg_match('/^[^-]+-(' . preg_quote($cleanRack, '/') . '-L\d+-\d+)$/i', $rawSpecific, $m)) {
                return strtoupper($m[1]);
            }
            return $rawSpecific;
        }

        if (!empty($row->shelf_level) || !empty($row->slot_number)) {
            return $loc->formatSpecificCode($row->shelf_level ?: 'L1', $row->slot_number ?: '01');
        }

        return $loc->clean_rack_code;
    }

    /**
     * Quick register a new component via AJAX (e.g. from Membuat WR modal)
     */
    public function quickStore(Request $request)
    {
        if (!auth()->check() || (!auth()->user()->can('master-komponen.create') && !auth()->user()->can('work-request.create'))) {
            return response()->json([
                'success' => false,
                'message' => 'Anda tidak memiliki wewenang untuk mendaftarkan komponen baru.',
            ], 403);
        }

        // Deteksi dini kegagalan upload pada level PHP (misal UPLOAD_ERR_INI_SIZE akibat batas php.ini server)
        $rawUploadedImage = $request->files->get('image');
        if ($rawUploadedImage instanceof \Symfony\Component\HttpFoundation\File\UploadedFile && !$rawUploadedImage->isValid()) {
            $errCode = $rawUploadedImage->getError();
            if ($errCode !== UPLOAD_ERR_NO_FILE) {
                $maxPhpUpload = ini_get('upload_max_filesize') ?: '2M';
                $errMessage = match ($errCode) {
                    UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => "Ukuran file melebihi batas upload PHP server saat ini ({$maxPhpUpload}). Gunakan foto berukuran lebih kecil atau minta admin menaikkan upload_max_filesize & post_max_size server.",
                    UPLOAD_ERR_PARTIAL => 'Pengunggahan file terputus sebelum selesai (jaringan tidak stabil). Silakan unggah ulang.',
                    UPLOAD_ERR_NO_TMP_DIR, UPLOAD_ERR_CANT_WRITE => 'Server gagal menulis file sementara upload (folder temp penuh atau tidak writable). Hubungi admin server.',
                    default => "File foto/PDF gagal diterima server (kode error upload PHP: {$errCode}). Silakan coba unggah ulang.",
                };

                Log::warning('QuickStore PHP upload error', [
                    'error_code' => $errCode,
                    'php_upload_max_filesize' => $maxPhpUpload,
                    'php_post_max_size' => ini_get('post_max_size'),
                    'user_id' => auth()->id(),
                ]);

                return response()->json([
                    'success' => false,
                    'message' => $errMessage,
                    'errors' => ['image' => [$errMessage]],
                ], 422);
            }
        }

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'part_number' => 'nullable|string|max:50|unique:components,part_number',
            'category' => 'nullable|string|max:50',
            'uom' => 'nullable|string|max:20',
            'length_mm' => 'nullable|string|max:100',
            'width_or_diameter_mm' => 'nullable|string|max:100',
            'thickness_or_height_mm' => 'nullable|string|max:100',
            'specification' => 'nullable|string',
            'image' => 'nullable|file|mimes:jpg,jpeg,png,webp,svg,pdf|max:15360',
            'camera_snapshot' => 'nullable|string',
        ], [
            'name.required' => 'Nama komponen baru wajib diisi.',
            'image.uploaded' => 'File gagal diunggah ke server. Periksa ukuran file terhadap batas server (upload_max_filesize) atau stabilitas jaringan.',
            'image.file' => 'Lampiran harus berupa berkas yang valid.',
            'image.mimes' => 'Format file harus JPG, PNG, WEBP, SVG, atau PDF.',
            'image.max' => 'Ukuran maksimal file yang diperbolehkan adalah 15 MB.',
        ]);

        try {
            $partNumber = !empty($validated['part_number'])
                ? trim($validated['part_number'])
                : 'NEW-' . date('Ymd') . '-' . strtoupper(Str::random(4));

            $rawCategory = !empty($validated['category']) ? strtolower(trim($validated['category'])) : 'subframe';
            $categoryModel = \App\Models\ComponentCategory::where('code', $rawCategory)
                ->orWhere('name', 'like', "%{$rawCategory}%")
                ->first();
            $categoryCode = $categoryModel?->code ?? $rawCategory;
            $categoryId = $categoryModel?->id;

            $imagePath = null;
            /** @var \App\Services\ComponentPhotoStorageService $storageService */
            $storageService = app(\App\Services\ComponentPhotoStorageService::class);

            if ($request->hasFile('image')) {
                $imagePath = $storageService->storeUploadedFile($request->file('image'), $partNumber, isNewWr: true);
                if (!$imagePath) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Gagal menyimpan file foto/PDF ke penyimpanan server maupun NAS. Periksa izin tulis folder uploads/components dan mount NAS.',
                    ], 500);
                }
            } elseif (!empty($request->camera_snapshot)) {
                $imagePath = $storageService->storeBase64($request->camera_snapshot, $partNumber, isNewWr: true);
            }

            $component = Component::create([
                'part_number' => $partNumber,
                'name' => $validated['name'],
                'category' => $categoryCode,
                'component_category_id' => $categoryId,
                'uom' => !empty($validated['uom']) ? $validated['uom'] : 'PCS',
                'length_mm' => $validated['length_mm'] ?? null,
                'width_or_diameter_mm' => $validated['width_or_diameter_mm'] ?? null,
                'thickness_or_height_mm' => $validated['thickness_or_height_mm'] ?? null,
                'specification' => $validated['specification'] ?? 'Komponen baru didaftarkan via form Work Request',
                'minimum_stock' => 0,
                'maximum_stock' => null,
                'default_location_id' => null,
                'image_path' => $imagePath,
                'qr_code_payload' => 'HPK-PART|' . $partNumber,
                'is_active' => true,
                'source' => 'wr_adhoc',
            ]);

            ActivityLogger::component(
                'created',
                "Mendaftarkan komponen cepat via WR: {$component->name} [{$component->part_number}].",
                $component,
                ['part_number' => $component->part_number, 'category' => $component->category]
            );

            return response()->json([
                'success' => true,
                'message' => "Komponen {$component->name} ({$component->part_number}) berhasil didaftarkan!",
                'component' => [
                    'id' => $component->id,
                    'part_number' => $component->part_number,
                    'name' => $component->name,
                    'category' => $component->category,
                    'uom' => $component->uom,
                    'specification' => $component->specification,
                    'image_url' => $component->image_url,
                    'is_pdf_drawing' => $component->is_pdf_drawing,
                    'length_mm' => $component->length_mm,
                    'width_or_diameter_mm' => $component->width_or_diameter_mm,
                    'thickness_or_height_mm' => $component->thickness_or_height_mm,
                    'dimension_formatted' => $component->dimension_formatted,
                    'total_stock' => 0,
                    'minimum_stock' => 0,
                    'rack_code' => 'Belum di Rak',
                ]
            ]);
        } catch (\Throwable $e) {
            Log::error('QuickStore component error: ' . $e->getMessage(), [
                'exception' => $e,
                'user_id' => auth()->id(),
                'name' => $validated['name'] ?? null,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Gagal mendaftarkan komponen baru: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Export Master Komponen (Kode Komponen, Nama Komponen, Saldo Komponen) ke file Excel (.xlsx).
     */
    public function exportExcel(Request $request)
    {
        $scope = $request->get('scope', 'all');
        $query = Component::masterCatalog()
            ->withSum('stockBalances as total_stock_sum', 'quantity');

        if ($scope === 'current_filter') {
            if ($request->filled('search')) {
                $s = $request->search;
                $query->where(function ($q) use ($s) {
                    $q->where('part_number', 'like', "%{$s}%")
                      ->orWhere('name', 'like', "%{$s}%")
                      ->orWhere('specification', 'like', "%{$s}%");
                });
            }
            if ($request->filled('category')) {
                $query->where('category', $request->category);
            }
            if ($request->filled('uncategorized')) {
                $query->whereNull('category');
            }
            if ($request->filled('unallocated')) {
                $query->whereNull('default_location_id');
            }
            if ($request->filled('low_stock')) {
                $query->lowStock();
            }
        } elseif ($scope === 'custom') {
            if ($request->filled('category') && $request->category !== 'all') {
                $query->where('category', $request->category);
            }

            $stockCond = $request->get('stock_condition', 'all');
            if ($stockCond === 'positive') {
                $query->whereRaw('(SELECT COALESCE(SUM(quantity), 0) FROM stock_balances WHERE stock_balances.component_id = components.id) > 0');
            } elseif ($stockCond === 'zero') {
                $query->whereRaw('(SELECT COALESCE(SUM(quantity), 0) FROM stock_balances WHERE stock_balances.component_id = components.id) <= 0');
            } elseif ($stockCond === 'low_stock') {
                $query->lowStock();
            }

            $rackStatus = $request->get('rack_status', 'all');
            if ($rackStatus === 'allocated') {
                $query->whereNotNull('default_location_id');
            } elseif ($rackStatus === 'unallocated') {
                $query->whereNull('default_location_id');
            }
        }

        $components = $query->with('defaultLocation')
            ->orderBy('part_number')
            ->get(['id', 'part_number', 'name', 'category', 'default_location_id']);

        $fileName = 'Master_Komponen_Saldo_' . date('Ymd_His') . '.xlsx';
        $tempPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'export_comp_' . uniqid() . '.xlsx';

        $writer = new \OpenSpout\Writer\XLSX\Writer();
        $writer->openToFile($tempPath);

        $headerStyle = (new \OpenSpout\Common\Entity\Style\Style())->setFontBold();
        $writer->addRow(\OpenSpout\Common\Entity\Row::fromValues([
            'Kode Komponen',
            'Nama Komponen',
            'Kategori',
            'Lokasi Rak',
            'Saldo Komponen',
        ], $headerStyle));

        foreach ($components as $comp) {
            $writer->addRow(\OpenSpout\Common\Entity\Row::fromValues([
                (string) ($comp->part_number ?? '-'),
                (string) $comp->name,
                $comp->category ? strtoupper(str_replace('_', ' ', $comp->category)) : '-',
                (string) ($comp->defaultLocation?->rack_code ?: '-'),
                (float) ($comp->total_stock_sum ?? 0),
            ]));
        }

        $writer->close();

        ActivityLogger::component(
            'exported',
            "Mengekspor {$components->count()} data Master Komponen ke Excel (scope: {$scope}).",
            null,
            ['scope' => $scope, 'count' => $components->count()]
        );

        return response()->download($tempPath, $fileName, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    /**
     * Ambil seluruh daftar rak fisik resmi dari Master Gudang & Lokasi Rak untuk pemilih alamat komponen.
     */
    protected function loadAssignableLocations()
    {
        return Location::with('warehouse')
            ->where(function ($q) {
                $q->whereNull('rack_code')->orWhere('rack_code', '!=', 'HOLDING');
            })
            ->orderBy('warehouse_id')
            ->orderBy('zone_code')
            ->get()
            ->sortBy(function ($loc) {
                $code = strtoupper((string) $loc->clean_rack_code);
                $num = preg_match('/(\d+)$/', $code, $m) ? (int) $m[1] : 999999;

                return sprintf('%04d-%s-%06d-%s', (int) $loc->warehouse_id, (string) $loc->zone_code, $num, $code);
            })
            ->values();
    }

    /**
     * Normalisasi input tingkat lantai (misal '4' atau 'L4' -> 'L4') dan nomor slot (misal '7' -> '07', '100' -> '100').
     *
     * @return array{0: string, 1: string}
     */
    protected function normalizeShelfAndSlot(?string $shelfLevel, ?string $slotNumber): array
    {
        $lvlDigits = (int) preg_replace('/\D+/', '', (string) $shelfLevel);
        $slotDigits = (int) preg_replace('/\D+/', '', (string) $slotNumber);

        return [
            'L' . max(1, $lvlDigits ?: 1),
            str_pad((string) max(1, $slotDigits ?: 1), 2, '0', STR_PAD_LEFT),
        ];
    }
}

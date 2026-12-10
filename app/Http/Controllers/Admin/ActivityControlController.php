<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Disposal;
use App\Models\Ecr;
use App\Models\StockBalance;
use App\Models\Transaction;
use App\Models\WorkRequest;
use App\Models\WorkRequestLog;
use App\Services\ActivityLogger;
use App\Services\ComponentPhotoStorageService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ActivityControlController extends Controller
{
    /**
     * Tampilkan Pusat Kontrol Aktivitas (Multi-Tab: WRI, Transaksi Gudang, ECR & Disposal).
     */
    public function index(Request $request)
    {
        $tab = $request->get('tab', 'wri');
        if (!in_array($tab, ['wri', 'transactions', 'ecr_disposal'], true)) {
            $tab = 'wri';
        }

        $search = trim((string) $request->get('search', ''));
        $statusFilter = $request->get('status', 'all');
        $typeFilter = $request->get('type', 'all');

        // 1. Query Work Request Mesin (WRI)
        $wriQuery = WorkRequest::with(['component', 'requestedBy'])->latest('id');
        if ($tab === 'wri' && $search !== '') {
            $wriQuery->where(function ($q) use ($search) {
                $q->where('wri_number', 'like', "%{$search}%")
                  ->orWhere('spk_reference', 'like', "%{$search}%")
                  ->orWhere('dept_pengaju', 'like', "%{$search}%")
                  ->orWhere('dept_penerima', 'like', "%{$search}%")
                  ->orWhereHas('component', function ($cq) use ($search) {
                      $cq->where('name', 'like', "%{$search}%")
                         ->orWhere('part_number', 'like', "%{$search}%");
                  });
            });
        }
        if ($tab === 'wri' && $statusFilter !== 'all') {
            if ($statusFilter === 'selesai') {
                $wriQuery->where('is_final', true);
            } elseif ($statusFilter === 'ditolak') {
                $wriQuery->where(function ($q) {
                    $q->where('approval_pengaju', 'Ditolak')
                      ->orWhere('approval_penerima', 'Ditolak')
                      ->orWhereIn('status', ['cancelled', 'ditolak', 'rejected']);
                });
            } elseif ($statusFilter === 'menunggu') {
                $wriQuery->where('is_final', false)
                    ->where(function ($q) {
                        $q->where('approval_pengaju', 'Menunggu')
                          ->orWhere('approval_penerima', 'Menunggu');
                    });
            } elseif ($statusFilter === 'proses') {
                $wriQuery->where('is_final', false)
                    ->where('approval_pengaju', 'Diterima')
                    ->where('approval_penerima', 'Diterima');
            }
        }
        $workRequests = $wriQuery->paginate(15, ['*'], 'wri_page')->withQueryString();

        // 2. Query Transaksi Gudang
        $txQuery = Transaction::with(['user', 'items.component', 'items.fromLocation', 'items.toLocation'])->latest('id');
        if ($tab === 'transactions' && $search !== '') {
            $txQuery->where(function ($q) use ($search) {
                $q->where('transaction_number', 'like', "%{$search}%")
                  ->orWhere('spk_number', 'like', "%{$search}%")
                  ->orWhere('reference_document', 'like', "%{$search}%")
                  ->orWhere('notes', 'like', "%{$search}%")
                  ->orWhereHas('items.component', function ($cq) use ($search) {
                      $cq->where('name', 'like', "%{$search}%")
                         ->orWhere('part_number', 'like', "%{$search}%");
                  });
            });
        }
        if ($tab === 'transactions' && $typeFilter !== 'all') {
            $txQuery->where('type', $typeFilter);
        }
        $transactions = $txQuery->paginate(15, ['*'], 'tx_page')->withQueryString();

        // 3. Query ECR & Disposal
        $ecrQuery = Ecr::with(['component', 'requestedBy'])->latest('id');
        $disposalQuery = Disposal::with(['requestedBy', 'items.component'])->latest('id');
        if ($tab === 'ecr_disposal' && $search !== '') {
            $ecrQuery->where(function ($q) use ($search) {
                $q->where('ecr_number', 'like', "%{$search}%")
                  ->orWhere('title', 'like', "%{$search}%")
                  ->orWhereHas('component', fn ($cq) => $cq->where('name', 'like', "%{$search}%"));
            });
            $disposalQuery->where(function ($q) use ($search) {
                $q->where('disposal_number', 'like', "%{$search}%")
                  ->orWhere('reason', 'like', "%{$search}%");
            });
        }
        $ecrs = $ecrQuery->paginate(10, ['*'], 'ecr_page')->withQueryString();
        $disposals = $disposalQuery->paginate(10, ['*'], 'disposal_page')->withQueryString();

        $totalWri = WorkRequest::count();
        $totalTransactions = Transaction::count();
        $totalEcrDisposal = Ecr::count() + Disposal::count();

        return view('admin.activity_control.index', compact(
            'tab',
            'search',
            'statusFilter',
            'typeFilter',
            'workRequests',
            'transactions',
            'ecrs',
            'disposals',
            'totalWri',
            'totalTransactions',
            'totalEcrDisposal'
        ));
    }

    /**
     * Full WRI Override (Qty, Approval Pengaju/Penerima, Dept Penerima, Operator, Progress & Status Final).
     */
    public function updateWorkRequest(Request $request, WorkRequest $workRequest)
    {
        // Deteksi dini error upload pada level PHP (misal file melebihi upload_max_filesize server)
        $rawPhoto = $request->files->get('component_photo');
        if ($rawPhoto instanceof \Symfony\Component\HttpFoundation\File\UploadedFile && !$rawPhoto->isValid()) {
            $errCode = $rawPhoto->getError();
            if ($errCode !== UPLOAD_ERR_NO_FILE) {
                $maxPhpUpload = ini_get('upload_max_filesize') ?: '2M';
                $errMessage = match ($errCode) {
                    UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => "Ukuran file foto/PDF melebihi batas upload PHP server ({$maxPhpUpload}). Gunakan file lebih kecil atau naikkan batas upload server.",
                    UPLOAD_ERR_PARTIAL => 'Pengunggahan foto terputus sebelum selesai. Silakan unggah ulang.',
                    UPLOAD_ERR_NO_TMP_DIR, UPLOAD_ERR_CANT_WRITE => 'Server gagal menyimpan file sementara upload. Hubungi admin server.',
                    default => "File foto/PDF gagal diterima server (kode error PHP: {$errCode}).",
                };

                return back()->with('error', $errMessage);
            }
        }

        $validated = $request->validate([
            'quantity_requested' => 'required|numeric|min:0.1',
            'quantity_produced' => 'nullable|numeric|min:0',
            'quantity_received' => 'nullable|numeric|min:0',
            'priority' => 'required|in:normal,urgent_line_stop',
            'status' => 'required|string|max:100',
            'approval_pengaju' => 'nullable|in:Menunggu,Diterima,Ditolak',
            'approval_penerima' => 'nullable|in:Menunggu,Diterima,Ditolak',
            'dept_penerima' => 'nullable|string|max:100',
            'assigned_operator_name' => 'nullable|string|max:100',
            'is_final' => 'nullable|boolean',
            'notes' => 'nullable|string|max:1000',
            'reason' => 'required|string|max:500',
            'component_photo' => 'nullable|file|mimes:jpg,jpeg,png,webp,svg,pdf|max:15360',
            'remove_photo' => 'nullable|boolean',
        ], [
            'component_photo.uploaded' => 'File foto gagal diunggah ke server. Periksa ukuran file terhadap batas server atau jaringan.',
            'component_photo.mimes' => 'Format foto/lampiran harus JPG, PNG, WEBP, SVG, atau PDF.',
            'component_photo.max' => 'Ukuran foto/lampiran maksimal 15 MB.',
        ]);

        $hasNewPhoto = $request->hasFile('component_photo');
        $wantsRemovePhoto = !$hasNewPhoto && $request->boolean('remove_photo');
        $component = $workRequest->component;
        $isAdhocComponent = $component && (
            $component->source === 'wr_adhoc'
            || str_starts_with(strtoupper((string) $component->part_number), 'NEW-')
        );

        // Opsi A Guard: Ganti / hapus foto di Override WRI HANYA diizinkan untuk komponen Non-Master (wr_adhoc)
        if ($hasNewPhoto || $wantsRemovePhoto) {
            if (!$component) {
                return back()->with('error', 'Komponen pada tiket WRI ini tidak ditemukan sehingga foto tidak dapat diperbarui.');
            }
            if (!$isAdhocComponent) {
                return back()->with('error', 'Foto Komponen Master tidak dapat diubah dari Override WRI. Silakan gunakan modul ECR atau Edit Master Komponen.');
            }
        }

        $reason = trim($validated['reason']);
        $user = auth()->user();

        DB::transaction(function () use ($validated, $workRequest, $request, $reason, $user) {
            $before = [
                'quantity_requested' => (float) $workRequest->quantity_requested,
                'quantity_produced' => (float) $workRequest->quantity_produced,
                'quantity_received' => (float) $workRequest->quantity_received,
                'approval_pengaju' => $workRequest->approval_pengaju,
                'approval_penerima' => $workRequest->approval_penerima,
                'dept_penerima' => $workRequest->dept_penerima,
                'assigned_operator_name' => $workRequest->assigned_operator_name,
                'is_final' => (bool) $workRequest->is_final,
                'priority' => $workRequest->priority,
                'status' => $workRequest->status,
                'notes' => $workRequest->notes,
            ];

            $newStatus = trim($validated['status']);
            $isFinal = $request->has('is_final')
                ? $request->boolean('is_final')
                : (bool) $workRequest->is_final;

            if (in_array(strtolower($newStatus), ['dalam antrian', 'submitted', 'draft'], true) && !$request->has('is_final')) {
                $isFinal = false;
            }

            $updateData = [
                'quantity_requested' => (float) $validated['quantity_requested'],
                'quantity_produced' => isset($validated['quantity_produced']) ? (float) $validated['quantity_produced'] : (float) $workRequest->quantity_produced,
                'quantity_received' => isset($validated['quantity_received']) ? (float) $validated['quantity_received'] : (float) $workRequest->quantity_received,
                'priority' => $validated['priority'],
                'status' => $newStatus,
                'approval_pengaju' => $validated['approval_pengaju'] ?? $workRequest->approval_pengaju ?? 'Menunggu',
                'approval_penerima' => $validated['approval_penerima'] ?? $workRequest->approval_penerima ?? 'Menunggu',
                'dept_penerima' => isset($validated['dept_penerima']) ? trim($validated['dept_penerima']) : $workRequest->dept_penerima,
                'assigned_operator_name' => array_key_exists('assigned_operator_name', $validated)
                    ? ($validated['assigned_operator_name'] !== null ? trim($validated['assigned_operator_name']) : null)
                    : $workRequest->assigned_operator_name,
                'is_final' => $isFinal,
                'notes' => array_key_exists('notes', $validated)
                    ? ($validated['notes'] !== null ? trim($validated['notes']) : null)
                    : $workRequest->notes,
            ];

            if ((float) $updateData['quantity_produced'] == 0) {
                $updateData['original_quantity_requested'] = (float) $validated['quantity_requested'];
            }

            $workRequest->update($updateData);

            WorkRequestLog::create([
                'work_request_id' => $workRequest->id,
                'action_type' => 'admin_override',
                'status_label' => 'Koreksi Admin: ' . $newStatus,
                'quantity' => (float) $validated['quantity_requested'],
                'quantity_accumulated' => (float) $updateData['quantity_received'],
                'operator_name' => $user?->name ?? 'Admin',
                'notes' => "Full Override Admin oleh {$user?->name}. Alasan: {$reason}",
            ]);

            ActivityLogger::workRequest(
                'admin_updated',
                "Admin melakukan override WRI {$workRequest->wri_number}. Alasan: {$reason}",
                $workRequest,
                [
                    'before' => $before,
                    'after' => $updateData,
                    'reason' => $reason,
                ]
            );
        });

        // Proses ganti / hapus foto komponen ad-hoc pasca-commit transaksi DB
        $photoNotice = '';
        if (($hasNewPhoto || $wantsRemovePhoto) && $component && $isAdhocComponent) {
            /** @var ComponentPhotoStorageService $storageService */
            $storageService = app(ComponentPhotoStorageService::class);
            $oldImagePath = $component->image_path;

            if ($hasNewPhoto) {
                $newImagePath = $storageService->storeUploadedFile(
                    $request->file('component_photo'),
                    $component->part_number,
                    isNewWr: true
                );

                if (!$newImagePath) {
                    Log::warning("ActivityControlController: gagal menyimpan foto baru untuk part ad-hoc [{$component->part_number}] pada WRI {$workRequest->wri_number}.");

                    return back()->with('warning', "Data WRI {$workRequest->wri_number} berhasil diperbarui, tetapi foto baru gagal disimpan ke server/NAS. Periksa izin tulis folder uploads/components dan mount NAS.");
                }

                $component->image_path = $newImagePath;
                $component->save();
                $component->touch();

                ActivityLogger::component(
                    'photo_replaced',
                    "Admin mengganti foto komponen non-master {$component->part_number} melalui Override WRI {$workRequest->wri_number}. Alasan: {$reason}",
                    $component,
                    [
                        'work_request_id' => $workRequest->id,
                        'wri_number' => $workRequest->wri_number,
                        'old_image_path' => $oldImagePath,
                        'new_image_path' => $newImagePath,
                        'reason' => $reason,
                    ]
                );

                $photoNotice = ' Foto komponen baru berhasil diganti (foto lama dihapus otomatis).';
            } elseif ($wantsRemovePhoto) {
                $storageService->deleteAllFilesForPart($component->part_number, isNewWr: true);
                if ($oldImagePath) {
                    $storageService->deleteStoredFileByRelativePath($oldImagePath, isNewWr: true);
                }

                $component->image_path = null;
                $component->save();
                $component->touch();

                ActivityLogger::component(
                    'photo_removed',
                    "Admin menghapus foto komponen non-master {$component->part_number} melalui Override WRI {$workRequest->wri_number}. Alasan: {$reason}",
                    $component,
                    [
                        'work_request_id' => $workRequest->id,
                        'wri_number' => $workRequest->wri_number,
                        'old_image_path' => $oldImagePath,
                        'new_image_path' => null,
                        'reason' => $reason,
                    ]
                );

                $photoNotice = ' Foto komponen lama berhasil dihapus.';
            }
        }

        return back()->with('success', "WRI {$workRequest->wri_number} berhasil diperbarui dan dicatat ke Audit Log.{$photoNotice}");
    }

    /**
     * Hapus 1 Work Request Mesin secara aman.
     */
    public function destroyWorkRequest(Request $request, WorkRequest $workRequest)
    {
        $validated = $request->validate([
            'reason' => 'required|string|max:500',
            'reverse_stock' => 'nullable|boolean',
        ]);

        try {
            $wriNumber = $workRequest->wri_number;
            DB::transaction(function () use ($validated, $workRequest, $request) {
                $this->deleteSingleWorkRequest(
                    $workRequest,
                    trim($validated['reason']),
                    $request->boolean('reverse_stock')
                );
            });

            return back()->with('success', "WRI {$wriNumber} berhasil dihapus secara aman dan dicatat ke Audit Log.");
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    /**
     * Hapus Massal Work Request Mesin dalam 1 DB::transaction atomik.
     */
    public function bulkDestroyWorkRequests(Request $request)
    {
        $validated = $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer',
            'reason' => 'required|string|max:500',
            'reverse_stock' => 'nullable|boolean',
        ]);

        try {
            $count = 0;
            DB::transaction(function () use ($validated, $request, &$count) {
                $reason = trim($validated['reason']);
                $reverseStock = $request->boolean('reverse_stock');
                $items = WorkRequest::whereIn('id', $validated['ids'])->get();

                foreach ($items as $wr) {
                    $this->deleteSingleWorkRequest($wr, $reason, $reverseStock);
                    $count++;
                }
            });

            return back()->with('success', "{$count} tiket WRI berhasil dihapus massal secara aman dan dicatat ke Audit Log.");
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    /**
     * Edit kuantitas item Transaksi Gudang dengan sinkronisasi saldo stok atomik.
     */
    public function updateTransaction(Request $request, Transaction $transaction)
    {
        $validated = $request->validate([
            'items' => 'required|array|min:1',
            'items.*.id' => 'required|integer',
            'items.*.quantity' => 'required|numeric|min:0.01',
            'notes' => 'nullable|string|max:1000',
            'reason' => 'required|string|max:500',
        ]);

        try {
            DB::transaction(function () use ($validated, $transaction) {
                $transaction->load('items');
                $beforeItems = $transaction->items->map(fn ($i) => [
                    'id' => $i->id,
                    'component_id' => $i->component_id,
                    'quantity' => (float) $i->quantity,
                ])->all();

                $this->reverseTransactionStock($transaction);

                foreach ($validated['items'] as $itemInput) {
                    $item = $transaction->items->firstWhere('id', (int) $itemInput['id']);
                    if ($item) {
                        $item->update(['quantity' => (float) $itemInput['quantity']]);
                    }
                }

                $transaction->update([
                    'notes' => array_key_exists('notes', $validated) && $validated['notes'] !== null
                        ? trim($validated['notes'])
                        : $transaction->notes,
                ]);

                $transaction->load('items');
                $this->applyTransactionStock($transaction);

                $reason = trim($validated['reason']);
                ActivityLogger::transaction(
                    'admin_updated',
                    "Admin mengoreksi transaksi {$transaction->transaction_number}. Alasan: {$reason}",
                    $transaction,
                    [
                        'before_items' => $beforeItems,
                        'after_items' => $transaction->items->map(fn ($i) => [
                            'id' => $i->id,
                            'component_id' => $i->component_id,
                            'quantity' => (float) $i->quantity,
                        ])->all(),
                        'reason' => $reason,
                    ]
                );
            });

            return back()->with('success', "Transaksi {$transaction->transaction_number} diperbarui dan saldo stok disinkronkan.");
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    /**
     * Hapus 1 Transaksi Gudang dengan Auto-Reversal saldo stok (dan opsi force_zero).
     */
    public function destroyTransaction(Request $request, Transaction $transaction)
    {
        $validated = $request->validate([
            'reason' => 'required|string|max:500',
            'force_zero' => 'nullable|boolean',
        ]);

        try {
            $txNumber = $transaction->transaction_number;
            DB::transaction(function () use ($validated, $transaction, $request) {
                $this->deleteSingleTransaction(
                    $transaction,
                    trim($validated['reason']),
                    $request->boolean('force_zero')
                );
            });

            return back()->with('success', "Transaksi {$txNumber} berhasil dihapus dan saldo stok telah dikembalikan.");
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    /**
     * Hapus Massal Transaksi Gudang dalam 1 DB::transaction atomik.
     */
    public function bulkDestroyTransactions(Request $request)
    {
        $validated = $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer',
            'reason' => 'required|string|max:500',
            'force_zero' => 'nullable|boolean',
        ]);

        try {
            $count = 0;
            DB::transaction(function () use ($validated, $request, &$count) {
                $reason = trim($validated['reason']);
                $forceZero = $request->boolean('force_zero');
                $transactions = Transaction::with('items')->whereIn('id', $validated['ids'])->get();

                foreach ($transactions as $tx) {
                    $this->deleteSingleTransaction($tx, $reason, $forceZero);
                    $count++;
                }
            });

            return back()->with('success', "{$count} transaksi gudang berhasil dihapus massal dengan auto-reversal stok.");
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    /**
     * Update status / catatan ECR oleh Admin.
     */
    public function updateEcr(Request $request, Ecr $ecr)
    {
        $validated = $request->validate([
            'status' => 'required|in:submitted,reviewed_qc,approved,rejected',
            'approval_notes' => 'nullable|string|max:1000',
            'reason' => 'required|string|max:500',
        ]);

        DB::transaction(function () use ($validated, $ecr) {
            $before = ['status' => $ecr->status, 'approval_notes' => $ecr->approval_notes];
            $ecr->update([
                'status' => $validated['status'],
                'approval_notes' => array_key_exists('approval_notes', $validated)
                    ? ($validated['approval_notes'] !== null ? trim($validated['approval_notes']) : null)
                    : $ecr->approval_notes,
            ]);

            $reason = trim($validated['reason']);
            ActivityLogger::log(
                'ecr',
                'admin_updated',
                "Admin mengoreksi ECR {$ecr->ecr_number}. Alasan: {$reason}",
                $ecr,
                ['before' => $before, 'after' => $validated, 'reason' => $reason]
            );
        });

        return back()->with('success', "ECR {$ecr->ecr_number} berhasil diperbarui.");
    }

    /**
     * Hapus ECR oleh Admin dengan pencatatan Audit Log.
     */
    public function destroyEcr(Request $request, Ecr $ecr)
    {
        $validated = $request->validate([
            'reason' => 'required|string|max:500',
        ]);

        $ecrNumber = $ecr->ecr_number;
        DB::transaction(function () use ($validated, $ecr) {
            $snapshot = $ecr->only(['ecr_number', 'title', 'component_id', 'status']);
            $ecr->delete();

            $reason = trim($validated['reason']);
            ActivityLogger::log(
                'ecr',
                'admin_deleted',
                "Admin menghapus ECR {$snapshot['ecr_number']}. Alasan: {$reason}",
                null,
                ['deleted_snapshot' => $snapshot, 'reason' => $reason]
            );
        });

        return back()->with('success', "ECR {$ecrNumber} berhasil dihapus dan dicatat ke Audit Log.");
    }

    /**
     * Update status / catatan Disposal oleh Admin.
     */
    public function updateDisposal(Request $request, Disposal $disposal)
    {
        $validated = $request->validate([
            'status' => 'required|in:submitted,approved_qc,approved_manager,completed,rejected',
            'approval_notes' => 'nullable|string|max:1000',
            'reason' => 'required|string|max:500',
        ]);

        DB::transaction(function () use ($validated, $disposal) {
            $before = ['status' => $disposal->status, 'approval_notes' => $disposal->approval_notes];
            $disposal->update([
                'status' => $validated['status'],
                'approval_notes' => array_key_exists('approval_notes', $validated)
                    ? ($validated['approval_notes'] !== null ? trim($validated['approval_notes']) : null)
                    : $disposal->approval_notes,
            ]);

            $reason = trim($validated['reason']);
            ActivityLogger::log(
                'disposal',
                'admin_updated',
                "Admin mengoreksi Disposal {$disposal->disposal_number}. Alasan: {$reason}",
                $disposal,
                ['before' => $before, 'after' => $validated, 'reason' => $reason]
            );
        });

        return back()->with('success', "Disposal {$disposal->disposal_number} berhasil diperbarui.");
    }

    /**
     * Hapus Disposal beserta itemnya oleh Admin dengan pencatatan Audit Log.
     */
    public function destroyDisposal(Request $request, Disposal $disposal)
    {
        $validated = $request->validate([
            'reason' => 'required|string|max:500',
        ]);

        $disposalNumber = $disposal->disposal_number;
        DB::transaction(function () use ($validated, $disposal) {
            $snapshot = $disposal->only(['disposal_number', 'disposal_type', 'status']);
            $disposal->items()->delete();
            $disposal->delete();

            $reason = trim($validated['reason']);
            ActivityLogger::log(
                'disposal',
                'admin_deleted',
                "Admin menghapus Disposal {$snapshot['disposal_number']}. Alasan: {$reason}",
                null,
                ['deleted_snapshot' => $snapshot, 'reason' => $reason]
            );
        });

        return back()->with('success', "Disposal {$disposalNumber} berhasil dihapus dan dicatat ke Audit Log.");
    }

    protected function deleteSingleWorkRequest(WorkRequest $workRequest, string $reason, bool $reverseStock): void
    {
        if ((float) $workRequest->quantity_received > 0 && $reverseStock) {
            $linkedTxs = Transaction::with('items')
                ->where('work_request_id', $workRequest->id)
                ->get();

            foreach ($linkedTxs as $tx) {
                $this->reverseTransactionStock($tx);
                $tx->items()->delete();
                $tx->delete();
            }
        }

        $snapshot = [
            'wri_number' => $workRequest->wri_number,
            'component_id' => $workRequest->component_id,
            'quantity_requested' => (float) $workRequest->quantity_requested,
            'quantity_received' => (float) $workRequest->quantity_received,
            'status' => $workRequest->status,
            'reversed_stock' => $reverseStock,
        ];

        $workRequest->logs()->delete();
        $workRequest->steps()->delete();
        $workRequest->delete();

        ActivityLogger::workRequest(
            'admin_deleted',
            "Admin menghapus WRI {$snapshot['wri_number']}. Alasan: {$reason}",
            null,
            [
                'deleted_snapshot' => $snapshot,
                'reason' => $reason,
            ]
        );
    }

    protected function deleteSingleTransaction(Transaction $transaction, string $reason, bool $forceZero): void
    {
        $transaction->loadMissing('items');
        $snapshot = [
            'transaction_number' => $transaction->transaction_number,
            'type' => $transaction->type,
            'forced_zero' => $forceZero,
            'items' => $transaction->items->map(fn ($i) => [
                'component_id' => $i->component_id,
                'from_location_id' => $i->from_location_id,
                'to_location_id' => $i->to_location_id,
                'quantity' => (float) $i->quantity,
            ])->all(),
        ];

        $this->reverseTransactionStock($transaction, $forceZero);
        $transaction->items()->delete();
        $transaction->delete();

        ActivityLogger::transaction(
            'admin_deleted',
            "Admin menghapus transaksi {$snapshot['transaction_number']} (auto-reversal stok). Alasan: {$reason}",
            null,
            [
                'deleted_snapshot' => $snapshot,
                'reason' => $reason,
            ]
        );
    }

    /**
     * Membalikkan dampak transaksi terhadap stock_balances.
     */
    protected function reverseTransactionStock(Transaction $transaction, bool $forceZero = false): void
    {
        foreach ($transaction->items as $item) {
            $qty = (float) $item->quantity;
            if ($qty <= 0) {
                continue;
            }

            if ($transaction->type === 'inbound' || $transaction->type === 'return') {
                if ($item->to_location_id) {
                    $this->adjustStockBalance($item->component_id, $item->to_location_id, -$qty, $transaction->transaction_number, $forceZero);
                }
            } elseif ($transaction->type === 'outbound') {
                if ($item->from_location_id) {
                    $this->adjustStockBalance($item->component_id, $item->from_location_id, +$qty, $transaction->transaction_number, $forceZero);
                }
            } elseif ($transaction->type === 'transfer') {
                if ($item->to_location_id) {
                    $this->adjustStockBalance($item->component_id, $item->to_location_id, -$qty, $transaction->transaction_number, $forceZero);
                }
                if ($item->from_location_id) {
                    $this->adjustStockBalance($item->component_id, $item->from_location_id, +$qty, $transaction->transaction_number, $forceZero);
                }
            }
        }
    }

    /**
     * Menerapkan dampak transaksi terhadap stock_balances.
     */
    protected function applyTransactionStock(Transaction $transaction): void
    {
        foreach ($transaction->items as $item) {
            $qty = (float) $item->quantity;
            if ($qty <= 0) {
                continue;
            }

            if ($transaction->type === 'inbound' || $transaction->type === 'return') {
                if ($item->to_location_id) {
                    $this->adjustStockBalance($item->component_id, $item->to_location_id, +$qty, $transaction->transaction_number);
                }
            } elseif ($transaction->type === 'outbound') {
                if ($item->from_location_id) {
                    $this->adjustStockBalance($item->component_id, $item->from_location_id, -$qty, $transaction->transaction_number);
                }
            } elseif ($transaction->type === 'transfer') {
                if ($item->from_location_id) {
                    $this->adjustStockBalance($item->component_id, $item->from_location_id, -$qty, $transaction->transaction_number);
                }
                if ($item->to_location_id) {
                    $this->adjustStockBalance($item->component_id, $item->to_location_id, +$qty, $transaction->transaction_number);
                }
            }
        }
    }

    /**
     * Mutasi saldo stok dengan pessimistic locking, proteksi anti-minus, dan opsi forceZero.
     */
    protected function adjustStockBalance(int $componentId, int $locationId, float $delta, string $txNumber, bool $forceZero = false): void
    {
        $balance = StockBalance::where('component_id', $componentId)
            ->where('location_id', $locationId)
            ->lockForUpdate()
            ->first();

        $current = (float) ($balance?->quantity ?? 0);
        $next = $current + $delta;

        if ($next < 0) {
            if ($forceZero) {
                $next = 0;
            } else {
                throw new \RuntimeException(
                    "Operasi dibatalkan untuk menjaga akurasi stok ({$txNumber}): saldo di lokasi #{$locationId} tersisa {$current}, tidak cukup untuk pengurangan " . abs($delta) . '.'
                );
            }
        }

        if ($balance) {
            $balance->update(['quantity' => $next]);
        } else {
            StockBalance::create([
                'component_id' => $componentId,
                'location_id' => $locationId,
                'quantity' => $next,
            ]);
        }
    }
}

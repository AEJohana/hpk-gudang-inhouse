<?php

use App\Http\Controllers\ComponentController;
use App\Http\Controllers\ComponentGeneratorController;
use App\Http\Controllers\ComponentImportController;
use App\Http\Controllers\CycleCountController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DisposalController;
use App\Http\Controllers\EcrController;
use App\Http\Controllers\Admin\LocationMasterController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\QrRequestController;
use App\Http\Controllers\TransactionController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
*/

// Root redirect to dashboard if authenticated, or login
Route::get('/', function () {
    return auth()->check() ? redirect()->route('dashboard') : redirect()->route('login');
});

// Authenticated WMS Routes
Route::middleware(['auth', 'verified'])->group(function () {
    // 1. Dashboard Command Center
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // 2. Master Data Komponen
    Route::post('/api/components/quick-store', [ComponentController::class, 'quickStore'])->name('api.components.quick-store');
    Route::get('/components/{component}/photo-stream', [ComponentController::class, 'photoStream'])->name('components.photo-stream');

    Route::middleware(['can:master-komponen.view'])->group(function () {
        Route::get('/components', [ComponentController::class, 'index'])->name('components.index');
        Route::get('/components/export', [ComponentController::class, 'exportExcel'])
            ->middleware('can:master-komponen.export')
            ->name('components.export');
        Route::get('/components/import/template', [ComponentImportController::class, 'downloadTemplate'])
            ->middleware('can:master-komponen.create')
            ->name('components.import.template');
        Route::post('/components/import/preview', [ComponentImportController::class, 'preview'])
            ->middleware('can:master-komponen.create')
            ->name('components.import.preview');
        Route::post('/components/import/confirm', [ComponentImportController::class, 'confirm'])
            ->middleware('can:master-komponen.create')
            ->name('components.import.confirm');
        Route::get('/components/create', [ComponentController::class, 'create'])->middleware('can:master-komponen.create')->name('components.create');
        Route::post('/components', [ComponentController::class, 'store'])->middleware('can:master-komponen.create')->name('components.store');
        Route::get('/components/{component}', [ComponentController::class, 'show'])->name('components.show');
        Route::get('/components/{component}/edit', [ComponentController::class, 'edit'])->middleware('can:master-komponen.edit')->name('components.edit');
        Route::match(['put', 'patch'], '/components/{component}', [ComponentController::class, 'update'])->middleware('can:master-komponen.edit')->name('components.update');
        Route::delete('/components/{component}', [ComponentController::class, 'destroy'])->middleware('can:master-komponen.delete')->name('components.destroy');
        Route::get('/components/{component}/qr-label', [ComponentController::class, 'printQrLabel'])->name('components.qr-label');
        Route::get('/api/components/search', [ComponentController::class, 'searchApi'])->name('api.components.search');
    });

    // 3. Transaksi Komponen (Inbound, Outbound, Transfer, Return)
    Route::middleware(['can:transaksi-komponen.view'])->group(function () {
        Route::get('/transactions', [TransactionController::class, 'index'])->name('transactions.index');
        Route::get('/transactions/export', [TransactionController::class, 'exportExcel'])
            ->middleware('can:transaksi-komponen.view')
            ->name('transactions.export');
        Route::match(['get', 'post'], '/transactions/bulk-print', [TransactionController::class, 'bulkPrint'])->name('transactions.bulk-print');
        Route::get('/transactions/create', [TransactionController::class, 'create'])->middleware('can:transaksi-komponen.create')->name('transactions.create');
        Route::post('/transactions', [TransactionController::class, 'store'])->middleware('can:transaksi-komponen.create')->name('transactions.store');
        Route::get('/transactions/{transaction}', [TransactionController::class, 'show'])->name('transactions.show');

        // Komponen Titipan (Terisolasi dari Master Komponen)
        Route::get('/komponen-titipan', [\App\Http\Controllers\ConsignedComponentController::class, 'index'])
            ->middleware('can:transaksi-komponen.view')
            ->name('consigned-components.index');
        Route::post('/komponen-titipan', [\App\Http\Controllers\ConsignedComponentController::class, 'store'])
            ->middleware('can:transaksi-komponen.create')
            ->name('consigned-components.store');
        Route::post('/komponen-titipan/{consignedComponent}/pickup', [\App\Http\Controllers\ConsignedComponentController::class, 'pickup'])
            ->middleware('can:transaksi-komponen.create')
            ->name('consigned-components.pickup');
    });

    // 4. ECR (Engineering Change Request) - Revisi Komponen
    Route::middleware(['can:ecr.view'])->group(function () {
        Route::get('/ecrs', [EcrController::class, 'index'])->name('ecrs.index');
        Route::get('/ecrs/component-impact/{component}', [EcrController::class, 'componentImpact'])->name('ecrs.component-impact');
        Route::get('/ecrs/create', [EcrController::class, 'create'])->middleware('can:ecr.create')->name('ecrs.create');
        Route::post('/ecrs', [EcrController::class, 'store'])->middleware('can:ecr.create')->name('ecrs.store');
        Route::get('/ecrs/{ecr}/edit', [EcrController::class, 'edit'])->middleware('can:ecr.create')->name('ecrs.edit');
        Route::put('/ecrs/{ecr}', [EcrController::class, 'update'])->middleware('can:ecr.create')->name('ecrs.update');
        Route::delete('/ecrs/{ecr}', [EcrController::class, 'destroy'])->middleware('can:ecr.create')->name('ecrs.destroy');
        Route::get('/ecrs/{ecr}/print', [EcrController::class, 'print'])->name('ecrs.print');
        Route::get('/ecrs/{ecr}', [EcrController::class, 'show'])->name('ecrs.show');
        Route::post('/ecrs/{ecr}/approve', [EcrController::class, 'approve'])->middleware('can:ecr.approve')->name('ecrs.approve');
        Route::post('/ecrs/{ecr}/reject', [EcrController::class, 'reject'])->middleware('can:ecr.approve')->name('ecrs.reject');
    });

    // 4B. Generator Komponen (Demo Mode - Default Khusus Admin, 5 Izin Granular)
    Route::post('/generator-komponen/bom/preview', [ComponentGeneratorController::class, 'previewBomCode'])
        ->middleware(['role_or_permission:admin_gudang|supervisor|generator-komponen.verify'])
        ->name('component-generators.bom.preview');

    Route::prefix('generator-komponen')->name('component-generators.')->middleware(['can:generator-komponen.view'])->group(function () {
        Route::get('/', [ComponentGeneratorController::class, 'index'])->name('index');
        Route::get('/create', [ComponentGeneratorController::class, 'create'])->middleware('can:generator-komponen.create')->name('create');
        Route::get('/check-similar', [ComponentGeneratorController::class, 'checkSimilar'])->middleware('can:generator-komponen.create')->name('check-similar');
        Route::post('/', [ComponentGeneratorController::class, 'store'])->middleware('can:generator-komponen.create')->name('store');
        Route::get('/{batch}', [ComponentGeneratorController::class, 'show'])->name('show');
        Route::get('/{batch}/modal/{mode}', [ComponentGeneratorController::class, 'modal'])
            ->whereIn('mode', ['detail', 'verify', 'approve', 'finalize'])
            ->name('modal');
        Route::post('/{batch}/items/{item}/verify', [ComponentGeneratorController::class, 'verifyItem'])->middleware('can:generator-komponen.verify')->name('verify-item');
        Route::post('/{batch}/submit-to-head', [ComponentGeneratorController::class, 'submitToHead'])->middleware('can:generator-komponen.verify')->name('submit-to-head');
        Route::post('/{batch}/head-decision', [ComponentGeneratorController::class, 'headDecision'])->middleware('can:generator-komponen.approve')->name('head-decision');
        Route::post('/{batch}/items/{item}/finalize', [ComponentGeneratorController::class, 'finalizeItem'])->middleware('can:generator-komponen.finalize')->name('finalize-item');
    });

    // 5. Pengajuan Disposal (Scrap & Afkir Material)
    Route::middleware(['can:disposal.view'])->group(function () {
        Route::get('/disposals', [DisposalController::class, 'index'])->name('disposals.index');
        Route::get('/disposals/create', [DisposalController::class, 'create'])->middleware('can:disposal.create')->name('disposals.create');
        Route::post('/disposals', [DisposalController::class, 'store'])->middleware('can:disposal.create')->name('disposals.store');
        Route::get('/disposals/{disposal}', [DisposalController::class, 'show'])->name('disposals.show');
        Route::post('/disposals/{disposal}/approve', [DisposalController::class, 'approve'])->middleware('can:disposal.approve')->name('disposals.approve');
        Route::post('/disposals/{disposal}/reject', [DisposalController::class, 'reject'])->middleware('can:disposal.approve')->name('disposals.reject');
        Route::post('/disposals/{disposal}/complete', [DisposalController::class, 'complete'])->middleware('can:disposal.approve')->name('disposals.complete');
    });

    // 6. Permintaan Label QR (Barcode / QR Generator)
    Route::middleware(['can:label-qr.view'])->group(function () {
        Route::get('/qr-requests', [QrRequestController::class, 'index'])->name('qr-requests.index');
        Route::get('/qr-requests/create', [QrRequestController::class, 'create'])->middleware('can:label-qr.create')->name('qr-requests.create');
        Route::post('/qr-requests', [QrRequestController::class, 'store'])->middleware('can:label-qr.create')->name('qr-requests.store');
        Route::get('/qr-requests/{qrRequest}/print-thermal', [QrRequestController::class, 'printThermal'])->middleware('can:label-qr.print')->name('qr-requests.print-thermal');
        Route::get('/qr-requests/{qrRequest}/print-sheet', [QrRequestController::class, 'printSheet'])->middleware('can:label-qr.print')->name('qr-requests.print-sheet');
        Route::post('/qr-requests/bulk-print', [QrRequestController::class, 'bulkPrint'])->middleware('can:label-qr.print')->name('qr-requests.bulk-print');
    });

    // 7. Cycle Count (Stok Opname)
    Route::middleware(['can:cycle-count.view'])->group(function () {
        Route::get('/cycle-counts', [CycleCountController::class, 'index'])->name('cycle-counts.index');
        Route::get('/cycle-counts/create', [CycleCountController::class, 'create'])->middleware('can:cycle-count.create')->name('cycle-counts.create');
        Route::post('/cycle-counts', [CycleCountController::class, 'store'])->middleware('can:cycle-count.create')->name('cycle-counts.store');
        Route::get('/cycle-counts/{cycleCount}', [CycleCountController::class, 'show'])->name('cycle-counts.show');
        Route::post('/cycle-counts/{cycleCount}/submit-count', [CycleCountController::class, 'submitCount'])->middleware('can:cycle-count.create')->name('cycle-counts.submit-count');
        Route::post('/cycle-counts/{cycleCount}/reconcile', [CycleCountController::class, 'reconcile'])->middleware('can:cycle-count.approve')->name('cycle-counts.reconcile');
    });

    // 7B. Gudang & Master Lokasi Rak (Satu Pintu: Admin, Supervisor & Staff Gudang Berizin)
    Route::prefix('locations-master')->name('locations-master.')->group(function () {
        Route::get('/', [LocationMasterController::class, 'index'])
            ->middleware('can:lokasi-rak.view')
            ->name('index');
        Route::post('/', [LocationMasterController::class, 'store'])
            ->middleware('can:lokasi-rak.create')
            ->name('store');
        Route::get('/rack-codes/preview-sheet/{token}', [LocationMasterController::class, 'showRackCodePreviewSheet'])
            ->middleware('can:lokasi-rak.view')
            ->name('rack-codes.preview-sheet');
        Route::get('/rack-codes/bulk-preview', [LocationMasterController::class, 'redirectInvalidPreviewGet'])
            ->middleware('can:lokasi-rak.view');
        Route::post('/rack-codes/bulk-preview', [LocationMasterController::class, 'previewBulkRackCodes'])
            ->middleware('can:lokasi-rak.view')
            ->name('rack-codes.bulk-preview');
        Route::get('/rack-codes/custom-preview', [LocationMasterController::class, 'redirectInvalidPreviewGet'])
            ->middleware('can:lokasi-rak.view');
        Route::post('/rack-codes/custom-preview', [LocationMasterController::class, 'previewCustomRackCodes'])
            ->middleware('can:lokasi-rak.view')
            ->name('rack-codes.custom-preview');
        Route::get('/{location}', [LocationMasterController::class, 'show'])
            ->middleware('can:lokasi-rak.view')
            ->name('show');
        Route::get('/{location}/rack-codes/preview', [LocationMasterController::class, 'redirectInvalidSinglePreviewGet'])
            ->middleware('can:lokasi-rak.view');
        Route::post('/{location}/rack-codes/preview', [LocationMasterController::class, 'previewRackCodes'])
            ->middleware('can:lokasi-rak.view')
            ->name('rack-codes.preview');
        Route::put('/{location}', [LocationMasterController::class, 'update'])
            ->middleware('can:lokasi-rak.edit')
            ->name('update');
        Route::delete('/{location}', [LocationMasterController::class, 'destroy'])
            ->middleware('can:lokasi-rak.delete')
            ->name('destroy');
    });

    // 8. Work Request Inhouse (Order ke Machine Center & Routing Multi-Mesin)
    Route::middleware(['can:work-request.view'])->group(function () {
        // Tab Khusus Safety Stock, Monitoring SLA, dan Antrean Cetak Dokumen WR
        Route::get('/work-requests/safety-stock', [\App\Http\Controllers\WorkRequestController::class, 'safetyStock'])
            ->middleware('can:work-request.safety-stock')
            ->name('work-requests.safety-stock');
        Route::get('/work-requests/monitoring', function () {
            return redirect()->route('work-requests.index', ['overdue_sla' => 1]);
        })->name('work-requests.monitoring');
        Route::get('/work-requests/print-queue', [\App\Http\Controllers\WorkRequestController::class, 'printQueue'])
            ->middleware('can:work-request.print')
            ->name('work-requests.print-queue');
        Route::post('/work-requests/bulk-print', [\App\Http\Controllers\WorkRequestController::class, 'bulkPrint'])
            ->middleware('can:work-request.print')
            ->name('work-requests.bulk-print');
        Route::post('/work-requests/bulk-store', [\App\Http\Controllers\WorkRequestController::class, 'bulkStore'])
            ->middleware('can:work-request.create')
            ->name('work-requests.bulk-store');

        // CRUD Work Requests
        Route::get('/work-requests', [\App\Http\Controllers\WorkRequestController::class, 'index'])->name('work-requests.index');
        Route::get('/work-requests/create', [\App\Http\Controllers\WorkRequestController::class, 'create'])
            ->middleware('can:work-request.create')
            ->name('work-requests.create');
        Route::post('/work-requests', [\App\Http\Controllers\WorkRequestController::class, 'store'])
            ->middleware('can:work-request.create')
            ->name('work-requests.store');
        Route::get('/work-requests/{workRequest}', [\App\Http\Controllers\WorkRequestController::class, 'show'])->name('work-requests.show');
        Route::get('/work-requests/{workRequest}/print-sheet', [\App\Http\Controllers\WorkRequestController::class, 'printSheet'])
            ->middleware('can:work-request.print')
            ->name('work-requests.print-sheet');

        // Approval Workflow Ka. Bagian
        Route::post('/work-requests/{workRequest}/approve-pengaju', [\App\Http\Controllers\WorkRequestController::class, 'approvePengaju'])
            ->name('work-requests.approve-pengaju');
        Route::put('/work-requests/{workRequest}/approval-pengaju', [\App\Http\Controllers\WorkRequestController::class, 'updateApprovalPengaju'])
            ->name('work-requests.update-approval-pengaju');
        Route::post('/work-requests/{workRequest}/approve-penerima', [\App\Http\Controllers\WorkRequestController::class, 'approvePenerima'])
            ->name('work-requests.approve-penerima');
        Route::post('/work-requests/{workRequest}/reject', [\App\Http\Controllers\WorkRequestController::class, 'reject'])
            ->name('work-requests.reject');
        Route::put('/work-requests/{workRequest}/routing', [\App\Http\Controllers\WorkRequestController::class, 'updateRouting'])
            ->name('work-requests.update-routing');
        Route::put('/work-requests/{workRequest}/quantity', [\App\Http\Controllers\WorkRequestController::class, 'updateQuantity'])
            ->name('work-requests.update-quantity');

        // Eksekusi Pengerjaan Mesin & Defect (Satu Pintu Resmi)
        Route::post('/work-requests/{workRequest}/process-action', [\App\Http\Controllers\WorkRequestController::class, 'processAction'])
            ->name('work-requests.process-action');
        Route::post('/work-requests/{workRequest}/receive', [\App\Http\Controllers\WorkRequestController::class, 'receive'])
            ->name('work-requests.receive');
    });

    // 9. Material Handling & Supply Komponen Stasiun Kerja (Pusat Logistik Lapangan)
    Route::middleware(['can:material-handling.view'])->group(function () {
        Route::get('/work-station-supplies', [\App\Http\Controllers\WorkStationSupplyController::class, 'index'])->name('work-station-supplies.index');
        Route::get('/work-station-supplies/scan-lookup', [\App\Http\Controllers\WorkStationSupplyController::class, 'scanLookup'])->name('work-station-supplies.scan-lookup');
        Route::post('/work-station-supplies/quick-action', [\App\Http\Controllers\WorkStationSupplyController::class, 'quickAction'])
            ->middleware('can:material-handling.manage')
            ->name('work-station-supplies.quick-action');
        Route::get('/work-station-supplies/create', [\App\Http\Controllers\WorkStationSupplyController::class, 'create'])
            ->middleware('can:material-handling.manage')
            ->name('work-station-supplies.create');
        Route::post('/work-station-supplies', [\App\Http\Controllers\WorkStationSupplyController::class, 'store'])
            ->middleware('can:material-handling.manage')
            ->name('work-station-supplies.store');
    });

    // 10. Menu Aktivitas & Riwayat Audit Sistem (Pusat Jejak Aktivitas Pengguna)
    Route::get('/activities', [\App\Http\Controllers\Admin\AuditLogController::class, 'index'])
        ->middleware(['role_or_permission:admin_gudang|supervisor|qc|engineering|audit-log.view'])
        ->name('activities.index');

    // User Profile
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    // Admin Panel Routes
    Route::prefix('admin')->name('admin.')->middleware(['role:admin_gudang|supervisor'])->group(function () {
        Route::get('/dashboard', [\App\Http\Controllers\Admin\AdminDashboardController::class, 'index'])->name('dashboard');
        Route::post('/sync-photos', [\App\Http\Controllers\Admin\AdminDashboardController::class, 'syncPhotos'])->name('sync-photos');
        Route::post('/clear-photo-cache', [\App\Http\Controllers\Admin\AdminDashboardController::class, 'clearPhotoCache'])->name('clear-photo-cache');
        
        // Manajemen Pengguna & Otorisasi
        Route::post('users/{user}/quick-reset-password', [\App\Http\Controllers\Admin\UserController::class, 'quickResetPassword'])->name('users.quick-reset-password');
        Route::resource('users', \App\Http\Controllers\Admin\UserController::class);

        // Master Data
        Route::resource('component-categories', \App\Http\Controllers\Admin\ComponentCategoryController::class);
        Route::resource('uoms', \App\Http\Controllers\Admin\UomController::class);
        Route::post('departments/{department}/toggle-status', [\App\Http\Controllers\Admin\DepartmentController::class, 'toggleStatus'])->name('departments.toggle-status');
        Route::resource('departments', \App\Http\Controllers\Admin\DepartmentController::class)->except(['show']);
        Route::get('locations-master', [LocationMasterController::class, 'index'])
            ->middleware('can:lokasi-rak.view')->name('locations-master.index');
        Route::post('locations-master', [LocationMasterController::class, 'store'])
            ->middleware('can:lokasi-rak.create')->name('locations-master.store');
        Route::get('locations-master/rack-codes/preview-sheet/{token}', [LocationMasterController::class, 'showRackCodePreviewSheet'])
            ->middleware('can:lokasi-rak.view')->name('locations-master.rack-codes.preview-sheet');
        Route::get('locations-master/rack-codes/bulk-preview', [LocationMasterController::class, 'redirectInvalidPreviewGet'])
            ->middleware('can:lokasi-rak.view');
        Route::post('locations-master/rack-codes/bulk-preview', [LocationMasterController::class, 'previewBulkRackCodes'])
            ->middleware('can:lokasi-rak.view')->name('locations-master.rack-codes.bulk-preview');
        Route::get('locations-master/rack-codes/custom-preview', [LocationMasterController::class, 'redirectInvalidPreviewGet'])
            ->middleware('can:lokasi-rak.view');
        Route::post('locations-master/rack-codes/custom-preview', [LocationMasterController::class, 'previewCustomRackCodes'])
            ->middleware('can:lokasi-rak.view')->name('locations-master.rack-codes.custom-preview');
        Route::get('locations-master/{location}', [LocationMasterController::class, 'show'])
            ->middleware('can:lokasi-rak.view')->name('locations-master.show');
        Route::get('locations-master/{location}/rack-codes/preview', [LocationMasterController::class, 'redirectInvalidSinglePreviewGet'])
            ->middleware('can:lokasi-rak.view');
        Route::post('locations-master/{location}/rack-codes/preview', [LocationMasterController::class, 'previewRackCodes'])
            ->middleware('can:lokasi-rak.view')->name('locations-master.rack-codes.preview');
        Route::put('locations-master/{location}', [LocationMasterController::class, 'update'])
            ->middleware('can:lokasi-rak.edit')->name('locations-master.update');
        Route::delete('locations-master/{location}', [LocationMasterController::class, 'destroy'])
            ->middleware('can:lokasi-rak.delete')->name('locations-master.destroy');

        // Konfigurasi Sistem
        Route::get('settings', [\App\Http\Controllers\Admin\SettingController::class, 'index'])->name('settings.index');
        Route::post('settings', [\App\Http\Controllers\Admin\SettingController::class, 'update'])->name('settings.update');
        Route::post('settings/sync-legacy-wr', [\App\Http\Controllers\Admin\SettingController::class, 'syncLegacyWr'])->name('settings.sync-legacy-wr');
        
        // Pengaturan Operasional (Dinamis Lapangan)
        Route::get('operational-settings', [\App\Http\Controllers\Admin\OperationalSettingController::class, 'index'])->name('operational-settings.index');
        Route::post('operational-settings', [\App\Http\Controllers\Admin\OperationalSettingController::class, 'update'])->name('operational-settings.update');

        // Pengaturan Generator Komponen (3-Tab Single Source of Truth: Kategori, Master Kode BoM 9 Grup, Struktur Kode 15 Karakter)
        Route::prefix('generator-komponen')->name('generator-settings.')->group(function () {
            Route::get('/', [\App\Http\Controllers\Admin\GeneratorSettingController::class, 'index'])->name('index');

            // Tab 1: Kategori Komponen (Single Source of Truth -> component_categories)
            Route::post('/categories', [\App\Http\Controllers\Admin\GeneratorSettingController::class, 'storeCategory'])->name('categories.store');
            Route::put('/categories/{componentCategory}', [\App\Http\Controllers\Admin\GeneratorSettingController::class, 'updateCategory'])->name('categories.update');
            Route::post('/categories/{componentCategory}/toggle', [\App\Http\Controllers\Admin\GeneratorSettingController::class, 'toggleCategory'])->name('categories.toggle');
            Route::delete('/categories/{componentCategory}', [\App\Http\Controllers\Admin\GeneratorSettingController::class, 'destroyCategory'])->name('categories.destroy');

            // Tab 2: Master Kode BoM (9 Grup Resmi EPC-FO-018 — sekaligus sumber tunggal Sub Assembly, Untuk Unit, & Saran Bahan Tahap 1)
            Route::post('/bom-masters', [\App\Http\Controllers\Admin\GeneratorSettingController::class, 'storeBomMaster'])->name('bom-masters.store');
            Route::put('/bom-masters/{bomCodeMaster}', [\App\Http\Controllers\Admin\GeneratorSettingController::class, 'updateBomMaster'])->name('bom-masters.update');
            Route::post('/bom-masters/{bomCodeMaster}/toggle', [\App\Http\Controllers\Admin\GeneratorSettingController::class, 'toggleBomMaster'])->name('bom-masters.toggle');
            Route::delete('/bom-masters/{bomCodeMaster}', [\App\Http\Controllers\Admin\GeneratorSettingController::class, 'destroyBomMaster'])->name('bom-masters.destroy');

            // Tab 3: Struktur Kode BoM (Configuration-Driven 15 Karakter + Simulator Live)
            Route::post('/bom-structures', [\App\Http\Controllers\Admin\GeneratorSettingController::class, 'storeBomStructure'])->name('bom-structures.store');
            Route::put('/bom-structures/{bomCodeStructure}', [\App\Http\Controllers\Admin\GeneratorSettingController::class, 'updateBomStructure'])->name('bom-structures.update');
            Route::post('/bom-structures/{bomCodeStructure}/toggle', [\App\Http\Controllers\Admin\GeneratorSettingController::class, 'toggleBomStructure'])->name('bom-structures.toggle');
            Route::delete('/bom-structures/{bomCodeStructure}', [\App\Http\Controllers\Admin\GeneratorSettingController::class, 'destroyBomStructure'])->name('bom-structures.destroy');
        });

        Route::get('audit-logs', [\App\Http\Controllers\Admin\AuditLogController::class, 'index'])->name('audit-logs.index');

        // Pusat Kontrol Aktivitas (Edit / Hapus Aman WRI, Transaksi, ECR & Disposal)
        Route::get('activity-control', [\App\Http\Controllers\Admin\ActivityControlController::class, 'index'])->name('activity-control.index');
        Route::put('activity-control/work-requests/{workRequest}', [\App\Http\Controllers\Admin\ActivityControlController::class, 'updateWorkRequest'])->name('activity-control.work-requests.update');
        Route::delete('activity-control/work-requests/{workRequest}', [\App\Http\Controllers\Admin\ActivityControlController::class, 'destroyWorkRequest'])->name('activity-control.work-requests.destroy');
        Route::post('activity-control/work-requests/bulk-destroy', [\App\Http\Controllers\Admin\ActivityControlController::class, 'bulkDestroyWorkRequests'])->name('activity-control.work-requests.bulk-destroy');
        Route::put('activity-control/transactions/{transaction}', [\App\Http\Controllers\Admin\ActivityControlController::class, 'updateTransaction'])->name('activity-control.transactions.update');
        Route::delete('activity-control/transactions/{transaction}', [\App\Http\Controllers\Admin\ActivityControlController::class, 'destroyTransaction'])->name('activity-control.transactions.destroy');
        Route::post('activity-control/transactions/bulk-destroy', [\App\Http\Controllers\Admin\ActivityControlController::class, 'bulkDestroyTransactions'])->name('activity-control.transactions.bulk-destroy');
        Route::put('activity-control/ecrs/{ecr}', [\App\Http\Controllers\Admin\ActivityControlController::class, 'updateEcr'])->name('activity-control.ecrs.update');
        Route::delete('activity-control/ecrs/{ecr}', [\App\Http\Controllers\Admin\ActivityControlController::class, 'destroyEcr'])->name('activity-control.ecrs.destroy');
        Route::put('activity-control/disposals/{disposal}', [\App\Http\Controllers\Admin\ActivityControlController::class, 'updateDisposal'])->name('activity-control.disposals.update');
        Route::delete('activity-control/disposals/{disposal}', [\App\Http\Controllers\Admin\ActivityControlController::class, 'destroyDisposal'])->name('activity-control.disposals.destroy');
    });
});

require __DIR__.'/auth.php';

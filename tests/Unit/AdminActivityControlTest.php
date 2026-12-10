<?php

namespace Tests\Unit;

use App\Http\Controllers\Admin\ActivityControlController;
use App\Models\Component;
use App\Models\Disposal;
use App\Models\DisposalItem;
use App\Models\Ecr;
use App\Models\Location;
use App\Models\StockBalance;
use App\Models\Transaction;
use App\Models\TransactionItem;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WorkRequest;
use App\Models\WorkRequestLog;
use App\Models\WorkRequestStep;
use App\Services\ComponentPhotoStorageService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AdminActivityControlTest extends TestCase
{
    protected User $admin;
    protected Component $component;
    protected Location $location;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('username')->nullable()->unique();
            $table->string('email')->nullable();
            $table->string('password');
            $table->string('role')->default('admin_gudang');
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('warehouses', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('locations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('warehouse_id')->nullable();
            $table->string('zone_code')->default('1');
            $table->string('rack_number')->default('R1');
            $table->timestamps();
        });

        Schema::create('components', function (Blueprint $table) {
            $table->id();
            $table->string('part_number')->unique();
            $table->string('name');
            $table->string('uom')->default('PCS');
            $table->string('image_path')->nullable();
            $table->string('source', 20)->default('master');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('stock_balances', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('component_id');
            $table->unsignedBigInteger('location_id');
            $table->decimal('quantity', 12, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('transactions', function (Blueprint $table) {
            $table->id();
            $table->string('transaction_number')->unique();
            $table->string('type');
            $table->string('spk_number')->nullable();
            $table->string('reference_document')->nullable();
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('work_request_id')->nullable();
            $table->unsignedBigInteger('user_id');
            $table->date('transaction_date');
            $table->string('status')->default('completed');
            $table->timestamps();
        });

        Schema::create('transaction_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('transaction_id');
            $table->unsignedBigInteger('component_id');
            $table->unsignedBigInteger('from_location_id')->nullable();
            $table->unsignedBigInteger('to_location_id')->nullable();
            $table->decimal('quantity', 12, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('work_requests', function (Blueprint $table) {
            $table->id();
            $table->string('wri_number')->unique();
            $table->unsignedBigInteger('component_id');
            $table->unsignedBigInteger('requested_by_user_id');
            $table->string('dept_pengaju')->nullable();
            $table->string('dept_penerima')->nullable();
            $table->string('approval_pengaju')->default('Menunggu');
            $table->string('approval_penerima')->default('Menunggu');
            $table->string('assigned_operator_name')->nullable();
            $table->decimal('original_quantity_requested', 12, 2)->default(0);
            $table->decimal('quantity_requested', 12, 2)->default(0);
            $table->decimal('quantity_produced', 12, 2)->default(0);
            $table->decimal('quantity_received', 12, 2)->default(0);
            $table->boolean('is_final')->default(false);
            $table->string('priority')->default('normal');
            $table->string('status')->default('Dalam antrian');
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('ecrs', function (Blueprint $table) {
            $table->id();
            $table->string('ecr_number')->unique();
            $table->unsignedBigInteger('component_id');
            $table->string('title');
            $table->string('status')->default('submitted');
            $table->text('approval_notes')->nullable();
            $table->unsignedBigInteger('requested_by')->nullable();
            $table->timestamps();
        });

        Schema::create('disposals', function (Blueprint $table) {
            $table->id();
            $table->string('disposal_number')->unique();
            $table->string('disposal_type')->default('scrap_iron');
            $table->text('reason')->nullable();
            $table->string('status')->default('submitted');
            $table->text('approval_notes')->nullable();
            $table->unsignedBigInteger('requested_by')->nullable();
            $table->timestamps();
        });

        Schema::create('disposal_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('disposal_id');
            $table->unsignedBigInteger('component_id');
            $table->decimal('quantity', 12, 2)->default(1);
            $table->timestamps();
        });

        Schema::create('work_request_steps', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('work_request_id');
            $table->integer('step_number')->default(1);
            $table->string('process_name');
            $table->string('status')->default('pending');
            $table->timestamps();
        });

        Schema::create('work_request_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('work_request_id');
            $table->string('action_type');
            $table->string('status_label')->nullable();
            $table->decimal('quantity', 12, 2)->default(0);
            $table->decimal('quantity_accumulated', 12, 2)->default(0);
            $table->string('operator_name')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        $this->admin = User::create([
            'name' => 'Admin Gudang',
            'username' => 'admin_test',
            'password' => bcrypt('secret'),
            'role' => 'admin_gudang',
        ]);
        $this->actingAs($this->admin);

        $wh = Warehouse::create(['code' => 'WH-01', 'name' => 'Gudang Utama']);
        $this->location = Location::create(['warehouse_id' => $wh->id, 'zone_code' => '1', 'rack_number' => 'R1']);
        $this->component = Component::create(['part_number' => 'PART-A1', 'name' => 'Bracket A1', 'uom' => 'PCS']);
    }

    public function test_destroy_inbound_transaction_reverses_stock_and_blocks_if_insufficient(): void
    {
        StockBalance::create([
            'component_id' => $this->component->id,
            'location_id' => $this->location->id,
            'quantity' => 10,
        ]);

        $tx = Transaction::create([
            'transaction_number' => 'TRX-IN-001',
            'type' => 'inbound',
            'user_id' => $this->admin->id,
            'transaction_date' => now()->toDateString(),
        ]);

        TransactionItem::create([
            'transaction_id' => $tx->id,
            'component_id' => $this->component->id,
            'to_location_id' => $this->location->id,
            'quantity' => 10,
        ]);

        $controller = new ActivityControlController();
        $req = Request::create('/admin/activity-control/transactions/' . $tx->id, 'DELETE', [
            'reason' => 'Salah input inbound dobel',
        ]);
        $controller->destroyTransaction($req, $tx);

        $this->assertDatabaseMissing('transactions', ['id' => $tx->id]);
        $this->assertDatabaseHas('stock_balances', [
            'component_id' => $this->component->id,
            'location_id' => $this->location->id,
            'quantity' => 0,
        ]);

        // Test guard: jika stok di rak sisa 4, tidak boleh hapus inbound 10
        StockBalance::where('component_id', $this->component->id)->update(['quantity' => 4]);
        $tx2 = Transaction::create([
            'transaction_number' => 'TRX-IN-002',
            'type' => 'inbound',
            'user_id' => $this->admin->id,
            'transaction_date' => now()->toDateString(),
        ]);
        TransactionItem::create([
            'transaction_id' => $tx2->id,
            'component_id' => $this->component->id,
            'to_location_id' => $this->location->id,
            'quantity' => 10,
        ]);

        $req2 = Request::create('/admin/activity-control/transactions/' . $tx2->id, 'DELETE', [
            'reason' => 'Coba hapus padahal stok sudah dipakai',
        ]);
        $response2 = $controller->destroyTransaction($req2, $tx2);

        $this->assertNotNull($response2->getSession()->get('error'));
        $this->assertDatabaseHas('transactions', ['id' => $tx2->id]);
        $this->assertDatabaseHas('stock_balances', ['component_id' => $this->component->id, 'quantity' => 4]);
    }

    public function test_update_transaction_quantity_syncs_stock_delta(): void
    {
        StockBalance::create([
            'component_id' => $this->component->id,
            'location_id' => $this->location->id,
            'quantity' => 10,
        ]);

        $tx = Transaction::create([
            'transaction_number' => 'TRX-IN-003',
            'type' => 'inbound',
            'user_id' => $this->admin->id,
            'transaction_date' => now()->toDateString(),
        ]);

        $item = TransactionItem::create([
            'transaction_id' => $tx->id,
            'component_id' => $this->component->id,
            'to_location_id' => $this->location->id,
            'quantity' => 10,
        ]);

        $controller = new ActivityControlController();
        $req = Request::create('/admin/activity-control/transactions/' . $tx->id, 'PUT', [
            'items' => [
                ['id' => $item->id, 'quantity' => 15],
            ],
            'notes' => 'Koreksi jumlah terima',
            'reason' => 'Jumlah fisik ternyata 15 PCS',
        ]);
        $controller->updateTransaction($req, $tx);

        $this->assertDatabaseHas('transaction_items', ['id' => $item->id, 'quantity' => 15]);
        $this->assertDatabaseHas('stock_balances', [
            'component_id' => $this->component->id,
            'location_id' => $this->location->id,
            'quantity' => 15,
        ]);
    }

    public function test_update_and_destroy_work_request_cascades_cleanly(): void
    {
        $wr = WorkRequest::create([
            'wri_number' => 'WRI-202612-9001',
            'component_id' => $this->component->id,
            'requested_by_user_id' => $this->admin->id,
            'original_quantity_requested' => 20,
            'quantity_requested' => 20,
            'status' => 'Dalam antrian',
            'priority' => 'normal',
        ]);
        WorkRequestStep::create(['work_request_id' => $wr->id, 'step_number' => 1, 'process_name' => 'Dept Laser Cutting']);
        WorkRequestLog::create(['work_request_id' => $wr->id, 'action_type' => 'create', 'quantity' => 20]);

        $controller = new ActivityControlController();
        $updateReq = Request::create('/admin/activity-control/work-requests/' . $wr->id, 'PUT', [
            'quantity_requested' => 30,
            'priority' => 'urgent_line_stop',
            'status' => 'Dalam antrian',
            'notes' => 'Diubah admin',
            'reason' => 'Revisi order mendesak',
        ]);
        $controller->updateWorkRequest($updateReq, $wr);

        $this->assertDatabaseHas('work_requests', [
            'id' => $wr->id,
            'quantity_requested' => 30,
            'priority' => 'urgent_line_stop',
        ]);
        $this->assertDatabaseHas('work_request_logs', [
            'work_request_id' => $wr->id,
            'action_type' => 'admin_override',
        ]);

        $deleteReq = Request::create('/admin/activity-control/work-requests/' . $wr->id, 'DELETE', [
            'reason' => 'Tiket duplikat',
        ]);
        $controller->destroyWorkRequest($deleteReq, $wr);

        $this->assertDatabaseMissing('work_requests', ['id' => $wr->id]);
        $this->assertDatabaseMissing('work_request_steps', ['work_request_id' => $wr->id]);
        $this->assertDatabaseMissing('work_request_logs', ['work_request_id' => $wr->id]);
    }

    public function test_full_wri_override_resets_approvals_and_rolls_back_final_status(): void
    {
        $wr = WorkRequest::create([
            'wri_number' => 'WRI-202612-9002',
            'component_id' => $this->component->id,
            'requested_by_user_id' => $this->admin->id,
            'dept_pengaju' => 'Dept Gudang',
            'dept_penerima' => 'Dept Laser Cutting',
            'approval_pengaju' => 'Diterima',
            'approval_penerima' => 'Diterima',
            'assigned_operator_name' => 'Budi',
            'original_quantity_requested' => 10,
            'quantity_requested' => 10,
            'quantity_produced' => 10,
            'quantity_received' => 10,
            'is_final' => true,
            'status' => 'Sudah Diambil',
        ]);

        $controller = new ActivityControlController();
        $req = Request::create('/admin/activity-control/work-requests/' . $wr->id, 'PUT', [
            'quantity_requested' => 12,
            'quantity_produced' => 0,
            'quantity_received' => 0,
            'priority' => 'normal',
            'status' => 'Dalam antrian',
            'approval_pengaju' => 'Diterima',
            'approval_penerima' => 'Menunggu',
            'dept_penerima' => 'Dept Bending',
            'assigned_operator_name' => null,
            'is_final' => '0',
            'reason' => 'Operator salah klik selesai',
        ]);
        $controller->updateWorkRequest($req, $wr);

        $this->assertDatabaseHas('work_requests', [
            'id' => $wr->id,
            'quantity_requested' => 12,
            'quantity_produced' => 0,
            'approval_penerima' => 'Menunggu',
            'dept_penerima' => 'Dept Bending',
            'is_final' => 0,
            'status' => 'Dalam antrian',
        ]);
    }

    public function test_bulk_destroy_transactions_with_force_zero_and_ecr_disposal_crud(): void
    {
        StockBalance::create([
            'component_id' => $this->component->id,
            'location_id' => $this->location->id,
            'quantity' => 3,
        ]);

        $tx = Transaction::create([
            'transaction_number' => 'TRX-IN-BULK-1',
            'type' => 'inbound',
            'user_id' => $this->admin->id,
            'transaction_date' => now()->toDateString(),
        ]);
        TransactionItem::create([
            'transaction_id' => $tx->id,
            'component_id' => $this->component->id,
            'to_location_id' => $this->location->id,
            'quantity' => 10,
        ]);

        $controller = new ActivityControlController();
        $bulkReq = Request::create('/admin/activity-control/transactions/bulk-destroy', 'POST', [
            'ids' => [$tx->id],
            'force_zero' => '1',
            'reason' => 'Pembersihan data uji coba',
        ]);
        $controller->bulkDestroyTransactions($bulkReq);

        $this->assertDatabaseMissing('transactions', ['id' => $tx->id]);
        $this->assertDatabaseHas('stock_balances', [
            'component_id' => $this->component->id,
            'location_id' => $this->location->id,
            'quantity' => 0,
        ]);

        $ecr = Ecr::create([
            'ecr_number' => 'ECR-202612-001',
            'component_id' => $this->component->id,
            'title' => 'Revisi Tebal Plat',
            'status' => 'submitted',
        ]);
        $controller->updateEcr(Request::create('/admin/activity-control/ecrs/' . $ecr->id, 'PUT', [
            'status' => 'approved',
            'approval_notes' => 'Disetujui admin',
            'reason' => 'Koreksi status ECR',
        ]), $ecr);
        $this->assertDatabaseHas('ecrs', ['id' => $ecr->id, 'status' => 'approved']);
        $controller->destroyEcr(Request::create('/admin/activity-control/ecrs/' . $ecr->id, 'DELETE', [
            'reason' => 'Hapus ECR dummy',
        ]), $ecr);
        $this->assertDatabaseMissing('ecrs', ['id' => $ecr->id]);

        $disp = Disposal::create([
            'disposal_number' => 'DSP-202612-001',
            'disposal_type' => 'scrap_iron',
            'status' => 'submitted',
        ]);
        DisposalItem::create(['disposal_id' => $disp->id, 'component_id' => $this->component->id, 'quantity' => 5]);
        $controller->destroyDisposal(Request::create('/admin/activity-control/disposals/' . $disp->id, 'DELETE', [
            'reason' => 'Hapus Disposal dummy',
        ]), $disp);
        $this->assertDatabaseMissing('disposals', ['id' => $disp->id]);
        $this->assertDatabaseMissing('disposal_items', ['disposal_id' => $disp->id]);
    }

    public function test_admin_can_replace_and_remove_photo_on_adhoc_wr_component_with_full_cleanup(): void
    {
        $baseNas = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'hpk_ac_nas_' . uniqid();
        $newWrNas = $baseNas . DIRECTORY_SEPARATOR . 'NewKomponenWR';
        $mirrorDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'hpk_ac_mirror_' . uniqid();
        $fallbackDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'hpk_ac_fb_' . uniqid();
        @mkdir($newWrNas, 0775, true);
        @mkdir($mirrorDir, 0775, true);
        @mkdir($fallbackDir, 0775, true);

        $isolatedStorage = new class($baseNas, $mirrorDir, $fallbackDir) extends ComponentPhotoStorageService {
            public function __construct(
                private string $nas,
                private string $mirror,
                private string $fallback
            ) {}
            public function getExternalDirectory(): string { return $this->nas; }
            public function getUncDirectory(): string { return ''; }
            public function getMirrorDirectory(): string { return $this->mirror; }
            public function getFallbackStorageDirectory(): string { return $this->fallback; }
        };
        $this->app->instance(ComponentPhotoStorageService::class, $isolatedStorage);

        try {
            $partCode = 'NEW-20261210-OYFQ';
            $adhocComp = Component::create([
                'part_number' => $partCode,
                'name' => 'Bracket Custom WR',
                'uom' => 'PCS',
                'image_path' => "uploads/components/{$partCode}.png",
                'source' => 'wr_adhoc',
            ]);

            $wr = WorkRequest::create([
                'wri_number' => 'WR/Dept Gudang/20261210/1/Baru/1',
                'component_id' => $adhocComp->id,
                'requested_by_user_id' => $this->admin->id,
                'dept_pengaju' => 'Dept Gudang',
                'dept_penerima' => 'Dept Laser Cutting',
                'quantity_requested' => 4,
                'original_quantity_requested' => 4,
                'priority' => 'normal',
                'status' => 'Dalam antrian',
            ]);

            // Simulasikan foto lama (.png) eksis di NAS NewKomponenWR, Mirror, & Fallback
            $oldNasPng = $newWrNas . DIRECTORY_SEPARATOR . "{$partCode}.png";
            $oldMirrorPng = $mirrorDir . DIRECTORY_SEPARATOR . "{$partCode}.png";
            $oldFallbackPng = $fallbackDir . DIRECTORY_SEPARATOR . "{$partCode}.png";
            file_put_contents($oldNasPng, str_repeat('X', 120));
            file_put_contents($oldMirrorPng, str_repeat('X', 120));
            file_put_contents($oldFallbackPng, str_repeat('X', 120));

            // 1. Ganti dengan foto baru (.jpg)
            $newFile = UploadedFile::fake()->create('pengganti.jpg', 80, 'image/jpeg');
            $reqReplace = Request::create('/admin/activity-control/work-requests/' . $wr->id, 'PUT', [
                'quantity_requested' => 4,
                'priority' => 'normal',
                'status' => 'Dalam antrian',
                'reason' => 'Ganti foto komponen baru yang sebelumnya salah upload',
            ], [], [
                'component_photo' => $newFile,
            ]);

            $controller = new ActivityControlController();
            $resReplace = $controller->updateWorkRequest($reqReplace, $wr);
            $this->assertEquals(302, $resReplace->getStatusCode());

            $adhocComp->refresh();
            $this->assertSame("uploads/components/{$partCode}.jpg", $adhocComp->image_path);

            // Foto lama (.png) WAJIB terhapus di seluruh 3 tier penyimpanan — hanya 1 file .jpg tersisa
            $this->assertFileDoesNotExist($oldNasPng);
            $this->assertFileDoesNotExist($oldMirrorPng);
            $this->assertFileDoesNotExist($oldFallbackPng);
            $this->assertFileExists($newWrNas . DIRECTORY_SEPARATOR . "{$partCode}.jpg");
            $this->assertFileExists($mirrorDir . DIRECTORY_SEPARATOR . "{$partCode}.jpg");

            // 2. Hapus foto saja (remove_photo = 1)
            $reqRemove = Request::create('/admin/activity-control/work-requests/' . $wr->id, 'PUT', [
                'quantity_requested' => 4,
                'priority' => 'normal',
                'status' => 'Dalam antrian',
                'remove_photo' => '1',
                'reason' => 'Kosongkan sementara foto komponen baru',
            ]);
            $resRemove = $controller->updateWorkRequest($reqRemove, $wr);
            $this->assertEquals(302, $resRemove->getStatusCode());

            $adhocComp->refresh();
            $this->assertNull($adhocComp->image_path);
            $this->assertFileDoesNotExist($newWrNas . DIRECTORY_SEPARATOR . "{$partCode}.jpg");
            $this->assertFileDoesNotExist($mirrorDir . DIRECTORY_SEPARATOR . "{$partCode}.jpg");
        } finally {
            foreach ([$newWrNas, $baseNas, $mirrorDir, $fallbackDir] as $dir) {
                if (is_dir($dir)) {
                    foreach (glob($dir . DIRECTORY_SEPARATOR . '*') ?: [] as $f) {
                        if (is_file($f)) {
                            @unlink($f);
                        }
                    }
                    @rmdir($dir);
                }
            }
        }
    }

    public function test_admin_override_blocks_photo_change_on_master_component(): void
    {
        $masterComp = $this->component;
        $masterComp->update([
            'source' => 'master',
            'image_path' => 'uploads/components/PART-CTRL-01.jpg',
        ]);

        $wr = WorkRequest::create([
            'wri_number' => 'WR/Dept Gudang/20261210/2/PART-CTRL-01/1',
            'component_id' => $masterComp->id,
            'requested_by_user_id' => $this->admin->id,
            'dept_pengaju' => 'Dept Gudang',
            'dept_penerima' => 'Dept Laser Cutting',
            'quantity_requested' => 5,
            'original_quantity_requested' => 5,
            'priority' => 'normal',
            'status' => 'Dalam antrian',
        ]);

        $controller = new ActivityControlController();
        $reqMasterUpload = Request::create('/admin/activity-control/work-requests/' . $wr->id, 'PUT', [
            'quantity_requested' => 5,
            'priority' => 'normal',
            'status' => 'Dalam antrian',
            'reason' => 'Coba ganti foto master dari WRI',
        ], [], [
            'component_photo' => UploadedFile::fake()->create('hack_master.jpg', 50, 'image/jpeg'),
        ]);

        $res = $controller->updateWorkRequest($reqMasterUpload, $wr);
        $this->assertEquals(302, $res->getStatusCode());
        $this->assertSame(
            'Foto Komponen Master tidak dapat diubah dari Override WRI. Silakan gunakan modul ECR atau Edit Master Komponen.',
            session('error')
        );

        $masterComp->refresh();
        $this->assertSame('uploads/components/PART-CTRL-01.jpg', $masterComp->image_path);
    }
}

<?php

namespace Tests\Unit;

use App\Http\Controllers\WorkStationSupplyController;
use App\Models\Component;
use App\Models\User;
use App\Models\WorkRequest;
use App\Models\WorkRequestLog;
use App\Models\WorkRequestStep;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MaterialHandlingHistoryPaginationAndFilterTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::create(2026, 11, 30, 10, 0, 0, 'UTC'));

        Schema::dropIfExists('settings');
        Schema::create('settings', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->timestamps();
        });

        Schema::dropIfExists('permissions');
        Schema::create('permissions', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('name');
            $table->string('guard_name')->default('web');
            $table->timestamps();
        });

        Schema::dropIfExists('roles');
        Schema::create('roles', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('name');
            $table->string('guard_name')->default('web');
            $table->timestamps();
        });

        Schema::dropIfExists('model_has_permissions');
        Schema::create('model_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
        });

        Schema::dropIfExists('model_has_roles');
        Schema::create('model_has_roles', function (Blueprint $table) {
            $table->unsignedBigInteger('role_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
        });

        Schema::dropIfExists('role_has_permissions');
        Schema::create('role_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->unsignedBigInteger('role_id');
        });

        Schema::dropIfExists('locations');
        Schema::create('locations', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('code')->nullable();
            $table->string('name')->nullable();
            $table->timestamps();
        });

        Schema::dropIfExists('users');
        Schema::create('users', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('name');
            $table->string('username')->nullable();
            $table->string('email')->nullable();
            $table->string('password')->nullable();
            $table->string('role')->default('operator_mh');
            $table->string('work_area')->default('material_handling');
            $table->string('department')->default('Dept Gudang');
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::dropIfExists('components');
        Schema::create('components', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('part_number')->nullable();
            $table->string('name');
            $table->string('uom')->default('PCS');
            $table->string('source')->default('master');
            $table->string('status')->default('active');
            $table->string('dimension_formatted')->nullable();
            $table->unsignedBigInteger('default_location_id')->nullable();
            $table->string('image_path')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::dropIfExists('work_requests');
        Schema::create('work_requests', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('wri_number')->unique();
            $table->unsignedBigInteger('component_id')->nullable();
            $table->unsignedBigInteger('requested_by_user_id')->nullable();
            $table->unsignedBigInteger('target_location_id')->nullable();
            $table->string('target_specific_location_code')->nullable();
            $table->string('dept_pengaju')->nullable();
            $table->string('dept_penerima')->nullable();
            $table->string('routing_text')->nullable();
            $table->decimal('quantity_requested', 12, 2)->default(10);
            $table->decimal('quantity_produced', 12, 2)->default(0);
            $table->decimal('quantity_received', 12, 2)->default(0);
            $table->decimal('quantity_defect', 12, 2)->default(0);
            $table->decimal('current_batch_qty', 12, 2)->default(0);
            $table->string('status')->default('Dalam antrian');
            $table->string('approval_pengaju')->default('Diterima');
            $table->string('approval_penerima')->default('Diterima');
            $table->string('assigned_operator_name')->nullable();
            $table->string('priority')->default('Normal');
            $table->string('spk_reference')->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_final')->default(false);
            $table->timestamps();
        });

        Schema::dropIfExists('work_request_steps');
        Schema::create('work_request_steps', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('work_request_id');
            $table->integer('step_number')->default(1);
            $table->string('process_name');
            $table->string('status')->default('pending');
            $table->string('operator_name')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::dropIfExists('work_request_logs');
        Schema::create('work_request_logs', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('work_request_id');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('action_type')->nullable();
            $table->string('status_label')->nullable();
            $table->decimal('quantity', 12, 2)->default(0);
            $table->string('operator_name')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_active_tasks_never_hidden_and_history_defaults_to_7_days_and_30_per_page(): void
    {
        $component = Component::create([
            'part_number' => 'CSAA-MH-001',
            'name' => 'Bracket Uji MH',
            'uom' => 'PCS',
            'source' => 'master',
            'is_active' => true,
        ]);

        // 1 tugas aktif lama (> 60 hari lalu) yang harus TETAP tampil pada antrean Siap Diambil
        $oldActiveWr = WorkRequest::create([
            'wri_number' => 'WR/Dept Gudang/20260901/1/CSAA-MH-001/1',
            'component_id' => $component->id,
            'dept_pengaju' => 'Dept Gudang',
            'dept_penerima' => 'Dept M1',
            'quantity_requested' => 5,
            'status' => 'Siap diambil',
            'approval_pengaju' => 'Diterima',
            'approval_penerima' => 'Diterima',
            'is_final' => false,
            'created_at' => Carbon::now()->subDays(60),
            'updated_at' => Carbon::now()->subDays(60),
        ]);
        WorkRequestStep::create([
            'work_request_id' => $oldActiveWr->id,
            'step_number' => 1,
            'process_name' => 'Dept M1',
            'status' => 'completed',
        ]);
        WorkRequestLog::create([
            'work_request_id' => $oldActiveWr->id,
            'action_type' => 'process',
            'status_label' => 'Proses: Dept M1 (Out)',
            'quantity' => 5,
            'created_at' => Carbon::now()->subDays(60),
            'updated_at' => Carbon::now()->subDays(60),
        ]);

        // 2 riwayat dalam 7 hari (5 hari lalu) meskipun updated_at WR lama
        for ($i = 1; $i <= 2; $i++) {
            $wr = WorkRequest::create([
                'wri_number' => "WR/Dept Gudang/20261125/{$i}/CSAA-MH-001/1",
                'component_id' => $component->id,
                'dept_pengaju' => 'Dept Gudang',
                'dept_penerima' => 'Dept Laser',
                'quantity_requested' => 10,
                'status' => 'Sudah Diambil',
                'approval_pengaju' => 'Diterima',
                'approval_penerima' => 'Diterima',
                'is_final' => true,
                'created_at' => Carbon::now()->subDays(20),
                'updated_at' => Carbon::now()->subDays(20),
            ]);
            WorkRequestStep::create([
                'work_request_id' => $wr->id,
                'step_number' => 1,
                'process_name' => 'Dept Laser',
                'status' => 'completed',
            ]);
            WorkRequestLog::create([
                'work_request_id' => $wr->id,
                'action_type' => 'process',
                'status_label' => 'Sudah Diambil',
                'quantity' => 10,
                'created_at' => Carbon::now()->subDays(5),
                'updated_at' => Carbon::now()->subDays(5),
            ]);
        }

        // 35 riwayat lama (20 hari lalu -> masuk range 30 hari & all, tidak masuk 7 hari)
        for ($i = 1; $i <= 35; $i++) {
            $wr = WorkRequest::create([
                'wri_number' => "WR/Dept Gudang/20261110/{$i}/CSAA-MH-001/1",
                'component_id' => $component->id,
                'dept_pengaju' => 'Dept Gudang',
                'dept_penerima' => 'Dept M1',
                'quantity_requested' => 4,
                'status' => 'Sudah Diambil',
                'approval_pengaju' => 'Diterima',
                'approval_penerima' => 'Diterima',
                'is_final' => true,
                'created_at' => Carbon::now()->subDays(20),
                'updated_at' => Carbon::now()->subDays(20),
            ]);
            WorkRequestStep::create([
                'work_request_id' => $wr->id,
                'step_number' => 1,
                'process_name' => 'Dept M1',
                'status' => 'completed',
            ]);
            WorkRequestLog::create([
                'work_request_id' => $wr->id,
                'action_type' => 'process',
                'status_label' => 'Sudah Diambil',
                'quantity' => 4,
                'created_at' => Carbon::now()->subDays(20),
                'updated_at' => Carbon::now()->subDays(20),
            ]);
        }

        // 3 riwayat sangat lama (45 hari lalu -> hanya masuk 'all')
        for ($i = 1; $i <= 3; $i++) {
            $wr = WorkRequest::create([
                'wri_number' => "WR/Dept Gudang/20261016/{$i}/CSAA-MH-001/1",
                'component_id' => $component->id,
                'dept_pengaju' => 'Dept Gudang',
                'dept_penerima' => 'Dept UNP',
                'quantity_requested' => 2,
                'status' => 'Sudah Diambil',
                'approval_pengaju' => 'Diterima',
                'approval_penerima' => 'Diterima',
                'is_final' => true,
                'created_at' => Carbon::now()->subDays(45),
                'updated_at' => Carbon::now()->subDays(45),
            ]);
            WorkRequestStep::create([
                'work_request_id' => $wr->id,
                'step_number' => 1,
                'process_name' => 'Dept UNP',
                'status' => 'completed',
            ]);
            WorkRequestLog::create([
                'work_request_id' => $wr->id,
                'action_type' => 'process',
                'status_label' => 'Sudah Diambil',
                'quantity' => 2,
                'created_at' => Carbon::now()->subDays(45),
                'updated_at' => Carbon::now()->subDays(45),
            ]);
        }

        $controller = new WorkStationSupplyController();

        // 1. Default request: 7 Hari Terakhir & 30 per page
        $defaultView = $controller->index(Request::create('/work-station-supplies', 'GET'));
        $defaultData = $defaultView->getData();
        $this->assertSame('week', $defaultData['historyDateRange']);
        $this->assertSame(30, $defaultData['historyPerPage']);
        $this->assertCount(1, $defaultData['finalWaiting']);
        $this->assertInstanceOf(LengthAwarePaginator::class, $defaultData['finalHistory']);
        $this->assertSame(2, $defaultData['finalHistory']->total());

        // 2. Filter 30 Hari Terakhir & 30 per halaman (2 + 35 = 37 item -> Page 1 isi 30, Page 2 isi 7)
        $last30View = $controller->index(Request::create('/work-station-supplies', 'GET', [
            'tab' => 'final',
            'sub' => 'history',
            'history_range' => 'last30',
            'per_page' => 30,
        ]));
        $last30Data = $last30View->getData();
        $this->assertSame(37, $last30Data['finalHistory']->total());
        $this->assertCount(30, $last30Data['finalHistory']->items());
        $this->assertSame(2, $last30Data['finalHistory']->lastPage());

        // 3. Semua Tanggal & 50 per halaman (2 + 35 + 3 = 40 item, 1 halaman isi 40)
        $all50View = $controller->index(Request::create('/work-station-supplies', 'GET', [
            'tab' => 'final',
            'sub' => 'history',
            'history_range' => 'all',
            'per_page' => 50,
        ]));
        $all50Data = $all50View->getData();
        $this->assertSame(40, $all50Data['finalHistory']->total());
        $this->assertSame(50, $all50Data['historyPerPage']);
        $this->assertCount(40, $all50Data['finalHistory']->items());

        // 4. Pilihan 100 per halaman & fallback nilai tidak valid -> 30
        $all100Data = $controller->index(Request::create('/work-station-supplies', 'GET', [
            'history_range' => 'all',
            'per_page' => 100,
        ]))->getData();
        $this->assertSame(100, $all100Data['historyPerPage']);

        $invalidPerPageData = $controller->index(Request::create('/work-station-supplies', 'GET', [
            'per_page' => 999,
        ]))->getData();
        $this->assertSame(30, $invalidPerPageData['historyPerPage']);

        // 5. Filter lokasi akhir menelusuri seluruh halaman, bukan 30 terbaru saja
        $unpFilteredData = $controller->index(Request::create('/work-station-supplies', 'GET', [
            'tab' => 'final',
            'sub' => 'history',
            'history_range' => 'all',
            'history_final_location' => 'Dept UNP',
        ]))->getData();
        $this->assertSame(3, $unpFilteredData['finalHistory']->total());

        // 6. Live fragment mode (_live=1) mengembalikan HTML fragment tanpa merender layout utama
        $user = User::create([
            'name' => 'Kurir MH',
            'username' => 'kurir_mh_test',
            'password' => bcrypt('secret'),
            'role' => 'operator_mh',
            'work_area' => 'material_handling',
        ]);
        $this->actingAs($user);

        $liveResponse = $controller->index(Request::create('/work-station-supplies', 'GET', [
            'tab' => 'final',
            'sub' => 'history',
            'history_range' => 'all',
            'per_page' => 30,
            'final_page' => 2,
            '_live' => '1',
        ]));
        $this->assertIsString($liveResponse);
        $this->assertStringContainsString('WR/Dept Gudang/20261016/', $liveResponse);
    }
}

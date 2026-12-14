<?php

namespace Tests\Unit;

use App\Models\Component;
use App\Models\Department;
use App\Models\Location;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WorkRequest;
use App\Models\WorkRequestLog;
use App\Models\WorkRequestStep;
use App\Models\Zone;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class WorkRequestPengajuApprovalRevisionTest extends TestCase
{
    protected Department $deptGudang;
    protected Department $deptLaser;
    protected User $admin;
    protected User $kaGudang;
    protected User $opGudang;
    protected User $kaLaser;
    protected Component $component;
    protected Location $rack;

    protected function setUp(): void
    {
        parent::setUp();

        $tables = [
            'activity_log', 'transactions', 'transaction_items', 'work_request_logs', 'work_request_steps', 'work_requests',
            'stock_balances', 'components', 'component_categories', 'locations', 'zones', 'warehouses',
            'departments', 'settings', 'role_has_permissions', 'model_has_permissions',
            'model_has_roles', 'permissions', 'roles', 'users',
        ];
        foreach ($tables as $t) {
            Schema::dropIfExists($t);
        }

        Schema::create('users', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('name');
            $table->string('username')->nullable()->unique();
            $table->string('email')->nullable();
            $table->string('password')->nullable();
            $table->string('role')->default('operator');
            $table->string('work_area')->nullable();
            $table->unsignedBigInteger('department_id')->nullable();
            $table->string('department')->nullable();
            $table->boolean('can_access_all_departments')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamp('email_verified_at')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('roles', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('name');
            $table->string('guard_name')->default('web');
            $table->timestamps();
        });

        Schema::create('permissions', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('name');
            $table->string('guard_name')->default('web');
            $table->timestamps();
        });

        Schema::create('model_has_roles', function (Blueprint $table) {
            $table->unsignedBigInteger('role_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
            $table->index(['model_id', 'model_type']);
        });

        Schema::create('model_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
            $table->index(['model_id', 'model_type']);
        });

        Schema::create('role_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->unsignedBigInteger('role_id');
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->timestamps();
        });

        Schema::create('departments', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('code')->nullable();
            $table->string('name');
            $table->string('alias')->nullable();
            $table->string('type')->default('production');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('warehouses', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('code')->unique();
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('zones', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('warehouse_id')->nullable();
            $table->string('code');
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('locations', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('warehouse_id')->nullable();
            $table->unsignedBigInteger('zone_id')->nullable();
            $table->string('zone_code', 10)->nullable();
            $table->string('zone_name')->nullable();
            $table->string('rack_number')->nullable();
            $table->string('rack_code')->nullable();
            $table->string('storage_type')->default('rack');
            $table->integer('total_levels')->default(4);
            $table->integer('slots_per_level')->default(10);
            $table->timestamps();
        });

        Schema::create('component_categories', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('code')->unique();
            $table->string('name');
            $table->integer('order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('components', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('part_number')->unique();
            $table->string('name');
            $table->string('category')->nullable();
            $table->string('uom')->default('PCS');
            $table->string('length_mm')->nullable();
            $table->string('width_or_diameter_mm')->nullable();
            $table->string('thickness_or_height_mm')->nullable();
            $table->text('specification')->nullable();
            $table->integer('minimum_stock')->default(0);
            $table->unsignedBigInteger('default_location_id')->nullable();
            $table->string('default_shelf_level')->nullable();
            $table->string('default_slot_number')->nullable();
            $table->string('image_path')->nullable();
            $table->boolean('is_active')->default(true);
            $table->string('source', 20)->default('master');
            $table->timestamps();
        });

        Schema::create('stock_balances', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('component_id');
            $table->unsignedBigInteger('location_id');
            $table->decimal('quantity', 12, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('work_requests', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('wri_number')->unique();
            $table->unsignedBigInteger('component_id')->nullable();
            $table->unsignedBigInteger('requested_by_user_id')->nullable();
            $table->string('dept_pengaju')->default('Dept Gudang');
            $table->string('dept_penerima')->default('Dept Laser Cutting');
            $table->string('routing_text')->nullable();
            $table->string('priority')->default('normal');
            $table->string('status')->default('Dalam antrian');
            $table->string('current_process_status')->nullable();
            $table->decimal('original_quantity_requested', 12, 2)->default(0);
            $table->decimal('quantity_requested', 12, 2)->default(0);
            $table->decimal('quantity_produced', 12, 2)->default(0);
            $table->decimal('quantity_received', 12, 2)->default(0);
            $table->decimal('quantity_defect', 12, 2)->default(0);
            $table->decimal('current_batch_qty', 12, 2)->default(0);
            $table->string('approval_pengaju')->default('Menunggu');
            $table->string('approval_penerima')->default('Menunggu');
            $table->string('assigned_operator_name')->nullable();
            $table->string('spk_reference')->nullable();
            $table->date('due_date')->nullable();
            $table->unsignedBigInteger('target_warehouse_id')->nullable();
            $table->unsignedBigInteger('target_location_id')->nullable();
            $table->string('target_shelf_level')->nullable();
            $table->string('target_slot_number')->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_final')->default(false);
            $table->timestamp('received_at')->nullable();
            $table->unsignedBigInteger('received_by_user_id')->nullable();
            $table->timestamps();
        });

        Schema::create('work_request_steps', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('work_request_id');
            $table->integer('step_number');
            $table->unsignedBigInteger('machine_id')->nullable();
            $table->string('process_name');
            $table->string('status')->default('pending');
            $table->string('operator_name')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('work_request_logs', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('work_request_id');
            $table->string('action_type', 50);
            $table->string('status_label', 150);
            $table->decimal('quantity', 12, 2)->default(0);
            $table->decimal('quantity_accumulated', 12, 2)->default(0);
            $table->string('operator_name', 100)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('transactions', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('transaction_number')->unique();
            $table->string('type')->default('inbound');
            $table->unsignedBigInteger('work_request_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->date('transaction_date')->nullable();
            $table->string('status')->default('completed');
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('transaction_items', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('transaction_id');
            $table->unsignedBigInteger('component_id');
            $table->decimal('quantity', 12, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('activity_log', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('log_name')->nullable();
            $table->text('description')->nullable();
            $table->string('subject_type')->nullable();
            $table->string('event')->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('causer_type')->nullable();
            $table->unsignedBigInteger('causer_id')->nullable();
            $table->json('properties')->nullable();
            $table->string('batch_uuid')->nullable();
            $table->timestamps();
        });

        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        foreach (['work-request.view', 'work-request.create', 'work-request.approve', 'work-request.process', 'work-request.print'] as $p) {
            Permission::create(['name' => $p, 'guard_name' => 'web']);
        }

        $roleAdmin = Role::create(['name' => 'admin_gudang', 'guard_name' => 'web']);
        $roleSpv = Role::create(['name' => 'supervisor', 'guard_name' => 'web']);
        $roleOp = Role::create(['name' => 'operator', 'guard_name' => 'web']);

        $roleAdmin->givePermissionTo(Permission::all());
        $roleSpv->givePermissionTo(['work-request.view', 'work-request.create', 'work-request.approve', 'work-request.process', 'work-request.print']);
        $roleOp->givePermissionTo(['work-request.view', 'work-request.create']);

        $this->deptGudang = Department::create(['code' => '11', 'name' => 'Dept Gudang', 'type' => 'warehouse', 'is_active' => true]);
        $this->deptLaser = Department::create(['code' => '1', 'name' => 'Dept Laser Cutting', 'type' => 'production', 'is_active' => true]);

        $wh = Warehouse::create(['code' => 'WH-1', 'name' => 'Gedung 1', 'is_active' => true]);
        $zone = Zone::create(['warehouse_id' => $wh->id, 'code' => '1', 'name' => 'Area 1', 'is_active' => true]);
        $this->rack = Location::create([
            'warehouse_id' => $wh->id,
            'zone_id' => $zone->id,
            'zone_code' => '1',
            'zone_name' => 'Area 1',
            'rack_code' => 'R1',
            'rack_number' => 'Rak 1',
        ]);

        $this->component = Component::create([
            'part_number' => 'PLT-REV-001',
            'name' => 'BRACKET APPROVAL TEST',
            'uom' => 'PCS',
            'default_location_id' => $this->rack->id,
            'source' => 'master',
        ]);

        $this->admin = User::create([
            'name' => 'Admin Gudang',
            'username' => 'admin_test',
            'password' => bcrypt('secret'),
            'role' => 'admin_gudang',
            'work_area' => 'semua',
            'department_id' => $this->deptGudang->id,
            'department' => 'Dept Gudang',
            'can_access_all_departments' => true,
            'email_verified_at' => now(),
        ]);
        $this->admin->assignRole($roleAdmin);

        $this->kaGudang = User::create([
            'name' => 'Ka. Gudang Budi',
            'username' => 'ka_gudang',
            'password' => bcrypt('secret'),
            'role' => 'supervisor',
            'work_area' => 'gudang',
            'department_id' => $this->deptGudang->id,
            'department' => 'Dept Gudang',
            'can_access_all_departments' => false,
            'email_verified_at' => now(),
        ]);
        $this->kaGudang->assignRole($roleSpv);

        $this->opGudang = User::create([
            'name' => 'Operator Gudang Andi',
            'username' => 'op_gudang',
            'password' => bcrypt('secret'),
            'role' => 'operator',
            'work_area' => 'gudang',
            'department_id' => $this->deptGudang->id,
            'department' => 'Dept Gudang',
            'can_access_all_departments' => false,
            'email_verified_at' => now(),
        ]);
        $this->opGudang->assignRole($roleOp);

        $this->kaLaser = User::create([
            'name' => 'Ka. Laser Eko',
            'username' => 'ka_laser',
            'password' => bcrypt('secret'),
            'role' => 'supervisor',
            'work_area' => 'mesin_center',
            'department_id' => $this->deptLaser->id,
            'department' => 'Dept Laser Cutting',
            'can_access_all_departments' => false,
            'email_verified_at' => now(),
        ]);
        $this->kaLaser->assignRole($roleSpv);
    }

    protected function createSampleWr(array $overrides = []): WorkRequest
    {
        $wr = WorkRequest::create(array_merge([
            'wri_number' => 'WR/Dept Gudang/20261214/' . rand(100, 999) . '/PLT-REV-001/1',
            'component_id' => $this->component->id,
            'requested_by_user_id' => $this->opGudang->id,
            'dept_pengaju' => 'Dept Gudang',
            'dept_penerima' => 'Dept Laser Cutting',
            'routing_text' => 'Dept Laser Cutting',
            'priority' => 'normal',
            'status' => 'Dalam antrian',
            'current_process_status' => 'Dalam antrian',
            'original_quantity_requested' => 20,
            'quantity_requested' => 20,
            'approval_pengaju' => 'Menunggu',
            'approval_penerima' => 'Menunggu',
            'target_location_id' => $this->rack->id,
            'is_final' => false,
        ], $overrides));

        WorkRequestStep::create([
            'work_request_id' => $wr->id,
            'step_number' => 1,
            'process_name' => 'Dept Laser Cutting',
            'status' => ($wr->approval_pengaju === 'Ditolak') ? 'skipped' : 'pending',
        ]);

        return $wr;
    }

    public function test_ka_pengaju_can_toggle_diterima_to_ditolak_and_back_to_diterima_without_reason_before_penerima_verifies(): void
    {
        $wr = $this->createSampleWr();

        // 1. Ka. Pengaju approves initially
        $this->actingAs($this->kaGudang)
            ->post(route('work-requests.approve-pengaju', $wr))
            ->assertRedirect();

        $wr->refresh();
        $this->assertSame('Diterima', $wr->approval_pengaju);
        $this->assertSame('Menunggu', $wr->approval_penerima);
        $this->assertFalse($wr->hasPenerimaVerified());
        $this->assertTrue($wr->canUserChangePengajuApproval($this->kaGudang));
        $this->assertContains($wr->id, WorkRequest::forUser($this->kaLaser)->pluck('id')->all());

        // 2. Ka. Pengaju changes mind: Diterima -> Ditolak (tanpa alasan)
        $this->actingAs($this->kaGudang)
            ->put(route('work-requests.update-approval-pengaju', $wr), [
                'approval_pengaju' => 'Ditolak',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $wr->refresh();
        $this->assertSame('Ditolak', $wr->approval_pengaju);
        $this->assertSame('Ditolak', $wr->approval_penerima);
        $this->assertSame('cancelled', $wr->status);
        $this->assertSame('Ditolak Pengaju', $wr->current_process_status);
        $this->assertTrue($wr->is_final);
        $this->assertSame('skipped', $wr->steps()->first()->status);

        // Hilang dari antrean Penerima (BR-06), tetapi tetap dapat diubah balik oleh Ka. Pengaju
        $this->assertNotContains($wr->id, WorkRequest::forUser($this->kaLaser)->pluck('id')->all());
        $this->assertFalse($wr->hasPenerimaVerified());
        $this->assertTrue($wr->canUserChangePengajuApproval($this->kaGudang));

        // Audit log otomatis tercatat dengan label tegas Ditolak Ka. Pengaju (bukan Penerima)
        $this->assertDatabaseHas('work_request_logs', [
            'work_request_id' => $wr->id,
            'action_type' => 'reject',
            'status_label' => 'Ditolak Ka. Pengaju',
            'operator_name' => $this->kaGudang->name,
        ]);
        $this->assertSame('Ditolak Ka. Pengaju', $wr->fresh('logs')->approval_pengaju_log?->status_label);

        // 3. Ka. Pengaju changes mind again: Ditolak -> Diterima (tanpa alasan)
        $this->actingAs($this->kaGudang)
            ->put(route('work-requests.update-approval-pengaju', $wr), [
                'approval_pengaju' => 'Diterima',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $wr->refresh();
        $this->assertSame('Diterima', $wr->approval_pengaju);
        $this->assertSame('Menunggu', $wr->approval_penerima);
        $this->assertSame('Dalam antrian', $wr->status);
        $this->assertSame('Dalam antrian', $wr->current_process_status);
        $this->assertFalse($wr->is_final);
        $this->assertSame('pending', $wr->steps()->first()->status);
        $this->assertContains($wr->id, WorkRequest::forUser($this->kaLaser)->pluck('id')->all());
        $this->assertSame('Disetujui Ka. Pengaju', $wr->fresh('logs')->approval_pengaju_log?->status_label);
    }

    public function test_ka_pengaju_can_reject_from_menunggu_revert_to_menunggu_and_rejects_invalid_or_noop_requests(): void
    {
        $wr = $this->createSampleWr();

        // Tolak awal dari Menunggu via updateApprovalPengaju (tanpa alasan)
        $this->actingAs($this->kaGudang)
            ->putJson(route('work-requests.update-approval-pengaju', $wr), [
                'approval_pengaju' => 'Ditolak',
            ])
            ->assertOk()
            ->assertJson(['success' => true, 'approval_pengaju' => 'Ditolak']);

        // No-op: submit status sama (Ditolak -> Ditolak) ditolak 422
        $this->actingAs($this->kaGudang)
            ->putJson(route('work-requests.update-approval-pengaju', $wr), [
                'approval_pengaju' => 'Ditolak',
            ])
            ->assertStatus(422)
            ->assertJson(['success' => false]);

        // Status tidak valid ditolak validasi 422
        $this->actingAs($this->kaGudang)
            ->putJson(route('work-requests.update-approval-pengaju', $wr), [
                'approval_pengaju' => 'InvalidStatus',
            ])
            ->assertStatus(422);

        // Kembalikan ke Menunggu -> approval_pengaju_log harus null (tidak menampilkan log lama)
        $this->actingAs($this->kaGudang)
            ->putJson(route('work-requests.update-approval-pengaju', $wr), [
                'approval_pengaju' => 'Menunggu',
            ])
            ->assertOk()
            ->assertJson(['success' => true, 'approval_pengaju' => 'Menunggu']);

        $wr->refresh();
        $this->assertSame('Menunggu', $wr->approval_pengaju);
        $this->assertSame('Menunggu', $wr->approval_penerima);
        $this->assertFalse($wr->is_final);
        $this->assertNull($wr->fresh('logs')->approval_pengaju_log);
    }

    public function test_pengaju_change_access_is_permanently_locked_after_penerima_approves(): void
    {
        $wr = $this->createSampleWr([
            'approval_pengaju' => 'Diterima',
            'approval_penerima' => 'Menunggu',
        ]);

        $this->assertFalse($wr->hasPenerimaVerified());
        $this->assertTrue($wr->canUserChangePengajuApproval($this->kaGudang));

        // Ka. Penerima memverifikasi & menugaskan operator
        $this->actingAs($this->kaLaser)
            ->post(route('work-requests.approve-penerima', $wr), [
                'operator_name' => 'Operator Laser 1',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $wr->refresh();
        $this->assertSame('Diterima', $wr->approval_penerima);
        $this->assertTrue($wr->hasPenerimaVerified());
        $this->assertFalse($wr->canUserChangePengajuApproval($this->kaGudang));
        $this->assertFalse($wr->canUserChangePengajuApproval($this->admin));

        // Upaya Ka. Pengaju mengubah approval pasca verifikasi Penerima wajib ditolak (403)
        $this->actingAs($this->kaGudang)
            ->putJson(route('work-requests.update-approval-pengaju', $wr), [
                'approval_pengaju' => 'Ditolak',
            ])
            ->assertStatus(403)
            ->assertJson(['success' => false]);

        // Bahkan Admin tidak boleh bypass lewat endpoint ini setelah diverifikasi Penerima
        $this->actingAs($this->admin)
            ->putJson(route('work-requests.update-approval-pengaju', $wr), [
                'approval_pengaju' => 'Ditolak',
            ])
            ->assertStatus(403);

        $wr->refresh();
        $this->assertSame('Diterima', $wr->approval_pengaju);
        $this->assertSame('Diterima', $wr->approval_penerima);
    }

    public function test_pengaju_change_access_is_permanently_locked_after_penerima_rejects(): void
    {
        $wr = $this->createSampleWr([
            'approval_pengaju' => 'Diterima',
            'approval_penerima' => 'Menunggu',
        ]);

        // Ka. Penerima menolak tiket
        $this->actingAs($this->kaLaser)
            ->post(route('work-requests.reject', $wr), [
                'reject_side' => 'penerima',
                'reason' => 'Mesin laser sedang maintenance',
            ])
            ->assertRedirect();

        $wr->refresh();
        $this->assertSame('Diterima', $wr->approval_pengaju);
        $this->assertSame('Ditolak', $wr->approval_penerima);
        $this->assertSame('Ditolak Penerima', $wr->current_process_status);
        $this->assertTrue($wr->is_final);
        $this->assertTrue($wr->hasPenerimaVerified());
        $this->assertFalse($wr->canUserChangePengajuApproval($this->kaGudang));

        // Ka. Pengaju dilarang mengubah/membuka kembali tiket yang sudah ditolak Penerima
        $this->actingAs($this->kaGudang)
            ->putJson(route('work-requests.update-approval-pengaju', $wr), [
                'approval_pengaju' => 'Ditolak',
            ])
            ->assertStatus(403);

        $this->actingAs($this->kaGudang)
            ->putJson(route('work-requests.update-approval-pengaju', $wr), [
                'approval_pengaju' => 'Menunggu',
            ])
            ->assertStatus(403);

        $wr->refresh();
        $this->assertSame('Diterima', $wr->approval_pengaju);
        $this->assertSame('Ditolak', $wr->approval_penerima);
        $this->assertSame('Ditolak Penerima', $wr->current_process_status);
    }

    public function test_race_condition_and_authorization_guards_block_unauthorized_and_stale_actions(): void
    {
        $wr = $this->createSampleWr([
            'approval_pengaju' => 'Diterima',
            'approval_penerima' => 'Menunggu',
        ]);

        // 1. Operator gudang tanpa hak approval dilarang mengubah approval Ka. Pengaju
        $this->actingAs($this->opGudang)
            ->putJson(route('work-requests.update-approval-pengaju', $wr), [
                'approval_pengaju' => 'Ditolak',
            ])
            ->assertStatus(403);

        // 2. Ka. Penerima (Dept Laser) dilarang mengubah approval Ka. Pengaju (Dept Gudang)
        $this->actingAs($this->kaLaser)
            ->putJson(route('work-requests.update-approval-pengaju', $wr), [
                'approval_pengaju' => 'Ditolak',
            ])
            ->assertStatus(403);

        // 3. Simulasi race condition: Ka. Pengaju baru saja mengubah ke Ditolak, lalu Ka. Penerima telat submit approvePenerima
        $this->actingAs($this->kaGudang)
            ->putJson(route('work-requests.update-approval-pengaju', $wr), [
                'approval_pengaju' => 'Ditolak',
            ])
            ->assertOk();

        $this->actingAs($this->kaLaser)
            ->post(route('work-requests.approve-penerima', $wr), [
                'operator_name' => 'Operator Telat',
            ])
            ->assertRedirect()
            ->assertSessionHas('error');

        $wr->refresh();
        $this->assertSame('Ditolak', $wr->approval_pengaju);
        $this->assertSame('Ditolak Pengaju', $wr->current_process_status);
        $this->assertNull($wr->assigned_operator_name);
    }

    public function test_ui_renders_toggle_buttons_before_penerima_verification_and_hides_them_after(): void
    {
        $wr = $this->createSampleWr([
            'approval_pengaju' => 'Diterima',
            'approval_penerima' => 'Menunggu',
        ]);
        $updateUrl = route('work-requests.update-approval-pengaju', $wr);

        // 1. Sebelum diverifikasi Penerima: /work-requests & /work-requests/{id} menampilkan tombol ubah ke Tolak & zero dead JS
        $resIndex = $this->actingAs($this->kaGudang)->get(route('work-requests.index'));
        $resIndex->assertOk();
        $resIndex->assertSee($updateUrl, false);
        $resIndex->assertSee('submitPengajuApproval', false);
        $resIndex->assertDontSee('handlePengajuAction(', false);
        $resIndex->assertDontSee('handlePenerimaAction(', false);

        $resShow = $this->actingAs($this->kaGudang)->get(route('work-requests.show', $wr));
        $resShow->assertOk();
        $resShow->assertSee('Ubah ke Tolak');
        $resShow->assertSee($updateUrl, false);

        // 2. Saat Ditolak Pengaju (belum diverifikasi Penerima): tombol ubah balik ke Setujui tampil
        $this->actingAs($this->kaGudang)
            ->put(route('work-requests.update-approval-pengaju', $wr), ['approval_pengaju' => 'Ditolak'])
            ->assertRedirect();

        $resIndexRejected = $this->actingAs($this->kaGudang)->get(route('work-requests.index', ['status' => 'ditolak']));
        $resIndexRejected->assertOk();
        $resIndexRejected->assertSee($updateUrl, false);

        $resShowRejected = $this->actingAs($this->kaGudang)->get(route('work-requests.show', $wr));
        $resShowRejected->assertOk();
        $resShowRejected->assertSee('Ubah ke Setujui');

        // 3. Kembalikan ke Diterima lalu diverifikasi Ka. Penerima -> tombol ubah hilang & terkunci
        $this->actingAs($this->kaGudang)
            ->put(route('work-requests.update-approval-pengaju', $wr), ['approval_pengaju' => 'Diterima'])
            ->assertRedirect();
        $this->actingAs($this->kaLaser)
            ->post(route('work-requests.approve-penerima', $wr), ['operator_name' => 'Op Laser'])
            ->assertRedirect();

        $resIndexLocked = $this->actingAs($this->kaGudang)->get(route('work-requests.index'));
        $resIndexLocked->assertOk();
        $resIndexLocked->assertDontSee($updateUrl, false);

        $resShowLocked = $this->actingAs($this->kaGudang)->get(route('work-requests.show', $wr));
        $resShowLocked->assertOk();
        $resShowLocked->assertDontSee('Ubah ke Tolak');
        $resShowLocked->assertDontSee('Ubah ke Setujui');
        $resShowLocked->assertSee('Terkunci');
    }
}

<?php

namespace Tests\Feature;

use App\Models\Component;
use App\Models\Department;
use App\Models\User;
use App\Models\WorkRequest;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class WorkRequestRequesterFilterTest extends TestCase
{
    protected User $gudangUserA;
    protected User $gudangUserB;
    protected User $mesinUser;
    protected Department $deptGudang;
    protected Department $deptUnp;
    protected Component $component;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createMinimalSchema();

        Permission::firstOrCreate(['name' => 'work-request.view', 'guard_name' => 'web']);
        $roleGudang = Role::firstOrCreate(['name' => 'staff_gudang', 'guard_name' => 'web']);
        $roleGudang->givePermissionTo('work-request.view');

        $roleMesin = Role::firstOrCreate(['name' => 'operator_mesin', 'guard_name' => 'web']);
        $roleMesin->givePermissionTo('work-request.view');

        $this->deptGudang = Department::create([
            'code' => '11',
            'name' => 'Dept Gudang',
            'alias' => 'Gudang',
            'is_active' => true,
        ]);

        $this->deptUnp = Department::create([
            'code' => '3',
            'name' => 'Dept UNP',
            'alias' => 'Bending UNP',
            'is_active' => true,
        ]);

        $this->gudangUserA = User::factory()->create([
            'name' => 'Budi Gudang',
            'work_area' => 'gudang',
            'department_id' => $this->deptGudang->id,
            'department' => 'Dept Gudang',
        ]);
        $this->gudangUserA->assignRole($roleGudang);

        $this->gudangUserB = User::factory()->create([
            'name' => 'Siti Gudang',
            'work_area' => 'gudang',
            'department_id' => $this->deptGudang->id,
            'department' => 'Dept Gudang',
        ]);
        $this->gudangUserB->assignRole($roleGudang);

        $this->mesinUser = User::factory()->create([
            'name' => 'Andi Mesin',
            'work_area' => 'mesin_center',
            'department_id' => $this->deptUnp->id,
            'department' => 'Dept UNP',
        ]);
        $this->mesinUser->assignRole($roleMesin);

        $this->component = Component::create([
            'part_number' => 'PART-REQ-01',
            'name' => 'Bracket Test',
            'uom' => 'PCS',
            'source' => 'master',
        ]);
    }

    private function createMinimalSchema(): void
    {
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
            $table->primary(['role_id', 'model_id', 'model_type']);
        });

        Schema::create('model_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
            $table->primary(['permission_id', 'model_id', 'model_type']);
        });

        Schema::create('role_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->unsignedBigInteger('role_id');
            $table->primary(['permission_id', 'role_id']);
        });

        Schema::create('departments', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('name');
            $table->string('alias')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('username')->unique();
            $table->string('email')->nullable();
            $table->string('work_area')->default('gudang');
            $table->string('password');
            $table->string('role')->nullable();
            $table->unsignedBigInteger('department_id')->nullable();
            $table->string('department')->nullable();
            $table->boolean('is_active')->default(true);
            $table->rememberToken();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('component_categories', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('name');
            $table->integer('order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->timestamps();
        });

        Schema::create('components', function (Blueprint $table) {
            $table->id();
            $table->string('part_number')->unique();
            $table->string('name');
            $table->string('uom')->default('PCS');
            $table->string('category')->nullable();
            $table->string('source')->default('master');
            $table->string('dimension_formatted')->nullable();
            $table->string('specification')->nullable();
            $table->string('photo_path')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('locations', function (Blueprint $table) {
            $table->id();
            $table->string('rack_code')->nullable();
            $table->string('rack_number')->nullable();
            $table->string('storage_type')->default('rack');
            $table->timestamps();
        });

        Schema::create('work_requests', function (Blueprint $table) {
            $table->id();
            $table->string('wri_number')->unique();
            $table->unsignedBigInteger('component_id')->nullable();
            $table->unsignedBigInteger('requested_by_user_id')->nullable();
            $table->unsignedBigInteger('target_location_id')->nullable();
            $table->string('target_specific_location_code')->nullable();
            $table->string('dept_pengaju')->nullable();
            $table->string('dept_penerima')->nullable();
            $table->string('routing_text')->nullable();
            $table->string('priority')->default('normal');
            $table->decimal('quantity_requested', 12, 2)->default(1);
            $table->decimal('original_quantity_requested', 12, 2)->default(1);
            $table->decimal('quantity_produced', 12, 2)->default(0);
            $table->decimal('quantity_received', 12, 2)->default(0);
            $table->decimal('quantity_defect', 12, 2)->default(0);
            $table->decimal('current_batch_qty', 12, 2)->default(0);
            $table->string('approval_pengaju')->default('Diterima');
            $table->string('approval_penerima')->default('Menunggu');
            $table->string('assigned_operator_name')->nullable();
            $table->string('status')->default('Dalam antrian');
            $table->string('current_process_status')->nullable();
            $table->text('notes')->nullable();
            $table->string('spk_reference')->nullable();
            $table->integer('print_count')->default(0);
            $table->boolean('is_final')->default(false);
            $table->timestamps();
        });

        Schema::create('work_request_steps', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('work_request_id');
            $table->integer('step_number');
            $table->string('process_name');
            $table->string('operator_name')->nullable();
            $table->string('status')->default('pending');
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('work_request_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('work_request_id');
            $table->string('action_type')->nullable();
            $table->string('status_label')->nullable();
            $table->decimal('quantity', 12, 2)->default(0);
            $table->decimal('quantity_accumulated', 12, 2)->default(0);
            $table->string('operator_name')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function test_gudang_user_sees_requester_names_and_can_filter_by_me_or_other_gudang_user(): void
    {
        WorkRequest::create([
            'wri_number' => 'WRI-GUDANG-A',
            'component_id' => $this->component->id,
            'requested_by_user_id' => $this->gudangUserA->id,
            'dept_pengaju' => 'Dept Gudang',
            'dept_penerima' => 'Dept UNP',
            'quantity_requested' => 5,
            'original_quantity_requested' => 5,
        ]);

        WorkRequest::create([
            'wri_number' => 'WRI-GUDANG-B',
            'component_id' => $this->component->id,
            'requested_by_user_id' => $this->gudangUserB->id,
            'dept_pengaju' => 'Dept Gudang',
            'dept_penerima' => 'Dept UNP',
            'quantity_requested' => 10,
            'original_quantity_requested' => 10,
        ]);

        // 1. Default view shows both WRs + both requester names + Pengajuan Saya dropdown
        $resAll = $this->actingAs($this->gudangUserA)->get('/work-requests');
        $resAll->assertStatus(200);
        $resAll->assertSee('WRI-GUDANG-A');
        $resAll->assertSee('WRI-GUDANG-B');
        $resAll->assertSee('Budi Gudang');
        $resAll->assertSee('Siti Gudang');
        $resAll->assertSee('Pengajuan Saya (Budi Gudang)');
        $resAll->assertDontSee('<option value="' . $this->mesinUser->id . '"', false);

        // 2. Filter requester=me shows only Budi Gudang's WR
        $resMe = $this->actingAs($this->gudangUserA)->get('/work-requests?requester=me');
        $resMe->assertStatus(200);
        $resMe->assertSee('WRI-GUDANG-A');
        $resMe->assertDontSee('WRI-GUDANG-B');

        // 3. Filter requester=<id of Siti> shows only Siti Gudang's WR
        $resOther = $this->actingAs($this->gudangUserA)->get('/work-requests?requester=' . $this->gudangUserB->id);
        $resOther->assertStatus(200);
        $resOther->assertSee('WRI-GUDANG-B');
        $resOther->assertDontSee('WRI-GUDANG-A');

        // 4. Non-gudang mesin user does NOT see the Gudang requester dropdown
        $resMesin = $this->actingAs($this->mesinUser)->get('/work-requests');
        $resMesin->assertStatus(200);
        $resMesin->assertDontSee('Semua Pengaju');
    }
}

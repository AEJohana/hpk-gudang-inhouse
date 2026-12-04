<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\User;
use App\Models\WorkRequest;
use App\Models\WorkRequestStep;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DepartmentManagementTest extends TestCase
{
    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createMinimalSchema();

        Role::firstOrCreate(['name' => 'admin_gudang', 'guard_name' => 'web']);
        $this->admin = User::factory()->create(['role' => 'admin_gudang']);
        $this->admin->assignRole('admin_gudang');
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

        Schema::create('work_requests', function (Blueprint $table) {
            $table->id();
            $table->string('wri_number')->unique();
            $table->unsignedBigInteger('component_id')->nullable();
            $table->unsignedBigInteger('requested_by')->nullable();
            $table->string('dept_pengaju')->nullable();
            $table->string('dept_penerima')->nullable();
            $table->string('routing_text')->nullable();
            $table->string('status')->default('Dalam antrian');
            $table->boolean('is_final')->default(false);
            $table->timestamps();
        });

        Schema::create('work_request_steps', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('work_request_id');
            $table->integer('step_number');
            $table->string('process_name');
            $table->string('status')->default('pending');
            $table->timestamps();
        });

        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('user_name')->nullable();
            $table->string('user_role')->nullable();
            $table->string('module')->nullable();
            $table->string('action')->nullable();
            $table->string('subject_type')->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->text('description')->nullable();
            $table->text('properties')->nullable();
            $table->string('ip_address')->nullable();
            $table->string('user_agent')->nullable();
            $table->timestamps();
        });
    }

    public function test_admin_can_create_department_with_auto_dept_prefix(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.departments.store'), [
                'code' => '16',
                'name' => 'Laser UNP',
                'alias' => 'Laser Cutting UNP',
                'is_active' => '1',
            ])
            ->assertRedirect(route('admin.departments.index'));

        $this->assertDatabaseHas('departments', [
            'code' => '16',
            'name' => 'Dept Laser UNP',
            'alias' => 'Laser Cutting UNP',
            'is_active' => 1,
        ]);
    }

    public function test_renaming_department_syncs_users_and_active_wr_only_while_preserving_completed_history(): void
    {
        $dept = Department::create([
            'code' => '3',
            'name' => 'Dept UNP',
            'alias' => 'Bending UNP',
            'is_active' => true,
        ]);

        $operator = User::factory()->create([
            'department_id' => $dept->id,
            'department' => 'Dept UNP',
        ]);

        $activeWr = WorkRequest::create([
            'wri_number' => 'WRI-ACTIVE-01',
            'dept_pengaju' => 'Dept Gudang',
            'dept_penerima' => 'Dept UNP',
            'routing_text' => 'Dept UNP -> Dept Welding',
            'is_final' => false,
        ]);

        WorkRequestStep::create([
            'work_request_id' => $activeWr->id,
            'step_number' => 1,
            'process_name' => 'Dept UNP',
            'status' => 'pending',
        ]);

        $completedWr = WorkRequest::create([
            'wri_number' => 'WRI-DONE-01',
            'dept_pengaju' => 'Dept Gudang',
            'dept_penerima' => 'Dept UNP',
            'routing_text' => 'Dept UNP',
            'is_final' => true,
        ]);

        WorkRequestStep::create([
            'work_request_id' => $completedWr->id,
            'step_number' => 1,
            'process_name' => 'Dept UNP',
            'status' => 'completed',
        ]);

        $this->actingAs($this->admin)
            ->put(route('admin.departments.update', $dept), [
                'name' => 'Dept Laser UNP',
                'alias' => 'Laser UNP',
                'is_active' => '1',
            ])
            ->assertRedirect(route('admin.departments.index'));

        // Department & User synced
        $this->assertDatabaseHas('departments', [
            'id' => $dept->id,
            'code' => '3',
            'name' => 'Dept Laser UNP',
            'alias' => 'Laser UNP',
        ]);
        $this->assertDatabaseHas('users', [
            'id' => $operator->id,
            'department' => 'Dept Laser UNP',
        ]);

        // Active WR & its step synced
        $this->assertDatabaseHas('work_requests', [
            'id' => $activeWr->id,
            'dept_penerima' => 'Dept Laser UNP',
            'routing_text' => 'Dept Laser UNP -> Dept Welding',
        ]);
        $this->assertDatabaseHas('work_request_steps', [
            'work_request_id' => $activeWr->id,
            'process_name' => 'Dept Laser UNP',
        ]);

        // Completed WR & its step preserved intact
        $this->assertDatabaseHas('work_requests', [
            'id' => $completedWr->id,
            'dept_penerima' => 'Dept UNP',
            'routing_text' => 'Dept UNP',
        ]);
        $this->assertDatabaseHas('work_request_steps', [
            'work_request_id' => $completedWr->id,
            'process_name' => 'Dept UNP',
        ]);
    }

    public function test_system_gudang_is_protected_and_used_department_cannot_be_deleted(): void
    {
        $gudang = Department::create([
            'code' => '11',
            'name' => 'Dept Gudang',
            'alias' => 'Gudang & Logistik',
            'is_active' => true,
        ]);

        $this->actingAs($this->admin)
            ->post(route('admin.departments.toggle-status', $gudang))
            ->assertSessionHas('error');

        $this->actingAs($this->admin)
            ->delete(route('admin.departments.destroy', $gudang))
            ->assertSessionHas('error');

        $machine = Department::create([
            'code' => '4',
            'name' => 'Dept Bending',
            'alias' => 'Bending',
            'is_active' => true,
        ]);

        WorkRequest::create([
            'wri_number' => 'WRI-HIST-01',
            'dept_pengaju' => 'Dept Gudang',
            'dept_penerima' => 'Dept Bending',
            'is_final' => true,
        ]);

        // Cannot delete because WR history exists
        $this->actingAs($this->admin)
            ->delete(route('admin.departments.destroy', $machine))
            ->assertSessionHas('error');
        $this->assertDatabaseHas('departments', ['id' => $machine->id]);

        // Can deactivate instead
        $this->actingAs($this->admin)
            ->post(route('admin.departments.toggle-status', $machine))
            ->assertSessionHas('success');
        $this->assertDatabaseHas('departments', [
            'id' => $machine->id,
            'is_active' => 0,
        ]);
    }
}

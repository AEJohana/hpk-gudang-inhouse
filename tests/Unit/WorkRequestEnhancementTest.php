<?php

namespace Tests\Unit;

use App\Http\Controllers\WorkRequestController;
use App\Models\Component;
use App\Models\ComponentCategory;
use App\Models\Department;
use App\Models\User;
use App\Models\WorkRequest;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class WorkRequestEnhancementTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('departments', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('username')->nullable()->unique();
            $table->string('email')->nullable();
            $table->string('password');
            $table->string('role')->default('staff');
            $table->string('department')->nullable();
            $table->unsignedBigInteger('department_id')->nullable();
            $table->string('work_area')->nullable();
            $table->boolean('can_access_all_departments')->default(false);
            $table->boolean('is_active')->default(true);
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

        Schema::create('component_categories', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('name');
            $table->integer('order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('components', function (Blueprint $table) {
            $table->id();
            $table->string('part_number')->unique();
            $table->string('name');
            $table->string('category')->nullable();
            $table->string('uom')->default('PCS');
            $table->boolean('is_active')->default(true);
            $table->string('source', 20)->default('master');
            $table->timestamps();
        });

        Schema::create('work_requests', function (Blueprint $table) {
            $table->id();
            $table->string('wri_number')->unique();
            $table->unsignedBigInteger('component_id');
            $table->unsignedBigInteger('requested_by_user_id');
            $table->string('dept_pengaju')->nullable();
            $table->string('dept_penerima')->nullable();
            $table->string('routing_text')->nullable();
            $table->string('approval_pengaju')->default('Menunggu');
            $table->string('approval_penerima')->default('Menunggu');
            $table->decimal('original_quantity_requested', 12, 2)->default(0);
            $table->decimal('quantity_requested', 12, 2)->default(0);
            $table->decimal('quantity_produced', 12, 2)->default(0);
            $table->decimal('quantity_received', 12, 2)->default(0);
            $table->decimal('quantity_defect', 12, 2)->default(0);
            $table->boolean('is_final')->default(false);
            $table->string('status')->default('Dalam antrian');
            $table->string('priority')->default('normal');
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
    }

    public function test_can_user_edit_quantity_rules_before_and_after_receiver_approval(): void
    {
        $gudangDept = Department::create(['code' => '11', 'name' => 'Dept Gudang']);
        $laserDept = Department::create(['code' => '1', 'name' => 'Dept Laser Cutting']);

        $pengaju = User::create([
            'name' => 'User Gudang',
            'username' => 'gudang_op',
            'password' => bcrypt('secret'),
            'role' => 'operator',
            'department' => 'Dept Gudang',
            'department_id' => $gudangDept->id,
            'work_area' => 'gudang',
        ]);

        $mesinUser = User::create([
            'name' => 'Operator Laser',
            'username' => 'laser_op',
            'password' => bcrypt('secret'),
            'role' => 'operator',
            'department' => 'Dept Laser Cutting',
            'department_id' => $laserDept->id,
            'work_area' => 'mesin',
        ]);

        $comp = Component::create([
            'part_number' => 'PART-001',
            'name' => 'Bracket Test',
            'category' => 'subframe',
            'uom' => 'PCS',
        ]);

        $wr = WorkRequest::create([
            'wri_number' => 'WRI-202612-0001',
            'component_id' => $comp->id,
            'requested_by_user_id' => $pengaju->id,
            'dept_pengaju' => 'Dept Gudang',
            'dept_penerima' => 'Dept Laser Cutting',
            'approval_pengaju' => 'Diterima', // Sudah di-approve pengaju
            'approval_penerima' => 'Menunggu', // Belum di-approve penerima
            'original_quantity_requested' => 10,
            'quantity_requested' => 10,
        ]);

        // Pengaju masih boleh edit meski approval_pengaju sudah Diterima, selama approval_penerima Menunggu
        $this->assertTrue($wr->canUserEditQuantity($pengaju));
        // Operator mesin penerima tidak boleh edit qty pengaju
        $this->assertFalse($wr->canUserEditQuantity($mesinUser));

        // Setelah penerima approve -> tidak boleh edit qty lagi
        $wr->update(['approval_penerima' => 'Diterima']);
        $this->assertFalse($wr->canUserEditQuantity($pengaju));
    }

    public function test_update_quantity_requires_reason_and_updates_qty_with_log(): void
    {
        $gudangDept = Department::create(['code' => '11', 'name' => 'Dept Gudang']);
        $pengaju = User::create([
            'name' => 'User Gudang',
            'username' => 'gudang_op2',
            'password' => bcrypt('secret'),
            'role' => 'operator',
            'department' => 'Dept Gudang',
            'department_id' => $gudangDept->id,
            'work_area' => 'gudang',
        ]);
        $this->actingAs($pengaju);

        $comp = Component::create([
            'part_number' => 'PART-002',
            'name' => 'Plat Baja',
            'category' => 'subframe',
            'uom' => 'PCS',
        ]);

        $wr = WorkRequest::create([
            'wri_number' => 'WRI-202612-0002',
            'component_id' => $comp->id,
            'requested_by_user_id' => $pengaju->id,
            'dept_pengaju' => 'Dept Gudang',
            'dept_penerima' => 'Dept Laser Cutting',
            'approval_pengaju' => 'Diterima',
            'approval_penerima' => 'Menunggu',
            'original_quantity_requested' => 15,
            'quantity_requested' => 15,
        ]);

        $controller = new WorkRequestController();

        // Tanpa alasan -> harus gagal validasi
        $badReq = Request::create("/work-requests/{$wr->id}/quantity", 'PUT', [
            'quantity_requested' => 25,
        ]);
        try {
            $controller->updateQuantity($badReq, $wr);
            $this->fail('Expected ValidationException when reason is missing.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('reason', $e->errors());
        }

        // Dengan alasan -> sukses & tercatat di log
        $goodReq = Request::create("/work-requests/{$wr->id}/quantity", 'PUT', [
            'quantity_requested' => 25,
            'reason' => 'Revisi kebutuhan SPK terbaru',
        ]);
        $goodReq->headers->set('Accept', 'application/json');
        $response = $controller->updateQuantity($goodReq, $wr);

        $this->assertEquals(200, $response->getStatusCode());
        $this->assertDatabaseHas('work_requests', [
            'id' => $wr->id,
            'quantity_requested' => 25,
            'original_quantity_requested' => 25,
        ]);
        $this->assertDatabaseHas('work_request_logs', [
            'work_request_id' => $wr->id,
            'action_type' => 'quantity_update',
            'quantity' => 25,
        ]);
    }
}

<?php

namespace Tests\Feature;

use App\Models\Component;
use App\Models\ConsignedComponent;
use App\Models\ConsignedComponentPickup;
use App\Models\CycleCount;
use App\Models\Department;
use App\Models\Disposal;
use App\Models\Ecr;
use App\Models\Location;
use App\Models\QrRequest;
use App\Models\Transaction;
use App\Models\User;
use App\Models\WorkRequest;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class QrRequestSoftDeletedUserTest extends TestCase
{
    protected User $admin;
    protected User $deletedUser;
    protected Component $component;

    protected function setUp(): void
    {
        parent::setUp();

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
            $table->string('phone')->nullable();
            $table->string('password');
            $table->string('work_area')->nullable();
            $table->string('department')->nullable();
            $table->unsignedBigInteger('department_id')->nullable();
            $table->boolean('can_access_all_departments')->default(false);
            $table->boolean('is_active')->default(true);
            $table->rememberToken();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('locations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('warehouse_id')->nullable();
            $table->unsignedBigInteger('zone_id')->nullable();
            $table->string('zone_code')->nullable();
            $table->string('rack_code')->nullable();
            $table->string('code')->nullable();
            $table->string('name')->nullable();
            $table->timestamps();
        });

        Schema::create('components', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('part_number')->nullable();
            $table->string('uom')->default('PCS');
            $table->string('category')->nullable();
            $table->unsignedBigInteger('default_location_id')->nullable();
            $table->string('default_shelf_level')->nullable();
            $table->string('default_slot_number')->nullable();
            $table->string('image_path')->nullable();
            $table->boolean('is_active')->default(true);
            $table->string('source')->default('master');
            $table->timestamps();
        });

        Schema::create('qr_requests', function (Blueprint $table) {
            $table->id();
            $table->string('request_number');
            $table->unsignedBigInteger('component_id');
            $table->unsignedBigInteger('requested_by');
            $table->string('label_type')->default('card');
            $table->integer('print_qty')->default(1);
            $table->text('notes')->nullable();
            $table->string('status')->default('pending');
            $table->timestamp('printed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('transactions', function (Blueprint $table) {
            $table->id();
            $table->string('transaction_number');
            $table->string('type');
            $table->unsignedBigInteger('user_id');
            $table->date('transaction_date')->nullable();
            $table->timestamps();
        });

        Schema::create('work_requests', function (Blueprint $table) {
            $table->id();
            $table->string('wri_number');
            $table->unsignedBigInteger('component_id')->nullable();
            $table->unsignedBigInteger('requested_by_user_id')->nullable();
            $table->unsignedBigInteger('received_by_user_id')->nullable();
            $table->string('status')->default('Dalam antrian');
            $table->timestamps();
        });

        Schema::create('disposals', function (Blueprint $table) {
            $table->id();
            $table->string('disposal_number');
            $table->string('disposal_type')->default('scrap_iron');
            $table->text('reason')->nullable();
            $table->string('status')->default('submitted');
            $table->unsignedBigInteger('requested_by');
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamps();
        });

        Schema::create('ecrs', function (Blueprint $table) {
            $table->id();
            $table->string('ecr_number');
            $table->unsignedBigInteger('component_id');
            $table->string('title');
            $table->string('revision_type')->default('spec_change');
            $table->string('status')->default('submitted');
            $table->unsignedBigInteger('requested_by');
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamps();
        });

        Schema::create('cycle_counts', function (Blueprint $table) {
            $table->id();
            $table->string('count_number');
            $table->string('zone_target')->default('A');
            $table->date('count_date');
            $table->string('status')->default('in_progress');
            $table->unsignedBigInteger('conducted_by');
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamps();
        });

        Schema::create('consigned_components', function (Blueprint $table) {
            $table->id();
            $table->string('component_name');
            $table->decimal('initial_quantity', 12, 2)->default(1);
            $table->decimal('remaining_quantity', 12, 2)->default(1);
            $table->string('uom')->default('PCS');
            $table->string('depositor_name')->default('Vendor');
            $table->date('deposited_at');
            $table->string('status')->default('stored');
            $table->unsignedBigInteger('created_by');
            $table->timestamps();
        });

        Schema::create('consigned_component_pickups', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('consigned_component_id');
            $table->decimal('quantity_taken', 12, 2)->default(1);
            $table->string('picker_name')->default('Staff');
            $table->timestamp('picked_up_at')->nullable();
            $table->unsignedBigInteger('recorded_by');
            $table->timestamps();
        });

        $role = Role::create(['name' => 'admin_gudang', 'guard_name' => 'web']);
        foreach (['label-qr.view', 'label-qr.create', 'label-qr.print'] as $permName) {
            $perm = Permission::create(['name' => $permName, 'guard_name' => 'web']);
            $role->givePermissionTo($perm);
        }

        $dept = Department::create(['code' => '11', 'name' => 'Dept Gudang']);

        $this->admin = User::create([
            'name' => 'Admin Aktif',
            'username' => 'admin_aktif',
            'password' => bcrypt('password'),
            'department_id' => $dept->id,
            'department' => $dept->name,
            'work_area' => 'gudang',
            'can_access_all_departments' => true,
            'is_active' => true,
        ]);
        $this->admin->assignRole($role);

        $this->deletedUser = User::create([
            'name' => 'Budi Santoso',
            'username' => 'budi_lama',
            'password' => bcrypt('password'),
            'department_id' => $dept->id,
            'department' => $dept->name,
            'work_area' => 'gudang',
            'is_active' => false,
        ]);
        $this->deletedUser->delete();

        $loc = Location::create(['zone_code' => '1', 'rack_code' => 'R1', 'code' => '1-R1']);
        $this->component = Component::create([
            'part_number' => 'HPK-TEST-001',
            'name' => 'BRACKET HYDRAULIC TEST',
            'default_location_id' => $loc->id,
            'source' => 'master',
        ]);
    }

    public function test_qr_requests_printed_and_all_tabs_render_with_soft_deleted_requester(): void
    {
        $this->withoutExceptionHandling();

        QrRequest::create([
            'request_number' => 'QR-REQ-202611-0001A',
            'component_id' => $this->component->id,
            'label_type' => 'rack',
            'print_qty' => 2,
            'status' => 'printed',
            'requested_by' => $this->deletedUser->id,
            'printed_at' => now(),
        ]);

        QrRequest::create([
            'request_number' => 'QR-REQ-202611-0002B',
            'component_id' => $this->component->id,
            'label_type' => 'card',
            'print_qty' => 5,
            'status' => 'pending',
            'requested_by' => $this->admin->id,
        ]);

        $this->actingAs($this->admin)
            ->get(route('qr-requests.index', ['status' => 'printed']))
            ->assertOk()
            ->assertSee('QR-REQ-202611-0001A')
            ->assertSee('Budi Santoso');

        $this->actingAs($this->admin)
            ->get(route('qr-requests.index', ['status' => 'all']))
            ->assertOk()
            ->assertSee('QR-REQ-202611-0001A')
            ->assertSee('QR-REQ-202611-0002B')
            ->assertSee('Budi Santoso')
            ->assertSee('Admin Aktif');

        $this->actingAs($this->admin)
            ->get(route('qr-requests.index', ['status' => 'all', '_live' => 1]))
            ->assertOk()
            ->assertSee('Budi Santoso');
    }

    public function test_qr_requests_render_gracefully_when_requester_record_is_completely_missing(): void
    {
        $this->withoutExceptionHandling();

        QrRequest::create([
            'request_number' => 'QR-REQ-ORPHAN-999',
            'component_id' => $this->component->id,
            'label_type' => 'card',
            'print_qty' => 1,
            'status' => 'printed',
            'requested_by' => 999999,
            'printed_at' => now(),
        ]);

        $this->actingAs($this->admin)
            ->get(route('qr-requests.index', ['status' => 'printed']))
            ->assertOk()
            ->assertSee('QR-REQ-ORPHAN-999')
            ->assertSee('User Dihapus');
    }

    public function test_historical_models_resolve_soft_deleted_users_across_modules(): void
    {
        $tx = Transaction::create([
            'transaction_number' => 'TRX-HIST-001',
            'type' => 'inbound',
            'user_id' => $this->deletedUser->id,
            'transaction_date' => now(),
        ]);

        $wr = WorkRequest::create([
            'wri_number' => 'WRI-HIST-001',
            'component_id' => $this->component->id,
            'requested_by_user_id' => $this->deletedUser->id,
            'received_by_user_id' => $this->deletedUser->id,
            'status' => 'Sudah Diambil',
        ]);

        $disposal = Disposal::create([
            'disposal_number' => 'DSP-HIST-001',
            'disposal_type' => 'scrap_iron',
            'reason' => 'Scrap lama',
            'status' => 'completed',
            'requested_by' => $this->deletedUser->id,
            'approved_by' => $this->deletedUser->id,
        ]);

        $ecr = Ecr::create([
            'ecr_number' => 'ECR-HIST-001',
            'component_id' => $this->component->id,
            'title' => 'Revisi dimensi',
            'revision_type' => 'spec_change',
            'status' => 'approved',
            'requested_by' => $this->deletedUser->id,
            'approved_by' => $this->deletedUser->id,
        ]);

        $cc = CycleCount::create([
            'count_number' => 'CC-HIST-001',
            'zone_target' => 'A',
            'count_date' => now(),
            'status' => 'reconciled',
            'conducted_by' => $this->deletedUser->id,
            'approved_by' => $this->deletedUser->id,
        ]);

        $consigned = ConsignedComponent::create([
            'component_name' => 'Titipan Komponen',
            'initial_quantity' => 5,
            'remaining_quantity' => 3,
            'uom' => 'PCS',
            'depositor_name' => 'Vendor A',
            'deposited_at' => now(),
            'status' => 'partial',
            'created_by' => $this->deletedUser->id,
        ]);

        $pickup = ConsignedComponentPickup::create([
            'consigned_component_id' => $consigned->id,
            'quantity_taken' => 2,
            'picker_name' => 'Kurir',
            'picked_up_at' => now(),
            'recorded_by' => $this->deletedUser->id,
        ]);

        $this->assertSame('Budi Santoso', $tx->fresh('user')->user?->name);
        $this->assertSame('Budi Santoso', $wr->fresh(['requestedBy', 'receivedBy'])->requestedBy?->name);
        $this->assertSame('Budi Santoso', $wr->fresh(['requestedBy', 'receivedBy'])->receivedBy?->name);
        $this->assertSame('Budi Santoso', $disposal->fresh(['requestedBy', 'approvedBy'])->requestedBy?->name);
        $this->assertSame('Budi Santoso', $disposal->fresh(['requestedBy', 'approvedBy'])->approvedBy?->name);
        $this->assertSame('Budi Santoso', $ecr->fresh(['requestedBy', 'approvedBy'])->requestedBy?->name);
        $this->assertSame('Budi Santoso', $ecr->fresh(['requestedBy', 'approvedBy'])->approvedBy?->name);
        $this->assertSame('Budi Santoso', $cc->fresh(['conductedBy', 'approvedBy'])->conductedBy?->name);
        $this->assertSame('Budi Santoso', $cc->fresh(['conductedBy', 'approvedBy'])->approvedBy?->name);
        $this->assertSame('Budi Santoso', $consigned->fresh('creator')->creator?->name);
        $this->assertSame('Budi Santoso', $pickup->fresh('recorder')->recorder?->name);
    }
}

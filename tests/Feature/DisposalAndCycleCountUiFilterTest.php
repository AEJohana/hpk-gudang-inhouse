<?php

namespace Tests\Feature;

use App\Models\Component;
use App\Models\CycleCount;
use App\Models\CycleCountItem;
use App\Models\Department;
use App\Models\Disposal;
use App\Models\DisposalItem;
use App\Models\Location;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DisposalAndCycleCountUiFilterTest extends TestCase
{
    protected User $user;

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
            $table->string('zone_code')->nullable();
            $table->string('zone_name')->nullable();
            $table->string('rack_code')->nullable();
            $table->string('rack_number')->nullable();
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
            $table->boolean('is_active')->default(true);
            $table->string('source')->default('master');
            $table->timestamps();
        });

        Schema::create('disposals', function (Blueprint $table) {
            $table->id();
            $table->string('disposal_number')->unique();
            $table->string('disposal_type');
            $table->text('reason');
            $table->decimal('estimated_weight_kg', 10, 2)->default(0);
            $table->decimal('estimated_salvage_value', 15, 2)->default(0);
            $table->string('status')->default('submitted');
            $table->boolean('deactivate_obsolete')->default(false);
            $table->unsignedBigInteger('requested_by');
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->text('approval_notes')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('disposal_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('disposal_id');
            $table->unsignedBigInteger('component_id');
            $table->unsignedBigInteger('from_location_id')->nullable();
            $table->string('specific_location_code')->nullable();
            $table->decimal('quantity', 12, 2)->default(0);
            $table->text('condition_description')->nullable();
            $table->string('proof_photo_path')->nullable();
            $table->timestamps();
        });

        Schema::create('cycle_counts', function (Blueprint $table) {
            $table->id();
            $table->string('count_number')->unique();
            $table->string('zone_target');
            $table->date('count_date');
            $table->text('notes')->nullable();
            $table->string('status')->default('in_progress');
            $table->unsignedBigInteger('conducted_by');
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamp('reconciled_at')->nullable();
            $table->timestamps();
        });

        Schema::create('cycle_count_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('cycle_count_id');
            $table->unsignedBigInteger('component_id');
            $table->unsignedBigInteger('location_id')->nullable();
            $table->decimal('system_qty', 12, 2)->default(0);
            $table->decimal('physical_qty', 12, 2)->default(0);
            $table->decimal('variance_qty', 12, 2)->default(0);
            $table->text('variance_reason')->nullable();
            $table->timestamps();
        });

        $role = Role::create(['name' => 'admin_gudang', 'guard_name' => 'web']);
        foreach (['disposal.view', 'disposal.create', 'cycle-count.view', 'cycle-count.create'] as $permName) {
            $perm = Permission::create(['name' => $permName, 'guard_name' => 'web']);
            $role->givePermissionTo($perm);
        }

        $dept = Department::create(['code' => '11', 'name' => 'Dept Gudang']);
        $this->user = User::create([
            'name' => 'Petugas Opname Uji',
            'username' => 'petugas_uji',
            'password' => bcrypt('password'),
            'department_id' => $dept->id,
            'department' => $dept->name,
            'work_area' => 'gudang',
            'is_active' => true,
        ]);
        $this->user->assignRole($role);
    }

    public function test_disposal_index_kpi_dock_and_live_filters(): void
    {
        // Empty state
        $emptyRes = $this->actingAs($this->user)->get(route('disposals.index'));
        $emptyRes->assertStatus(200);
        $emptyRes->assertSee('Pengajuan Disposal');
        $emptyRes->assertSee('Menunggu Persetujuan');
        $emptyRes->assertSee('Telah Disetujui');
        $emptyRes->assertSee('Total Disposal');
        $emptyRes->assertSee('data-live-filter', false);
        $emptyRes->assertSee('Belum ada pengajuan disposal');

        $loc = Location::create(['zone_code' => '1', 'zone_name' => 'Gudang 1', 'rack_code' => 'R1']);
        $comp = Component::create(['part_number' => 'PLAT-AFKIR-09', 'name' => 'Pelat Baja Afkir', 'source' => 'master']);

        $dspPending = Disposal::create([
            'disposal_number' => 'DSP-202612-101',
            'disposal_type' => 'scrap_iron',
            'reason' => 'Sisa potongan laser',
            'estimated_weight_kg' => 45.5,
            'status' => 'submitted',
            'requested_by' => $this->user->id,
        ]);
        DisposalItem::create([
            'disposal_id' => $dspPending->id,
            'component_id' => $comp->id,
            'from_location_id' => $loc->id,
            'quantity' => 5,
        ]);

        Disposal::create([
            'disposal_number' => 'DSP-202612-102',
            'disposal_type' => 'obsolete',
            'reason' => 'Revisi ECR lama',
            'estimated_weight_kg' => 12,
            'status' => 'approved_manager',
            'requested_by' => $this->user->id,
        ]);

        Disposal::create([
            'disposal_number' => 'DSP-202612-103',
            'disposal_type' => 'damaged_part',
            'reason' => 'Patah saat fabrikasi',
            'estimated_weight_kg' => 8,
            'status' => 'completed',
            'requested_by' => $this->user->id,
        ]);

        Disposal::create([
            'disposal_number' => 'DSP-202612-104',
            'disposal_type' => 'expired_chemical',
            'reason' => 'Cat masih layak pakai',
            'estimated_weight_kg' => 3,
            'status' => 'rejected',
            'requested_by' => $this->user->id,
        ]);

        $fullRes = $this->actingAs($this->user)->get(route('disposals.index'));
        $fullRes->assertStatus(200);
        $fullRes->assertSeeInOrder(['Menunggu Persetujuan', '1', 'Telah Disetujui', '1', 'Selesai', '1', 'Total Disposal', '4']);

        // Live filter by status=rejected
        $rejRes = $this->actingAs($this->user)->get(route('disposals.index', ['_live' => 1, 'status' => 'rejected']));
        $rejRes->assertStatus(200);
        $rejRes->assertDontSee('<!DOCTYPE html>', false);
        $rejRes->assertSee('DSP-202612-104');
        $rejRes->assertDontSee('DSP-202612-101');

        // Live filter by component part number search
        $searchRes = $this->actingAs($this->user)->get(route('disposals.index', ['_live' => 1, 'search' => 'PLAT-AFKIR-09']));
        $searchRes->assertStatus(200);
        $searchRes->assertSee('DSP-202612-101');
        $searchRes->assertDontSee('DSP-202612-102');

        // Live filter by disposal type
        $typeRes = $this->actingAs($this->user)->get(route('disposals.index', ['_live' => 1, 'type' => 'obsolete']));
        $typeRes->assertStatus(200);
        $typeRes->assertSee('DSP-202612-102');
        $typeRes->assertDontSee('DSP-202612-101');
    }

    public function test_cycle_count_index_kpi_dock_and_live_filters(): void
    {
        Location::create(['zone_code' => '1', 'zone_name' => null, 'rack_code' => 'R1']);
        Location::create(['zone_code' => '2', 'zone_name' => 'Area 2', 'rack_code' => 'R2']);

        // Empty state
        $emptyRes = $this->actingAs($this->user)->get(route('cycle-counts.index'));
        $emptyRes->assertStatus(200);
        $emptyRes->assertSee('Cycle Count (Stok Opname)');
        $emptyRes->assertSee('Zona 1');

        $createRes = $this->actingAs($this->user)->get(route('cycle-counts.create'));
        $createRes->assertStatus(200);
        $createRes->assertSee('Area 1');
        $createRes->assertDontSee('Area 1 — Area 1');
        $createRes->assertDontSee('Area 2 — Area 2');
        $emptyRes->assertSee('Sedang Dihitung');
        $emptyRes->assertSee('Review Supervisor');
        $emptyRes->assertSee('Selesai Rekonsiliasi');
        $emptyRes->assertSee('Total Opname');
        $emptyRes->assertSee('data-live-filter', false);
        $emptyRes->assertSee('Belum ada jadwal cycle count');

        $comp = Component::create(['part_number' => 'CC-PART-01', 'name' => 'Baut M12', 'source' => 'master']);

        $cc1 = CycleCount::create([
            'count_number' => 'CC-202612-101',
            'zone_target' => '1',
            'count_date' => now()->toDateString(),
            'notes' => 'Opname rak hidrolik mingguan',
            'status' => 'in_progress',
            'conducted_by' => $this->user->id,
        ]);
        CycleCountItem::create([
            'cycle_count_id' => $cc1->id,
            'component_id' => $comp->id,
            'system_qty' => 10,
            'physical_qty' => 10,
            'variance_qty' => 0,
        ]);

        CycleCount::create([
            'count_number' => 'CC-202612-102',
            'zone_target' => '2',
            'count_date' => now()->toDateString(),
            'notes' => 'Opname area plat baja',
            'status' => 'pending_review',
            'conducted_by' => $this->user->id,
        ]);

        CycleCount::create([
            'count_number' => 'CC-202612-103',
            'zone_target' => '1',
            'count_date' => now()->toDateString(),
            'notes' => 'Opname akhir bulan',
            'status' => 'reconciled',
            'conducted_by' => $this->user->id,
            'approved_by' => $this->user->id,
            'reconciled_at' => now(),
        ]);

        $fullRes = $this->actingAs($this->user)->get(route('cycle-counts.index'));
        $fullRes->assertStatus(200);
        $fullRes->assertSeeInOrder(['Sedang Dihitung', '1', 'Review Supervisor', '1', 'Selesai Rekonsiliasi', '1', 'Total Opname', '3']);

        // Live filter by zone
        $zoneRes = $this->actingAs($this->user)->get(route('cycle-counts.index', ['_live' => 1, 'zone' => '2']));
        $zoneRes->assertStatus(200);
        $zoneRes->assertDontSee('<!DOCTYPE html>', false);
        $zoneRes->assertSee('CC-202612-102');
        $zoneRes->assertDontSee('CC-202612-101');

        // Live filter by status=reconciled
        $statusRes = $this->actingAs($this->user)->get(route('cycle-counts.index', ['_live' => 1, 'status' => 'reconciled']));
        $statusRes->assertStatus(200);
        $statusRes->assertSee('CC-202612-103');
        $statusRes->assertDontSee('CC-202612-101');

        // Live filter by search text
        $searchRes = $this->actingAs($this->user)->get(route('cycle-counts.index', ['_live' => 1, 'search' => 'hidrolik']));
        $searchRes->assertStatus(200);
        $searchRes->assertSee('CC-202612-101');
        $searchRes->assertDontSee('CC-202612-102');
    }
}

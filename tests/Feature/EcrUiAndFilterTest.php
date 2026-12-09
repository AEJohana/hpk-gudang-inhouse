<?php

namespace Tests\Feature;

use App\Models\Component;
use App\Models\Department;
use App\Models\Ecr;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class EcrUiAndFilterTest extends TestCase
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
            $table->text('specification')->nullable();
            $table->decimal('minimum_stock', 12, 2)->default(0);
            $table->unsignedBigInteger('default_location_id')->nullable();
            $table->string('image_path')->nullable();
            $table->boolean('is_active')->default(true);
            $table->string('source')->default('master');
            $table->timestamps();
        });

        Schema::create('stock_balances', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('component_id');
            $table->unsignedBigInteger('location_id')->nullable();
            $table->decimal('quantity', 12, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('ecrs', function (Blueprint $table) {
            $table->id();
            $table->string('ecr_number')->unique();
            $table->unsignedBigInteger('component_id');
            $table->string('title');
            $table->string('revision_type');
            $table->text('old_specification')->nullable();
            $table->text('new_specification')->nullable();
            $table->text('reason');
            $table->string('document_path')->nullable();
            $table->string('stock_policy')->default('run_out');
            $table->string('status')->default('submitted');
            $table->unsignedBigInteger('requested_by');
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->text('approval_notes')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
        });

        $role = Role::create(['name' => 'engineering', 'guard_name' => 'web']);
        foreach (['ecr.view', 'ecr.create', 'ecr.approve', 'master-komponen.view'] as $permName) {
            $perm = Permission::create(['name' => $permName, 'guard_name' => 'web']);
            $role->givePermissionTo($perm);
        }

        $dept = Department::create(['code' => '01', 'name' => 'Dept Engineering']);
        $this->user = User::create([
            'name' => 'Engineer Uji',
            'username' => 'eng_uji',
            'password' => bcrypt('password'),
            'department_id' => $dept->id,
            'department' => $dept->name,
            'work_area' => 'engineering',
            'is_active' => true,
        ]);
        $this->user->assignRole($role);
    }

    public function test_ecr_index_renders_clean_layout_and_empty_state(): void
    {
        $response = $this->actingAs($this->user)->get(route('ecrs.index'));

        $response->assertStatus(200);
        $response->assertSee('ECR Revisi Part');
        $response->assertSee('Menunggu Review');
        $response->assertSee('Disetujui');
        $response->assertSee('Ditolak');
        $response->assertSee('Total ECR');
        $response->assertSee('Semua ECR');
        $response->assertSee('data-live-filter', false);
        $response->assertSee('Belum ada dokumen ECR');
    }

    public function test_ecr_summary_counts_and_live_filters_by_status_revision_type_and_component(): void
    {
        $compA = Component::create([
            'part_number' => 'SEAL-VITON-01',
            'name' => 'Seal Kit Telescopic',
            'specification' => 'NBR Standard',
            'source' => 'master',
        ]);

        $compB = Component::create([
            'part_number' => 'BRK-HYD-99',
            'name' => 'Bracket Pompa Hidrolik',
            'specification' => 'Plate 6mm',
            'source' => 'master',
        ]);

        $ecrSubmitted = Ecr::create([
            'ecr_number' => 'ECR-202612-101',
            'component_id' => $compA->id,
            'title' => 'Upgrade Seal ke Viton',
            'revision_type' => 'spec_change',
            'old_specification' => 'NBR Standard',
            'new_specification' => 'Viton High Temp',
            'reason' => 'Tahan panas lebih baik',
            'stock_policy' => 'run_out',
            'status' => 'submitted',
            'requested_by' => $this->user->id,
        ]);

        Ecr::create([
            'ecr_number' => 'ECR-202612-102',
            'component_id' => $compB->id,
            'title' => 'Substitusi Bracket Pompa',
            'revision_type' => 'part_replacement',
            'old_specification' => 'Plate 6mm',
            'new_specification' => 'Plate 8mm',
            'reason' => 'Perkuatan struktur',
            'stock_policy' => 'rework',
            'status' => 'reviewed_qc',
            'requested_by' => $this->user->id,
        ]);

        Ecr::create([
            'ecr_number' => 'ECR-202612-103',
            'component_id' => $compB->id,
            'title' => 'Discontinue Bracket Lama',
            'revision_type' => 'discontinue',
            'reason' => 'Model lama tidak diproduksi',
            'stock_policy' => 'immediate_scrap',
            'status' => 'approved',
            'requested_by' => $this->user->id,
            'approved_by' => $this->user->id,
            'approved_at' => now(),
        ]);

        Ecr::create([
            'ecr_number' => 'ECR-202612-104',
            'component_id' => $compA->id,
            'title' => 'Revisi Ditolak',
            'revision_type' => 'spec_change',
            'reason' => 'Biaya terlalu tinggi',
            'stock_policy' => 'run_out',
            'status' => 'rejected',
            'requested_by' => $this->user->id,
            'approved_by' => $this->user->id,
            'approved_at' => now(),
        ]);

        // Full index checks rendered summary numbers (pending=2, approved=1, rejected=1, total=4)
        $indexRes = $this->actingAs($this->user)->get(route('ecrs.index'));
        $indexRes->assertStatus(200);
        $indexRes->assertSeeInOrder(['Menunggu Review', '2', 'Disetujui', '1', 'Ditolak', '1', 'Total ECR', '4']);

        // Live filter: status=pending should match submitted + reviewed_qc
        $pendingRes = $this->actingAs($this->user)->get(route('ecrs.index', ['_live' => 1, 'status' => 'pending']));
        $pendingRes->assertStatus(200);
        $pendingRes->assertDontSee('<!DOCTYPE html>', false);
        $pendingRes->assertSee('ECR-202612-101');
        $pendingRes->assertSee('ECR-202612-102');
        $pendingRes->assertDontSee('ECR-202612-103');
        $pendingRes->assertDontSee('ECR-202612-104');

        // Live filter: search by component part_number
        $searchCompRes = $this->actingAs($this->user)->get(route('ecrs.index', ['_live' => 1, 'search' => 'SEAL-VITON-01']));
        $searchCompRes->assertStatus(200);
        $searchCompRes->assertSee('ECR-202612-101');
        $searchCompRes->assertSee('ECR-202612-104');
        $searchCompRes->assertDontSee('ECR-202612-102');

        // Live filter: revision_type=discontinue
        $typeRes = $this->actingAs($this->user)->get(route('ecrs.index', ['_live' => 1, 'revision_type' => 'discontinue']));
        $typeRes->assertStatus(200);
        $typeRes->assertSee('ECR-202612-103');
        $typeRes->assertDontSee('ECR-202612-101');

        // Create and Show pages render cleanly
        $this->actingAs($this->user)->get(route('ecrs.create'))->assertStatus(200)->assertSee('Ajukan ECR Baru');
        $this->actingAs($this->user)->get(route('ecrs.show', $ecrSubmitted))->assertStatus(200)->assertSee('ECR-202612-101');
    }
}

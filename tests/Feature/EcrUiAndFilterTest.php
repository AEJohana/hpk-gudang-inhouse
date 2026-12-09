<?php

namespace Tests\Feature;

use App\Models\Component;
use App\Models\Department;
use App\Models\Ecr;
use App\Models\Location;
use App\Models\StockBalance;
use App\Models\User;
use App\Models\WorkRequest;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class EcrUiAndFilterTest extends TestCase
{
    protected User $staffGudang;
    protected User $adminGudang;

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
            $table->string('signature_path')->nullable();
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
            $table->string('storage_type')->default('rack');
            $table->integer('total_levels')->default(1);
            $table->integer('slots_per_level')->default(1);
            $table->timestamps();
        });

        Schema::create('components', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('part_number')->nullable();
            $table->string('uom')->default('PCS');
            $table->string('category')->nullable();
            $table->text('specification')->nullable();
            $table->string('current_revision', 20)->nullable();
            $table->unsignedBigInteger('replaced_by_component_id')->nullable();
            $table->string('length_mm')->nullable();
            $table->string('width_or_diameter_mm')->nullable();
            $table->string('thickness_or_height_mm')->nullable();
            $table->integer('minimum_stock')->default(0);
            $table->unsignedBigInteger('default_location_id')->nullable();
            $table->string('default_shelf_level')->nullable();
            $table->string('default_slot_number')->nullable();
            $table->string('image_path')->nullable();
            $table->boolean('is_active')->default(true);
            $table->string('source')->default('master');
            $table->timestamps();
        });

        Schema::create('stock_balances', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('component_id');
            $table->unsignedBigInteger('location_id')->nullable();
            $table->string('shelf_level')->nullable();
            $table->string('slot_number')->nullable();
            $table->string('specific_location_code')->nullable();
            $table->decimal('quantity', 12, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('work_requests', function (Blueprint $table) {
            $table->id();
            $table->string('wri_number');
            $table->unsignedBigInteger('component_id')->nullable();
            $table->unsignedBigInteger('requested_by_user_id')->nullable();
            $table->string('dept_pengaju')->default('Dept Gudang');
            $table->string('dept_penerima')->default('Dept Laser');
            $table->string('status')->default('Dalam antrian');
            $table->decimal('quantity_requested', 12, 2)->default(10);
            $table->boolean('is_final')->default(false);
            $table->timestamps();
        });

        Schema::create('ecrs', function (Blueprint $table) {
            $table->id();
            $table->string('ecr_number')->unique();
            $table->string('revision_code', 20)->nullable();
            $table->unsignedBigInteger('component_id');
            $table->string('title');
            $table->string('revision_type');
            $table->string('old_name')->nullable();
            $table->string('new_name')->nullable();
            $table->json('old_dimensions')->nullable();
            $table->json('new_dimensions')->nullable();
            $table->text('old_specification')->nullable();
            $table->text('new_specification')->nullable();
            $table->text('reason');
            $table->string('document_path')->nullable();
            $table->string('old_document_path')->nullable();
            $table->boolean('apply_document_to_master')->default(false);
            $table->unsignedBigInteger('replacement_component_id')->nullable();
            $table->string('stock_policy')->default('run_out');
            $table->json('impact_snapshot')->nullable();
            $table->string('status')->default('submitted');
            $table->unsignedBigInteger('requested_by');
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->text('approval_notes')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
        });

        Schema::create('activity_log', function (Blueprint $table) {
            $table->id();
            $table->string('log_name')->nullable();
            $table->text('description');
            $table->nullableMorphs('subject');
            $table->string('event')->nullable();
            $table->nullableMorphs('causer');
            $table->json('properties')->nullable();
            $table->uuid('batch_uuid')->nullable();
            $table->timestamps();
        });

        $allPerms = [
            'ecr.view', 'ecr.create', 'ecr.approve',
            'master-komponen.view', 'master-komponen.edit',
            'disposal.create', 'work-request.view', 'work-request.create', 'label-qr.create',
        ];
        foreach ($allPerms as $permName) {
            Permission::create(['name' => $permName, 'guard_name' => 'web']);
        }

        $roleStaff = Role::create(['name' => 'staff', 'guard_name' => 'web']);
        $roleAdmin = Role::create(['name' => 'admin_gudang', 'guard_name' => 'web']);
        $roleAdmin->syncPermissions($allPerms);

        $dept = Department::create(['code' => '11', 'name' => 'Dept Gudang']);

        $this->staffGudang = User::create([
            'name' => 'Staff Gudang Uji',
            'username' => 'staff_gudang_uji',
            'password' => bcrypt('password'),
            'department_id' => $dept->id,
            'department' => $dept->name,
            'work_area' => 'gudang',
            'is_active' => true,
        ]);
        $this->staffGudang->assignRole($roleStaff);
        $this->staffGudang->givePermissionTo($allPerms);

        $this->adminGudang = User::create([
            'name' => 'Admin Gudang Uji',
            'username' => 'admin_gudang_uji',
            'password' => bcrypt('password'),
            'department_id' => $dept->id,
            'department' => $dept->name,
            'work_area' => 'semua',
            'can_access_all_departments' => true,
            'is_active' => true,
        ]);
        $this->adminGudang->assignRole($roleAdmin);
    }

    public function test_ecr_index_renders_clean_layout_without_qc_references_and_empty_state(): void
    {
        $response = $this->actingAs($this->staffGudang)->get(route('ecrs.index'));

        $response->assertStatus(200);
        $response->assertSee('ECR Revisi Part');
        $response->assertSee('Menunggu Review');
        $response->assertSee('Disetujui');
        $response->assertSee('Ditolak');
        $response->assertSee('Total ECR');
        $response->assertSee('Semua ECR');
        $response->assertDontSee('Review QC');
        $response->assertSee('data-live-filter', false);
        $response->assertSee('Belum ada dokumen ECR');
    }

    public function test_ecr_full_lifecycle_sequential_number_impact_spec_change_edit_approve_and_print(): void
    {
        $loc = Location::create(['zone_code' => '1', 'rack_code' => 'R1', 'code' => '1-R1']);
        $comp = Component::create([
            'part_number' => 'BRK-HYD-01',
            'name' => 'Bracket Pompa Lama',
            'uom' => 'PCS',
            'length_mm' => '200',
            'width_or_diameter_mm' => '100',
            'thickness_or_height_mm' => '6',
            'specification' => 'Catatan gudang: simpan di rak kering',
            'default_location_id' => $loc->id,
            'source' => 'master',
            'is_active' => true,
        ]);

        StockBalance::create([
            'component_id' => $comp->id,
            'location_id' => $loc->id,
            'specific_location_code' => '1-R1-L1-01',
            'quantity' => 25,
        ]);

        WorkRequest::create([
            'wri_number' => 'WRI/20261209/001',
            'component_id' => $comp->id,
            'requested_by_user_id' => $this->staffGudang->id,
            'dept_penerima' => 'Dept Laser',
            'status' => 'Sedang diproses',
            'quantity_requested' => 10,
            'is_final' => false,
        ]);

        // 1. Real-time Impact Check JSON endpoint
        $impactRes = $this->actingAs($this->staffGudang)->getJson(route('ecrs.component-impact', $comp));
        $impactRes->assertStatus(200);
        $impactRes->assertJsonPath('total_stock', 25);
        $impactRes->assertJsonCount(1, 'active_work_requests');
        $impactRes->assertJsonPath('active_work_requests.0.wri_number', 'WRI/20261209/001');

        // 2. Store ECR #1 (sequential number ECR-YYYYMM-001)
        $storeRes = $this->actingAs($this->staffGudang)->post(route('ecrs.store'), [
            'component_id' => $comp->id,
            'title' => 'Perkuat Tebal Bracket Menjadi 8mm',
            'revision_type' => 'spec_change',
            'new_name' => 'Bracket Pompa Heavy Duty',
            'new_length_mm' => '200',
            'new_width_or_diameter_mm' => '100',
            'new_thickness_or_height_mm' => '8',
            'stock_policy' => 'run_out',
            'reason' => 'Memperkuat tumpuan pompa di sasis dump truck',
        ]);

        $ecr = Ecr::firstOrFail();
        $storeRes->assertRedirect(route('ecrs.show', $ecr));
        $this->assertSame('ECR-' . date('Ym') . '-001', $ecr->ecr_number);
        $this->assertSame('submitted', $ecr->status);

        // 3. Edit pending ECR before approval
        $this->actingAs($this->staffGudang)->get(route('ecrs.edit', $ecr))->assertStatus(200);
        $this->actingAs($this->staffGudang)->put(route('ecrs.update', $ecr), [
            'component_id' => $comp->id,
            'title' => 'Perkuat Tebal Bracket Menjadi 8mm (Revisi Judul)',
            'revision_type' => 'spec_change',
            'new_name' => 'Bracket Pompa Heavy Duty Rev',
            'new_length_mm' => '200',
            'new_width_or_diameter_mm' => '105',
            'new_thickness_or_height_mm' => '8',
            'stock_policy' => 'run_out',
            'reason' => 'Memperkuat tumpuan pompa di sasis dump truck',
        ])->assertRedirect(route('ecrs.show', $ecr));

        // 4. Approve ECR (Pilihan B: Staff Gudang dengan ecr.approve dapat menyetujui)
        $this->actingAs($this->staffGudang)->post(route('ecrs.approve', $ecr), [
            'approval_notes' => 'Disetujui untuk batch produksi berikutnya',
        ])->assertRedirect(route('ecrs.show', $ecr));

        $ecr->refresh();
        $comp->refresh();

        $this->assertSame('approved', $ecr->status);
        $this->assertSame('Rev.1', $ecr->revision_code);
        $this->assertSame('Rev.1', $comp->current_revision);
        $this->assertSame('Bracket Pompa Heavy Duty Rev', $comp->name);
        $this->assertSame('105', $comp->width_or_diameter_mm);
        $this->assertSame('8', $comp->thickness_or_height_mm);
        // Kolom specification ("Keterangan / Catatan Tambahan") TIDAK tersentuh oleh ECR
        $this->assertSame('Catatan gudang: simpan di rak kering', $comp->specification);

        // 5. Double-approve guard
        $this->actingAs($this->staffGudang)->post(route('ecrs.approve', $ecr))
            ->assertRedirect(route('ecrs.show', $ecr))
            ->assertSessionHas('error');

        // 6. Print A4 Formal Page renders 2 signature blocks
        $printRes = $this->actingAs($this->staffGudang)->get(route('ecrs.print', $ecr));
        $printRes->assertStatus(200);
        $printRes->assertSee('PT. HYDRAXLE PERKASA KAROSERI');
        $printRes->assertSee('ENGINEERING CHANGE REQUEST (ECR)');
        $printRes->assertSee($ecr->ecr_number);
        $printRes->assertSee('Diajukan Oleh (Pengaju)');
        $printRes->assertSee('Disetujui Oleh (Approver)');
        $printRes->assertSee('Staff Gudang Uji');

        // 7. Audit Log recorded created, updated, approved
        $this->assertGreaterThanOrEqual(3, DB::table('activity_log')->where('log_name', 'ecr')->count());
    }

    public function test_ecr_part_replacement_discontinue_and_cancel_workflows(): void
    {
        $compOld = Component::create([
            'part_number' => 'OLD-PART-01',
            'name' => 'Seal Lama',
            'source' => 'master',
            'is_active' => true,
        ]);
        $compNew = Component::create([
            'part_number' => 'NEW-PART-02',
            'name' => 'Seal Baru Viton',
            'source' => 'master',
            'is_active' => true,
        ]);

        // Part Replacement
        $this->actingAs($this->staffGudang)->post(route('ecrs.store'), [
            'component_id' => $compOld->id,
            'title' => 'Ganti ke Seal Baru',
            'revision_type' => 'part_replacement',
            'replacement_component_id' => $compNew->id,
            'stock_policy' => 'run_out',
            'reason' => 'Supplier lama berhenti produksi',
        ]);
        $ecrRep = Ecr::latest('id')->firstOrFail();
        $this->actingAs($this->staffGudang)->post(route('ecrs.approve', $ecrRep));

        $compOld->refresh();
        $this->assertSame($compNew->id, $compOld->replaced_by_component_id);

        // Discontinue with 0 stock -> auto deactivate is_active = false
        $this->actingAs($this->staffGudang)->post(route('ecrs.store'), [
            'component_id' => $compOld->id,
            'title' => 'Hentikan Pemakaian Seal Lama',
            'revision_type' => 'discontinue',
            'stock_policy' => 'immediate_scrap',
            'reason' => 'Stok sudah habis dan digantikan part baru',
        ]);
        $ecrDisc = Ecr::latest('id')->firstOrFail();
        $this->assertSame('ECR-' . date('Ym') . '-002', $ecrDisc->ecr_number);

        $this->actingAs($this->staffGudang)->post(route('ecrs.approve', $ecrDisc));
        $compOld->refresh();
        $this->assertFalse($compOld->is_active);
        $this->assertSame('Rev.2', $compOld->current_revision);

        // Cancel / Withdraw pending ECR
        $this->actingAs($this->staffGudang)->post(route('ecrs.store'), [
            'component_id' => $compNew->id,
            'title' => 'Draft Salah Input',
            'revision_type' => 'discontinue',
            'stock_policy' => 'run_out',
            'reason' => 'Salah pilih komponen',
        ]);
        $ecrDraft = Ecr::latest('id')->firstOrFail();
        $this->actingAs($this->staffGudang)->delete(route('ecrs.destroy', $ecrDraft))
            ->assertRedirect(route('ecrs.index'));
        $this->assertDatabaseMissing('ecrs', ['id' => $ecrDraft->id]);
    }

    public function test_option_1a_master_component_edit_locks_technical_fields_except_admin_typo_override(): void
    {
        $comp = Component::create([
            'part_number' => 'LOCK-PART-01',
            'name' => 'Nama Resmi Awal',
            'uom' => 'Pcs',
            'category' => 'subframe',
            'length_mm' => '500',
            'width_or_diameter_mm' => '100',
            'thickness_or_height_mm' => '6',
            'specification' => 'Catatan awal',
            'minimum_stock' => 5,
            'source' => 'master',
            'is_active' => true,
        ]);

        // 1. Staff Gudang tries to edit operational fields + bypass technical fields
        $this->actingAs($this->staffGudang)->put(route('components.update', $comp), [
            'name' => 'Coba Bypass Nama',
            'length_mm' => '999',
            'width_or_diameter_mm' => '999',
            'thickness_or_height_mm' => '99',
            'category' => 'assy',
            'uom' => 'Set',
            'minimum_stock' => 20,
            'specification' => 'Keterangan tambahan boleh diubah bebas dari Edit Komponen',
        ])->assertRedirect(route('components.show', $comp));

        $comp->refresh();
        // Operational + Keterangan/Catatan updated freely:
        $this->assertSame('assy', $comp->category);
        $this->assertSame('Set', $comp->uom);
        $this->assertSame(20, $comp->minimum_stock);
        $this->assertSame('Keterangan tambahan boleh diubah bebas dari Edit Komponen', $comp->specification);
        // Technical fields LOCKED server-side:
        $this->assertSame('Nama Resmi Awal', $comp->name);
        $this->assertSame('500', $comp->length_mm);
        $this->assertSame('100', $comp->width_or_diameter_mm);
        $this->assertSame('6', $comp->thickness_or_height_mm);

        // 2. Admin Gudang activates admin_typo_override WITH reason -> allowed & audited
        $this->actingAs($this->adminGudang)->put(route('components.update', $comp), [
            'admin_typo_override' => 1,
            'correction_reason' => 'Perbaikan typo impor CSV awal',
            'name' => 'Nama Koreksi Admin',
            'length_mm' => '550',
            'width_or_diameter_mm' => '100',
            'thickness_or_height_mm' => '6',
            'category' => 'assy',
            'uom' => 'Set',
            'minimum_stock' => 20,
            'specification' => 'Keterangan tambahan tetap oke',
        ])->assertRedirect(route('components.show', $comp));

        $comp->refresh();
        $this->assertSame('Nama Koreksi Admin', $comp->name);
        $this->assertSame('550', $comp->length_mm);
        $this->assertTrue(
            DB::table('activity_log')->where('event', 'admin_typo_correction')->exists()
        );
    }

    public function test_ecr_summary_counts_and_live_filters_by_status_revision_type_and_component(): void
    {
        $compA = Component::create([
            'part_number' => 'SEAL-VITON-01',
            'name' => 'Seal Kit Telescopic',
            'source' => 'master',
        ]);

        $compB = Component::create([
            'part_number' => 'BRK-HYD-99',
            'name' => 'Bracket Pompa Hidrolik',
            'source' => 'master',
        ]);

        Ecr::create([
            'ecr_number' => 'ECR-202612-101',
            'component_id' => $compA->id,
            'title' => 'Upgrade Seal ke Viton',
            'revision_type' => 'spec_change',
            'reason' => 'Tahan panas lebih baik',
            'stock_policy' => 'run_out',
            'status' => 'submitted',
            'requested_by' => $this->staffGudang->id,
        ]);

        Ecr::create([
            'ecr_number' => 'ECR-202612-102',
            'component_id' => $compB->id,
            'title' => 'Discontinue Bracket Lama',
            'revision_type' => 'discontinue',
            'reason' => 'Model lama tidak diproduksi',
            'stock_policy' => 'immediate_scrap',
            'status' => 'approved',
            'revision_code' => 'Rev.1',
            'requested_by' => $this->staffGudang->id,
            'approved_by' => $this->adminGudang->id,
            'approved_at' => now(),
        ]);

        Ecr::create([
            'ecr_number' => 'ECR-202612-103',
            'component_id' => $compA->id,
            'title' => 'Revisi Ditolak',
            'revision_type' => 'spec_change',
            'reason' => 'Biaya terlalu tinggi',
            'stock_policy' => 'run_out',
            'status' => 'rejected',
            'requested_by' => $this->staffGudang->id,
            'approved_by' => $this->adminGudang->id,
            'approved_at' => now(),
        ]);

        $indexRes = $this->actingAs($this->staffGudang)->get(route('ecrs.index'));
        $indexRes->assertStatus(200);
        $indexRes->assertSeeInOrder(['Menunggu Review', '1', 'Disetujui', '1', 'Ditolak', '1', 'Total ECR', '3']);

        $pendingRes = $this->actingAs($this->staffGudang)->get(route('ecrs.index', ['_live' => 1, 'status' => 'pending']));
        $pendingRes->assertStatus(200);
        $pendingRes->assertDontSee('<!DOCTYPE html>', false);
        $pendingRes->assertSee('ECR-202612-101');
        $pendingRes->assertDontSee('ECR-202612-102');

        $searchCompRes = $this->actingAs($this->staffGudang)->get(route('ecrs.index', ['_live' => 1, 'search' => 'SEAL-VITON-01']));
        $searchCompRes->assertStatus(200);
        $searchCompRes->assertSee('ECR-202612-101');
        $searchCompRes->assertSee('ECR-202612-103');
        $searchCompRes->assertDontSee('ECR-202612-102');

        $typeRes = $this->actingAs($this->staffGudang)->get(route('ecrs.index', ['_live' => 1, 'revision_type' => 'discontinue']));
        $typeRes->assertStatus(200);
        $typeRes->assertSee('ECR-202612-102');
        $typeRes->assertDontSee('ECR-202612-101');
    }
}

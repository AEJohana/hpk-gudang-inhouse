<?php

namespace Tests\Feature;

use App\Models\BomCodeMaster;
use App\Models\BomCodeStructure;
use App\Models\Component;
use App\Models\ComponentGeneratorBatch;
use App\Models\ComponentGeneratorItem;
use App\Models\User;
use App\Services\BomCodeGeneratorService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class BomCodeGeneratorTest extends TestCase
{
    protected User $admin;
    protected User $engineer;
    protected User $staff;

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

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('username')->unique();
            $table->string('email')->nullable();
            $table->string('password');
            $table->boolean('is_active')->default(true);
            $table->rememberToken();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('module')->nullable();
            $table->string('action')->nullable();
            $table->text('description')->nullable();
            $table->string('subject_type')->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->json('properties')->nullable();
            $table->string('ip_address')->nullable();
            $table->string('user_agent')->nullable();
            $table->timestamps();
        });

        Schema::create('locations', function (Blueprint $table) {
            $table->id();
            $table->string('zone_code')->nullable();
            $table->string('rack_code')->nullable();
            $table->string('rack_number')->nullable();
            $table->timestamps();
        });

        Schema::create('component_categories', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('name');
            $table->text('description')->nullable();
            $table->integer('order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->boolean('has_expiry')->default(false);
            $table->integer('default_min_stock')->default(0);
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('sub_assembly_types', function (Blueprint $table) {
            $table->id();
            $table->string('code', 80)->unique();
            $table->string('name', 120);
            $table->string('description', 255)->nullable();
            $table->integer('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('generator_unit_types', function (Blueprint $table) {
            $table->id();
            $table->string('code', 80)->unique();
            $table->string('name', 120);
            $table->string('description', 255)->nullable();
            $table->integer('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('components', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('part_number')->nullable()->unique();
            $table->string('uom')->default('Pcs');
            $table->string('category')->nullable();
            $table->string('sub_assembly_type', 120)->nullable();
            $table->string('unit_type', 120)->nullable();
            $table->unsignedBigInteger('component_category_id')->nullable();
            $table->text('specification')->nullable();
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
            $table->decimal('quantity', 12, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('component_generator_batches', function (Blueprint $table) {
            $table->id();
            $table->string('batch_number', 50)->unique();
            $table->string('title');
            $table->text('notes')->nullable();
            $table->string('status', 35)->default('submitted');
            $table->unsignedBigInteger('requested_by');
            $table->unsignedBigInteger('engineering_checked_by')->nullable();
            $table->timestamp('engineering_checked_at')->nullable();
            $table->unsignedBigInteger('head_approved_by')->nullable();
            $table->timestamp('head_approved_at')->nullable();
            $table->text('head_summary_notes')->nullable();
            $table->timestamps();
        });

        Schema::create('component_generator_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('batch_id');
            $table->string('requested_name');
            $table->string('material_type', 120);
            $table->string('length_mm', 100)->nullable();
            $table->string('width_or_diameter_mm', 100)->nullable();
            $table->string('thickness_or_height_mm', 100)->nullable();
            $table->text('requester_notes')->nullable();
            $table->string('generated_code', 100)->unique();
            $table->string('final_code', 100)->nullable();
            $table->string('final_name')->nullable();
            $table->string('photo_path')->nullable();
            $table->unsignedBigInteger('duplicate_reference_component_id')->nullable();
            $table->text('engineering_notes')->nullable();
            $table->text('head_approval_notes')->nullable();
            $table->string('category', 100)->nullable();
            $table->string('sub_assembly_type', 120)->nullable();
            $table->string('unit_type', 120)->nullable();
            $table->string('uom', 30)->nullable();
            $table->integer('minimum_stock')->default(0);
            $table->unsignedBigInteger('default_location_id')->nullable();
            $table->string('default_shelf_level', 15)->nullable();
            $table->string('default_slot_number', 15)->nullable();
            $table->text('warehouse_notes')->nullable();
            $table->unsignedBigInteger('finalized_by')->nullable();
            $table->timestamp('finalized_at')->nullable();
            $table->unsignedBigInteger('registered_component_id')->nullable();
            $table->string('item_status', 35)->default('pending_engineering');
            $table->timestamps();
        });

        // Jalankan migrasi BoM asli + seed idempoten 9 grup & 13 struktur
        $migration = require database_path('migrations/2026_12_21_100000_create_bom_code_configuration_tables.php');
        $migration->up();

        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        foreach ([
            'generator-komponen.view',
            'generator-komponen.create',
            'generator-komponen.verify',
            'generator-komponen.approve',
            'generator-komponen.finalize',
            'master-komponen.view',
        ] as $perm) {
            Permission::create(['name' => $perm, 'guard_name' => 'web']);
        }

        $adminRole = Role::create(['name' => 'admin_gudang', 'guard_name' => 'web']);
        $adminRole->givePermissionTo(Permission::all());

        $engRole = Role::create(['name' => 'engineering', 'guard_name' => 'web']);
        $engRole->givePermissionTo(['generator-komponen.view', 'generator-komponen.verify']);

        $staffRole = Role::create(['name' => 'staff_gudang', 'guard_name' => 'web']);
        $staffRole->givePermissionTo(['generator-komponen.view', 'generator-komponen.create']);

        $this->admin = User::create([
            'name' => 'Admin HPK',
            'username' => 'admin_bom',
            'password' => bcrypt('password'),
            'is_active' => true,
        ]);
        $this->admin->assignRole($adminRole);

        $this->engineer = User::create([
            'name' => 'Engineer HPK',
            'username' => 'eng_bom',
            'password' => bcrypt('password'),
            'is_active' => true,
        ]);
        $this->engineer->assignRole($engRole);

        $this->staff = User::create([
            'name' => 'Staff Gudang',
            'username' => 'staff_bom',
            'password' => bcrypt('password'),
            'is_active' => true,
        ]);
        $this->staff->assignRole($staffRole);
    }

    public function test_all_13_official_structures_and_98_official_epc_fo_018_codes_generate_exact_15_characters(): void
    {
        /** @var BomCodeGeneratorService $service */
        $service = app(BomCodeGeneratorService::class);

        $this->assertSame(13, BomCodeStructure::count());
        $this->assertSame(98, BomCodeMaster::count());
        $this->assertSame(3, BomCodeMaster::forGroup('karoseri')->count());
        $this->assertSame(25, BomCodeMaster::forGroup('body')->count());
        $this->assertSame(11, BomCodeMaster::forGroup('sub_assembly')->count());
        $this->assertSame(22, BomCodeMaster::forGroup('material')->count());
        $this->assertSame(3, BomCodeMaster::forGroup('hydraulic')->count());
        $this->assertSame(3, BomCodeMaster::forGroup('extra_material')->count());
        $this->assertSame(11, BomCodeMaster::forGroup('chassis')->count());
        $this->assertSame(1, BomCodeMaster::forGroup('variant')->count());
        $this->assertSame(19, BomCodeMaster::forGroup('special_char')->count());

        // 1. Level 1 — Assembly (Contoh resmi: ADTUT4852300850 + catatan tulisan tangan WB Wing Box & LR Loading Ramp)
        $l1 = $service->validateAndAssemble('A', null, [
            'karoseri' => 'DT',
            'body' => 'UT',
            'length' => '485',
            'width' => '230',
            'thickness' => '85',
            'running' => '0',
        ]);
        $this->assertSame('ADTUT4852300850', $l1['code']);
        $this->assertSame(15, strlen($l1['code']));

        $l1Wb = $service->validateAndAssemble('A', null, [
            'karoseri' => 'SP',
            'body' => 'WB',
            'length' => '520',
            'width' => '240',
            'thickness' => '220',
            'running' => '0',
        ]);
        $this->assertSame('ASPWB5202402200', $l1Wb['code']);

        $l1Lr = $service->validateAndAssemble('A', null, [
            'karoseri' => 'SP',
            'body' => 'LR',
            'length' => '600',
            'width' => '250',
            'thickness' => '95',
            'running' => '0',
        ]);
        $this->assertSame('ASPLR6002500950', $l1Lr['code']);

        // 2. Level 2 — Subframe (Contoh resmi: SDTSFD3KY000FI0)
        $l2Sf = $service->validateAndAssemble('S', 'SF', [
            'karoseri' => 'DT',
            'hydraulic' => 'D3',
            'extra_material' => 'KY',
            'length' => '0',
            'chassis' => 'FI',
            'running' => '0',
        ]);
        $this->assertSame('SDTSFD3KY000FI0', $l2Sf['code']);
        $this->assertSame(15, strlen($l2Sf['code']));

        // 3. Level 2 — 10 Sub Assembly resmi lainnya sesuai Tabel H, I, J, K, L, M, N, O, P (termasuk LO, SA, SR, SB, NA, CY, RE)
        $l2Cases = [
            'MF' => [['karoseri' => 'DT', 'body' => 'UT', 'length' => '485', 'width' => '230', 'special_char' => '1', 'running' => '0'], 'SDTMFUT48523010'],
            'SP' => [['karoseri' => 'DT', 'body' => 'KO', 'length' => '485', 'width' => '85', 'special_char' => '1', 'running' => '0'], 'SDTSPKO48508510'],
            'FP' => [['karoseri' => 'DT', 'body' => 'SE', 'length' => '230', 'width' => '90', 'special_char' => '2', 'running' => '0'], 'SDTFPSE23009020'],
            'RD' => [['karoseri' => 'DT', 'body' => 'CB', 'length' => '230', 'width' => '85', 'special_char' => '0', 'running' => '0'], 'SDTRDCB23008500'],
            'LO' => [['karoseri' => 'DT', 'hydraulic' => 'D3', 'extra_material' => 'NA', 'length' => '5', 'variant' => '0', 'special_char' => '1', 'running' => '0'], 'SDTLOD3NA005010'],
            'SA' => [['karoseri' => 'DT', 'hydraulic' => 'D2', 'body' => 'MO', 'special_char' => '0', 'running' => '0'], 'SDTSAD2MO000000'],
            'LH' => [['karoseri' => 'DT', 'hydraulic' => 'D1', 'chassis' => 'RE', 'running' => '0'], 'SDTLHD100000RE0'],
            'ST' => [['karoseri' => 'DT', 'hydraulic' => 'D3', 'running' => '0'], 'SDTSTD300000000'],
            'SR' => [['karoseri' => 'DT', 'hydraulic' => 'D3', 'special_char' => '3', 'running' => '0'], 'SDTSRD300000030'],
            'SB' => [['karoseri' => 'DT', 'hydraulic' => 'D3', 'running' => '0'], 'SDTSBD300000000'],
        ];

        foreach ($l2Cases as $saCode => [$inputs, $expected]) {
            $res = $service->validateAndAssemble('S', $saCode, $inputs);
            $this->assertSame($expected, $res['code'], "Mismatch pada Level 2 Sub Assembly {$saCode}");
            $this->assertSame(15, strlen($res['code']));
        }

        // 4. Level 3 — Component (Contoh resmi: CSFP10307001000 + material Tabel G: P4 Hardox & UN UNP)
        $l3 = $service->validateAndAssemble('C', null, [
            'sub_assembly' => 'SF',
            'material' => 'P1',
            'length' => '30',
            'width' => '700',
            'thickness' => '100',
            'running' => '0',
        ]);
        $this->assertSame('CSFP10307001000', $l3['code']);
        $this->assertSame(15, strlen($l3['code']));

        $l3Hardox = $service->validateAndAssemble('C', null, [
            'sub_assembly' => 'SR',
            'material' => 'P4',
            'length' => '120',
            'width' => '45',
            'thickness' => '8',
            'running' => '0',
        ]);
        $this->assertSame('CSRP41200450080', $l3Hardox['code']);

        // 5. Uji idempoten migrasi sinkronisasi 110000 saat ada kode placeholder lama
        BomCodeMaster::create([
            'group_key' => 'sub_assembly',
            'code' => 'LG',
            'name' => 'Lodge Legacy',
            'sort_order' => 60,
            'is_active' => true,
        ]);
        $syncMigration = require database_path('migrations/2026_12_21_110000_sync_official_hpk_bom_masters_and_structures.php');
        $syncMigration->up();
        $this->assertDatabaseMissing('bom_code_masters', ['group_key' => 'sub_assembly', 'code' => 'LG']);
        $this->assertSame(98, BomCodeMaster::count());
        $this->assertSame(13, BomCodeStructure::count());
    }

    public function test_validation_rejects_mismatched_parent_child_and_invalid_dimensions(): void
    {
        /** @var BomCodeGeneratorService $service */
        $service = app(BomCodeGeneratorService::class);

        // Body WB (Wing Box milik Karoseri SP) harus ditolak saat Karoseri = DT
        try {
            $service->validateAndAssemble('A', null, [
                'karoseri' => 'DT',
                'body' => 'WB',
                'length' => '485',
                'width' => '230',
                'thickness' => '85',
                'running' => '0',
            ]);
            $this->fail('Seharusnya menolak Body WB untuk Karoseri DT.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('segments.body', $e->errors());
        }

        // Karakter Spesial 3 (Pipa — khusus SR Side Protector) harus ditolak untuk Main Frame (MF)
        try {
            $service->validateAndAssemble('S', 'MF', [
                'karoseri' => 'DT',
                'body' => 'UT',
                'length' => '485',
                'width' => '230',
                'special_char' => '3',
                'running' => '0',
            ]);
            $this->fail('Seharusnya menolak Karakter Spesial 3 (khusus SR) pada Sub Assembly MF.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('segments.special_char', $e->errors());
        }

        // Dimensi > 999 (4 digit) harus ditolak pada field panjang 3 digit
        try {
            $service->validateAndAssemble('C', null, [
                'sub_assembly' => 'SF',
                'material' => 'P1',
                'length' => '1250',
                'width' => '700',
                'thickness' => '100',
                'running' => '0',
            ]);
            $this->fail('Seharusnya menolak dimensi > 999.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('segments.length', $e->errors());
        }
    }

    public function test_auto_running_number_checks_master_and_active_queue_and_warns_when_exhausted(): void
    {
        /** @var BomCodeGeneratorService $service */
        $service = app(BomCodeGeneratorService::class);
        $prefix14 = 'CSFP1030700100';

        // 1. Prefix baru -> saran '0'
        $fresh = $service->suggestNextRunningNumber($prefix14);
        $this->assertSame('0', $fresh['suggested']);
        $this->assertFalse($fresh['exhausted']);

        // 2. Digit '0' dipakai di Master (bahkan varian 16 char R) dan '1' di antrean aktif; '2' dieliminasi (tidak dihitung)
        Component::create([
            'part_number' => $prefix14 . '0R',
            'name' => 'Plat Subframe Kanan',
            'source' => 'master',
        ]);

        $batch = ComponentGeneratorBatch::create([
            'batch_number' => 'CG-202612-001',
            'title' => 'Batch Test Running',
            'status' => 'submitted',
            'requested_by' => $this->staff->id,
        ]);

        ComponentGeneratorItem::create([
            'batch_id' => $batch->id,
            'requested_name' => 'Item Aktif 1',
            'material_type' => 'Plat SPHC',
            'generated_code' => 'GEN-202612-001',
            'final_code' => $prefix14 . '1',
            'item_status' => 'verified_engineering',
        ]);

        ComponentGeneratorItem::create([
            'batch_id' => $batch->id,
            'requested_name' => 'Item Eliminasi',
            'material_type' => 'Plat SPHC',
            'generated_code' => 'GEN-202612-002',
            'final_code' => $prefix14 . '2',
            'item_status' => 'eliminated_duplicate',
        ]);

        $auto = $service->validateAndAssemble('C', null, [
            'sub_assembly' => 'SF',
            'material' => 'P1',
            'length' => '30',
            'width' => '700',
            'thickness' => '100',
        ], true);

        $this->assertSame($prefix14 . '2', $auto['code']);
        $this->assertSame(['0', '1'], $auto['running_info']['used_digits']);
        $this->assertSame('2', $auto['running_info']['suggested']);

        // 3. Penuhkan sisa 2..9 -> exhausted = true
        for ($d = 2; $d <= 9; $d++) {
            Component::create([
                'part_number' => $prefix14 . $d,
                'name' => "Plat Varian {$d}",
                'source' => 'master',
            ]);
        }

        $exhausted = $service->suggestNextRunningNumber($prefix14);
        $this->assertTrue($exhausted['exhausted']);
        $this->assertNull($exhausted['suggested']);
        $this->assertNotEmpty($exhausted['warning']);
    }

    public function test_admin_can_crud_bom_masters_and_add_new_level2_structure_dynamically(): void
    {
        // 1. Halaman 3-Tab Single Source of Truth dapat dibuka Admin & redirect tab lama aman
        $this->actingAs($this->admin)
            ->get(route('admin.generator-settings.index', ['tab' => 'sub_assembly']))
            ->assertRedirect(route('admin.generator-settings.index', ['tab' => 'bom_master', 'bom_group' => 'sub_assembly']));

        $this->actingAs($this->admin)
            ->get(route('admin.generator-settings.index', ['tab' => 'unit']))
            ->assertRedirect(route('admin.generator-settings.index', ['tab' => 'bom_master', 'bom_group' => 'karoseri']));

        $this->actingAs($this->admin)
            ->get(route('admin.generator-settings.index', ['tab' => 'bom_master', 'bom_group' => 'sub_assembly']))
            ->assertOk()
            ->assertSee('Master Kode BoM')
            ->assertSee('Struktur Kode 15 Char')
            ->assertSee('Dipakai Tahap 1');

        // 2. Admin menambahkan Sub Assembly baru "TH" (Tangki Hidrolik) -> langsung tampil di dropdown Tahap 1 Gudang!
        $this->actingAs($this->admin)
            ->post(route('admin.generator-settings.bom-masters.store'), [
                '_tab' => 'bom_master',
                'group_key' => 'sub_assembly',
                'code' => 'th',
                'name' => 'Tangki Hidrolik',
                'description' => 'Sub Assembly tangki oli hidrolik',
                'sort_order' => 120,
            ])
            ->assertRedirect(route('admin.generator-settings.index', ['tab' => 'bom_master', 'bom_group' => 'sub_assembly']));

        $this->actingAs($this->admin)
            ->get(route('component-generators.index'))
            ->assertOk()
            ->assertSee('[TH] Tangki Hidrolik')
            ->assertSee('[LO] Lodge')
            ->assertSee('[SA] Spatbor')
            ->assertSee('[SR] Side Protector')
            ->assertSee('[SB] Safety Block')
            ->assertSee('[DT] Dump Truck')
            ->assertSee('[TK] Tanki')
            ->assertSee('[SP] SPO')
            ->assertSee('Umum / Universal')
            ->assertSee('Plat Hardox');

        $thMaster = BomCodeMaster::forGroup('sub_assembly')->where('code', 'TH')->firstOrFail();
        $this->assertSame('TH', $thMaster->code);

        // 3. Admin mencoba simpan struktur baru yang totalnya != 15 karakter (14 char) -> harus ditolak!
        $invalidSegments = [
            ['key' => 'level', 'label' => 'Level', 'type' => 'fixed', 'length' => 1, 'default' => 'S'],
            ['key' => 'karoseri', 'label' => 'Karoseri', 'type' => 'master', 'length' => 2, 'master_group' => 'karoseri'],
            ['key' => 'sub_assembly', 'label' => 'Sub Assembly', 'type' => 'fixed', 'length' => 2, 'default' => 'TH'],
            ['key' => 'hydraulic', 'label' => 'Hidrolik', 'type' => 'master', 'length' => 2, 'master_group' => 'hydraulic'],
            ['key' => 'fixed_zeros', 'label' => 'Nol', 'type' => 'fixed_zero', 'length' => 6, 'default' => '000000'],
            ['key' => 'running', 'label' => 'Run', 'type' => 'running', 'length' => 1, 'default' => '0'],
        ];

        $this->actingAs($this->admin)
            ->post(route('admin.generator-settings.bom-structures.store'), [
                '_tab' => 'bom_structure',
                'sub_assembly_code' => 'TH',
                'name' => 'Level 2 — Tangki Hidrolik Invalid',
                'segments_json' => json_encode($invalidSegments),
            ])
            ->assertSessionHasErrors('segments');

        // 4. Admin simpan struktur Level 2 baru tepat 15 karakter (S + Karoseri2 + TH2 + Hidrolik2 + 0000 + Panjang3cm + Run1)
        $validSegments = [
            ['key' => 'level', 'label' => 'Kode Level', 'type' => 'fixed', 'length' => 1, 'default' => 'S'],
            ['key' => 'karoseri', 'label' => 'Tipe Karoseri', 'type' => 'master', 'length' => 2, 'master_group' => 'karoseri'],
            ['key' => 'sub_assembly', 'label' => 'Tipe Sub Assembly', 'type' => 'fixed', 'length' => 2, 'default' => 'TH'],
            ['key' => 'hydraulic', 'label' => 'Tipe Hidrolik', 'type' => 'master', 'length' => 2, 'master_group' => 'hydraulic'],
            ['key' => 'fixed_zeros', 'label' => 'Nilai Tetap', 'type' => 'fixed_zero', 'length' => 4, 'default' => '0000'],
            ['key' => 'length', 'label' => 'Panjang', 'type' => 'number_padded', 'length' => 3, 'unit' => 'cm'],
            ['key' => 'running', 'label' => 'Running Number', 'type' => 'running', 'length' => 1, 'default' => '0'],
        ];

        $this->actingAs($this->admin)
            ->post(route('admin.generator-settings.bom-structures.store'), [
                '_tab' => 'bom_structure',
                'sub_assembly_code' => 'TH',
                'name' => 'Level 2 — Tangki Hidrolik (TH)',
                'description' => 'Struktur custom 100% configuration-driven',
                'segments_json' => json_encode($validSegments),
            ])
            ->assertRedirect(route('admin.generator-settings.index', ['tab' => 'bom_structure']));

        // 5. Buktikan engine langsung mendukung TH tanpa perubahan kode PHP sama sekali!
        /** @var BomCodeGeneratorService $service */
        $service = app(BomCodeGeneratorService::class);
        $generated = $service->validateAndAssemble('S', 'TH', [
            'karoseri' => 'DT',
            'hydraulic' => 'D3',
            'length' => '120',
            'running' => '0',
        ]);
        $this->assertSame('SDTTHD300001200', $generated['code']);
        $this->assertSame(15, strlen($generated['code']));

        // 6. Proteksi hapus aman: TH tidak boleh dihapus karena masih dipakai oleh Struktur TH
        $this->actingAs($this->admin)
            ->delete(route('admin.generator-settings.bom-masters.destroy', $thMaster))
            ->assertSessionHas('error');
        $this->assertDatabaseHas('bom_code_masters', ['id' => $thMaster->id]);

        // 7. Proteksi hapus struktur statis inti Level A
        $coreA = BomCodeStructure::where('level_code', 'A')->firstOrFail();
        $this->actingAs($this->admin)
            ->delete(route('admin.generator-settings.bom-structures.destroy', $coreA))
            ->assertSessionHas('error');
        $this->assertDatabaseHas('bom_code_structures', ['id' => $coreA->id]);
    }

    public function test_preview_endpoint_rbac_and_stage2_engineering_verify_integration(): void
    {
        $payload = [
            'level_code' => 'C',
            'segments' => [
                'sub_assembly' => 'SF',
                'material' => 'P1',
                'length' => '30',
                'width' => '700',
                'thickness' => '100',
                'running' => '0',
            ],
            'auto_running' => true,
        ];

        // Staff gudang tanpa izin verify / admin role ditolak (403)
        $this->actingAs($this->staff)
            ->postJson(route('component-generators.bom.preview'), $payload)
            ->assertForbidden();

        // Engineering berizin verify -> 200 OK dengan kode tepat 15 char
        $this->actingAs($this->engineer)
            ->postJson(route('component-generators.bom.preview'), $payload)
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('result.code', 'CSFP10307001000')
            ->assertJsonPath('result.length', 15);

        // Admin juga diizinkan (untuk Simulator Admin Panel)
        $this->actingAs($this->admin)
            ->postJson(route('component-generators.bom.preview'), $payload)
            ->assertOk()
            ->assertJsonPath('result.code', 'CSFP10307001000');

        // Buat batch Tahap 1 Gudang & uji Modal Verify + auto-prefill + simpan metadata BoM + edit manual 16 char R
        $batch = ComponentGeneratorBatch::create([
            'batch_number' => 'CG-202612-099',
            'title' => 'Batch Uji Verify BoM',
            'status' => 'submitted',
            'requested_by' => $this->staff->id,
        ]);

        $item1 = ComponentGeneratorItem::create([
            'batch_id' => $batch->id,
            'requested_name' => 'Plat Gusset Subframe',
            'category' => 'subframe',
            'sub_assembly_type' => 'Subframe',
            'unit_type' => 'Dump Truck',
            'material_type' => 'Plat Hitam',
            'length_mm' => '300',
            'width_or_diameter_mm' => '7000',
            'thickness_or_height_mm' => '100',
            'photo_path' => 'uploads/component_generator/sample_gusset.png',
            'requester_notes' => 'Dipasang di pangkal subframe',
            'generated_code' => 'GEN-202612-099',
            'final_code' => 'GEN-202612-099',
            'final_name' => 'Plat Gusset Subframe',
            'item_status' => 'pending_engineering',
        ]);

        $item2 = ComponentGeneratorItem::create([
            'batch_id' => $batch->id,
            'requested_name' => 'Bracket Side Protector Kanan',
            'category' => 'subframe',
            'sub_assembly_type' => 'Side Protector',
            'unit_type' => 'SPO',
            'material_type' => 'Plat Hardox',
            'length_mm' => '300',
            'width_or_diameter_mm' => '7000',
            'thickness_or_height_mm' => '100',
            'photo_path' => 'uploads/component_generator/sample_drawing.pdf',
            'generated_code' => 'GEN-202612-100',
            'final_code' => 'GEN-202612-100',
            'final_name' => 'Bracket Side Protector Kanan',
            'item_status' => 'pending_engineering',
        ]);

        // Cek prefill service + auto-generate langsung 15 karakter dari data Gudang Tahap 1 (termasuk cek Running Number)
        /** @var BomCodeGeneratorService $service */
        $service = app(BomCodeGeneratorService::class);
        $prefill = $service->buildPrefillFromItem($item1);
        $this->assertSame('C', $prefill['level_code']);
        $this->assertSame('SF', $prefill['values']['sub_assembly']);
        $this->assertSame('DT', $prefill['values']['karoseri']);
        $this->assertSame('P1', $prefill['values']['material']);
        $this->assertSame('30', $prefill['dimensions_cm']['length']); // 300 mm -> 30 cm
        $this->assertSame('100', $prefill['dimensions_mm']['thickness']); // 100 mm -> 100 mm
        $this->assertSame('CSFP10307001000', $prefill['auto_generated_code']);
        $this->assertSame('C', $prefill['auto_generated_level']);
        $this->assertContains('sub_assembly', $prefill['stage1_prefilled_keys']);
        $this->assertContains('material', $prefill['stage1_prefilled_keys']);

        $prefill2 = $service->buildPrefillFromItem($item2);
        $this->assertSame('SR', $prefill2['values']['sub_assembly']);
        $this->assertSame('SP', $prefill2['values']['karoseri']);
        $this->assertSame('P4', $prefill2['values']['material']);
        $this->assertSame('CSRP40307001000', $prefill2['auto_generated_code']);

        // Modal Verify langsung terbuka Side-by-Side (tampilan bersih & proper): Level BoM menyatu di blok Konfirmasi Engineering,
        // strip kode 15 karakter monokrom, langsung mengisi auto_generated_code, drawer Koreksi Data Langkah 1, & fix :selected + x-effect
        $verifyModalRes = $this->actingAs($this->engineer)
            ->getJson(route('component-generators.modal', [$batch, 'verify']))
            ->assertOk();
        $verifyHtml = (string) $verifyModalRes->json('html');
        $this->assertStringContainsString('cg-bom-shared-config', $verifyHtml);
        $this->assertStringContainsString('data-cg-verify-side-preview', $verifyHtml);
        $this->assertStringContainsString('data-initial-code="CSFP10307001000"', $verifyHtml);
        $this->assertStringContainsString('Konfirmasi &amp; Lengkapi Data Engineering', $verifyHtml);
        $this->assertStringContainsString('Struktur Kode (15 Karakter)', $verifyHtml);
        $this->assertStringContainsString('Lampiran Langkah 1', $verifyHtml);
        $this->assertStringContainsString('Data Langkah 1 (Gudang)', $verifyHtml);
        $this->assertStringContainsString('Koreksi Data Langkah 1', $verifyHtml);
        $this->assertStringContainsString('Dari Langkah 1:', $verifyHtml);
        $this->assertStringContainsString('Identitas Final &amp; Simpan', $verifyHtml);
        $this->assertStringContainsString('Dipasang di pangkal subframe', $verifyHtml);
        $this->assertStringContainsString('Buka PDF Penuh', $verifyHtml);
        $this->assertStringContainsString('x-effect="const v = String(values[seg.key]', $verifyHtml);
        $this->assertStringNotContainsString('Buka Generator Kode BoM', $verifyHtml);
        $this->assertStringNotContainsString('Cek Running Otomatis', $verifyHtml);
        $this->assertStringNotContainsString('PREVIEW ID NUMBER REAL-TIME', $verifyHtml);
        $this->assertStringNotContainsString('activeStructure.description', $verifyHtml);

        // Engineering verifikasi item 1 memakai hasil generator 15 char + simpan metadata BoM
        $this->actingAs($this->engineer)
            ->postJson(route('component-generators.verify-item', [$batch, $item1]), [
                'action' => 'verify',
                'final_code' => 'CSFP10307001000',
                'final_name' => 'PLAT GUSSET SUBFRAME',
                'material_type' => 'Plat SPHC 10mm',
                'bom_level' => 'C',
                'bom_sub_assembly_code' => '',
                'bom_segments_payload' => json_encode(['sub_assembly' => 'SF', 'material' => 'P1', 'length' => '030', 'width' => '700', 'thickness' => '100', 'running' => '0']),
            ])
            ->assertOk();

        $item1->refresh();
        $this->assertSame('CSFP10307001000', $item1->final_code);
        $this->assertSame('C', $item1->bom_level);
        $this->assertSame('SF', $item1->bom_segments_payload['sub_assembly'] ?? null);

        // Engineering tetap diizinkan edit manual 16 karakter (mis. akhiran R kanan)
        $this->actingAs($this->engineer)
            ->postJson(route('component-generators.verify-item', [$batch, $item2]), [
                'action' => 'verify',
                'final_code' => 'CSFP10307001000R',
                'final_name' => 'BRACKET SUBFRAME KANAN',
                'material_type' => 'Plat SPHC 10mm',
                'bom_level' => 'C',
                'bom_segments_payload' => json_encode(['sub_assembly' => 'SF', 'material' => 'P1']),
            ])
            ->assertOk();

        $item2->refresh();
        $this->assertSame('CSFP10307001000R', $item2->final_code);
        $this->assertSame('verified_engineering', $item2->item_status);

        // Uji auto-generate pada item pending baru saat digit 0 sudah dipakai Master Komponen -> otomatis loncat ke digit 1!
        Component::create([
            'part_number' => 'CMFP10020020410',
            'name' => 'Existing Main Frame Part 0',
            'source' => 'master',
        ]);
        $itemAutoSkip = ComponentGeneratorItem::create([
            'batch_id' => $batch->id,
            'requested_name' => 'mose baru',
            'category' => 'potong_chassis',
            'sub_assembly_type' => 'Main Frame',
            'unit_type' => 'Dump Truck',
            'material_type' => 'Plat Hitam',
            'length_mm' => '22',
            'width_or_diameter_mm' => '21',
            'thickness_or_height_mm' => '41',
            'generated_code' => 'GEN-202612-101',
            'final_code' => 'GEN-202612-101',
            'final_name' => 'mose baru',
            'item_status' => 'pending_engineering',
        ]);
        $prefillAutoSkip = $service->buildPrefillFromItem($itemAutoSkip);
        $this->assertSame('CMFP10020020411', $prefillAutoSkip['auto_generated_code']);
        $this->assertSame('1', $prefillAutoSkip['values']['running']);
        $this->assertSame(['0'], $prefillAutoSkip['initial_result']['running_info']['used_digits']);
    }
}

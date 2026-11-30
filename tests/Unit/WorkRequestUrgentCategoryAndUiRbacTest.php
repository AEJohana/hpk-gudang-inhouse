<?php

namespace Tests\Unit;

use App\Models\Component;
use App\Models\Department;
use App\Models\Location;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WorkRequest;
use App\Models\Zone;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class WorkRequestUrgentCategoryAndUiRbacTest extends TestCase
{
    protected User $operatorMesin;
    protected User $viewerKomponen;
    protected User $editorKomponen;
    protected Warehouse $wh;
    protected Zone $zone;
    protected Location $rack;

    protected function setUp(): void
    {
        parent::setUp();

        $tables = [
            'ecrs', 'activity_log', 'work_request_logs', 'work_request_steps', 'work_requests',
            'stock_balances', 'components', 'locations', 'zones', 'warehouses',
            'departments', 'settings', 'role_has_permissions', 'model_has_permissions',
            'model_has_roles', 'permissions', 'roles', 'users',
        ];
        foreach ($tables as $t) {
            Schema::dropIfExists($t);
        }

        Schema::create('users', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('name');
            $table->string('username')->nullable();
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

        Schema::create('ecrs', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('ecr_number')->nullable();
            $table->unsignedBigInteger('component_id');
            $table->unsignedBigInteger('requested_by_user_id')->nullable();
            $table->string('title')->nullable();
            $table->string('status')->default('submitted');
            $table->timestamps();
        });

        Schema::create('work_requests', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('wri_number')->unique();
            $table->unsignedBigInteger('component_id')->nullable();
            $table->unsignedBigInteger('requested_by_user_id')->nullable();
            $table->string('dept_pengaju')->default('Gudang');
            $table->string('dept_penerima')->default('Dept Laser Cutting');
            $table->string('routing_text')->nullable();
            $table->string('priority')->default('normal');
            $table->string('status')->default('Dalam antrian');
            $table->string('current_process_status')->nullable();
            $table->decimal('quantity_requested', 12, 2)->default(0);
            $table->decimal('quantity_produced', 12, 2)->default(0);
            $table->decimal('quantity_received', 12, 2)->default(0);
            $table->decimal('quantity_defect', 12, 2)->default(0);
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
            $table->integer('print_count')->default(0);
            $table->timestamps();
        });

        Schema::create('work_request_steps', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('work_request_id');
            $table->integer('step_number');
            $table->unsignedBigInteger('machine_id')->nullable();
            $table->string('process_name');
            $table->string('status')->default('pending');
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

        $perms = [
            'work-request.view', 'work-request.create', 'work-request.process',
            'master-komponen.view', 'master-komponen.create', 'master-komponen.edit',
            'material-handling.view', 'material-handling.manage',
            'transaksi-komponen.create', 'label-qr.create', 'ecr.create',
        ];
        foreach ($perms as $p) {
            Permission::create(['name' => $p, 'guard_name' => 'web']);
        }

        $roleOp = Role::create(['name' => 'operator', 'guard_name' => 'web']);
        $roleStaff = Role::create(['name' => 'staff', 'guard_name' => 'web']);

        Department::create(['code' => 'LSR', 'name' => 'Dept Laser Cutting', 'type' => 'production', 'is_active' => true]);
        Department::create(['code' => 'GDG', 'name' => 'Dept Gudang', 'type' => 'warehouse', 'is_active' => true]);

        $this->wh = Warehouse::create(['code' => 'WH-HPK-1', 'name' => 'Gedung 1', 'is_active' => true]);
        $this->zone = Zone::create(['warehouse_id' => $this->wh->id, 'code' => '1', 'name' => 'Area 1', 'is_active' => true]);
        $this->rack = Location::create([
            'warehouse_id' => $this->wh->id,
            'zone_id' => $this->zone->id,
            'zone_code' => '1',
            'zone_name' => 'Area 1',
            'rack_code' => 'R1',
            'rack_number' => 'Rak 1',
        ]);

        $this->operatorMesin = User::create([
            'name' => 'Operator Laser',
            'username' => 'op_laser',
            'password' => bcrypt('secret'),
            'role' => 'operator',
            'work_area' => 'mesin_center',
            'department' => 'Laser',
            'email_verified_at' => now(),
        ]);
        $this->operatorMesin->assignRole($roleOp);
        $this->operatorMesin->givePermissionTo(['work-request.view', 'work-request.create', 'work-request.process']);

        $this->viewerKomponen = User::create([
            'name' => 'Viewer Komponen',
            'username' => 'viewer_komp',
            'password' => bcrypt('secret'),
            'role' => 'operator',
            'work_area' => 'mesin_center',
            'department' => 'Laser',
            'email_verified_at' => now(),
        ]);
        $this->viewerKomponen->assignRole($roleOp);
        $this->viewerKomponen->givePermissionTo(['master-komponen.view']);

        $this->editorKomponen = User::create([
            'name' => 'Editor Komponen',
            'username' => 'editor_komp',
            'password' => bcrypt('secret'),
            'role' => 'staff',
            'work_area' => 'gudang',
            'department' => 'Gudang',
            'can_access_all_departments' => true,
            'email_verified_at' => now(),
        ]);
        $this->editorKomponen->assignRole($roleStaff);
        $this->editorKomponen->givePermissionTo(['master-komponen.view', 'master-komponen.create', 'master-komponen.edit', 'work-request.view', 'material-handling.view']);
    }

    public function test_create_wr_shows_normal_urgent_options_and_urgent_does_not_bypass_approval(): void
    {
        // Form create WR menampilkan opsi Normal dan Urgent (hanya 2 pilihan, tanpa Tinggi/High)
        $resCreate = $this->actingAs($this->operatorMesin)->get('/work-requests/create');
        $resCreate->assertStatus(200);
        $resCreate->assertSee('Prioritas Pengerjaan');
        $resCreate->assertSee('Normal');
        $resCreate->assertSee('Urgent');

        $comp = Component::create([
            'part_number' => 'SIDE-001',
            'name' => 'SIDE FRAME B UPPER',
            'category' => 'subframe',
            'uom' => 'PCS',
            'default_location_id' => $this->rack->id,
            'source' => 'master',
        ]);

        // Kirim 2 item: Normal & Urgent sebagai operator biasa
        $resStore = $this->actingAs($this->operatorMesin)->post('/work-requests/bulk-store', [
            'dept_pengaju' => 'Dept Laser Cutting',
            'cart_data' => json_encode([
                [
                    'component_id' => $comp->id,
                    'quantity' => 5,
                    'department_name' => 'Dept Laser Cutting',
                    'priority' => 'normal',
                ],
                [
                    'component_id' => $comp->id,
                    'quantity' => 3,
                    'department_name' => 'Dept Laser Cutting',
                    'priority' => 'urgent_line_stop',
                ],
            ]),
        ]);
        $resStore->assertRedirect();

        $normalWr = WorkRequest::where('priority', 'normal')->firstOrFail();
        $urgentWr = WorkRequest::where('priority', 'urgent_line_stop')->firstOrFail();

        // Urgent murni informasi: TIDAK auto-bypass approval pengaju bagi operator biasa
        $this->assertSame('Menunggu', $normalWr->approval_pengaju);
        $this->assertSame('Menunggu', $urgentWr->approval_pengaju);
        $this->assertSame('Urgent', $urgentWr->priority_badge['label']);
        $this->assertSame('Normal', $normalWr->priority_badge['label']);
    }

    public function test_wr_index_displays_read_only_category_below_part_number_with_dash_for_empty_and_non_master(): void
    {
        $masterCategorized = Component::create([
            'part_number' => 'CSRP1120140020',
            'name' => 'SIDE FRAME B UPPER',
            'category' => 'subframe',
            'uom' => 'PCS',
            'source' => 'master',
        ]);
        $masterUncategorized = Component::create([
            'part_number' => 'UNCAT-001',
            'name' => 'KOMPONEN TANPA KATEGORI',
            'category' => null,
            'uom' => 'PCS',
            'source' => 'master',
        ]);
        $adHocComp = Component::create([
            'part_number' => 'NEW-20261130-ABCD',
            'name' => 'KOMPONEN NON MASTER',
            'category' => 'assy',
            'uom' => 'PCS',
            'source' => 'wr_adhoc',
        ]);

        foreach ([$masterCategorized, $masterUncategorized, $adHocComp] as $idx => $comp) {
            WorkRequest::create([
                'wri_number' => "WR/Dept Laser Cutting/20261130/0{$idx}/PART/1",
                'component_id' => $comp->id,
                'requested_by_user_id' => $this->operatorMesin->id,
                'dept_pengaju' => 'Dept Laser Cutting',
                'dept_penerima' => 'Dept Laser Cutting',
                'priority' => $idx === 1 ? 'urgent_line_stop' : 'normal',
                'status' => 'Dalam antrian',
                'quantity_requested' => 10,
                'approval_pengaju' => 'Menunggu',
                'approval_penerima' => 'Menunggu',
            ]);
        }

        // Akses sebagai user yang punya izin edit komponen sekalipun, di tabel WR tetap murni informasi (tidak ada + Pilih Kategori / Belum Dikategorikan)
        $res = $this->actingAs($this->editorKomponen)->get('/work-requests');
        $res->assertStatus(200);
        $res->assertSee('CSRP1120140020');
        $res->assertSee('Subframe');
        $res->assertSee('UNCAT-001');
        $res->assertSee('NEW-20261130-ABCD');
        $res->assertDontSee('+ Pilih Kategori');
        $res->assertDontSee('Belum Dikategorikan');

        // Non-master adHoc ber-kategori 'assy' di DB tidak menampilkan 'Assy' pada kolom komponen WR (harus '-')
        $html = $res->getContent();
        $adhocPos = strpos($html, 'NEW-20261130-ABCD');
        $this->assertNotFalse($adhocPos);
        $snippet = substr($html, $adhocPos, 350);
        $this->assertStringNotContainsString('Assy', $snippet);
    }

    public function test_unauthorized_action_buttons_are_hidden_across_wr_and_master_components(): void
    {
        $comp = Component::create([
            'part_number' => 'PART-RBAC-01',
            'name' => 'Bracket RBAC Test',
            'category' => null,
            'uom' => 'PCS',
            'source' => 'master',
        ]);

        // 1. Operator Mesin tanpa material-handling.view tidak boleh melihat tombol Material Handling di WR
        $resWr = $this->actingAs($this->operatorMesin)->get('/work-requests');
        $resWr->assertStatus(200);
        $resWr->assertDontSee('route(\'work-station-supplies.index\')');
        $resWr->assertDontSee(route('work-station-supplies.index'));

        // 2. Editor dengan material-handling.view Melihat tombol Material Handling
        $resWrAllowed = $this->actingAs($this->editorKomponen)->get('/work-requests');
        $resWrAllowed->assertStatus(200);
        $resWrAllowed->assertSee(route('work-station-supplies.index'));

        // 3. Viewer Master Komponen tanpa create/edit/transaksi tidak melihat Import Excel, + Komponen Baru, Edit, + Pilih Kategori, Tentukan Rak
        $resCompIndex = $this->actingAs($this->viewerKomponen)->get('/components');
        $resCompIndex->assertStatus(200);
        $resCompIndex->assertDontSee('Import Excel');
        $resCompIndex->assertDontSee('+ Komponen Baru');
        $resCompIndex->assertDontSee('+ Pilih Kategori');
        $resCompIndex->assertDontSee('Tentukan Rak');
        $resCompIndex->assertDontSee(route('components.edit', $comp));

        $resCompShow = $this->actingAs($this->viewerKomponen)->get("/components/{$comp->id}");
        $resCompShow->assertStatus(200);
        $resCompShow->assertDontSee('Edit Data');
        $resCompShow->assertDontSee('Atur Lokasi Rak Sekarang');
        $resCompShow->assertDontSee('Pilih Kategori Sekarang');
        $resCompShow->assertDontSee(route('transactions.create', ['component_id' => $comp->id]));
        $resCompShow->assertDontSee(route('qr-requests.create', ['component_id' => $comp->id]));
        $resCompShow->assertDontSee(route('ecrs.create', ['component_id' => $comp->id]));

        // 4. Editor dengan create & edit Melihat tombol-tombol tersebut
        $resCompEditor = $this->actingAs($this->editorKomponen)->get('/components');
        $resCompEditor->assertStatus(200);
        $resCompEditor->assertSee('Import Excel');
        $resCompEditor->assertSee('+ Komponen Baru');
        $resCompEditor->assertSee(route('components.edit', $comp));
    }

    public function test_all_modified_blade_views_compile_cleanly(): void
    {
        $views = [
            'resources/views/work_requests/create.blade.php',
            'resources/views/work_requests/index.blade.php',
            'resources/views/work_requests/show.blade.php',
            'resources/views/work_requests/partials/_table_content.blade.php',
            'resources/views/work_requests/partials/detail_modal.blade.php',
            'resources/views/master_components/index.blade.php',
            'resources/views/master_components/show.blade.php',
            'resources/views/work_station_supplies/partials/_task_list.blade.php',
            'resources/views/transactions/index.blade.php',
            'resources/views/transactions/create.blade.php',
            'resources/views/transactions/work_station_supply.blade.php',
            'resources/views/ecrs/index.blade.php',
            'resources/views/ecrs/show.blade.php',
            'resources/views/disposals/index.blade.php',
            'resources/views/disposals/show.blade.php',
            'resources/views/qr_requests/index.blade.php',
            'resources/views/cycle_counts/index.blade.php',
            'resources/views/cycle_counts/show.blade.php',
        ];

        foreach ($views as $relative) {
            $path = base_path($relative);
            $this->assertFileExists($path);
            $compiled = Blade::compileString(file_get_contents($path));
            $this->assertNotEmpty($compiled, "Failed compiling {$relative}");
        }
    }
}

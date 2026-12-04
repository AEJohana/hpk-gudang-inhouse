<?php

namespace Tests\Unit;

use App\Models\Component;
use App\Models\CycleCount;
use App\Models\Location;
use App\Models\StockBalance;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\Zone;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class LocationMasterAndRackSlotPickerTest extends TestCase
{
    protected Warehouse $wh1;
    protected Warehouse $wh2;
    protected Zone $zone1;
    protected Zone $zone2;
    protected User $admin;
    protected User $staffGudang;
    protected User $operatorMesin;

    protected function setUp(): void
    {
        parent::setUp();

        $tables = [
            'activity_log', 'cycle_count_items', 'cycle_counts', 'disposal_items',
            'transaction_items', 'work_requests', 'stock_balances', 'components',
            'locations', 'zones', 'warehouses', 'settings', 'role_has_permissions',
            'model_has_permissions', 'model_has_roles', 'permissions', 'roles', 'users',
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
            $table->string('department')->nullable();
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

        Schema::create('warehouses', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('code')->unique();
            $table->string('name');
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->integer('grid_columns')->default(16);
            $table->integer('grid_rows')->default(12);
            $table->decimal('width_meters', 8, 2)->default(24);
            $table->decimal('length_meters', 8, 2)->default(32);
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('zones', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('warehouse_id')->nullable();
            $table->string('code');
            $table->string('name');
            $table->string('type')->default('storage');
            $table->text('description')->nullable();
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
            $table->string('aisle')->nullable();
            $table->string('rack_number')->nullable();
            $table->string('storage_type')->default('rack');
            $table->string('rack_code')->nullable();
            $table->string('bin_level')->nullable();
            $table->integer('total_levels')->default(4);
            $table->integer('slots_per_level')->default(10);
            $table->text('level_slots_config')->nullable();
            $table->text('description')->nullable();
            $table->integer('max_capacity')->default(100);
            $table->integer('grid_x')->nullable();
            $table->integer('grid_y')->nullable();
            $table->integer('grid_w')->default(1);
            $table->integer('grid_h')->default(1);
            $table->string('color')->nullable();
            $table->timestamps();
        });

        Schema::create('components', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('part_number')->unique();
            $table->string('name');
            $table->string('category')->nullable();
            $table->unsignedBigInteger('component_category_id')->nullable();
            $table->string('uom')->default('PCS');
            $table->string('length_mm')->nullable();
            $table->string('width_or_diameter_mm')->nullable();
            $table->string('thickness_or_height_mm')->nullable();
            $table->unsignedBigInteger('uom_id')->nullable();
            $table->text('specification')->nullable();
            $table->integer('minimum_stock')->default(0);
            $table->integer('maximum_stock')->nullable();
            $table->unsignedBigInteger('default_location_id')->nullable();
            $table->string('default_shelf_level')->nullable();
            $table->string('default_slot_number')->nullable();
            $table->string('image_path')->nullable();
            $table->string('qr_code_payload')->nullable();
            $table->boolean('is_active')->default(true);
            $table->string('source', 20)->default('master');
            $table->timestamps();
        });

        Schema::create('stock_balances', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('component_id');
            $table->unsignedBigInteger('location_id');
            $table->decimal('quantity', 12, 2)->default(0);
            $table->string('shelf_level')->nullable();
            $table->string('slot_number')->nullable();
            $table->string('specific_location_code')->nullable();
            $table->string('batch_lot_number')->nullable();
            $table->timestamps();
        });

        Schema::create('transaction_items', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('transaction_id');
            $table->unsignedBigInteger('component_id');
            $table->unsignedBigInteger('from_location_id')->nullable();
            $table->unsignedBigInteger('to_location_id')->nullable();
            $table->decimal('quantity', 12, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('work_requests', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('wri_number')->unique();
            $table->unsignedBigInteger('component_id')->nullable();
            $table->unsignedBigInteger('target_location_id')->nullable();
            $table->timestamps();
        });

        Schema::create('disposal_items', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('disposal_id');
            $table->unsignedBigInteger('component_id');
            $table->unsignedBigInteger('from_location_id')->nullable();
            $table->decimal('quantity', 12, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('cycle_counts', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('count_number')->unique();
            $table->string('zone_target');
            $table->date('count_date');
            $table->text('notes')->nullable();
            $table->string('status')->default('in_progress');
            $table->unsignedBigInteger('conducted_by')->nullable();
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamp('reconciled_at')->nullable();
            $table->timestamps();
        });

        Schema::create('cycle_count_items', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('cycle_count_id');
            $table->unsignedBigInteger('component_id');
            $table->unsignedBigInteger('location_id');
            $table->decimal('system_qty', 12, 2)->default(0);
            $table->decimal('physical_qty', 12, 2)->default(0);
            $table->decimal('variance_qty', 12, 2)->default(0);
            $table->text('variance_reason')->nullable();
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
            'lokasi-rak.view', 'lokasi-rak.create', 'lokasi-rak.edit', 'lokasi-rak.delete',
            'master-komponen.view', 'master-komponen.create', 'master-komponen.edit',
            'cycle-count.view', 'cycle-count.create', 'cycle-count.approve',
        ];
        foreach ($perms as $p) {
            Permission::create(['name' => $p, 'guard_name' => 'web']);
        }

        $roleAdmin = Role::create(['name' => 'admin_gudang', 'guard_name' => 'web']);
        $roleAdmin->givePermissionTo($perms);

        $roleStaff = Role::create(['name' => 'staff', 'guard_name' => 'web']);
        $roleOp = Role::create(['name' => 'operator', 'guard_name' => 'web']);

        $this->wh1 = Warehouse::create(['code' => 'WH-HPK-1', 'name' => 'Gedung 1', 'is_active' => true]);
        $this->wh2 = Warehouse::create(['code' => 'WH-HPK-2', 'name' => 'Gedung 2', 'is_active' => true]);
        $this->zone1 = Zone::create(['warehouse_id' => $this->wh1->id, 'code' => '1', 'name' => 'Area 1 - Pabrik Karoseri HPK', 'is_active' => true]);
        $this->zone2 = Zone::create(['warehouse_id' => $this->wh2->id, 'code' => '2', 'name' => 'Area Fabrikasi & Staging Trailer', 'is_active' => true]);

        $this->admin = User::create([
            'name' => 'Admin HPK',
            'username' => 'admin_hpk',
            'password' => bcrypt('secret'),
            'role' => 'admin_gudang',
            'work_area' => 'semua',
            'email_verified_at' => now(),
        ]);
        $this->admin->assignRole($roleAdmin);

        $this->staffGudang = User::create([
            'name' => 'Staff Gudang',
            'username' => 'staff_gudang_hpk',
            'password' => bcrypt('secret'),
            'role' => 'staff',
            'work_area' => 'gudang',
            'email_verified_at' => now(),
        ]);
        $this->staffGudang->assignRole($roleStaff);
        $this->staffGudang->givePermissionTo(['lokasi-rak.view', 'lokasi-rak.create', 'lokasi-rak.edit', 'lokasi-rak.delete']);

        $this->operatorMesin = User::create([
            'name' => 'Operator Mesin',
            'username' => 'op_mesin_hpk',
            'password' => bcrypt('secret'),
            'role' => 'operator',
            'work_area' => 'mesin_center',
            'email_verified_at' => now(),
        ]);
        $this->operatorMesin->assignRole($roleOp);
    }

    public function test_removed_map_routes_return_404_and_rbac_controls_locations_master(): void
    {
        // 1. Removed 2D map endpoints must be gone
        $this->actingAs($this->admin)->get('/warehouse-map')->assertStatus(404);
        $this->actingAs($this->admin)->get('/locations')->assertStatus(404);

        // 2. Staff Gudang can access /locations-master, Operator Mesin without permission is forbidden
        $this->actingAs($this->staffGudang)->get('/locations-master')->assertStatus(200);
        $this->actingAs($this->operatorMesin)->get('/locations-master')->assertStatus(403);

        // 3. Staff Gudang CAN create rack with simplified payload (no warehouse, zone, mode, aisle, description)
        $resCreate = $this->actingAs($this->staffGudang)->post('/locations-master', [
            'storage_type' => 'rack',
            'rack_number_seq' => 25,
            'total_levels' => 12,
            'slots_per_level' => 30,
        ]);
        $resCreate->assertRedirect('/locations-master');
        $this->assertDatabaseHas('locations', [
            'rack_code' => 'R25',
            'rack_number' => 'Rak 25',
            'total_levels' => 12,
            'slots_per_level' => 30,
        ]);

        // 3b. Staff Gudang CAN create Floor location (Floor 1, automatically 1x1)
        $resFloor = $this->actingAs($this->staffGudang)->post('/locations-master', [
            'storage_type' => 'floor',
            'rack_number_seq' => 1,
        ]);
        $resFloor->assertRedirect('/locations-master');
        $this->assertDatabaseHas('locations', [
            'rack_code' => 'Floor 1',
            'rack_number' => 'Floor 1',
            'storage_type' => 'floor',
            'total_levels' => 1,
            'slots_per_level' => 1,
        ]);

        // 3c. Staff Gudang CAN create custom manual Floor names (e.g. Floor R7, Floor 1A) and HOLDING is blocked
        $this->actingAs($this->staffGudang)->post('/locations-master', [
            'storage_type' => 'floor',
            'floor_name' => 'Floor R7',
        ])->assertRedirect('/locations-master');

        $floorR7 = Location::where('rack_code', 'Floor R7')->firstOrFail();
        $this->assertSame('Floor R7', $floorR7->display_rack_name);
        $this->assertTrue($floorR7->is_pallet);

        $this->actingAs($this->staffGudang)->put("/locations-master/{$floorR7->id}", [
            'storage_type' => 'floor',
            'floor_name' => 'Floor R7A',
        ])->assertRedirect('/locations-master');

        $this->assertDatabaseHas('locations', [
            'id' => $floorR7->id,
            'rack_code' => 'Floor R7A',
            'rack_number' => 'Floor R7A',
        ]);

        $this->actingAs($this->staffGudang)->post('/locations-master', [
            'storage_type' => 'floor',
            'floor_name' => 'HOLDING',
        ])->assertSessionHasErrors('floor_name');

        $this->actingAs($this->staffGudang)->post('/locations-master', [
            'storage_type' => 'floor',
            'floor_name' => 'floor r7a',
        ])->assertSessionHasErrors('floor_name');

        $newLoc = Location::where('rack_code', 'R25')->firstOrFail();

        // 4. Staff Gudang can view rack contents page & edit rack
        $this->actingAs($this->staffGudang)->get("/locations-master/{$newLoc->id}")->assertStatus(200);

        $this->actingAs($this->staffGudang)->put("/locations-master/{$newLoc->id}", [
            'storage_type' => 'rack',
            'rack_number_seq' => 25,
            'total_levels' => 15,
            'slots_per_level' => 32,
        ])->assertRedirect('/locations-master');

        $newLoc->refresh();
        $this->assertSame(15, $newLoc->total_levels);
        $this->assertSame(32, $newLoc->slots_per_level);

        // 5. Empty unused rack CAN be deleted
        $this->actingAs($this->staffGudang)->delete("/locations-master/{$newLoc->id}")
            ->assertRedirect('/locations-master');
        $this->assertDatabaseMissing('locations', ['id' => $newLoc->id]);
    }

    public function test_delete_protection_blocks_holding_and_in_use_racks(): void
    {
        $holding = Location::ensureUnassignedLocationExists();
        $usedRack = Location::create([
            'warehouse_id' => $this->wh1->id,
            'zone_id' => $this->zone1->id,
            'zone_code' => '1',
            'zone_name' => $this->zone1->name,
            'rack_code' => 'R5',
            'rack_number' => 'Rak 5',
            'storage_type' => 'rack',
            'total_levels' => 4,
            'slots_per_level' => 10,
        ]);

        $comp = Component::create([
            'part_number' => 'PART-LOC-LOCK',
            'name' => 'Bracket Terkunci',
            'uom' => 'PCS',
            'default_location_id' => $usedRack->id,
            'default_shelf_level' => 'L4',
            'default_slot_number' => '07',
        ]);
        StockBalance::create([
            'component_id' => $comp->id,
            'location_id' => $usedRack->id,
            'quantity' => 50,
            'shelf_level' => 'L4',
            'slot_number' => '07',
            'specific_location_code' => '1-R5-L4-07',
        ]);

        // HOLDING cannot be deleted
        $this->actingAs($this->admin)->delete("/admin/locations-master/{$holding->id}")
            ->assertSessionHas('error');
        $this->assertDatabaseHas('locations', ['id' => $holding->id]);

        // In-use rack cannot be deleted
        $this->actingAs($this->admin)->delete("/admin/locations-master/{$usedRack->id}")
            ->assertSessionHas('error');
        $this->assertDatabaseHas('locations', ['id' => $usedRack->id]);
    }

    public function test_component_picker_saves_shelf_and_slot_and_clears_holding_transit(): void
    {
        $holding = Location::ensureUnassignedLocationExists();
        $rak5 = Location::create([
            'warehouse_id' => $this->wh1->id,
            'zone_id' => $this->zone1->id,
            'zone_code' => '1',
            'zone_name' => $this->zone1->name,
            'rack_code' => 'R5',
            'rack_number' => 'Rak 5',
            'storage_type' => 'rack',
            'total_levels' => 4,
            'slots_per_level' => 10,
        ]);
        $boxBiru = Location::create([
            'warehouse_id' => $this->wh1->id,
            'zone_id' => $this->zone1->id,
            'zone_code' => '1',
            'zone_name' => $this->zone1->name,
            'rack_code' => 'BOX-BIRU',
            'rack_number' => 'Box Biru (Container)',
            'storage_type' => 'rack',
            'total_levels' => 4,
            'slots_per_level' => 10,
        ]);

        // 1. Create component unassigned -> sits in HOLDING with HOLDING-TRANSIT
        $this->actingAs($this->admin)->post('/components', [
            'part_number' => 'TEST-HOLDING-01',
            'name' => 'Komponen Awal',
            'uom' => 'Pcs',
            'initial_stock' => 25,
        ])->assertRedirect();

        $comp = Component::where('part_number', 'TEST-HOLDING-01')->firstOrFail();
        $this->assertNull($comp->default_location_id);
        $this->assertDatabaseHas('stock_balances', [
            'component_id' => $comp->id,
            'location_id' => $holding->id,
            'specific_location_code' => 'HOLDING-TRANSIT',
        ]);

        // 2. Edit component: move to Rak 5 Lantai 7 Slot 15 -> StockBalance moves & HOLDING-TRANSIT replaced cleanly
        $this->actingAs($this->admin)->put("/components/{$comp->id}", [
            'name' => 'Komponen Awal',
            'category' => 'assy',
            'uom' => 'Pcs',
            'default_location_id' => $rak5->id,
            'default_shelf_level' => '7',
            'default_slot_number' => '15',
        ])->assertRedirect();

        $comp->refresh();
        $this->assertSame($rak5->id, $comp->default_location_id);
        $this->assertSame('L7', $comp->default_shelf_level);
        $this->assertSame('15', $comp->default_slot_number);
        $this->assertSame('R5-L7-15', $comp->default_full_location_code);

        $sb = StockBalance::where('component_id', $comp->id)->firstOrFail();
        $this->assertSame($rak5->id, $sb->location_id);
        $this->assertSame('L7', $sb->shelf_level);
        $this->assertSame('15', $sb->slot_number);
        $this->assertSame('R5-L7-15', $sb->specific_location_code);

        // 2b. Rack movement via Edit Komponen must log 'rack_moved' with user identity (causer_id)
        $this->assertDatabaseHas('activity_log', [
            'subject_type' => Component::class,
            'subject_id' => $comp->id,
            'event' => 'rack_moved',
            'causer_id' => $this->admin->id,
        ]);

        // 2c. Component show page renders Rincian Transaksi & History Perpindahan Rak cleanly
        $this->actingAs($this->admin)->get("/components/{$comp->id}")
            ->assertStatus(200)
            ->assertSee('Rincian Transaksi Keluar / Masuk')
            ->assertSee('History Perpindahan Rak')
            ->assertSee($this->admin->name);

        // 3. BOX-BIRU computed location code must NOT have zone prefix
        $boxSb = new StockBalance([
            'location_id' => $boxBiru->id,
            'shelf_level' => 'L1',
            'slot_number' => '01',
        ]);
        $boxSb->setRelation('location', $boxBiru);
        $this->assertSame('BOX-BIRU-L1-01', $boxSb->computed_location_code);
    }

    public function test_migration_moves_area2_racks_to_warehouse2_and_syncs_levels(): void
    {
        $rak2Area2 = Location::create([
            'warehouse_id' => $this->wh1->id, // salah gedung sebelum migrasi
            'zone_id' => null,
            'zone_code' => '2',
            'zone_name' => 'Area 2',
            'rack_code' => 'R2',
            'rack_number' => 'Rak 2',
            'storage_type' => 'rack',
            'total_levels' => 2,
            'slots_per_level' => 4,
        ]);

        $comp = Component::create([
            'part_number' => 'AREA2-TEST',
            'name' => 'Part Area 2',
            'uom' => 'PCS',
            'default_location_id' => $rak2Area2->id,
        ]);
        StockBalance::create([
            'component_id' => $comp->id,
            'location_id' => $rak2Area2->id,
            'shelf_level' => 'L4',
            'slot_number' => '16',
            'specific_location_code' => '2-R2-L4-16',
            'quantity' => 12,
        ]);

        Artisan::call('migrate', ['--path' => 'database/migrations/2026_11_30_120000_migrate_rack_permissions_and_fix_locations.php']);

        $rak2Area2->refresh();
        $this->assertSame($this->wh2->id, $rak2Area2->warehouse_id);
        $this->assertSame($this->zone2->id, $rak2Area2->zone_id);
        $this->assertSame(4, $rak2Area2->total_levels);
        $this->assertSame(16, $rak2Area2->slots_per_level);

        // Verify CycleCount dynamic zones support Area 2 now
        $this->actingAs($this->admin)->get('/cycle-counts/create')
            ->assertStatus(200)
            ->assertSee('Area 2');

        $this->actingAs($this->admin)->post('/cycle-counts', [
            'zone_target' => '2',
            'count_date' => '2026-11-30',
            'notes' => 'Opname Area 2',
        ])->assertRedirect();

        $cc = CycleCount::where('zone_target', '2')->first();
        $this->assertNotNull($cc);
        $this->assertSame(1, $cc->items()->count());
    }

    public function test_modified_blade_views_compile_cleanly(): void
    {
        $views = [
            'resources/views/dashboard.blade.php',
            'resources/views/layouts/app.blade.php',
            'resources/views/layouts/navigation.blade.php',
            'resources/views/admin/locations/index.blade.php',
            'resources/views/admin/locations/partials/_master_content.blade.php',
            'resources/views/locations/show.blade.php',
            'resources/views/master_components/partials/_rack_slot_picker.blade.php',
            'resources/views/master_components/create.blade.php',
            'resources/views/master_components/edit.blade.php',
            'resources/views/master_components/show.blade.php',
            'resources/views/admin/users/create.blade.php',
            'resources/views/admin/users/edit.blade.php',
        ];

        foreach ($views as $relative) {
            $path = base_path($relative);
            $this->assertFileExists($path);
            $compiled = Blade::compileString(file_get_contents($path));
            $this->assertNotEmpty($compiled, "Failed compiling {$relative}");
        }
    }
}

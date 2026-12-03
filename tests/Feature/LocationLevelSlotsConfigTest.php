<?php

namespace Tests\Feature;

use App\Models\Location;
use App\Models\StockBalance;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\Zone;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class LocationLevelSlotsConfigTest extends TestCase
{
    protected User $authorizedUser;
    protected Warehouse $warehouse;
    protected Zone $zone;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createMinimalSchema();

        Permission::firstOrCreate(['name' => 'lokasi-rak.view', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'lokasi-rak.create', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'lokasi-rak.edit', 'guard_name' => 'web']);
        $role = Role::firstOrCreate(['name' => 'Admin Gudang', 'guard_name' => 'web']);
        $role->givePermissionTo(['lokasi-rak.view', 'lokasi-rak.create', 'lokasi-rak.edit']);

        $this->authorizedUser = User::factory()->create();
        $this->authorizedUser->assignRole($role);

        $this->warehouse = Warehouse::create([
            'code' => 'WH-TEST',
            'name' => 'Gudang Test',
        ]);

        $this->zone = Zone::create([
            'warehouse_id' => $this->warehouse->id,
            'code' => '1',
            'name' => 'Area 1',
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
            $table->bigIncrements('id');
            $table->string('name');
            $table->string('username')->unique()->nullable();
            $table->string('email')->unique()->nullable();
            $table->string('work_area')->nullable();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->rememberToken();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('warehouses', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('code');
            $table->string('name');
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('zones', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('warehouse_id');
            $table->string('code');
            $table->string('name');
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('locations', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('warehouse_id')->nullable();
            $table->unsignedBigInteger('zone_id')->nullable();
            $table->string('zone_code')->nullable();
            $table->string('zone_name')->nullable();
            $table->string('aisle')->nullable();
            $table->string('rack_number')->nullable();
            $table->string('storage_type')->default('rack');
            $table->string('rack_code')->nullable();
            $table->string('bin_level')->nullable();
            $table->integer('total_levels')->default(1);
            $table->integer('slots_per_level')->default(1);
            $table->json('level_slots_config')->nullable();
            $table->text('description')->nullable();
            $table->integer('max_capacity')->default(20);
            $table->integer('grid_x')->default(1);
            $table->integer('grid_y')->default(1);
            $table->integer('grid_w')->default(1);
            $table->integer('grid_h')->default(1);
            $table->string('color')->nullable();
            $table->timestamps();
        });

        Schema::create('components', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('part_number');
            $table->string('name');
            $table->unsignedBigInteger('default_location_id')->nullable();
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
            $table->timestamps();
        });

        Schema::create('activity_log', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('log_name')->nullable();
            $table->text('description');
            $table->nullableMorphs('subject');
            $table->string('event')->nullable();
            $table->nullableMorphs('causer');
            $table->json('properties')->nullable();
            $table->uuid('batch_uuid')->nullable();
            $table->timestamps();
        });
    }

    public function test_can_create_rack_with_custom_slots_per_level(): void
    {
        $response = $this->actingAs($this->authorizedUser)
            ->post(route('locations-master.store'), [
                'storage_type' => 'rack',
                'rack_number_seq' => 5,
                'total_levels' => 3,
                'slots_per_level' => 6,
                'use_custom_level_slots' => 1,
                'level_slots' => [
                    '1' => 4,
                    '2' => 7,
                    '3' => 2,
                ],
            ]);

        $response->assertRedirect(route('locations-master.index'));

        $location = Location::where('rack_code', 'R5')->firstOrFail();
        $this->assertSame(['1' => 4, '2' => 7, '3' => 2], $location->level_slots_config);
        $this->assertSame(7, $location->slots_per_level);
        $this->assertSame(4, $location->getSlotsForLevel(1));
        $this->assertSame(7, $location->getSlotsForLevel(2));
        $this->assertSame(2, $location->getSlotsForLevel(3));
    }

    public function test_can_update_rack_from_uniform_to_custom_and_back_to_uniform(): void
    {
        $location = Location::create([
            'warehouse_id' => $this->warehouse->id,
            'zone_id' => $this->zone->id,
            'rack_number' => 'Rak 3',
            'storage_type' => 'rack',
            'rack_code' => 'R3',
            'total_levels' => 2,
            'slots_per_level' => 6,
        ]);

        // Update to custom per-level slots
        $this->actingAs($this->authorizedUser)
            ->put(route('locations-master.update', $location), [
                'storage_type' => 'rack',
                'rack_number_seq' => 3,
                'total_levels' => 2,
                'slots_per_level' => 6,
                'use_custom_level_slots' => 1,
                'level_slots' => ['1' => 3, '2' => 5],
            ])
            ->assertRedirect(route('locations-master.index'));

        $location->refresh();
        $this->assertSame(['1' => 3, '2' => 5], $location->level_slots_config);

        // Detail page should reflect 8 total slots (3 + 5), not 2*6=12
        $detailResponse = $this->actingAs($this->authorizedUser)
            ->get(route('locations-master.show', $location));
        $detailResponse->assertStatus(200);
        $detailResponse->assertSee('L1:3 • L2:5');
        $detailResponse->assertSee('Pilih Semua Slot Rak (8)');

        // Revert back to uniform
        $this->actingAs($this->authorizedUser)
            ->put(route('locations-master.update', $location), [
                'storage_type' => 'rack',
                'rack_number_seq' => 3,
                'total_levels' => 2,
                'slots_per_level' => 6,
            ])
            ->assertRedirect(route('locations-master.index'));

        $location->refresh();
        $this->assertNull($location->level_slots_config);
        $this->assertSame(6, $location->getSlotsForLevel(1));
        $this->assertSame(6, $location->getSlotsForLevel(2));
    }

    public function test_index_renders_kpi_unique_slot_occupancy_and_filters(): void
    {
        $rackWithDuplicateSlotBatch = Location::create([
            'warehouse_id' => $this->warehouse->id,
            'zone_id' => $this->zone->id,
            'rack_number' => 'Rak 1',
            'storage_type' => 'rack',
            'rack_code' => 'R1',
            'total_levels' => 2,
            'slots_per_level' => 2, // Total 4 slots
        ]);

        $emptyRack = Location::create([
            'warehouse_id' => $this->warehouse->id,
            'zone_id' => $this->zone->id,
            'rack_number' => 'Rak 2',
            'storage_type' => 'rack',
            'rack_code' => 'R2',
            'total_levels' => 2,
            'slots_per_level' => 3, // Total 6 slots
        ]);

        // Two stock rows in the SAME slot R1-L1-01 should count as 1 unique occupied slot (25%), not 2 (50%)
        StockBalance::create([
            'component_id' => 1,
            'location_id' => $rackWithDuplicateSlotBatch->id,
            'quantity' => 5,
            'shelf_level' => 'L1',
            'slot_number' => '01',
            'specific_location_code' => 'R1-L1-01',
        ]);
        StockBalance::create([
            'component_id' => 2,
            'location_id' => $rackWithDuplicateSlotBatch->id,
            'quantity' => 3,
            'shelf_level' => 'L1',
            'slot_number' => '01',
            'specific_location_code' => 'R1-L1-01',
        ]);

        $response = $this->actingAs($this->authorizedUser)
            ->get(route('locations-master.index'));

        $response->assertStatus(200);
        $response->assertSee('Okupansi Slot Rak');
        $response->assertSee('1 / 4 Slot Terisi');
        $response->assertSee('25%');

        $emptyResponse = $this->actingAs($this->authorizedUser)
            ->get(route('locations-master.index', ['storage_type' => 'empty']));

        $emptyResponse->assertStatus(200);
        $emptyResponse->assertSee('Rak 2');
        $emptyResponse->assertDontSee('1 / 4 Slot Terisi');
    }
}

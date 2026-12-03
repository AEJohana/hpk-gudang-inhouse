<?php

namespace Tests\Feature;

use App\Models\Component;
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

class LocationRackCodePrintTest extends TestCase
{
    protected User $authorizedUser;
    protected User $unauthorizedUser;
    protected Location $location;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createMinimalSchema();

        Permission::firstOrCreate(['name' => 'lokasi-rak.view', 'guard_name' => 'web']);
        $role = Role::firstOrCreate(['name' => 'Staff Gudang', 'guard_name' => 'web']);
        $role->givePermissionTo('lokasi-rak.view');

        $this->authorizedUser = User::factory()->create();
        $this->authorizedUser->assignRole($role);

        $this->unauthorizedUser = User::factory()->create();

        $warehouse = Warehouse::create([
            'code' => 'WH-TEST',
            'name' => 'Gudang Test',
        ]);

        $zone = Zone::create([
            'warehouse_id' => $warehouse->id,
            'code' => '1',
            'name' => 'Area 1',
        ]);

        $this->location = Location::create([
            'warehouse_id' => $warehouse->id,
            'zone_id' => $zone->id,
            'zone_code' => '1',
            'zone_name' => 'Area 1',
            'rack_number' => 'Rak 1',
            'storage_type' => 'rack',
            'rack_code' => 'R1',
            'bin_level' => 'Lantai 1-2',
            'total_levels' => 2,
            'slots_per_level' => 3,
            'max_capacity' => 50,
        ]);

        $component = Component::create([
            'part_number' => 'PART-001',
            'name' => 'Baut Test M10',
            'category' => 'FASTENER',
            'uom' => 'PCS',
            'minimum_stock' => 5,
            'default_location_id' => $this->location->id,
            'is_active' => true,
            'source' => 'master',
        ]);

        StockBalance::create([
            'component_id' => $component->id,
            'location_id' => $this->location->id,
            'quantity' => 10,
            'shelf_level' => 'L1',
            'slot_number' => '01',
            'specific_location_code' => 'R1-L1-01',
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
            $table->text('description')->nullable();
            $table->integer('max_capacity')->default(20);
            $table->integer('grid_x')->default(1);
            $table->integer('grid_y')->default(1);
            $table->integer('grid_w')->default(1);
            $table->integer('grid_h')->default(1);
            $table->string('color')->nullable();
            $table->json('level_slots_config')->nullable();
            $table->timestamps();
        });

        Schema::create('components', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('part_number');
            $table->string('name');
            $table->string('category')->nullable();
            $table->string('uom')->default('PCS');
            $table->integer('minimum_stock')->default(0);
            $table->unsignedBigInteger('default_location_id')->nullable();
            $table->boolean('is_active')->default(true);
            $table->string('source', 20)->default('master');
            $table->string('image_path')->nullable();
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
    }

    public function test_rack_detail_page_renders_print_toolbar_and_all_slots(): void
    {
        $response = $this->actingAs($this->authorizedUser)
            ->get(route('locations-master.show', $this->location));

        $response->assertStatus(200);
        $response->assertSee('Cetak Label Kode Rak');
        $response->assertSee('R1 - L1 - 01');
        $response->assertSee('R1 - L2 - 03');
        $response->assertSee('Preview &amp; Cetak Kode Rak', false);
    }

    public function test_preview_rack_codes_formats_and_orders_selected_codes(): void
    {
        $response = $this->actingAs($this->authorizedUser)
            ->post(route('locations-master.rack-codes.preview', $this->location), [
                'codes' => ['R1-L1-01', 'R1-L1-02'],
            ]);

        $response->assertStatus(200);
        $response->assertSee('R1 - L1 - 01');
        $response->assertSee('R1 - L1 - 02');
        $response->assertSee('2 Label Terpilih');
        $response->assertSee('1 Halaman A4');
    }

    public function test_preview_rack_codes_paginates_52_labels_per_a4_page(): void
    {
        $codes = [];
        for ($i = 1; $i <= 53; $i++) {
            $codes[] = 'R1-L1-' . str_pad((string) $i, 2, '0', STR_PAD_LEFT);
        }

        $response = $this->actingAs($this->authorizedUser)
            ->post(route('locations-master.rack-codes.preview', $this->location), [
                'codes' => $codes,
            ]);

        $response->assertStatus(200);
        $response->assertSee('53 Label Terpilih');
        $response->assertSee('2 Halaman A4');
        $this->assertSame(2, substr_count($response->getContent(), '<div class="page-sheet">'));
    }

    public function test_preview_rack_codes_requires_at_least_one_code(): void
    {
        $response = $this->actingAs($this->authorizedUser)
            ->post(route('locations-master.rack-codes.preview', $this->location), [
                'codes' => [],
            ]);

        $response->assertSessionHasErrors('codes');
    }

    public function test_unauthorized_user_cannot_preview_rack_codes(): void
    {
        $response = $this->actingAs($this->unauthorizedUser)
            ->post(route('locations-master.rack-codes.preview', $this->location), [
                'codes' => ['R1-L1-01'],
            ]);

        $response->assertStatus(403);
    }
}

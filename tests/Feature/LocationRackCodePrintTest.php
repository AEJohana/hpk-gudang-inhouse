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
            ->followingRedirects()
            ->post(route('locations-master.rack-codes.preview', $this->location), [
                'codes' => ['R1-L1-01', 'R1-L1-02'],
            ]);

        $response->assertStatus(200);
        $response->assertSee('R1 - L1 - 01');
        $response->assertSee('R1 - L1 - 02');
        $response->assertSee('2 Label Terpilih');
        $response->assertSee('1 Halaman A4');
    }

    public function test_preview_rack_codes_paginates_68_labels_per_a4_page(): void
    {
        $codes = [];
        for ($i = 1; $i <= 69; $i++) {
            $codes[] = 'R1-L1-' . str_pad((string) $i, 2, '0', STR_PAD_LEFT);
        }

        $response = $this->actingAs($this->authorizedUser)
            ->followingRedirects()
            ->post(route('locations-master.rack-codes.preview', $this->location), [
                'codes' => $codes,
            ]);

        $response->assertStatus(200);
        $response->assertSee('69 Label Terpilih');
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

    public function test_locations_master_index_renders_bulk_print_checkboxes_and_skips_holding(): void
    {
        Location::create([
            'warehouse_id' => $this->location->warehouse_id,
            'zone_id' => $this->location->zone_id,
            'rack_number' => 'Rak 2',
            'storage_type' => 'rack',
            'rack_code' => 'R2',
            'total_levels' => 1,
            'slots_per_level' => 2,
        ]);

        Location::create([
            'warehouse_id' => $this->location->warehouse_id,
            'zone_id' => $this->location->zone_id,
            'rack_number' => 'Floor 1',
            'storage_type' => 'floor',
            'rack_code' => 'Floor 1',
            'total_levels' => 1,
            'slots_per_level' => 1,
        ]);

        Location::create([
            'warehouse_id' => $this->location->warehouse_id,
            'zone_id' => $this->location->zone_id,
            'rack_number' => 'Belum Ditempatkan ke Rak',
            'storage_type' => 'pallet',
            'rack_code' => 'HOLDING',
            'total_levels' => 1,
            'slots_per_level' => 1,
        ]);

        $response = $this->actingAs($this->authorizedUser)
            ->get(route('locations-master.index'));

        $response->assertStatus(200);
        $response->assertSee(route('locations-master.rack-codes.bulk-preview'), false);
        $response->assertSee('Pilih Semua Rak dan Floor');
        $response->assertSee('Pilih lokasi R1 untuk cetak label');
        $response->assertSee('Pilih lokasi R2 untuk cetak label');
        $response->assertSee('Pilih lokasi Floor 1 untuk cetak label');
        $response->assertDontSee('Pilih lokasi HOLDING untuk cetak label');
        $response->assertSee('Semua + Kosong');
        $response->assertSee('Hanya Terisi');
    }

    public function test_bulk_preview_all_scope_prints_all_slots_in_natural_order_and_skips_holding(): void
    {
        $rack2 = Location::create([
            'warehouse_id' => $this->location->warehouse_id,
            'zone_id' => $this->location->zone_id,
            'rack_number' => 'Rak 2',
            'storage_type' => 'rack',
            'rack_code' => 'R2',
            'total_levels' => 1,
            'slots_per_level' => 2,
        ]);

        $floor1 = Location::create([
            'warehouse_id' => $this->location->warehouse_id,
            'zone_id' => $this->location->zone_id,
            'rack_number' => 'Floor 1',
            'storage_type' => 'floor',
            'rack_code' => 'Floor 1',
            'total_levels' => 1,
            'slots_per_level' => 1,
        ]);

        $holding = Location::create([
            'warehouse_id' => $this->location->warehouse_id,
            'zone_id' => $this->location->zone_id,
            'rack_number' => 'Belum Ditempatkan ke Rak',
            'storage_type' => 'pallet',
            'rack_code' => 'HOLDING',
            'total_levels' => 1,
            'slots_per_level' => 1,
        ]);

        // Kirim ID secara acak + sertakan HOLDING untuk memastikan urutan natural dan HOLDING tetap dilewati
        $response = $this->actingAs($this->authorizedUser)
            ->followingRedirects()
            ->post(route('locations-master.rack-codes.bulk-preview'), [
                'print_scope' => 'all',
                'location_ids' => [$floor1->id, $rack2->id, $this->location->id, $holding->id],
            ]);

        $response->assertStatus(200);
        $response->assertSee('Pratinjau Cetak Kode Rak Massal (3 Lokasi)');
        $response->assertSee('Semua Slot Termasuk Kosong');
        $response->assertSee('9 Label Terpilih');
        $response->assertDontSee('HOLDING - TRANSIT');

        $content = $response->getContent();
        $posR1 = strpos($content, 'R1 - L1 - 01');
        $posR1Last = strpos($content, 'R1 - L2 - 03');
        $posR2 = strpos($content, 'R2 - L1 - 01');
        $posFloor = strpos($content, 'Floor 1');

        $this->assertNotFalse($posR1);
        $this->assertNotFalse($posR1Last);
        $this->assertNotFalse($posR2);
        $this->assertNotFalse($posFloor);
        $this->assertLessThan($posR1Last, $posR1);
        $this->assertLessThan($posR2, $posR1Last);
        $this->assertLessThan($posFloor, $posR2);
    }

    public function test_bulk_preview_occupied_scope_only_prints_slots_with_positive_stock(): void
    {
        $component = Component::firstOrFail();

        // Saldo 0 historis pada R1-L1-02 tidak boleh dianggap terisi
        StockBalance::create([
            'component_id' => $component->id,
            'location_id' => $this->location->id,
            'quantity' => 0,
            'shelf_level' => 'L1',
            'slot_number' => '02',
            'specific_location_code' => 'R1-L1-02',
        ]);

        $emptyRack = Location::create([
            'warehouse_id' => $this->location->warehouse_id,
            'zone_id' => $this->location->zone_id,
            'rack_number' => 'Rak 2',
            'storage_type' => 'rack',
            'rack_code' => 'R2',
            'total_levels' => 1,
            'slots_per_level' => 2,
        ]);

        $filledFloor = Location::create([
            'warehouse_id' => $this->location->warehouse_id,
            'zone_id' => $this->location->zone_id,
            'rack_number' => 'Floor 1',
            'storage_type' => 'floor',
            'rack_code' => 'Floor 1',
            'total_levels' => 1,
            'slots_per_level' => 1,
        ]);
        StockBalance::create([
            'component_id' => $component->id,
            'location_id' => $filledFloor->id,
            'quantity' => 5,
            'shelf_level' => 'L1',
            'slot_number' => '01',
            'specific_location_code' => 'Floor 1',
        ]);

        $emptyFloor = Location::create([
            'warehouse_id' => $this->location->warehouse_id,
            'zone_id' => $this->location->zone_id,
            'rack_number' => 'Floor 2',
            'storage_type' => 'floor',
            'rack_code' => 'Floor 2',
            'total_levels' => 1,
            'slots_per_level' => 1,
        ]);

        $response = $this->actingAs($this->authorizedUser)
            ->followingRedirects()
            ->post(route('locations-master.rack-codes.bulk-preview'), [
                'print_scope' => 'occupied',
                'location_ids' => [$this->location->id, $emptyRack->id, $filledFloor->id, $emptyFloor->id],
            ]);

        $response->assertStatus(200);
        $response->assertSee('Hanya Slot Terisi');
        $response->assertSee('2 Label Terpilih');
        $response->assertSee('R1 - L1 - 01');
        $response->assertSee('Floor 1');
        $response->assertDontSee('R1 - L1 - 02');
        $response->assertDontSee('R1 - L2 - 03');
        $response->assertDontSee('R2 - L1 - 01');
        $response->assertDontSee('Floor 2');
    }

    public function test_bulk_preview_select_all_filtered_respects_active_filters(): void
    {
        Location::create([
            'warehouse_id' => $this->location->warehouse_id,
            'zone_id' => $this->location->zone_id,
            'rack_number' => 'Rak 2',
            'storage_type' => 'rack',
            'rack_code' => 'R2',
            'total_levels' => 1,
            'slots_per_level' => 2,
        ]);

        Location::create([
            'warehouse_id' => $this->location->warehouse_id,
            'zone_id' => $this->location->zone_id,
            'rack_number' => 'Floor 1',
            'storage_type' => 'floor',
            'rack_code' => 'Floor 1',
            'total_levels' => 1,
            'slots_per_level' => 1,
        ]);

        $response = $this->actingAs($this->authorizedUser)
            ->followingRedirects()
            ->post(route('locations-master.rack-codes.bulk-preview'), [
                'print_scope' => 'all',
                'select_all_filtered' => 1,
                'storage_type' => 'rack',
            ]);

        $response->assertStatus(200);
        $response->assertSee('8 Label Terpilih');
        $response->assertSee('R1 - L1 - 01');
        $response->assertSee('R2 - L1 - 02');
        $response->assertDontSee('Floor 1');
    }

    public function test_bulk_preview_occupied_on_empty_racks_redirects_with_error(): void
    {
        $emptyRack = Location::create([
            'warehouse_id' => $this->location->warehouse_id,
            'zone_id' => $this->location->zone_id,
            'rack_number' => 'Rak 2',
            'storage_type' => 'rack',
            'rack_code' => 'R2',
            'total_levels' => 1,
            'slots_per_level' => 2,
        ]);

        $response = $this->actingAs($this->authorizedUser)
            ->post(route('locations-master.rack-codes.bulk-preview'), [
                'print_scope' => 'occupied',
                'location_ids' => [$emptyRack->id],
            ]);

        $response->assertRedirect(route('locations-master.index'));
        $response->assertSessionHas('error');
    }

    public function test_bulk_preview_requires_location_ids_when_select_all_filtered_is_false(): void
    {
        $response = $this->actingAs($this->authorizedUser)
            ->post(route('locations-master.rack-codes.bulk-preview'), [
                'print_scope' => 'all',
                'location_ids' => [],
            ]);

        $response->assertSessionHasErrors('location_ids');
    }

    public function test_unauthorized_user_cannot_bulk_preview_rack_codes(): void
    {
        $response = $this->actingAs($this->unauthorizedUser)
            ->post(route('locations-master.rack-codes.bulk-preview'), [
                'print_scope' => 'all',
                'location_ids' => [$this->location->id],
            ]);

        $response->assertStatus(403);
    }

    public function test_locations_master_index_renders_custom_slot_print_button_and_modal(): void
    {
        $response = $this->actingAs($this->authorizedUser)
            ->get(route('locations-master.index'));

        $response->assertStatus(200);
        $response->assertSee('Cetak Slot Pilihan');
        $response->assertSee('Cetak Slot Pilihan / Pengganti Label Rusak');
        $response->assertSee(route('locations-master.rack-codes.custom-preview'), false);
    }

    public function test_custom_preview_combines_slots_from_different_racks_on_one_a4_page(): void
    {
        $response = $this->actingAs($this->authorizedUser)
            ->followingRedirects()
            ->post(route('locations-master.rack-codes.custom-preview'), [
                'codes' => ['R15-L4-01', 'R1-L1-09', 'R7-L2-06'],
            ]);

        $response->assertStatus(200);
        $response->assertSee('Pratinjau Cetak Label Slot Pilihan');
        $response->assertSee('Pilihan Lintas Rak / Pengganti Rusak');
        $response->assertSee('3 Label Terpilih');
        $response->assertSee('1 Halaman A4');
        $response->assertSee('R15 - L4 - 01');
        $response->assertSee('R1 - L1 - 09');
        $response->assertSee('R7 - L2 - 06');
        $this->assertSame(1, substr_count($response->getContent(), '<div class="page-sheet">'));
    }

    public function test_custom_preview_preserves_duplicate_copies_when_requested(): void
    {
        $response = $this->actingAs($this->authorizedUser)
            ->followingRedirects()
            ->post(route('locations-master.rack-codes.custom-preview'), [
                'codes' => ['R1-L1-09', 'R1-L1-09', 'R7-L2-06'],
            ]);

        $response->assertStatus(200);
        $response->assertSee('3 Label Terpilih');
        $this->assertSame(
            2,
            preg_match_all('/<div class="rack-code-box[^"]*">\s*R1 - L1 - 09\s*<\/div>/', $response->getContent())
        );
    }

    public function test_custom_preview_requires_at_least_one_code(): void
    {
        $response = $this->actingAs($this->authorizedUser)
            ->post(route('locations-master.rack-codes.custom-preview'), [
                'codes' => [],
            ]);

        $response->assertSessionHasErrors('codes');
    }

    public function test_unauthorized_user_cannot_custom_preview_rack_codes(): void
    {
        $response = $this->actingAs($this->unauthorizedUser)
            ->post(route('locations-master.rack-codes.custom-preview'), [
                'codes' => ['R15-L4-01'],
            ]);

        $response->assertStatus(403);
    }

    public function test_prg_preview_sheet_supports_repeated_get_refreshes_without_405(): void
    {
        $postResponse = $this->actingAs($this->authorizedUser)
            ->post(route('locations-master.rack-codes.preview', $this->location), [
                'codes' => ['R1-L1-01', 'R1-L1-02'],
            ]);

        $postResponse->assertStatus(302);
        $previewUrl = $postResponse->headers->get('Location');
        $this->assertNotEmpty($previewUrl);
        $this->assertStringContainsString('/locations-master/rack-codes/preview-sheet/', (string) $previewUrl);

        // Simulasi user menekan Refresh / F5 berkali-kali pada tab pratinjau
        $firstGet = $this->actingAs($this->authorizedUser)->get((string) $previewUrl);
        $firstGet->assertStatus(200)->assertSee('R1 - L1 - 01');

        $secondGet = $this->actingAs($this->authorizedUser)->get((string) $previewUrl);
        $secondGet->assertStatus(200)->assertSee('R1 - L1 - 02');
    }

    public function test_direct_get_to_post_preview_urls_and_expired_token_redirect_gracefully(): void
    {
        $this->actingAs($this->authorizedUser)
            ->get(route('locations-master.rack-codes.preview', $this->location))
            ->assertRedirect(route('locations-master.show', $this->location))
            ->assertSessionHas('error');

        $this->actingAs($this->authorizedUser)
            ->get(route('locations-master.rack-codes.bulk-preview'))
            ->assertRedirect(route('locations-master.index'))
            ->assertSessionHas('error');

        $this->actingAs($this->authorizedUser)
            ->get(route('locations-master.rack-codes.custom-preview'))
            ->assertRedirect(route('locations-master.index'))
            ->assertSessionHas('error');

        $this->actingAs($this->authorizedUser)
            ->get(route('locations-master.rack-codes.preview-sheet', ['token' => 'expired-token-123']))
            ->assertRedirect(route('locations-master.index'))
            ->assertSessionHas('error');
    }
}

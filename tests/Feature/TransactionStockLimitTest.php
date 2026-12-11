<?php

namespace Tests\Feature;

use App\Models\Component;
use App\Models\Location;
use App\Models\StockBalance;
use App\Models\TransactionItem;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\Zone;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class TransactionStockLimitTest extends TestCase
{
    protected User $staff;
    protected Location $rack1;
    protected Location $rack2;
    protected Component $component;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createMinimalSchema();

        Permission::firstOrCreate(['name' => 'transaksi-komponen.view', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'transaksi-komponen.create', 'guard_name' => 'web']);
        $role = Role::firstOrCreate(['name' => 'Staff Gudang', 'guard_name' => 'web']);
        $role->givePermissionTo(['transaksi-komponen.view', 'transaksi-komponen.create']);

        $this->staff = User::factory()->create();
        $this->staff->assignRole($role);

        $warehouse = Warehouse::create(['code' => 'WH-1', 'name' => 'Gudang 1']);
        $zone = Zone::create(['warehouse_id' => $warehouse->id, 'code' => '1', 'name' => 'Area 1']);

        $this->rack1 = Location::create([
            'warehouse_id' => $warehouse->id,
            'zone_id' => $zone->id,
            'zone_code' => '1',
            'zone_name' => 'Area 1',
            'rack_number' => 'Rak 1',
            'storage_type' => 'rack',
            'rack_code' => 'R1',
            'bin_level' => 'Lantai 1-4',
            'total_levels' => 4,
            'slots_per_level' => 6,
        ]);

        $this->rack2 = Location::create([
            'warehouse_id' => $warehouse->id,
            'zone_id' => $zone->id,
            'zone_code' => '1',
            'zone_name' => 'Area 1',
            'rack_number' => 'Rak 2',
            'storage_type' => 'rack',
            'rack_code' => 'R2',
            'bin_level' => 'Lantai 1-4',
            'total_levels' => 4,
            'slots_per_level' => 6,
        ]);

        $this->component = Component::create([
            'part_number' => 'PN-TEST-01',
            'name' => 'Bracket Test',
            'uom' => 'PCS',
            'minimum_stock' => 2,
            'default_location_id' => $this->rack1->id,
            'is_active' => true,
            'source' => 'master',
        ]);

        StockBalance::create([
            'component_id' => $this->component->id,
            'location_id' => $this->rack1->id,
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
        });
        Schema::create('model_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
        });
        Schema::create('role_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->unsignedBigInteger('role_id');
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
            $table->string('rack_number')->nullable();
            $table->string('storage_type')->default('rack');
            $table->string('rack_code')->nullable();
            $table->string('bin_level')->nullable();
            $table->integer('total_levels')->default(1);
            $table->integer('slots_per_level')->default(1);
            $table->json('level_slots_config')->nullable();
            $table->timestamps();
        });
        Schema::create('components', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('part_number');
            $table->string('name');
            $table->string('uom')->default('PCS');
            $table->integer('minimum_stock')->default(0);
            $table->unsignedBigInteger('default_location_id')->nullable();
            $table->string('default_shelf_level')->nullable();
            $table->string('default_slot_number')->nullable();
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
            $table->timestamps();
        });
        Schema::create('transactions', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('transaction_number')->unique();
            $table->string('type');
            $table->string('spk_number')->nullable();
            $table->string('reference_document')->nullable();
            $table->date('transaction_date');
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('status')->default('completed');
            $table->timestamps();
        });
        Schema::create('transaction_items', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('transaction_id');
            $table->unsignedBigInteger('component_id');
            $table->unsignedBigInteger('from_location_id')->nullable();
            $table->string('from_specific_code', 60)->nullable();
            $table->unsignedBigInteger('to_location_id')->nullable();
            $table->string('to_specific_code', 60)->nullable();
            $table->decimal('quantity', 12, 2);
            $table->text('notes')->nullable();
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

    public function test_create_page_renders_max_button_and_full_relocation_option(): void
    {
        $response = $this->actingAs($this->staff)
            ->get(route('transactions.create'));

        $response->assertStatus(200);
        $response->assertSee('Pindah Rak Sepenuhnya');
        $response->assertSee('Max');
    }

    public function test_outbound_to_zero_preserves_stock_balance_row_and_default_location(): void
    {
        $response = $this->actingAs($this->staff)
            ->post(route('transactions.store'), [
                'type' => 'outbound',
                'items' => [[
                    'component_id' => $this->component->id,
                    'from_location_id' => $this->rack1->id,
                    'quantity' => 10,
                ]],
            ]);

        $response->assertRedirect();

        $balance = StockBalance::where('component_id', $this->component->id)
            ->where('location_id', $this->rack1->id)
            ->first();

        $this->assertNotNull($balance);
        $this->assertEquals(0.0, (float) $balance->quantity);
        $this->component->refresh();
        $this->assertSame($this->rack1->id, (int) $this->component->default_location_id);
    }

    public function test_outbound_and_transfer_reject_quantity_exceeding_origin_stock(): void
    {
        $outResp = $this->actingAs($this->staff)
            ->post(route('transactions.store'), [
                'type' => 'outbound',
                'items' => [[
                    'component_id' => $this->component->id,
                    'from_location_id' => $this->rack1->id,
                    'quantity' => 11,
                ]],
            ]);
        $outResp->assertSessionHasErrors('items');

        $trfResp = $this->actingAs($this->staff)
            ->post(route('transactions.store'), [
                'type' => 'transfer',
                'items' => [[
                    'component_id' => $this->component->id,
                    'from_location_id' => $this->rack1->id,
                    'to_location_id' => $this->rack2->id,
                    'quantity' => 15,
                ]],
            ]);
        $trfResp->assertSessionHasErrors('items');

        // Origin remains 10, destination has no phantom stock
        $this->assertEquals(10.0, (float) StockBalance::where('location_id', $this->rack1->id)->sum('quantity'));
        $this->assertEquals(0.0, (float) StockBalance::where('location_id', $this->rack2->id)->sum('quantity'));
    }

    public function test_transfer_to_same_rack_is_rejected(): void
    {
        $resp = $this->actingAs($this->staff)
            ->post(route('transactions.store'), [
                'type' => 'transfer',
                'items' => [[
                    'component_id' => $this->component->id,
                    'from_location_id' => $this->rack1->id,
                    'to_location_id' => $this->rack1->id,
                    'quantity' => 5,
                ]],
            ]);

        $resp->assertSessionHasErrors('items');
    }

    public function test_full_relocation_transfer_moves_stock_cleans_old_rack_and_updates_default_location(): void
    {
        $resp = $this->actingAs($this->staff)
            ->post(route('transactions.store'), [
                'type' => 'transfer',
                'items' => [[
                    'component_id' => $this->component->id,
                    'from_location_id' => $this->rack1->id,
                    'to_location_id' => $this->rack2->id,
                    'quantity' => 10,
                    'full_relocation' => 1,
                ]],
            ]);

        $resp->assertRedirect();

        // Old rack stock_balance row is removed cleanly
        $this->assertSame(0, StockBalance::where('component_id', $this->component->id)->where('location_id', $this->rack1->id)->count());
        // New rack receives full stock
        $this->assertEquals(10.0, (float) StockBalance::where('component_id', $this->component->id)->where('location_id', $this->rack2->id)->sum('quantity'));
        // Component default_location_id moves to rack2
        $this->component->refresh();
        $this->assertSame($this->rack2->id, (int) $this->component->default_location_id);
        // Audit history in TransactionItem is preserved
        $txItem = TransactionItem::where('component_id', $this->component->id)->first();
        $this->assertNotNull($txItem);
        $this->assertSame($this->rack1->id, (int) $txItem->from_location_id);
        $this->assertSame($this->rack2->id, (int) $txItem->to_location_id);
    }

    public function test_inbound_allows_unlimited_quantity(): void
    {
        $resp = $this->actingAs($this->staff)
            ->post(route('transactions.store'), [
                'type' => 'inbound',
                'items' => [[
                    'component_id' => $this->component->id,
                    'to_location_id' => $this->rack1->id,
                    'quantity' => 500,
                ]],
            ]);

        $resp->assertRedirect();
        $this->assertEquals(510.0, (float) StockBalance::where('component_id', $this->component->id)->where('location_id', $this->rack1->id)->sum('quantity'));
    }

    public function test_create_page_uses_pure_slot_codes_without_area_labels_and_defaults_full_relocation_for_transfer(): void
    {
        $this->rack1->update(['zone_name' => 'Area Fabrikasi & Staging Trailer']);

        $resp = $this->actingAs($this->staff)
            ->get(route('transactions.create', ['type' => 'transfer']));

        $resp->assertStatus(200);
        $resp->assertSee('R1-L1-01');
        $resp->assertSee('R2-L1-01');
        $resp->assertDontSee('Area Fabrikasi');
        $resp->assertDontSee('Rak 1 - Lantai 1-4');
        $resp->assertSee("fullRelocation: 'transfer' === 'transfer'", false);
    }

    public function test_transfer_between_different_slots_on_same_rack_succeeds_and_updates_master_slot_on_full_relocation(): void
    {
        $resp = $this->actingAs($this->staff)
            ->post(route('transactions.store'), [
                'type' => 'transfer',
                'items' => [[
                    'component_id' => $this->component->id,
                    'from_location_id' => $this->rack1->id,
                    'from_shelf_level' => 'L1',
                    'from_slot_number' => '01',
                    'from_specific_code' => 'R1-L1-01',
                    'to_location_id' => $this->rack1->id,
                    'to_shelf_level' => 'L2',
                    'to_slot_number' => '04',
                    'to_specific_code' => 'R1-L2-04',
                    'quantity' => 10,
                    'full_relocation' => 1,
                ]],
            ]);

        $resp->assertRedirect();

        // Slot lama dihapus karena full_relocation, slot baru di rak yang sama menerima stok penuh
        $this->assertSame(0, StockBalance::where('component_id', $this->component->id)->where('specific_location_code', 'R1-L1-01')->count());
        $newBalance = StockBalance::where('component_id', $this->component->id)->where('specific_location_code', 'R1-L2-04')->first();
        $this->assertNotNull($newBalance);
        $this->assertEquals(10.0, (float) $newBalance->quantity);
        $this->assertSame('L2', $newBalance->shelf_level);
        $this->assertSame('04', $newBalance->slot_number);

        // Master komponen ikut ter-update sampai Lantai & Slot
        $this->component->refresh();
        $this->assertSame($this->rack1->id, (int) $this->component->default_location_id);
        $this->assertSame('L2', $this->component->default_shelf_level);
        $this->assertSame('04', $this->component->default_slot_number);

        // Riwayat transaction_items mencatat kode slot spesifik
        $txItem = TransactionItem::where('component_id', $this->component->id)->latest('id')->first();
        $this->assertSame('R1-L1-01', $txItem->from_specific_code);
        $this->assertSame('R1-L2-04', $txItem->to_specific_code);
        $this->assertSame('R1-L1-01', $txItem->from_display_code);
        $this->assertSame('R1-L2-04', $txItem->to_display_code);
    }

    public function test_transfer_to_exact_same_slot_is_rejected(): void
    {
        $resp = $this->actingAs($this->staff)
            ->post(route('transactions.store'), [
                'type' => 'transfer',
                'items' => [[
                    'component_id' => $this->component->id,
                    'from_location_id' => $this->rack1->id,
                    'from_shelf_level' => 'L1',
                    'from_slot_number' => '01',
                    'from_specific_code' => 'R1-L1-01',
                    'to_location_id' => $this->rack1->id,
                    'to_shelf_level' => 'L1',
                    'to_slot_number' => '01',
                    'to_specific_code' => 'R1-L1-01',
                    'quantity' => 5,
                ]],
            ]);

        $resp->assertSessionHasErrors('items');
    }

    public function test_partial_slot_transfer_preserves_remaining_stock_in_origin_slot(): void
    {
        $resp = $this->actingAs($this->staff)
            ->post(route('transactions.store'), [
                'type' => 'transfer',
                'items' => [[
                    'component_id' => $this->component->id,
                    'from_location_id' => $this->rack1->id,
                    'from_shelf_level' => 'L1',
                    'from_slot_number' => '01',
                    'from_specific_code' => 'R1-L1-01',
                    'to_location_id' => $this->rack2->id,
                    'to_shelf_level' => 'L3',
                    'to_slot_number' => '02',
                    'to_specific_code' => 'R2-L3-02',
                    'quantity' => 4,
                    'full_relocation' => 0,
                ]],
            ]);

        $resp->assertRedirect();

        $origin = StockBalance::where('component_id', $this->component->id)->where('specific_location_code', 'R1-L1-01')->first();
        $dest = StockBalance::where('component_id', $this->component->id)->where('specific_location_code', 'R2-L3-02')->first();

        $this->assertNotNull($origin);
        $this->assertNotNull($dest);
        $this->assertEquals(6.0, (float) $origin->quantity);
        $this->assertEquals(4.0, (float) $dest->quantity);
    }
}

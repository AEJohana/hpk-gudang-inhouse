<?php

namespace Tests\Feature;

use App\Models\Component;
use App\Models\Location;
use App\Models\StockBalance;
use App\Models\Transaction;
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
            $table->unsignedBigInteger('work_request_id')->nullable();
            $table->string('status')->default('completed');
            $table->timestamps();
        });
        Schema::create('work_requests', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('wri_number')->nullable();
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

    public function test_zero_stock_full_relocation_moves_master_address_without_creating_zero_balance_at_destination(): void
    {
        $zeroComp = Component::create([
            'part_number' => 'PN-ZERO-01',
            'name' => 'Slow Moving Bracket',
            'uom' => 'PCS',
            'minimum_stock' => 0,
            'default_location_id' => $this->rack1->id,
            'default_shelf_level' => 'L1',
            'default_slot_number' => '02',
            'is_active' => true,
            'source' => 'master',
        ]);

        // Simulasikan ada sisa baris stok 0 di slot asal
        StockBalance::create([
            'component_id' => $zeroComp->id,
            'location_id' => $this->rack1->id,
            'quantity' => 0,
            'shelf_level' => 'L1',
            'slot_number' => '02',
            'specific_location_code' => 'R1-L1-02',
        ]);

        $resp = $this->actingAs($this->staff)
            ->post(route('transactions.store'), [
                'type' => 'transfer',
                'items' => [[
                    'component_id' => $zeroComp->id,
                    'from_location_id' => $this->rack1->id,
                    'from_shelf_level' => 'L1',
                    'from_slot_number' => '02',
                    'from_specific_code' => 'R1-L1-02',
                    'to_location_id' => $this->rack2->id,
                    'to_shelf_level' => 'L3',
                    'to_slot_number' => '05',
                    'to_specific_code' => 'R2-L3-05',
                    'quantity' => 0,
                    'full_relocation' => 1,
                ]],
            ]);

        $resp->assertRedirect();

        // Baris 0 di slot asal dibersihkan, dan TIDAK membuat baris 0 baru di slot tujuan (Opsi A)
        $this->assertSame(0, StockBalance::where('component_id', $zeroComp->id)->count());

        // Alamat resmi di Master Komponen langsung berpindah ke R2-L3-05
        $zeroComp->refresh();
        $this->assertSame($this->rack2->id, (int) $zeroComp->default_location_id);
        $this->assertSame('L3', $zeroComp->default_shelf_level);
        $this->assertSame('05', $zeroComp->default_slot_number);

        // Riwayat transaksi tetap tercatat lengkap
        $txItem = TransactionItem::where('component_id', $zeroComp->id)->latest('id')->first();
        $this->assertNotNull($txItem);
        $this->assertEquals(0.0, (float) $txItem->quantity);
        $this->assertSame('R1-L1-02', $txItem->from_specific_code);
        $this->assertSame('R2-L3-05', $txItem->to_specific_code);
        $this->assertStringContainsString('Relokasi Stok 0', (string) $txItem->notes);
    }

    public function test_zero_quantity_is_rejected_outside_zero_stock_full_relocation(): void
    {
        $zeroComp = Component::create([
            'part_number' => 'PN-ZERO-02',
            'name' => 'Zero Part Guard',
            'uom' => 'PCS',
            'default_location_id' => $this->rack1->id,
            'default_shelf_level' => 'L1',
            'default_slot_number' => '03',
            'is_active' => true,
            'source' => 'master',
        ]);

        // Inbound qty 0 ditolak
        $this->actingAs($this->staff)->post(route('transactions.store'), [
            'type' => 'inbound',
            'items' => [['component_id' => $zeroComp->id, 'to_location_id' => $this->rack2->id, 'quantity' => 0]],
        ])->assertSessionHasErrors('items');

        // Outbound qty 0 ditolak
        $this->actingAs($this->staff)->post(route('transactions.store'), [
            'type' => 'outbound',
            'items' => [['component_id' => $zeroComp->id, 'from_location_id' => $this->rack1->id, 'quantity' => 0]],
        ])->assertSessionHasErrors('items');

        // Transfer parsial (full_relocation=0) qty 0 ditolak
        $this->actingAs($this->staff)->post(route('transactions.store'), [
            'type' => 'transfer',
            'items' => [[
                'component_id' => $zeroComp->id,
                'from_location_id' => $this->rack1->id,
                'from_specific_code' => 'R1-L1-03',
                'to_location_id' => $this->rack2->id,
                'to_specific_code' => 'R2-L1-03',
                'quantity' => 0,
                'full_relocation' => 0,
            ]],
        ])->assertSessionHasErrors('items');

        // Transfer penuh qty 0 pada komponen yang MASIH punya stok fisik (10 pcs) ditolak
        $this->actingAs($this->staff)->post(route('transactions.store'), [
            'type' => 'transfer',
            'items' => [[
                'component_id' => $this->component->id,
                'from_location_id' => $this->rack1->id,
                'from_specific_code' => 'R1-L1-01',
                'to_location_id' => $this->rack2->id,
                'to_specific_code' => 'R2-L1-01',
                'quantity' => 0,
                'full_relocation' => 1,
            ]],
        ])->assertSessionHasErrors('items');
    }

    public function test_transfer_to_occupied_slot_requires_allow_merge_slot_for_stocked_and_zero_stock_occupants(): void
    {
        // 1. Penghuni berstok fisik > 0 di R2-L1-03
        $stockedOccupant = Component::create([
            'part_number' => 'PN-OCC-01',
            'name' => 'Penghuni Berstok',
            'uom' => 'PCS',
            'default_location_id' => $this->rack2->id,
            'default_shelf_level' => 'L1',
            'default_slot_number' => '03',
            'is_active' => true,
            'source' => 'master',
        ]);
        StockBalance::create([
            'component_id' => $stockedOccupant->id,
            'location_id' => $this->rack2->id,
            'quantity' => 15,
            'shelf_level' => 'L1',
            'slot_number' => '03',
            'specific_location_code' => 'R2-L1-03',
        ]);

        // 2. Penghuni beralamat resmi stok 0 di R2-L4-02 (Opsi A)
        Component::create([
            'part_number' => 'PN-OCC-ZERO',
            'name' => 'Penghuni Alamat Stok 0',
            'uom' => 'PCS',
            'default_location_id' => $this->rack2->id,
            'default_shelf_level' => 'L4',
            'default_slot_number' => '02',
            'is_active' => true,
            'source' => 'master',
        ]);

        // Cek halaman create menandai kedua slot tersebut sebagai terisi di slotCatalog
        $createRes = $this->actingAs($this->staff)->get(route('transactions.create', ['type' => 'transfer']));
        $createRes->assertStatus(200);
        $createRes->assertSee('PN-OCC-01');
        $createRes->assertSee('PN-OCC-ZERO');

        // Transfer ke R2-L1-03 tanpa allow_merge_slot -> DITOLAK
        $this->actingAs($this->staff)->post(route('transactions.store'), [
            'type' => 'transfer',
            'items' => [[
                'component_id' => $this->component->id,
                'from_location_id' => $this->rack1->id,
                'from_specific_code' => 'R1-L1-01',
                'to_location_id' => $this->rack2->id,
                'to_specific_code' => 'R2-L1-03',
                'quantity' => 4,
                'full_relocation' => 0,
            ]],
        ])->assertSessionHasErrors('items');

        // Transfer ke R2-L4-02 (dihuni komponen stok 0) tanpa allow_merge_slot -> DITOLAK
        $this->actingAs($this->staff)->post(route('transactions.store'), [
            'type' => 'transfer',
            'items' => [[
                'component_id' => $this->component->id,
                'from_location_id' => $this->rack1->id,
                'from_specific_code' => 'R1-L1-01',
                'to_location_id' => $this->rack2->id,
                'to_specific_code' => 'R2-L4-02',
                'quantity' => 4,
                'full_relocation' => 0,
            ]],
        ])->assertSessionHasErrors('items');

        // Transfer ke R2-L1-03 DENGAN allow_merge_slot = 1 -> BERHASIL
        $this->actingAs($this->staff)->post(route('transactions.store'), [
            'type' => 'transfer',
            'items' => [[
                'component_id' => $this->component->id,
                'from_location_id' => $this->rack1->id,
                'from_specific_code' => 'R1-L1-01',
                'to_location_id' => $this->rack2->id,
                'to_specific_code' => 'R2-L1-03',
                'quantity' => 4,
                'full_relocation' => 0,
                'allow_merge_slot' => 1,
            ]],
        ])->assertRedirect();

        $this->assertEquals(4.0, (float) StockBalance::where('component_id', $this->component->id)->where('specific_location_code', 'R2-L1-03')->value('quantity'));
        $this->assertEquals(15.0, (float) StockBalance::where('component_id', $stockedOccupant->id)->where('specific_location_code', 'R2-L1-03')->value('quantity'));
    }

    public function test_transfer_to_holding_is_always_allowed_without_merge_flag(): void
    {
        $holding = Location::create([
            'warehouse_id' => $this->rack1->warehouse_id,
            'zone_id' => $this->rack1->zone_id,
            'zone_code' => '1',
            'zone_name' => null,
            'rack_number' => 'Belum Ditempatkan ke Rak',
            'storage_type' => 'pallet',
            'rack_code' => 'HOLDING',
            'bin_level' => 'Lantai Transit',
            'total_levels' => 1,
            'slots_per_level' => 1,
        ]);
        $other = Component::create([
            'part_number' => 'PN-HOLD-01',
            'name' => 'Part Lain di Transit',
            'uom' => 'PCS',
            'default_location_id' => $holding->id,
            'is_active' => true,
            'source' => 'master',
        ]);
        StockBalance::create([
            'component_id' => $other->id,
            'location_id' => $holding->id,
            'quantity' => 8,
            'specific_location_code' => 'HOLDING-TRANSIT',
        ]);

        // Transfer ke HOLDING tanpa allow_merge_slot harus tetap lolos
        $this->actingAs($this->staff)->post(route('transactions.store'), [
            'type' => 'transfer',
            'items' => [[
                'component_id' => $this->component->id,
                'from_location_id' => $this->rack1->id,
                'from_specific_code' => 'R1-L1-01',
                'to_location_id' => $holding->id,
                'to_specific_code' => 'HOLDING',
                'quantity' => 10,
                'full_relocation' => 1,
            ]],
        ])->assertRedirect();

        $this->assertEquals(10.0, (float) StockBalance::where('component_id', $this->component->id)->where('location_id', $holding->id)->sum('quantity'));
        $this->component->refresh();
        $this->assertSame($holding->id, (int) $this->component->default_location_id);
        $this->assertNull($this->component->default_shelf_level);
        $this->assertNull($this->component->default_slot_number);
    }

    public function test_wr_adhoc_component_is_blocked_on_inbound_and_transfer_but_allowed_on_outbound(): void
    {
        $adhoc = Component::create([
            'part_number' => 'NEW-202612-ADHOC1',
            'name' => 'Plat Custom Sementara WR',
            'uom' => 'PCS',
            'default_location_id' => $this->rack2->id,
            'default_shelf_level' => 'L2',
            'default_slot_number' => '05',
            'is_active' => true,
            'source' => 'wr_adhoc',
        ]);

        StockBalance::create([
            'component_id' => $adhoc->id,
            'location_id' => $this->rack2->id,
            'quantity' => 5,
            'shelf_level' => 'L2',
            'slot_number' => '05',
            'specific_location_code' => 'R2-L2-05',
        ]);

        // 1. Halaman create mengirim flag is_wr_adhoc & tidak memasukkan ad-hoc sebagai penghuni slot R2-L2-05
        $createRes = $this->actingAs($this->staff)->get(route('transactions.create'));
        $createRes->assertStatus(200);
        $createRes->assertSee('"is_wr_adhoc":true', false);
        $createRes->assertSee('isAdhocBlockedForCurrentTab()', false);

        $slotCatalog = $createRes->viewData('slotCatalog');
        $slotR2L205 = collect($slotCatalog)->firstWhere('code', 'R2-L2-05');
        $this->assertNotNull($slotR2L205);
        $this->assertSame([], $slotR2L205['occupants'], 'Komponen ad-hoc WR tidak boleh menandai slot rak sebagai terisi.');

        // 2. Transfer komponen Master ke R2-L2-05 tanpa allow_merge_slot tetap LOLOS (penghuni ad-hoc diabaikan)
        $this->actingAs($this->staff)->post(route('transactions.store'), [
            'type' => 'transfer',
            'items' => [[
                'component_id' => $this->component->id,
                'from_location_id' => $this->rack1->id,
                'from_specific_code' => 'R1-L1-01',
                'to_location_id' => $this->rack2->id,
                'to_specific_code' => 'R2-L2-05',
                'quantity' => 3,
                'full_relocation' => 0,
            ]],
        ])->assertRedirect();

        // 3. Inbound komponen ad-hoc WR -> DITOLAK backend
        $this->actingAs($this->staff)->post(route('transactions.store'), [
            'type' => 'inbound',
            'items' => [[
                'component_id' => $adhoc->id,
                'to_location_id' => $this->rack2->id,
                'to_specific_code' => 'R2-L2-05',
                'quantity' => 4,
            ]],
        ])->assertSessionHasErrors('items');

        $this->assertEquals(5.0, (float) StockBalance::where('component_id', $adhoc->id)->sum('quantity'));

        // 4. Transfer Rak komponen ad-hoc WR -> DITOLAK backend
        $this->actingAs($this->staff)->post(route('transactions.store'), [
            'type' => 'transfer',
            'items' => [[
                'component_id' => $adhoc->id,
                'from_location_id' => $this->rack2->id,
                'from_specific_code' => 'R2-L2-05',
                'to_location_id' => $this->rack1->id,
                'to_specific_code' => 'R1-L3-02',
                'quantity' => 5,
                'full_relocation' => 1,
            ]],
        ])->assertSessionHasErrors('items');

        $this->assertEquals(5.0, (float) StockBalance::where('component_id', $adhoc->id)->sum('quantity'));

        // 5. Barang Keluar (outbound) komponen ad-hoc WR -> TETAP DIIZINKAN (sesuai pilihan user)
        $this->actingAs($this->staff)->post(route('transactions.store'), [
            'type' => 'outbound',
            'items' => [[
                'component_id' => $adhoc->id,
                'from_location_id' => $this->rack2->id,
                'from_specific_code' => 'R2-L2-05',
                'quantity' => 2,
            ]],
        ])->assertRedirect();

        $this->assertEquals(3.0, (float) StockBalance::where('component_id', $adhoc->id)->sum('quantity'));
    }

    public function test_search_api_master_only_blocks_wr_adhoc_while_default_search_keeps_it(): void
    {
        Permission::firstOrCreate(['name' => 'master-komponen.view', 'guard_name' => 'web']);
        $this->staff->givePermissionTo('master-komponen.view');

        Component::create([
            'part_number' => 'NEW-202612-ADHOC2',
            'name' => 'Bracket Sementara WR',
            'uom' => 'PCS',
            'is_active' => true,
            'source' => 'wr_adhoc',
        ]);

        // Mode master_only=1 (dipakai tab Barang Masuk & Transfer Rak) -> TOLAK WR ad-hoc
        $blocked = $this->actingAs($this->staff)->getJson('/api/components/search?master_only=1&q=NEW-202612-ADHOC2');
        $blocked->assertStatus(200)
            ->assertJsonPath('success', false)
            ->assertJsonPath('suggestions', []);
        $this->assertStringContainsString('Work Request (Non-Master)', (string) $blocked->json('message'));

        // Mode master_only=1 tetap menemukan komponen Master resmi
        $masterRes = $this->actingAs($this->staff)->getJson('/api/components/search?master_only=1&q=PN-TEST-01');
        $masterRes->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.part_number', 'PN-TEST-01')
            ->assertJsonPath('data.is_wr_adhoc', false);

        // Mode default tanpa master_only (dipakai tab Barang Keluar & scanner global) -> tetap menemukan NEW-...
        $outboundRes = $this->actingAs($this->staff)->getJson('/api/components/search?q=NEW-202612-ADHOC2');
        $outboundRes->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.part_number', 'NEW-202612-ADHOC2')
            ->assertJsonPath('data.is_wr_adhoc', true);
    }

    public function test_multi_slot_outbound_groups_into_single_transaction_and_empties_reserve_slot(): void
    {
        $multi = Component::create([
            'part_number' => 'PN-MULTI-01',
            'name' => 'Engsel Multi Rak',
            'uom' => 'PCS',
            'default_location_id' => $this->rack1->id,
            'default_shelf_level' => 'L1',
            'default_slot_number' => '04',
            'is_active' => true,
            'source' => 'master',
        ]);

        // Utama: R1-L1-04 (20), Cadangan 1: R2-L1-02 (15), Cadangan 2: R2-L2-01 (20)
        StockBalance::create([
            'component_id' => $multi->id,
            'location_id' => $this->rack1->id,
            'quantity' => 20,
            'shelf_level' => 'L1',
            'slot_number' => '04',
            'specific_location_code' => 'R1-L1-04',
        ]);
        StockBalance::create([
            'component_id' => $multi->id,
            'location_id' => $this->rack2->id,
            'quantity' => 15,
            'shelf_level' => 'L1',
            'slot_number' => '02',
            'specific_location_code' => 'R2-L1-02',
        ]);
        StockBalance::create([
            'component_id' => $multi->id,
            'location_id' => $this->rack2->id,
            'quantity' => 20,
            'shelf_level' => 'L2',
            'slot_number' => '01',
            'specific_location_code' => 'R2-L2-01',
        ]);

        // Halaman create memuat helper lintas rak & bagi rak masuk
        $createRes = $this->actingAs($this->staff)->get(route('transactions.create', ['type' => 'outbound']));
        $createRes->assertStatus(200)
            ->assertSee('enableOutboundSplitMode', false)
            ->assertSee('autoAllocateOutbound', false)
            ->assertSee('enableInboundSplitMode', false)
            ->assertSee('distributeInboundEvenly', false);

        // Outbound 25 pcs (kuras cadangan terkecil R2-L1-02: 15 + R2-L2-01: 10)
        $res = $this->actingAs($this->staff)->post(route('transactions.store'), [
            'type' => 'outbound',
            'items' => [
                [
                    'component_id' => $multi->id,
                    'from_location_id' => $this->rack2->id,
                    'from_specific_code' => 'R2-L1-02',
                    'quantity' => 15,
                ],
                [
                    'component_id' => $multi->id,
                    'from_location_id' => $this->rack2->id,
                    'from_specific_code' => 'R2-L2-01',
                    'quantity' => 10,
                ],
            ],
        ]);

        $this->assertEquals(1, Transaction::count(), '1 komponen lintas rak harus tetap menjadi 1 kode transaksi tunggal.');
        $tx = Transaction::with('items')->first();
        $res->assertRedirect(route('transactions.show', $tx));

        $this->assertCount(2, $tx->items);
        $this->assertSame(['R2-L1-02', 'R2-L2-01'], $tx->items->pluck('from_specific_code')->all());
        $this->assertEquals(25.0, (float) $tx->items->sum('quantity'));

        // Saldo slot akurat: R2-L1-02 habis (0), R2-L2-01 sisa 10, R1-L1-04 utama tetap utuh 20
        $this->assertEquals(0.0, (float) StockBalance::where('component_id', $multi->id)->where('specific_location_code', 'R2-L1-02')->value('quantity'));
        $this->assertEquals(10.0, (float) StockBalance::where('component_id', $multi->id)->where('specific_location_code', 'R2-L2-01')->value('quantity'));
        $this->assertEquals(20.0, (float) StockBalance::where('component_id', $multi->id)->where('specific_location_code', 'R1-L1-04')->value('quantity'));

        // Halaman daftar & detail transaksi menampilkan ringkasan multi-slot secara akurat
        $this->actingAs($this->staff)->get(route('transactions.index'))
            ->assertStatus(200)
            ->assertSee('1 Komponen (2 Slot)')
            ->assertSee('Total 25');

        $this->actingAs($this->staff)->get(route('transactions.show', $tx))
            ->assertStatus(200)
            ->assertSee('R2-L1-02')
            ->assertSee('R2-L2-01');

        // Karena slot cadangan R2-L1-02 sudah 0 (dan bukan alamat default), komponen lain bebas pindah ke R2-L1-02 tanpa allow_merge_slot
        $this->actingAs($this->staff)->post(route('transactions.store'), [
            'type' => 'transfer',
            'items' => [[
                'component_id' => $this->component->id,
                'from_location_id' => $this->rack1->id,
                'from_specific_code' => 'R1-L1-01',
                'to_location_id' => $this->rack2->id,
                'to_specific_code' => 'R2-L1-02',
                'quantity' => 5,
                'full_relocation' => 0,
            ]],
        ])->assertRedirect();
    }

    public function test_multi_slot_outbound_rolls_back_completely_if_any_slot_exceeds_stock(): void
    {
        StockBalance::create([
            'component_id' => $this->component->id,
            'location_id' => $this->rack2->id,
            'quantity' => 5,
            'shelf_level' => 'L1',
            'slot_number' => '01',
            'specific_location_code' => 'R2-L1-01',
        ]);

        // Baris 1 valid (10 <= 10), Baris 2 over-quota (8 > 5) -> seluruh transaksi wajib rollback penuh
        $this->actingAs($this->staff)->post(route('transactions.store'), [
            'type' => 'outbound',
            'items' => [
                [
                    'component_id' => $this->component->id,
                    'from_location_id' => $this->rack1->id,
                    'from_specific_code' => 'R1-L1-01',
                    'quantity' => 10,
                ],
                [
                    'component_id' => $this->component->id,
                    'from_location_id' => $this->rack2->id,
                    'from_specific_code' => 'R2-L1-01',
                    'quantity' => 8,
                ],
            ],
        ])->assertSessionHasErrors('items');

        $this->assertEquals(0, Transaction::count());
        $this->assertEquals(10.0, (float) StockBalance::where('component_id', $this->component->id)->where('specific_location_code', 'R1-L1-01')->value('quantity'));
        $this->assertEquals(5.0, (float) StockBalance::where('component_id', $this->component->id)->where('specific_location_code', 'R2-L1-01')->value('quantity'));
    }

    public function test_multi_slot_inbound_splits_into_multiple_slots_under_single_transaction(): void
    {
        $res = $this->actingAs($this->staff)->post(route('transactions.store'), [
            'type' => 'inbound',
            'items' => [
                [
                    'component_id' => $this->component->id,
                    'to_location_id' => $this->rack1->id,
                    'to_specific_code' => 'R1-L1-01',
                    'quantity' => 20,
                ],
                [
                    'component_id' => $this->component->id,
                    'to_location_id' => $this->rack2->id,
                    'to_specific_code' => 'R2-L1-02',
                    'quantity' => 10,
                ],
            ],
        ]);

        $this->assertEquals(1, Transaction::count());
        $tx = Transaction::with('items')->first();
        $res->assertRedirect(route('transactions.show', $tx));

        $this->assertCount(2, $tx->items);
        $this->assertSame(['R1-L1-01', 'R2-L1-02'], $tx->items->pluck('to_specific_code')->all());
        $this->assertEquals(30.0, (float) StockBalance::where('component_id', $this->component->id)->where('specific_location_code', 'R1-L1-01')->value('quantity'));
        $this->assertEquals(10.0, (float) StockBalance::where('component_id', $this->component->id)->where('specific_location_code', 'R2-L1-02')->value('quantity'));
    }

    public function test_multi_item_transfer_to_same_empty_slot_requires_merge_flag_and_succeeds_when_checked(): void
    {
        // Simulasikan 5 komponen (2 di antaranya berbagi slot tujuan kosong yang sama R2-L2-01)
        $comps = [$this->component]; // PN-TEST-01 di R1-L1-01 (10 pcs)
        $origins = [
            ['lvl' => 'L1', 'slot' => '02', 'code' => 'R1-L1-02', 'qty' => 16],
            ['lvl' => 'L1', 'slot' => '03', 'code' => 'R1-L1-03', 'qty' => 48],
            ['lvl' => 'L1', 'slot' => '04', 'code' => 'R1-L1-04', 'qty' => 66],
            ['lvl' => 'L1', 'slot' => '05', 'code' => 'R1-L1-05', 'qty' => 67],
        ];
        foreach ($origins as $idx => $meta) {
            $c = Component::create([
                'part_number' => 'PN-MULTI-TRF-' . ($idx + 2),
                'name' => 'Komponen Transfer ' . ($idx + 2),
                'uom' => 'PCS',
                'default_location_id' => $this->rack1->id,
                'default_shelf_level' => $meta['lvl'],
                'default_slot_number' => $meta['slot'],
                'is_active' => true,
                'source' => 'master',
            ]);
            StockBalance::create([
                'component_id' => $c->id,
                'location_id' => $this->rack1->id,
                'quantity' => $meta['qty'],
                'shelf_level' => $meta['lvl'],
                'slot_number' => $meta['slot'],
                'specific_location_code' => $meta['code'],
            ]);
            $comps[] = $c;
        }

        $basePayload = [
            'type' => 'transfer',
            'items' => [
                [
                    'component_id' => $comps[0]->id,
                    'from_location_id' => $this->rack1->id,
                    'from_shelf_level' => 'L1',
                    'from_slot_number' => '01',
                    'from_specific_code' => 'R1-L1-01',
                    'to_location_id' => $this->rack2->id,
                    'to_shelf_level' => 'L2',
                    'to_slot_number' => '01',
                    'to_specific_code' => 'R2-L2-01',
                    'quantity' => 10,
                    'full_relocation' => 1,
                    'allow_merge_slot' => 0,
                ],
                [
                    // Item ke-2 menuju slot kosong yang sama (R2-L2-01) TANPA allow_merge_slot -> wajib ditolak
                    'component_id' => $comps[1]->id,
                    'from_location_id' => $this->rack1->id,
                    'from_shelf_level' => 'L1',
                    'from_slot_number' => '02',
                    'from_specific_code' => 'R1-L1-02',
                    'to_location_id' => $this->rack2->id,
                    'to_shelf_level' => 'L2',
                    'to_slot_number' => '01',
                    'to_specific_code' => 'R2-L2-01',
                    'quantity' => 16,
                    'full_relocation' => 1,
                    'allow_merge_slot' => 0,
                ],
                [
                    'component_id' => $comps[2]->id,
                    'from_location_id' => $this->rack1->id,
                    'from_shelf_level' => 'L1',
                    'from_slot_number' => '03',
                    'from_specific_code' => 'R1-L1-03',
                    'to_location_id' => $this->rack2->id,
                    'to_shelf_level' => 'L2',
                    'to_slot_number' => '02',
                    'to_specific_code' => 'R2-L2-02',
                    'quantity' => 48,
                    'full_relocation' => 1,
                    'allow_merge_slot' => 0,
                ],
                [
                    'component_id' => $comps[3]->id,
                    'from_location_id' => $this->rack1->id,
                    'from_shelf_level' => 'L1',
                    'from_slot_number' => '04',
                    'from_specific_code' => 'R1-L1-04',
                    'to_location_id' => $this->rack2->id,
                    'to_shelf_level' => 'L2',
                    'to_slot_number' => '03',
                    'to_specific_code' => 'R2-L2-03',
                    'quantity' => 66,
                    'full_relocation' => 1,
                    'allow_merge_slot' => 0,
                ],
                [
                    'component_id' => $comps[4]->id,
                    'from_location_id' => $this->rack1->id,
                    'from_shelf_level' => 'L1',
                    'from_slot_number' => '05',
                    'from_specific_code' => 'R1-L1-05',
                    'to_location_id' => $this->rack2->id,
                    'to_shelf_level' => 'L2',
                    'to_slot_number' => '04',
                    'to_specific_code' => 'R2-L2-04',
                    'quantity' => 67,
                    'full_relocation' => 1,
                    'allow_merge_slot' => 0,
                ],
            ],
        ];

        // 1. Tanpa allow_merge_slot pada Item #2 -> ditolak & rollback penuh (0 transaksi tersimpan)
        $this->actingAs($this->staff)
            ->from(route('transactions.create'))
            ->post(route('transactions.store'), $basePayload)
            ->assertRedirect(route('transactions.create'))
            ->assertSessionHasErrors('items');

        $this->assertEquals(0, Transaction::count());
        $this->assertEquals(10.0, (float) StockBalance::where('component_id', $comps[0]->id)->where('specific_location_code', 'R1-L1-01')->value('quantity'));
        $this->assertEquals(0.0, (float) StockBalance::where('location_id', $this->rack2->id)->sum('quantity'));

        // 2. Dengan allow_merge_slot = 1 pada Item #2 (Item #1 tetap 0 karena slot tadinya kosong) -> SEMUA 5 item berhasil!
        $basePayload['items'][1]['allow_merge_slot'] = 1;
        $okRes = $this->actingAs($this->staff)
            ->from(route('transactions.create'))
            ->post(route('transactions.store'), $basePayload);

        $okRes->assertRedirect(route('transactions.index'))
            ->assertSessionHas('success');

        $this->assertEquals(5, Transaction::count());
        $this->assertEquals(10.0, (float) StockBalance::where('component_id', $comps[0]->id)->where('specific_location_code', 'R2-L2-01')->value('quantity'));
        $this->assertEquals(16.0, (float) StockBalance::where('component_id', $comps[1]->id)->where('specific_location_code', 'R2-L2-01')->value('quantity'));
        $this->assertEquals(48.0, (float) StockBalance::where('component_id', $comps[2]->id)->where('specific_location_code', 'R2-L2-02')->value('quantity'));
        $this->assertEquals(66.0, (float) StockBalance::where('component_id', $comps[3]->id)->where('specific_location_code', 'R2-L2-03')->value('quantity'));
        $this->assertEquals(67.0, (float) StockBalance::where('component_id', $comps[4]->id)->where('specific_location_code', 'R2-L2-04')->value('quantity'));

        $comps[0]->refresh();
        $comps[1]->refresh();
        $this->assertSame($this->rack2->id, (int) $comps[0]->default_location_id);
        $this->assertSame('L2', $comps[0]->default_shelf_level);
        $this->assertSame('01', $comps[0]->default_slot_number);
        $this->assertSame($this->rack2->id, (int) $comps[1]->default_location_id);
        $this->assertSame('L2', $comps[1]->default_shelf_level);
        $this->assertSame('01', $comps[1]->default_slot_number);
    }

    public function test_multi_item_transfer_chain_relocation_succeeds_regardless_of_item_order(): void
    {
        $compB = Component::create([
            'part_number' => 'PN-CHAIN-B',
            'name' => 'Bracket Chain B',
            'uom' => 'PCS',
            'default_location_id' => $this->rack1->id,
            'default_shelf_level' => 'L1',
            'default_slot_number' => '02',
            'is_active' => true,
            'source' => 'master',
        ]);
        StockBalance::create([
            'component_id' => $compB->id,
            'location_id' => $this->rack1->id,
            'quantity' => 20,
            'shelf_level' => 'L1',
            'slot_number' => '02',
            'specific_location_code' => 'R1-L1-02',
        ]);

        // Comp A (R1-L1-01 -> R1-L1-02) di urutan PERTAMA, Comp B (R1-L1-02 -> R1-L1-03) di urutan KEDUA (allow_merge_slot = 0)
        $res = $this->actingAs($this->staff)->post(route('transactions.store'), [
            'type' => 'transfer',
            'items' => [
                [
                    'component_id' => $this->component->id,
                    'from_location_id' => $this->rack1->id,
                    'from_shelf_level' => 'L1',
                    'from_slot_number' => '01',
                    'from_specific_code' => 'R1-L1-01',
                    'to_location_id' => $this->rack1->id,
                    'to_shelf_level' => 'L1',
                    'to_slot_number' => '02',
                    'to_specific_code' => 'R1-L1-02',
                    'quantity' => 10,
                    'full_relocation' => 1,
                    'allow_merge_slot' => 0,
                ],
                [
                    'component_id' => $compB->id,
                    'from_location_id' => $this->rack1->id,
                    'from_shelf_level' => 'L1',
                    'from_slot_number' => '02',
                    'from_specific_code' => 'R1-L1-02',
                    'to_location_id' => $this->rack1->id,
                    'to_shelf_level' => 'L1',
                    'to_slot_number' => '03',
                    'to_specific_code' => 'R1-L1-03',
                    'quantity' => 20,
                    'full_relocation' => 1,
                    'allow_merge_slot' => 0,
                ],
            ],
        ]);

        $res->assertRedirect(route('transactions.index'))
            ->assertSessionHas('success');

        $this->assertEquals(2, Transaction::count());
        $this->assertEquals(10.0, (float) StockBalance::where('component_id', $this->component->id)->where('specific_location_code', 'R1-L1-02')->value('quantity'));
        $this->assertEquals(20.0, (float) StockBalance::where('component_id', $compB->id)->where('specific_location_code', 'R1-L1-03')->value('quantity'));
        $this->assertSame(0, StockBalance::where('component_id', $compB->id)->where('specific_location_code', 'R1-L1-02')->count());
    }

    public function test_multi_item_transfer_rejects_chain_when_occupant_only_leaves_partially(): void
    {
        $compB = Component::create([
            'part_number' => 'PN-PARTIAL-B',
            'name' => 'Bracket Partial B',
            'uom' => 'PCS',
            'default_location_id' => $this->rack1->id,
            'default_shelf_level' => 'L1',
            'default_slot_number' => '02',
            'is_active' => true,
            'source' => 'master',
        ]);
        StockBalance::create([
            'component_id' => $compB->id,
            'location_id' => $this->rack1->id,
            'quantity' => 20,
            'shelf_level' => 'L1',
            'slot_number' => '02',
            'specific_location_code' => 'R1-L1-02',
        ]);

        // Comp B hanya pindah sebagian (10 dari 20, sisa 10 di R1-L1-02) -> Comp A masuk R1-L1-02 tanpa merge wajib ditolak & rollback penuh
        $this->actingAs($this->staff)->post(route('transactions.store'), [
            'type' => 'transfer',
            'items' => [
                [
                    'component_id' => $this->component->id,
                    'from_location_id' => $this->rack1->id,
                    'from_specific_code' => 'R1-L1-01',
                    'to_location_id' => $this->rack1->id,
                    'to_specific_code' => 'R1-L1-02',
                    'quantity' => 10,
                    'full_relocation' => 1,
                    'allow_merge_slot' => 0,
                ],
                [
                    'component_id' => $compB->id,
                    'from_location_id' => $this->rack1->id,
                    'from_specific_code' => 'R1-L1-02',
                    'to_location_id' => $this->rack1->id,
                    'to_specific_code' => 'R1-L1-03',
                    'quantity' => 10,
                    'full_relocation' => 0,
                    'allow_merge_slot' => 0,
                ],
            ],
        ])->assertSessionHasErrors('items');

        $this->assertEquals(0, Transaction::count());
        $this->assertEquals(10.0, (float) StockBalance::where('component_id', $this->component->id)->where('specific_location_code', 'R1-L1-01')->value('quantity'));
        $this->assertEquals(20.0, (float) StockBalance::where('component_id', $compB->id)->where('specific_location_code', 'R1-L1-02')->value('quantity'));
    }

    public function test_multi_item_transfer_rejects_duplicate_full_relocation_of_same_component_origin(): void
    {
        $this->actingAs($this->staff)->post(route('transactions.store'), [
            'type' => 'transfer',
            'items' => [
                [
                    'component_id' => $this->component->id,
                    'from_location_id' => $this->rack1->id,
                    'from_specific_code' => 'R1-L1-01',
                    'to_location_id' => $this->rack2->id,
                    'to_specific_code' => 'R2-L1-01',
                    'quantity' => 10,
                    'full_relocation' => 1,
                ],
                [
                    'component_id' => $this->component->id,
                    'from_location_id' => $this->rack1->id,
                    'from_specific_code' => 'R1-L1-01',
                    'to_location_id' => $this->rack2->id,
                    'to_specific_code' => 'R2-L1-02',
                    'quantity' => 0,
                    'full_relocation' => 1,
                ],
            ],
        ])->assertSessionHasErrors('items');

        $this->assertEquals(0, Transaction::count());
        $this->component->refresh();
        $this->assertSame($this->rack1->id, (int) $this->component->default_location_id);
        $this->assertEquals(10.0, (float) StockBalance::where('component_id', $this->component->id)->where('specific_location_code', 'R1-L1-01')->value('quantity'));
    }

    public function test_create_page_renders_validation_error_banner_toast_and_restores_old_multi_items(): void
    {
        $other = Component::create([
            'part_number' => 'PN-OCC-RESTORE',
            'name' => 'Penghuni Slot Restore',
            'uom' => 'PCS',
            'default_location_id' => $this->rack2->id,
            'default_shelf_level' => 'L1',
            'default_slot_number' => '05',
            'is_active' => true,
            'source' => 'master',
        ]);
        StockBalance::create([
            'component_id' => $other->id,
            'location_id' => $this->rack2->id,
            'quantity' => 5,
            'shelf_level' => 'L1',
            'slot_number' => '05',
            'specific_location_code' => 'R2-L1-05',
        ]);

        // Submit gagal ke slot terisi -> ikuti redirect ke /transactions/create
        $res = $this->actingAs($this->staff)
            ->from(route('transactions.create'))
            ->followingRedirects()
            ->post(route('transactions.store'), [
                'type' => 'transfer',
                'notes' => 'Pindah rak sore',
                'items' => [[
                    'component_id' => $this->component->id,
                    'from_location_id' => $this->rack1->id,
                    'from_shelf_level' => 'L1',
                    'from_slot_number' => '01',
                    'from_specific_code' => 'R1-L1-01',
                    'to_location_id' => $this->rack2->id,
                    'to_shelf_level' => 'L1',
                    'to_slot_number' => '05',
                    'to_specific_code' => 'R2-L1-05',
                    'quantity' => 10,
                    'full_relocation' => 1,
                    'allow_merge_slot' => 0,
                ]],
            ]);

        $res->assertStatus(200);
        // 1. Banner error permanen + Toast validasi gagal muncul
        $res->assertSee('Transaksi Gagal Diproses');
        $res->assertSee('Validasi Gagal');
        $res->assertSee('R2-L1-05');
        // 2. Tab tetap Transfer Rak, catatan dipulihkan, dan antrean Multi-Item tidak hilang
        $res->assertSee("txType: 'transfer'", false);
        $res->assertSee('Pindah rak sore');
        $res->assertSee('Daftar 1 item Anda tetap dipertahankan di bawah');
        $res->assertSee('"to_specific_code":"R2-L1-05"', false);
        $res->assertSee('validateStagedItemsForSubmit', false);
        $res->assertSee('Antrean Multi-Item', false);
    }

    public function test_transfer_handles_legacy_unpadded_slot_number_gracefully(): void
    {
        $legacyComp = Component::create([
            'part_number' => 'PN-LEGACY-SLOT',
            'name' => 'Komponen Slot Legacy',
            'uom' => 'PCS',
            'default_location_id' => $this->rack1->id,
            'default_shelf_level' => 'L2',
            'default_slot_number' => '3',
            'is_active' => true,
            'source' => 'master',
        ]);
        StockBalance::create([
            'component_id' => $legacyComp->id,
            'location_id' => $this->rack1->id,
            'quantity' => 12,
            'shelf_level' => 'L2',
            'slot_number' => '3',
            'specific_location_code' => null,
        ]);

        $res = $this->actingAs($this->staff)->post(route('transactions.store'), [
            'type' => 'transfer',
            'items' => [[
                'component_id' => $legacyComp->id,
                'from_location_id' => $this->rack1->id,
                'from_shelf_level' => 'L2',
                'from_slot_number' => '03',
                'from_specific_code' => 'R1-L2-03',
                'to_location_id' => $this->rack2->id,
                'to_shelf_level' => 'L2',
                'to_slot_number' => '06',
                'to_specific_code' => 'R2-L2-06',
                'quantity' => 12,
                'full_relocation' => 1,
            ]],
        ]);

        $res->assertRedirect();
        $this->assertEquals(12.0, (float) StockBalance::where('component_id', $legacyComp->id)->where('specific_location_code', 'R2-L2-06')->value('quantity'));
        $this->assertSame(0, StockBalance::where('component_id', $legacyComp->id)->where('location_id', $this->rack1->id)->count());
    }

    public function test_search_api_returns_specific_slot_code_and_multi_slot_breakdown(): void
    {
        Permission::firstOrCreate(['name' => 'master-komponen.view', 'guard_name' => 'web']);
        $this->staff->givePermissionTo('master-komponen.view');

        // 1. Komponen dengan slot default spesifik & stok tersebar di 2 slot (Utama + Cadangan)
        $multiSlotComp = Component::create([
            'part_number' => 'CSAP10600120030',
            'name' => 'PALANGAN SPAKBOARD ADR 25',
            'uom' => 'PCS',
            'default_location_id' => $this->rack1->id,
            'default_shelf_level' => 'L2',
            'default_slot_number' => '05',
            'is_active' => true,
            'source' => 'master',
        ]);
        StockBalance::create([
            'component_id' => $multiSlotComp->id,
            'location_id' => $this->rack1->id,
            'quantity' => 50,
            'shelf_level' => 'L2',
            'slot_number' => '05',
            'specific_location_code' => 'R1-L2-05',
        ]);
        StockBalance::create([
            'component_id' => $multiSlotComp->id,
            'location_id' => $this->rack2->id,
            'quantity' => 19,
            'shelf_level' => 'L3',
            'slot_number' => '04',
            'specific_location_code' => '1-R2-L3-04', // format legacy berawalan zona -> wajib ternormalisasi
        ]);

        $res = $this->actingAs($this->staff)->getJson('/api/components/search?q=CSAP10600120030');
        $res->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.default_location', 'R1-L2-05')
            ->assertJsonPath('data.default_slot_code', 'R1-L2-05')
            ->assertJsonPath('data.primary_stock_location_id', $this->rack1->id)
            ->assertJsonPath('data.primary_stock_slot_code', 'R1-L2-05')
            ->assertJsonPath('data.slot_locations.0.code', 'R1-L2-05')
            ->assertJsonPath('data.slot_locations.0.quantity', 50)
            ->assertJsonPath('data.slot_locations.0.is_default', true)
            ->assertJsonPath('data.slot_locations.1.code', 'R2-L3-04')
            ->assertJsonPath('data.slot_locations.1.quantity', 19)
            ->assertJsonPath('data.slot_locations.1.is_default', false);
        $this->assertStringNotContainsString('Lantai 1-4', (string) $res->json('data.default_location'));

        // 2. Komponen legacy tanpa default_shelf_level tapi punya stok fisik spesifik di R1-L3-08 (tidak boleh mengarang R1-L1-01)
        $legacyNoLvl = Component::create([
            'part_number' => 'PN-SCAN-LEGACY',
            'name' => 'Komponen Scan Legacy',
            'uom' => 'PCS',
            'default_location_id' => $this->rack1->id,
            'default_shelf_level' => null,
            'default_slot_number' => null,
            'is_active' => true,
            'source' => 'master',
        ]);
        StockBalance::create([
            'component_id' => $legacyNoLvl->id,
            'location_id' => $this->rack1->id,
            'quantity' => 24,
            'shelf_level' => 'L3',
            'slot_number' => '08',
            'specific_location_code' => 'R1-L3-08',
        ]);

        $this->actingAs($this->staff)->getJson('/api/components/search?q=PN-SCAN-LEGACY')
            ->assertStatus(200)
            ->assertJsonPath('data.default_location', 'R1-L3-08')
            ->assertJsonPath('data.slot_locations.0.code', 'R1-L3-08');

        // 3. Komponen Floor & Belum Ditentukan
        $floor = Location::create([
            'warehouse_id' => $this->rack1->warehouse_id,
            'zone_id' => $this->rack1->zone_id,
            'zone_code' => '1',
            'rack_number' => 'Floor 1A',
            'storage_type' => 'floor',
            'rack_code' => 'Floor 1A',
            'total_levels' => 1,
            'slots_per_level' => 1,
        ]);
        Component::create([
            'part_number' => 'PN-SCAN-FLOOR',
            'name' => 'Komponen Floor 1A',
            'uom' => 'PCS',
            'default_location_id' => $floor->id,
            'is_active' => true,
            'source' => 'master',
        ]);
        $this->actingAs($this->staff)->getJson('/api/components/search?q=PN-SCAN-FLOOR')
            ->assertStatus(200)
            ->assertJsonPath('data.default_location', 'Floor 1A');

        Component::create([
            'part_number' => 'PN-SCAN-NOLOC',
            'name' => 'Komponen Belum Ada Rak',
            'uom' => 'PCS',
            'default_location_id' => null,
            'is_active' => true,
            'source' => 'master',
        ]);
        $this->actingAs($this->staff)->getJson('/api/components/search?q=PN-SCAN-NOLOC')
            ->assertStatus(200)
            ->assertJsonPath('data.default_location', 'Belum Ditentukan');
    }
}

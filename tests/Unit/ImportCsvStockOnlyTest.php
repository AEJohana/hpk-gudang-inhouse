<?php

namespace Tests\Unit;

use App\Models\Component;
use App\Models\Location;
use App\Models\StockBalance;
use App\Models\Warehouse;
use App\Models\Zone;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ImportCsvStockOnlyTest extends TestCase
{
    private array $tempCsvFiles = [];

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('warehouses', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('name');
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('zones', function (Blueprint $table) {
            $table->id();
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
            $table->id();
            $table->unsignedBigInteger('warehouse_id')->nullable();
            $table->unsignedBigInteger('zone_id')->nullable();
            $table->string('zone_code')->nullable();
            $table->string('zone_name')->nullable();
            $table->string('aisle')->nullable();
            $table->string('rack_code')->nullable();
            $table->string('rack_number')->nullable();
            $table->string('storage_type')->default('rack');
            $table->string('bin_level')->nullable();
            $table->text('description')->nullable();
            $table->integer('max_capacity')->default(100);
            $table->integer('total_levels')->default(4);
            $table->integer('slots_per_level')->default(10);
            $table->integer('grid_x')->default(1);
            $table->integer('grid_y')->default(1);
            $table->integer('grid_w')->default(1);
            $table->integer('grid_h')->default(1);
            $table->string('color')->nullable();
            $table->json('level_slots_config')->nullable();
            $table->timestamps();
        });

        Schema::create('uoms', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('name');
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('components', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('part_number')->nullable();
            $table->string('specification')->nullable();
            $table->string('category')->nullable();
            $table->unsignedBigInteger('component_category_id')->nullable();
            $table->string('uom')->default('PCS');
            $table->unsignedBigInteger('uom_id')->nullable();
            $table->string('length_mm', 100)->nullable();
            $table->string('width_or_diameter_mm', 100)->nullable();
            $table->string('thickness_or_height_mm', 100)->nullable();
            $table->decimal('minimum_stock', 12, 2)->default(0);
            $table->decimal('maximum_stock', 12, 2)->nullable();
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
            $table->id();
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

    protected function tearDown(): void
    {
        foreach ($this->tempCsvFiles as $path) {
            if (is_file($path)) {
                @unlink($path);
            }
        }
        parent::tearDown();
    }

    private function createCsvFile(array $dataRows): string
    {
        $path = tempnam(sys_get_temp_dir(), 'hpk_csv_');
        $fh = fopen($path, 'w');
        fputcsv($fh, array_fill(0, 14, ''));
        fputcsv($fh, [
            '',
            'Kode Komponen',
            'Nama Komponen',
            'Gambar Komponen',
            'Kode Rak',
            'Saldo',
            'Transaksi Masuk Terakhir',
            'Transaksi Keluar Terakhir',
            'Stock Opname Terakhir',
            'Routing',
            'Saldo Minimum',
            'Panjang ( mm )',
            'Diameter / Lebar ( mm )',
            'Tebal ( mm )',
        ]);
        foreach ($dataRows as $r) {
            fputcsv($fh, $r);
        }
        fclose($fh);
        $this->tempCsvFiles[] = $path;

        return $path;
    }

    private function seedBaseWarehouseAndLocations(): array
    {
        $wh = Warehouse::create(['code' => 'WH-HPK-1', 'name' => 'Gudang Utama']);
        $zone = Zone::create(['warehouse_id' => $wh->id, 'code' => '1', 'name' => 'Area 1', 'type' => 'storage']);
        $rack = Location::create([
            'warehouse_id' => $wh->id,
            'zone_id' => $zone->id,
            'zone_code' => '1',
            'zone_name' => 'Area 1',
            'rack_code' => 'R10',
            'rack_number' => 'Rak 10',
            'storage_type' => 'rack',
        ]);
        $holding = Location::ensureUnassignedLocationExists();

        return compact('wh', 'zone', 'rack', 'holding');
    }

    public function test_stock_only_rejects_preserve_stock_combination(): void
    {
        $csv = $this->createCsvFile([]);
        $this->artisan('import:csv-komponen', [
            '--file' => $csv,
            '--stock-only' => true,
            '--preserve-stock' => true,
        ])->assertExitCode(1);
    }

    public function test_stock_only_dry_run_does_not_mutate_database(): void
    {
        $loc = $this->seedBaseWarehouseAndLocations();
        $comp = Component::create([
            'part_number' => 'C-DRY-001',
            'name' => 'EXISTING NAME IN DB',
            'category' => 'Bumper',
            'default_location_id' => $loc['rack']->id,
            'default_shelf_level' => 'L1',
            'default_slot_number' => '03',
            'source' => 'master',
        ]);
        StockBalance::create([
            'component_id' => $comp->id,
            'location_id' => $loc['rack']->id,
            'quantity' => 16,
            'shelf_level' => 'L1',
            'slot_number' => '03',
            'specific_location_code' => '1-R10-L1-03',
            'batch_lot_number' => 'LOT-INIT-202611',
        ]);

        $csv = $this->createCsvFile([
            ['', 'C-DRY-001', 'CSV DIFFERENT NAME', '', '1-R10-B1-03', '88', '', '', '', '', '99', '', '', ''],
            ['', 'C-NEW-999', 'BRAND NEW PART', '', '', '0', '', '', '', '', '', '100', '50', '5'],
        ]);

        $this->artisan('import:csv-komponen', [
            '--file' => $csv,
            '--stock-only' => true,
            '--add-new-masters' => true,
            '--dry-run' => true,
        ])->assertExitCode(0);

        $this->assertEquals(16.0, (float) StockBalance::where('component_id', $comp->id)->value('quantity'));
        $this->assertNull(Component::where('part_number', 'C-NEW-999')->first());
        $this->assertEquals(2, Location::count()); // Tidak membuat lokasi typo 'B1'
    }

    public function test_stock_only_preserves_metadata_racks_and_syncs_qty_zero_and_new_masters(): void
    {
        $loc = $this->seedBaseWarehouseAndLocations();

        // 1. Existing component adjusted in web (1-R10-L1-03, category Bumper), CSV has typo rack '1-R10-B1-03'
        $updated = Component::create([
            'part_number' => 'C-UPD-001',
            'name' => 'WEB CURATED NAME',
            'category' => 'Bumper',
            'minimum_stock' => 25,
            'default_location_id' => $loc['rack']->id,
            'default_shelf_level' => 'L1',
            'default_slot_number' => '03',
            'image_path' => 'C-UPD-001.jpg',
            'source' => 'master',
        ]);
        StockBalance::create([
            'component_id' => $updated->id,
            'location_id' => $loc['rack']->id,
            'quantity' => 16,
            'shelf_level' => 'L1',
            'slot_number' => '03',
            'specific_location_code' => '1-R10-L1-03',
            'batch_lot_number' => 'LOT-INIT-202611',
        ]);
        // Non-LOT-INIT operational stock must remain untouched
        StockBalance::create([
            'component_id' => $updated->id,
            'location_id' => $loc['rack']->id,
            'quantity' => 5,
            'shelf_level' => 'L2',
            'slot_number' => '01',
            'specific_location_code' => '1-R10-L2-01',
            'batch_lot_number' => 'LOT-TRX-202611',
        ]);

        // 2. Existing component dropping to 0
        $zeroed = Component::create([
            'part_number' => 'C-ZERO-002',
            'name' => 'DROPPING TO ZERO',
            'category' => 'Bracket',
            'default_location_id' => $loc['holding']->id,
            'source' => 'master',
        ]);
        StockBalance::create([
            'component_id' => $zeroed->id,
            'location_id' => $loc['holding']->id,
            'quantity' => 40,
            'shelf_level' => 'L1',
            'slot_number' => '01',
            'specific_location_code' => 'HOLDING-TRANSIT',
            'batch_lot_number' => 'LOT-INIT-HOLDING',
        ]);

        // 3. Existing component increasing 0 -> 12
        $revived = Component::create([
            'part_number' => 'C-REV-003',
            'name' => 'ZERO TO POSITIVE',
            'category' => 'Stairs',
            'default_location_id' => $loc['rack']->id,
            'default_shelf_level' => 'L4',
            'default_slot_number' => '09',
            'source' => 'master',
        ]);

        $csv = $this->createCsvFile([
            ['', 'C-UPD-001', 'CSV NAME OVERWRITE ATTEMPT', 'https://example.com/x', '1-R10-B1-03', '88', '', '', '', '', '10', '', '', ''],
            ['', 'C-ZERO-002', 'DROPPING TO ZERO', '', '', '0', '', '', '', '', '5', '', '', ''],
            ['', 'C-REV-003', 'ZERO TO POSITIVE', '', '1R8-L3-04', '12', '', '', '', '', '5', '', '', ''],
            ['', 'CRBPI0330140060', 'Reinforcement Bumper CANTER', 'https://drive.google.com/open?id=1VY_PibWhDOP8-zYXtI43QwJlGcSuBH6F', '', '0', '', '', '', '', '', '330', '137', '6'],
        ]);

        // First test without --add-new-masters skips CRBPI0330140060
        $this->artisan('import:csv-komponen', [
            '--file' => $csv,
            '--stock-only' => true,
        ])->assertExitCode(0);
        $this->assertNull(Component::where('part_number', 'CRBPI0330140060')->first());

        // Now run with --add-new-masters
        $this->artisan('import:csv-komponen', [
            '--file' => $csv,
            '--stock-only' => true,
            '--add-new-masters' => true,
        ])->assertExitCode(0);

        // No new typo rack locations were created
        $this->assertEquals(2, Location::count());

        // Metadata of updated component is 100% preserved
        $updated->refresh();
        $this->assertSame('WEB CURATED NAME', $updated->name);
        $this->assertSame('Bumper', $updated->category);
        $this->assertSame('C-UPD-001.jpg', $updated->image_path);
        $this->assertEquals(25, $updated->minimum_stock);

        // Qty & preserved location for LOT-INIT + non-LOT-INIT preserved
        $initRow = StockBalance::where('component_id', $updated->id)->where('batch_lot_number', 'LOT-INIT-202611')->first();
        $this->assertNotNull($initRow);
        $this->assertEquals(88.0, (float) $initRow->quantity);
        $this->assertSame('1-R10-L1-03', $initRow->specific_location_code);

        $trxRow = StockBalance::where('component_id', $updated->id)->where('batch_lot_number', 'LOT-TRX-202611')->first();
        $this->assertEquals(5.0, (float) $trxRow->quantity);

        // Zeroed component LOT-INIT removed cleanly
        $this->assertEquals(0, StockBalance::where('component_id', $zeroed->id)->count());

        // Revived 0 -> 12 component uses existing default rack metadata
        $revRow = StockBalance::where('component_id', $revived->id)->first();
        $this->assertNotNull($revRow);
        $this->assertEquals(12.0, (float) $revRow->quantity);
        $this->assertEquals($loc['rack']->id, $revRow->location_id);
        $this->assertSame('1-R10-L4-09', $revRow->specific_location_code);

        // New master added as source=master with 0 stock balances
        $newMaster = Component::where('part_number', 'CRBPI0330140060')->first();
        $this->assertNotNull($newMaster);
        $this->assertSame('master', $newMaster->source);
        $this->assertSame('HPK-PART|CRBPI0330140060', $newMaster->qr_code_payload);
        $this->assertSame('Reinforcement Bumper CANTER', $newMaster->name);
        $this->assertEquals(0, StockBalance::where('component_id', $newMaster->id)->count());
    }
}

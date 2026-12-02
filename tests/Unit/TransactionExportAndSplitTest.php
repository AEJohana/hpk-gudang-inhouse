<?php

namespace Tests\Unit;

use App\Http\Controllers\ComponentController;
use App\Http\Controllers\TransactionController;
use App\Models\Component;
use App\Models\Location;
use App\Models\StockBalance;
use App\Models\Transaction;
use App\Models\TransactionItem;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use OpenSpout\Reader\XLSX\Reader as XLSXReader;
use Tests\TestCase;

class TransactionExportAndSplitTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password')->default('secret');
            $table->string('role')->default('admin');
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('locations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('warehouse_id')->nullable();
            $table->foreignId('zone_id')->nullable();
            $table->string('zone_code')->nullable();
            $table->string('zone_name')->nullable();
            $table->string('aisle')->nullable();
            $table->string('rack_number')->nullable();
            $table->string('storage_type')->default('rack');
            $table->string('rack_code')->nullable();
            $table->string('bin_level')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('components', function (Blueprint $table) {
            $table->id();
            $table->string('part_number')->unique();
            $table->string('name');
            $table->string('category')->nullable();
            $table->string('uom')->default('PCS');
            $table->text('specification')->nullable();
            $table->integer('minimum_stock')->default(0);
            $table->foreignId('default_location_id')->nullable();
            $table->string('source')->default('master');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('stock_balances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('component_id');
            $table->foreignId('location_id');
            $table->decimal('quantity', 12, 2)->default(0);
            $table->string('batch_lot_number')->nullable();
            $table->integer('bin_level')->nullable();
            $table->string('slot_code')->nullable();
            $table->timestamps();
        });

        Schema::create('transactions', function (Blueprint $table) {
            $table->id();
            $table->string('transaction_number')->unique();
            $table->string('type');
            $table->string('spk_number')->nullable();
            $table->string('reference_document')->nullable();
            $table->date('transaction_date');
            $table->text('notes')->nullable();
            $table->foreignId('user_id')->nullable();
            $table->foreignId('work_request_id')->nullable();
            $table->string('status')->default('completed');
            $table->timestamps();
        });

        Schema::create('transaction_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transaction_id');
            $table->foreignId('component_id');
            $table->foreignId('from_location_id')->nullable();
            $table->foreignId('to_location_id')->nullable();
            $table->decimal('quantity', 12, 2);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('activity_log', function (Blueprint $table) {
            $table->id();
            $table->string('log_name')->nullable();
            $table->text('description')->nullable();
            $table->nullableMorphs('subject');
            $table->string('event')->nullable();
            $table->nullableMorphs('causer');
            $table->text('properties')->nullable();
            $table->string('batch_uuid')->nullable();
            $table->timestamps();
        });
    }

    public function test_component_export_includes_category_and_rack_location_with_dash_fallback(): void
    {
        $user = User::forceCreate(['name' => 'Admin Gudang', 'email' => 'admin@test.local']);
        $this->actingAs($user);

        $loc = Location::create(['rack_code' => 'R-A1', 'storage_type' => 'rack']);

        $c1 = Component::create([
            'part_number' => 'COMP-01',
            'name' => 'Bracket A',
            'category' => 'potong_chassis',
            'default_location_id' => $loc->id,
            'source' => 'master',
        ]);
        StockBalance::create(['component_id' => $c1->id, 'location_id' => $loc->id, 'quantity' => 12]);

        Component::create([
            'part_number' => 'COMP-02',
            'name' => 'Baut Polos',
            'category' => null,
            'default_location_id' => null,
            'source' => 'master',
        ]);

        $controller = app(ComponentController::class);
        $response = $controller->exportExcel(Request::create('/components/export', 'GET', ['scope' => 'all']));
        $filePath = $response->getFile()->getPathname();

        $reader = new XLSXReader();
        $reader->open($filePath);
        $rows = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = $row->toArray();
            }
            break;
        }
        $reader->close();
        @unlink($filePath);

        $this->assertEquals(['Kode Komponen', 'Nama Komponen', 'Kategori', 'Lokasi Rak', 'Saldo Komponen'], $rows[0]);
        $this->assertEquals(['COMP-01', 'Bracket A', 'POTONG CHASSIS', 'R-A1', 12], $rows[1]);
        $this->assertEquals(['COMP-02', 'Baut Polos', '-', '-', 0], $rows[2]);
    }

    public function test_store_splits_multi_item_cart_into_one_transaction_per_component(): void
    {
        $user = User::forceCreate(['name' => 'Operator Gudang', 'email' => 'op@test.local']);
        $this->actingAs($user);

        $loc = Location::create(['rack_code' => 'R-01', 'storage_type' => 'rack']);
        $c1 = Component::create(['part_number' => 'P-001', 'name' => 'Komponen Satu', 'uom' => 'PCS', 'default_location_id' => $loc->id]);
        $c2 = Component::create(['part_number' => 'P-002', 'name' => 'Komponen Dua', 'uom' => 'SET', 'default_location_id' => $loc->id]);

        $request = Request::create('/transactions', 'POST', [
            'type' => 'inbound',
            'spk_number' => 'SPK-100',
            'reference_document' => 'SJ-009',
            'items' => [
                ['component_id' => $c1->id, 'to_location_id' => $loc->id, 'quantity' => 5],
                ['component_id' => $c2->id, 'to_location_id' => $loc->id, 'quantity' => 3],
            ],
        ]);

        $controller = app(TransactionController::class);
        $response = $controller->store($request);

        $this->assertEquals(302, $response->getStatusCode());
        $this->assertStringContainsString('/transactions', $response->headers->get('Location'));

        $transactions = Transaction::with('items')->orderBy('id')->get();
        $this->assertCount(2, $transactions);
        $this->assertNotEquals($transactions[0]->transaction_number, $transactions[1]->transaction_number);
        $this->assertCount(1, $transactions[0]->items);
        $this->assertCount(1, $transactions[1]->items);
        $this->assertEquals($c1->id, $transactions[0]->items[0]->component_id);
        $this->assertEquals($c2->id, $transactions[1]->items[0]->component_id);

        $this->assertEquals(5, (float) StockBalance::where('component_id', $c1->id)->value('quantity'));
        $this->assertEquals(3, (float) StockBalance::where('component_id', $c2->id)->value('quantity'));
    }

    public function test_transaction_export_produces_merged_five_columns_per_component_item(): void
    {
        $user = User::forceCreate(['name' => 'Budi Operator', 'email' => 'budi@test.local']);
        $this->actingAs($user);

        $loc = Location::create(['rack_code' => 'R-05', 'storage_type' => 'rack']);
        $c1 = Component::create(['part_number' => 'BRK-1', 'name' => 'Bracket Lampu', 'uom' => 'PCS']);
        $c2 = Component::create(['part_number' => 'BOLT-2', 'name' => 'Baut M10', 'uom' => 'PCS']);

        // Legacy multi-item transaction should still break down into 2 rows
        $tx = Transaction::create([
            'transaction_number' => 'TRX-OUT-202612-ABCD',
            'type' => 'outbound',
            'spk_number' => 'SPK-55',
            'reference_document' => 'SJ-11',
            'transaction_date' => '2026-12-02',
            'user_id' => $user->id,
            'status' => 'completed',
        ]);
        TransactionItem::create(['transaction_id' => $tx->id, 'component_id' => $c1->id, 'from_location_id' => $loc->id, 'quantity' => 4]);
        TransactionItem::create(['transaction_id' => $tx->id, 'component_id' => $c2->id, 'from_location_id' => $loc->id, 'quantity' => 10]);

        $controller = app(TransactionController::class);
        $response = $controller->exportExcel(Request::create('/transactions/export', 'GET', ['scope' => 'all']));
        $filePath = $response->getFile()->getPathname();

        $reader = new XLSXReader();
        $reader->open($filePath);
        $rows = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = $row->toArray();
            }
            break;
        }
        $reader->close();
        @unlink($filePath);

        $this->assertEquals([
            'No. Transaksi & Tgl',
            'Tipe Mutasi',
            'No. SPK / Referensi',
            'Item Komponen',
            'Petugas / Operator',
        ], $rows[0]);

        $this->assertCount(3, $rows); // 1 header + 2 component rows
        $this->assertEquals('TRX-OUT-202612-ABCD (02/12/2026)', $rows[1][0]);
        $this->assertEquals('Pengeluaran (Outbound)', $rows[1][1]);
        $this->assertEquals('SPK-55 / SJ-11', $rows[1][2]);
        $this->assertStringContainsString('[BRK-1] Bracket Lampu - 4 PCS', $rows[1][3]);
        $this->assertEquals('Budi Operator', $rows[1][4]);

        $this->assertStringContainsString('[BOLT-2] Baut M10 - 10 PCS', $rows[2][3]);
    }

    public function test_split_multi_item_transactions_command_with_dry_run_and_idempotency(): void
    {
        $user = User::forceCreate(['name' => 'Ali Operator', 'email' => 'ali@test.local']);
        $this->actingAs($user);

        $loc = Location::create(['rack_code' => 'R-02', 'storage_type' => 'rack']);
        $c1 = Component::create(['part_number' => 'A-1', 'name' => 'Item 1', 'uom' => 'PCS']);
        $c2 = Component::create(['part_number' => 'A-2', 'name' => 'Item 2', 'uom' => 'PCS']);
        $c3 = Component::create(['part_number' => 'A-3', 'name' => 'Item 3', 'uom' => 'PCS']);

        StockBalance::create(['component_id' => $c1->id, 'location_id' => $loc->id, 'quantity' => 100]);

        $tx = Transaction::create([
            'transaction_number' => 'TRX-IN-202612-YBTD',
            'type' => 'inbound',
            'reference_document' => 'Internal Memo',
            'transaction_date' => '2026-12-02',
            'user_id' => $user->id,
            'status' => 'completed',
        ]);
        TransactionItem::create(['transaction_id' => $tx->id, 'component_id' => $c1->id, 'to_location_id' => $loc->id, 'quantity' => 10]);
        TransactionItem::create(['transaction_id' => $tx->id, 'component_id' => $c2->id, 'to_location_id' => $loc->id, 'quantity' => 20]);
        TransactionItem::create(['transaction_id' => $tx->id, 'component_id' => $c3->id, 'to_location_id' => $loc->id, 'quantity' => 30]);

        // 1. Dry-run should NOT modify database
        $this->artisan('transactions:split-multi-items', ['--dry-run' => true])
            ->assertExitCode(0);
        $this->assertEquals(1, Transaction::count());

        // 2. Real execution should split into 3 transactions, 1 item each, without touching StockBalance
        $this->artisan('transactions:split-multi-items')
            ->assertExitCode(0);

        $all = Transaction::with('items')->orderBy('id')->get();
        $this->assertCount(3, $all);
        $this->assertEquals('TRX-IN-202612-YBTD', $all[0]->transaction_number);
        $this->assertEquals('TRX-IN-202612-YBTD-2', $all[1]->transaction_number);
        $this->assertEquals('TRX-IN-202612-YBTD-3', $all[2]->transaction_number);

        foreach ($all as $splitTx) {
            $this->assertCount(1, $splitTx->items);
            $this->assertEquals('Internal Memo', $splitTx->reference_document);
            $this->assertEquals($user->id, $splitTx->user_id);
        }

        // StockBalance remains completely untouched
        $this->assertEquals(100, (float) StockBalance::where('component_id', $c1->id)->value('quantity'));

        // 3. Re-running should be idempotent (still 3 transactions)
        $this->artisan('transactions:split-multi-items')
            ->assertExitCode(0);
        $this->assertEquals(3, Transaction::count());
    }
}

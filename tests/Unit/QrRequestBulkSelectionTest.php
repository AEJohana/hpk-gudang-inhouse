<?php

namespace Tests\Unit;

use App\Http\Controllers\QrRequestController;
use App\Models\Component;
use App\Models\Location;
use App\Models\QrRequest;
use App\Models\StockBalance;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class QrRequestBulkSelectionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('username')->unique();
            $table->string('password');
            $table->string('role')->default('staff_gudang');
            $table->string('work_area')->default('gudang');
            $table->boolean('is_active')->default(true);
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('permissions', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('name');
            $table->string('guard_name')->default('web');
            $table->timestamps();
        });

        Schema::create('roles', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('name');
            $table->string('guard_name')->default('web');
            $table->timestamps();
        });

        Schema::create('model_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
            $table->index(['model_id', 'model_type']);
        });

        Schema::create('model_has_roles', function (Blueprint $table) {
            $table->unsignedBigInteger('role_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
            $table->index(['model_id', 'model_type']);
        });

        Schema::create('role_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->unsignedBigInteger('role_id');
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach (['label-qr.view', 'label-qr.create', 'label-qr.print'] as $perm) {
            Permission::create(['name' => $perm, 'guard_name' => 'web']);
        }

        Schema::create('locations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('warehouse_id')->nullable();
            $table->unsignedBigInteger('zone_id')->nullable();
            $table->string('zone_code')->nullable();
            $table->string('zone_name')->nullable();
            $table->string('aisle')->nullable();
            $table->string('rack_number')->nullable();
            $table->string('storage_type')->default('rack');
            $table->string('rack_code')->nullable();
            $table->string('bin_level')->nullable();
            $table->integer('total_levels')->default(4);
            $table->integer('slots_per_level')->default(6);
            $table->text('description')->nullable();
            $table->integer('max_capacity')->default(48);
            $table->json('level_slots_config')->nullable();
            $table->timestamps();
        });

        Schema::create('components', function (Blueprint $table) {
            $table->id();
            $table->string('part_number')->unique();
            $table->string('name');
            $table->string('category')->nullable();
            $table->string('uom')->default('Pcs');
            $table->text('specification')->nullable();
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
            $table->decimal('quantity', 10, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('qr_requests', function (Blueprint $table) {
            $table->id();
            $table->string('request_number')->unique();
            $table->unsignedBigInteger('component_id');
            $table->string('label_type')->default('card');
            $table->integer('print_qty')->default(1);
            $table->string('notes')->nullable();
            $table->string('status')->default('pending');
            $table->unsignedBigInteger('requested_by');
            $table->timestamp('printed_at')->nullable();
            $table->timestamps();
        });
    }

    public function test_create_isolates_wr_adhoc_and_groups_racks_levels_unassigned_and_qr_history(): void
    {
        $user = User::create([
            'name' => 'Staff Gudang',
            'username' => 'staff_qr_test',
            'password' => bcrypt('password'),
        ]);

        $r1 = Location::create([
            'rack_code' => 'R1',
            'rack_number' => 'Rak 1',
            'storage_type' => 'rack',
            'total_levels' => 4,
        ]);
        $floor1 = Location::create([
            'rack_code' => 'Floor R1',
            'rack_number' => 'Floor R1',
            'storage_type' => 'floor',
            'total_levels' => 1,
        ]);
        $holding = Location::create([
            'rack_code' => 'HOLDING',
            'rack_number' => 'Belum Ditempatkan ke Rak',
            'storage_type' => 'pallet',
            'total_levels' => 1,
        ]);

        $cR1L1 = Component::create([
            'part_number' => 'PART-R1-L1',
            'name' => 'Braket Depan L1',
            'specification' => 'Plat baja 3mm',
            'default_location_id' => $r1->id,
            'default_shelf_level' => 'L1',
            'default_slot_number' => '01',
            'source' => 'master',
        ]);
        StockBalance::create(['component_id' => $cR1L1->id, 'location_id' => $r1->id, 'quantity' => 10]);

        $cR1L2 = Component::create([
            'part_number' => 'PART-R1-L2',
            'name' => 'Braket Samping L2',
            'default_location_id' => $r1->id,
            'default_shelf_level' => 'L2',
            'default_slot_number' => '03',
            'source' => 'master',
        ]);

        $cFloor = Component::create([
            'part_number' => 'PART-FLOOR-01',
            'name' => 'Chassis Subframe',
            'default_location_id' => $floor1->id,
            'source' => 'master',
        ]);
        StockBalance::create(['component_id' => $cFloor->id, 'location_id' => $floor1->id, 'quantity' => 5]);

        $cNull = Component::create([
            'part_number' => 'PART-NULL-01',
            'name' => 'Komponen Tanpa Rak',
            'default_location_id' => null,
            'source' => 'master',
        ]);
        StockBalance::create(['component_id' => $cNull->id, 'location_id' => $holding->id, 'quantity' => 8]);

        $cHolding = Component::create([
            'part_number' => 'PART-HOLDING-01',
            'name' => 'Komponen Transit Holding',
            'default_location_id' => $holding->id,
            'source' => 'master',
        ]);

        // Must be isolated (Guardrail #7)
        Component::create([
            'part_number' => 'ADHOC-WR-001',
            'name' => 'Part Adhoc WR Sementara',
            'default_location_id' => null,
            'source' => 'wr_adhoc',
        ]);

        // Inactive master must be excluded
        Component::create([
            'part_number' => 'INACTIVE-001',
            'name' => 'Part Nonaktif',
            'is_active' => false,
            'source' => 'master',
        ]);

        QrRequest::create([
            'request_number' => 'QR-REQ-202612-001AA',
            'component_id' => $cR1L1->id,
            'label_type' => 'card',
            'print_qty' => 2,
            'status' => 'pending',
            'requested_by' => $user->id,
        ]);

        QrRequest::create([
            'request_number' => 'QR-REQ-202612-002BB',
            'component_id' => $cR1L2->id,
            'label_type' => 'rack',
            'print_qty' => 1,
            'status' => 'printed',
            'requested_by' => $user->id,
        ]);

        $user->givePermissionTo(['label-qr.view', 'label-qr.create', 'label-qr.print']);
        $this->actingAs($user);
        $controller = new QrRequestController();
        $view = $controller->create(new Request());
        $data = $view->getData();
        $renderedCreateHtml = $view->render();
        $this->assertStringContainsString('PART-R1-L1', $renderedCreateHtml);
        $this->assertStringNotContainsString('ADHOC-WR-001', $renderedCreateHtml);

        $this->assertCount(5, $data['components']);
        $this->assertEquals(2, $data['unassignedCount']);
        $this->assertEquals(2000, $data['maxStoreTickets']);
        $this->assertEquals(200, $data['maxStickersPerPdf']);
        $this->assertSame(5, collect($data['categoryGroups'])->sum('count'));

        $jsonByPart = collect($data['componentsJson'])->keyBy('part_number');
        $this->assertFalse($jsonByPart->has('ADHOC-WR-001'));
        $this->assertFalse($jsonByPart->has('INACTIVE-001'));

        $this->assertEquals('Plat baja 3mm', $jsonByPart['PART-R1-L1']['specs']);
        $this->assertTrue($jsonByPart['PART-R1-L1']['has_qr_history']);
        $this->assertTrue($jsonByPart['PART-R1-L1']['has_pending_qr']);
        $this->assertEquals('L1', $jsonByPart['PART-R1-L1']['shelf_level']);
        $this->assertFalse($jsonByPart['PART-R1-L1']['is_unassigned']);

        $this->assertTrue($jsonByPart['PART-R1-L2']['has_qr_history']);
        $this->assertFalse($jsonByPart['PART-R1-L2']['has_pending_qr']);

        $this->assertTrue($jsonByPart['PART-NULL-01']['is_unassigned']);
        $this->assertTrue($jsonByPart['PART-HOLDING-01']['is_unassigned']);
        $this->assertFalse($jsonByPart['PART-FLOOR-01']['has_qr_history']);

        $rackGroups = $data['rackGroups']->values();
        $this->assertCount(2, $rackGroups);
        $this->assertEquals('R1', $rackGroups[0]['rack_code']);
        $this->assertEquals(2, $rackGroups[0]['count']);
        $this->assertEquals(['L1', 'L2'], collect($rackGroups[0]['levels'])->pluck('code')->all());
        $this->assertEquals('Floor R1', $rackGroups[1]['rack_code']);
        $this->assertTrue($rackGroups[1]['is_floor']);
    }

    public function test_store_rejects_wr_adhoc_and_creates_60_bulk_tickets_with_unique_numbers(): void
    {
        $user = User::create([
            'name' => 'Admin Gudang',
            'username' => 'admin_qr_test',
            'password' => bcrypt('password'),
        ]);

        $adhoc = Component::create([
            'part_number' => 'WR-ADHOC-999',
            'name' => 'Komponen Lewat Saja',
            'source' => 'wr_adhoc',
        ]);

        $this->actingAs($user);
        $controller = new QrRequestController();

        $adhocRequest = new Request([
            'cart_data' => json_encode([[
                'component_id' => $adhoc->id,
                'label_type' => 'card',
                'print_qty' => 2,
                'notes' => 'Tidak boleh masuk',
            ]]),
        ]);

        $adhocResponse = $controller->store($adhocRequest);
        $this->assertTrue($adhocResponse->isRedirection());
        $this->assertEquals(0, QrRequest::count());

        // Bulk 60 master tickets in 1 submission
        $bulkItems = [];
        for ($i = 1; $i <= 30; $i++) {
            $comp = Component::create([
                'part_number' => sprintf('MST-BULK-%03d', $i),
                'name' => "Komponen Master {$i}",
                'source' => 'master',
            ]);
            $bulkItems[] = ['component_id' => $comp->id, 'label_type' => 'rack', 'print_qty' => 1, 'notes' => 'Rak 1'];
            $bulkItems[] = ['component_id' => $comp->id, 'label_type' => 'card', 'print_qty' => 2, 'notes' => 'Kartu 1'];
        }

        $bulkRequest = new Request(['cart_data' => json_encode($bulkItems)]);
        $bulkResponse = $controller->store($bulkRequest);

        $this->assertTrue($bulkResponse->isRedirection());
        $this->assertEquals(route('qr-requests.index'), $bulkResponse->headers->get('Location'));
        $this->assertEquals(60, QrRequest::count());
        $this->assertEquals(60, QrRequest::distinct('request_number')->count('request_number'));
    }

    public function test_index_location_filter_and_bulk_print_filtered_sorts_by_physical_rack_order(): void
    {
        $user = User::create([
            'name' => 'Operator Cetak',
            'username' => 'cetak_qr_test',
            'password' => bcrypt('password'),
        ]);

        $r1 = Location::create(['rack_code' => 'R1', 'rack_number' => 'Rak 1', 'storage_type' => 'rack']);
        $r2 = Location::create(['rack_code' => 'R2', 'rack_number' => 'Rak 2', 'storage_type' => 'rack']);
        $holding = Location::create(['rack_code' => 'HOLDING', 'rack_number' => 'Belum Ditempatkan ke Rak', 'storage_type' => 'pallet']);

        $cR2 = Component::create(['part_number' => 'P-R2', 'name' => 'Part R2', 'default_location_id' => $r2->id, 'default_shelf_level' => 'L1', 'default_slot_number' => '02', 'source' => 'master']);
        $cR1L2 = Component::create(['part_number' => 'P-R1-L2', 'name' => 'Part R1 L2', 'default_location_id' => $r1->id, 'default_shelf_level' => 'L2', 'default_slot_number' => '01', 'source' => 'master']);
        $cR1L1 = Component::create(['part_number' => 'P-R1-L1', 'name' => 'Part R1 L1', 'default_location_id' => $r1->id, 'default_shelf_level' => 'L1', 'default_slot_number' => '05', 'source' => 'master']);
        $cNull = Component::create(['part_number' => 'P-NULL', 'name' => 'Part Null', 'default_location_id' => null, 'source' => 'master']);
        $cHolding = Component::create(['part_number' => 'P-HOLD', 'name' => 'Part Holding', 'default_location_id' => $holding->id, 'source' => 'master']);

        foreach ([$cR2, $cR1L2, $cR1L1, $cNull, $cHolding] as $idx => $comp) {
            QrRequest::create([
                'request_number' => "QR-REQ-202612-10{$idx}AA",
                'component_id' => $comp->id,
                'label_type' => 'card',
                'print_qty' => 2,
                'status' => 'pending',
                'requested_by' => $user->id,
            ]);
        }

        // 1 printed ticket should not be included when status=pending
        QrRequest::create([
            'request_number' => 'QR-REQ-202612-999ZZ',
            'component_id' => $cR1L1->id,
            'label_type' => 'card',
            'print_qty' => 2,
            'status' => 'printed',
            'requested_by' => $user->id,
            'printed_at' => now(),
        ]);

        $user->givePermissionTo(['label-qr.view', 'label-qr.create', 'label-qr.print']);
        $this->actingAs($user);
        $controller = new QrRequestController();

        // Filter unassigned -> NULL + HOLDING = 2 (render full view + live fragment + opsi Semua Data)
        $unassignedHtml = (string) $controller->index(new Request(['status' => 'pending', 'location_filter' => 'unassigned']));
        $this->assertStringContainsString('P-NULL', $unassignedHtml);
        $this->assertStringContainsString('P-HOLD', $unassignedHtml);
        $this->assertStringNotContainsString('P-R1-L1', $unassignedHtml);
        $this->assertStringContainsString('Semua Data (2)', $unassignedHtml);

        // Empty filter result renders framed table header + centered x-empty-state with dynamic colspan=7
        $emptyHtml = (string) $controller->index(new Request(['status' => 'pending', 'q' => 'TIDAK-ADA-PART-XYZ']));
        $this->assertStringContainsString('No. Request &amp; Tanggal', $emptyHtml);
        $this->assertStringContainsString('Tidak ada antrean yang cocok', $emptyHtml);
        $this->assertStringContainsString('colspan="7"', $emptyHtml);

        // Filter R1 (_live=1 fragment) -> 2 pending tickets (P-R1-L1 & P-R1-L2)
        $r1FragmentHtml = (string) $controller->index(new Request(['status' => 'pending', 'location_filter' => (string) $r1->id, '_live' => '1']));
        $this->assertStringContainsString('P-R1-L1', $r1FragmentHtml);
        $this->assertStringContainsString('P-R1-L2', $r1FragmentHtml);
        $this->assertStringNotContainsString('P-R2', $r1FragmentHtml);
        $this->assertStringContainsString('Semua Data (2)', $r1FragmentHtml);

        // Bulk Print via ids_json (all 5 pending, default sort_by=rack) -> sorts R1-L1-05 -> R1-L2-01 -> R2-L1-02 -> unassigned
        $pendingIds = QrRequest::where('status', 'pending')->pluck('id')->all();
        $printView = $controller->bulkPrint(new Request([
            'ids_json' => json_encode($pendingIds),
            'sort_by' => 'rack',
        ]));

        $printedTickets = $printView->getData()['qrRequests'];
        $this->assertCount(5, $printedTickets);

        $orderedParts = $printedTickets->map(fn ($q) => $q->component->part_number)->values()->all();
        $this->assertEquals(['P-R1-L1', 'P-R1-L2', 'P-R2'], array_slice($orderedParts, 0, 3));
        $this->assertEqualsCanonicalizing(['P-NULL', 'P-HOLD'], array_slice($orderedParts, 3, 2));
        $this->assertEquals(0, QrRequest::where('status', 'pending')->count());
        $this->assertEquals(6, QrRequest::where('status', 'printed')->count());
    }

    public function test_print_sheet_renders_exact_30_rack_stickers_for_3_sets_and_5_card_stickers(): void
    {
        $user = User::create([
            'name' => 'Cetak A4',
            'username' => 'a4_qr_test',
            'password' => bcrypt('password'),
        ]);

        $r1 = Location::create(['rack_code' => 'R1', 'rack_number' => 'Rak 1', 'storage_type' => 'rack']);
        $comp = Component::create([
            'part_number' => 'PART-A4-TEST',
            'name' => 'Engsel Pintu Utama',
            'default_location_id' => $r1->id,
            'default_shelf_level' => 'L1',
            'default_slot_number' => '04',
            'source' => 'master',
        ]);

        $rackTicket = QrRequest::create([
            'request_number' => 'QR-REQ-A4-001',
            'component_id' => $comp->id,
            'label_type' => 'rack',
            'print_qty' => 3, // 3 sets = 30 stickers (previously bugged to 3 stickers!)
            'status' => 'pending',
            'requested_by' => $user->id,
        ]);

        $cardTicket = QrRequest::create([
            'request_number' => 'QR-REQ-A4-002',
            'component_id' => $comp->id,
            'label_type' => 'card',
            'print_qty' => 5,
            'status' => 'pending',
            'requested_by' => $user->id,
        ]);

        $rackTicket->load('component.defaultLocation');
        $cardTicket->load('component.defaultLocation');

        $html = view('qr_requests.print_sheet', [
            'qrRequests' => collect([$rackTicket, $cardTicket]),
            'isBulk' => true,
        ])->render();

        $this->assertStringContainsString('Total: 35 Stiker Fisik', $html);
        $this->assertSame(30, substr_count($html, 'class="label-wrapper rack-label"'));
        $this->assertSame(5, substr_count($html, 'class="label-wrapper card-label"'));
        $this->assertSame(3, substr_count($html, 'class="page-sheet"')); // 2 pages rack (20+10) + 1 page card (5)
        $this->assertSame(30, substr_count($html, 'class="rack-empty-box"'));

        // Pastikan baris Kode Rak dan kode alamat rak tidak lagi tercetak pada Lembar A4
        $this->assertStringNotContainsString('Kode Rak', $html);
        $this->assertStringNotContainsString('R1-L1-04', $html);
        $this->assertStringContainsString('Kode Komponen', $html);
        $this->assertStringContainsString('Nama Komponen', $html);
        $this->assertStringContainsString('PART-A4-TEST', $html);
        $this->assertStringContainsString('Engsel Pintu Utama', $html);

        // Pastikan kedua template Thermal 70x45mm juga bebas dari badge RAK
        $thermalHtml = view('qr_requests.print_thermal', ['qrRequest' => $cardTicket])->render();
        $this->assertStringNotContainsString('RAK:', $thermalHtml);
        $this->assertStringNotContainsString('rack-badge', $thermalHtml);
        $this->assertStringNotContainsString('R1-L1-04', $thermalHtml);
        $this->assertStringContainsString('PART-A4-TEST', $thermalHtml);

        $masterThermalHtml = view('master_components.qr-label', ['component' => $comp])->render();
        $this->assertStringNotContainsString('RAK:', $masterThermalHtml);
        $this->assertStringNotContainsString('rack-badge', $masterThermalHtml);
        $this->assertStringNotContainsString('R1-L1-04', $masterThermalHtml);
        $this->assertStringContainsString('PART-A4-TEST', $masterThermalHtml);
    }

    public function test_create_and_index_views_expose_bulk_selection_and_filtered_print_contracts(): void
    {
        $createHtml = (string) file_get_contents(resource_path('views/qr_requests/create.blade.php'));
        foreach ([
            "switchMode('single')",
            "switchMode('all')",
            "switchMode('rack')",
            "switchMode('unassigned')",
            "switchMode('paste')",
            "switchMode('recent')",
            'allCategoryFilter',
            'allRackStatusFilter',
            'cartLookup',
            'paginatedCartEntries',
            'maxStoreTickets',
            'availableShelfLevels',
            'filterNeverQr',
            'filterStockOnly',
            'matchPastedCodes()',
            'selectAllFiltered()',
            'toggleSelectAllFiltered()',
            'isAllFilteredSelected',
            'isSomeFilteredSelected',
            '$el.indeterminate = isSomeFilteredSelected',
            'addSelectedBulkToCart()',
            'sanitizeCartQty(idx)',
            'data-smart-search="false"',
        ] as $needle) {
            $this->assertStringContainsString($needle, $createHtml);
        }

        // Pastikan sticky thead solid (tidak transparan /95 yang membuat teks tembus saat scroll)
        $this->assertStringNotContainsString('bg-slate-100/95', $createHtml);

        // Warning lama terkait "Gudang HPK" pada QR sudah dihapus karena QR bebas rak
        $this->assertStringNotContainsString('hasUnassignedInBulkSelection', $createHtml);
        $this->assertStringNotContainsString('kode rak di QR akan tercetak', $createHtml);

        $indexHtml = (string) file_get_contents(resource_path('views/qr_requests/index.blade.php'));
        foreach ([
            'name="location_filter"',
            'name="label_type_filter"',
            'name="ids_json"',
            'name="sort_by"',
            ':allowAll="$canShowAllPerPage"',
            'Cetak / Download PDF (A4)',
        ] as $needle) {
            $this->assertStringContainsString($needle, $indexHtml);
        }

        // Pastikan banner kloter lama sudah bersih dihapus (Guardrail #8)
        $this->assertStringNotContainsString('name="print_filtered"', $indexHtml);
        $this->assertStringNotContainsString('name="batch"', $indexHtml);
    }

    public function test_create_detects_recent_rack_moves_and_checkbox_bulk_print_supports_reprint(): void
    {
        Schema::create('activity_log', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('log_name')->nullable();
            $table->text('description');
            $table->nullableMorphs('subject', 'subject');
            $table->string('event')->nullable();
            $table->nullableMorphs('causer', 'causer');
            $table->json('properties')->nullable();
            $table->uuid('batch_uuid')->nullable();
            $table->timestamps();
        });

        $user = User::create([
            'name' => 'Staff Audit QR',
            'username' => 'audit_qr_test',
            'password' => bcrypt('password'),
        ]);
        $user->givePermissionTo(['label-qr.view', 'label-qr.create', 'label-qr.print']);

        $r2 = Location::create(['rack_code' => 'R2', 'rack_number' => 'Rak 2', 'storage_type' => 'rack']);
        $comp = Component::create([
            'part_number' => 'PART-MOVED-01',
            'name' => 'Komponen Baru Pindah Rak',
            'default_location_id' => $r2->id,
            'default_shelf_level' => 'L3',
            'default_slot_number' => '02',
            'source' => 'master',
        ]);

        \Illuminate\Support\Facades\DB::table('activity_log')->insert([
            'log_name' => 'component',
            'description' => 'Relokasi ke R2-L3-02',
            'subject_type' => Component::class,
            'subject_id' => $comp->id,
            'event' => 'rack_moved',
            'created_at' => now()->subDays(3),
            'updated_at' => now()->subDays(3),
        ]);

        $printedReq = QrRequest::create([
            'request_number' => 'QR-REQ-REPRINT-99',
            'component_id' => $comp->id,
            'label_type' => 'rack',
            'print_qty' => 2,
            'status' => 'printed',
            'printed_at' => now()->subDay(),
            'requested_by' => $user->id,
        ]);

        $this->actingAs($user);
        $controller = new QrRequestController();

        $createData = $controller->create(new Request())->getData();
        $movedRow = collect($createData['componentsJson'])->firstWhere('part_number', 'PART-MOVED-01');
        $this->assertNotNull($movedRow);
        $this->assertTrue($movedRow['recently_moved_rack']);
        $this->assertLessThanOrEqual(4, $movedRow['moved_days_ago']);

        // Checkbox bulkPrint reprint mode
        $reprintView = $controller->bulkPrint(new Request(['ids' => [$printedReq->id]]));
        $this->assertEquals('qr_requests.print_sheet', $reprintView->name());
        $this->assertCount(1, $reprintView->getData()['qrRequests']);
        $this->assertEquals('printed', $printedReq->fresh()->status);
    }

    public function test_store_supports_over_500_bulk_tickets_via_chunked_insert_and_enforces_2000_limit(): void
    {
        $user = User::create([
            'name' => 'Admin Bulk 550',
            'username' => 'admin_bulk_550',
            'password' => bcrypt('password'),
        ]);

        $bulkItems = [];
        for ($i = 1; $i <= 275; $i++) {
            $comp = Component::create([
                'part_number' => sprintf('ALL-MST-%04d', $i),
                'name' => "Komponen Katalog {$i}",
                'source' => 'master',
            ]);
            $bulkItems[] = ['component_id' => $comp->id, 'label_type' => 'rack', 'print_qty' => 1, 'notes' => 'Semua komponen'];
            $bulkItems[] = ['component_id' => $comp->id, 'label_type' => 'card', 'print_qty' => 2, 'notes' => 'Semua komponen'];
        }

        $this->actingAs($user);
        $controller = new QrRequestController();

        // 550 tiket (> batas lama 500) harus sukses tersimpan via chunked insert
        $response = $controller->store(new Request(['cart_data' => json_encode($bulkItems)]));
        $this->assertTrue($response->isRedirection());
        $this->assertEquals(route('qr-requests.index'), $response->headers->get('Location'));
        $this->assertEquals(550, QrRequest::count());
        $this->assertEquals(550, QrRequest::distinct('request_number')->count('request_number'));
        $this->assertEquals(550, QrRequest::where('status', 'pending')->count());

        // > 2000 tiket tetap ditolak validasi
        $firstCompId = Component::first()->id;
        $oversized = array_fill(0, 2001, [
            'component_id' => $firstCompId,
            'label_type' => 'card',
            'print_qty' => 1,
        ]);

        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $controller->store(new Request(['cart_data' => json_encode($oversized)]));
    }

    public function test_index_all_per_page_label_type_filter_and_separated_200_sticker_pdf_packages(): void
    {
        $user = User::create([
            'name' => 'Operator Split PDF',
            'username' => 'operator_split_pdf',
            'password' => bcrypt('password'),
        ]);
        $user->givePermissionTo(['label-qr.view', 'label-qr.create', 'label-qr.print']);

        $compIds = [];
        // Buat 225 komponen dalam urutan terbalik untuk menguji sorting & split per 200 stiker (10 halaman)
        for ($i = 225; $i >= 1; $i--) {
            $comp = Component::create([
                'part_number' => sprintf('PART-%03d', $i),
                'name' => sprintf('Nama Komponen %03d', 226 - $i),
                'source' => 'master',
            ]);
            $compIds[$i] = $comp->id;
        }

        $now = now();
        $rows = [];
        // 225 tiket Label QR Kartu @1 stiker = 225 stiker -> harus pecah jadi 2 file Kartu (200 + 25)
        for ($i = 225; $i >= 1; $i--) {
            $rows[] = [
                'request_number' => sprintf('QR-REQ-202612-C%04d', $i),
                'component_id' => $compIds[$i],
                'label_type' => 'card',
                'print_qty' => 1,
                'status' => 'pending',
                'requested_by' => $user->id,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        // 25 tiket Label QR Rak @1 Set (= 10 stiker/tiket = 250 stiker) -> harus pecah jadi 2 file Rak terpisah (200 + 50)
        for ($i = 1; $i <= 25; $i++) {
            $rows[] = [
                'request_number' => sprintf('QR-REQ-202612-R%04d', $i),
                'component_id' => $compIds[$i],
                'label_type' => 'rack',
                'print_qty' => 1,
                'status' => 'pending',
                'requested_by' => $user->id,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        QrRequest::insert($rows);

        $this->actingAs($user);
        $controller = new QrRequestController();

        // 1. Index menampilkan opsi Semua Data (250) & filter jenis label di Control Dock
        $indexAllHtml = (string) $controller->index(new Request(['status' => 'pending', 'per_page' => 'all']));
        $this->assertStringContainsString('Semua Data (250)', $indexAllHtml);
        $this->assertStringContainsString('Label QR Rak (25)', $indexAllHtml);
        $this->assertStringContainsString('Label QR Kartu (225)', $indexAllHtml);
        $this->assertStringContainsString('PART-001', $indexAllHtml);
        $this->assertStringContainsString('PART-225', $indexAllHtml);

        // 2. Filter label_type_filter=rack pada _live=1 hanya mengembalikan 25 tiket Rak
        $rackOnlyHtml = (string) $controller->index(new Request(['status' => 'pending', 'label_type_filter' => 'rack', 'per_page' => 'all', '_live' => '1']));
        $this->assertStringContainsString('Semua Data (25)', $rackOnlyHtml);
        $this->assertStringContainsString('QR-REQ-202612-R0001', $rackOnlyHtml);
        $this->assertStringNotContainsString('QR-REQ-202612-C0225', $rackOnlyHtml);

        // 3. Bulk Print campuran 250 tiket via ids_json (urut part_number A-Z)
        $allIds = QrRequest::where('status', 'pending')->pluck('id')->all();
        $printView = $controller->bulkPrint(new Request([
            'ids_json' => json_encode($allIds),
            'sort_by' => 'part_number',
        ]));

        $printedTickets = $printView->getData()['qrRequests'];
        $packages = $printView->getData()['sheetPackages'];

        $this->assertCount(250, $printedTickets);
        $this->assertEquals('PART-001', $printedTickets->first()->component->part_number);
        $this->assertEquals('PART-225', $printedTickets->last()->component->part_number);
        $this->assertEquals(0, QrRequest::where('status', 'pending')->count());

        // Harus menghasilkan 4 paket terpisah mutlak: 2 Rak (200 + 50 stiker) & 2 Kartu (200 + 25 stiker)
        $this->assertCount(4, $packages);

        $rackPkgs = array_values(array_filter($packages, fn ($p) => $p['group'] === 'rack'));
        $cardPkgs = array_values(array_filter($packages, fn ($p) => $p['group'] === 'card'));
        $this->assertCount(2, $rackPkgs);
        $this->assertCount(2, $cardPkgs);

        $this->assertEquals(200, $rackPkgs[0]['sticker_count']);
        $this->assertEquals(10, $rackPkgs[0]['page_count']);
        $this->assertEquals('QR_Rak_Bagian-1_Hal-1-10.pdf', $rackPkgs[0]['filename']);

        $this->assertEquals(50, $rackPkgs[1]['sticker_count']);
        $this->assertEquals(3, $rackPkgs[1]['page_count']);
        $this->assertEquals('QR_Rak_Bagian-2_Hal-11-13.pdf', $rackPkgs[1]['filename']);

        $this->assertEquals(200, $cardPkgs[0]['sticker_count']);
        $this->assertEquals(10, $cardPkgs[0]['page_count']);
        $this->assertEquals('QR_Kartu_Bagian-1_Hal-1-10.pdf', $cardPkgs[0]['filename']);

        $this->assertEquals(25, $cardPkgs[1]['sticker_count']);
        $this->assertEquals(2, $cardPkgs[1]['page_count']);
        $this->assertEquals('QR_Kartu_Bagian-2_Hal-11-12.pdf', $cardPkgs[1]['filename']);

        // 4. Render print_sheet menampilkan panel 4 file terpisah, tombol ZIP, & hanya SSR 10 halaman paket pertama (ringan!)
        $renderedHtml = $printView->render();
        $this->assertStringContainsString('4 File PDF Terpisah', $renderedHtml);
        $this->assertStringContainsString('Download Semua (.ZIP', $renderedHtml);
        $this->assertStringContainsString('QR_Rak_Bagian-1_Hal-1-10.pdf', $renderedHtml);
        $this->assertStringContainsString('QR_Rak_Bagian-2_Hal-11-13.pdf', $renderedHtml);
        $this->assertStringContainsString('QR_Kartu_Bagian-1_Hal-1-10.pdf', $renderedHtml);
        $this->assertStringContainsString('QR_Kartu_Bagian-2_Hal-11-12.pdf', $renderedHtml);
        $this->assertSame(10, substr_count($renderedHtml, 'class="page-sheet"'));
        $this->assertStringNotContainsString('Kode Rak', $renderedHtml);
    }
}

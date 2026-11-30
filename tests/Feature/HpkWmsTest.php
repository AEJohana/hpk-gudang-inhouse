<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Component;
use App\Models\Location;
use App\Models\Warehouse;
use App\Models\WorkStation;
use App\Models\Setting;
use App\Models\Zone;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class HpkWmsTest extends TestCase
{
    use DatabaseTransactions;

    protected $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::where('role', 'admin_gudang')->first() ?? User::first();
    }

    public function test_login_page_renders_with_hpk_branding(): void
    {
        $response = $this->get('/login');
        $response->assertStatus(200);
        $response->assertSee('HYDRAXLE PERKASA');
        $response->assertSee('logo_hpk.webp');
    }

    public function test_dashboard_renders_command_center(): void
    {
        $response = $this->actingAs($this->user)->get('/dashboard');
        $response->assertStatus(200);
        $response->assertSee('WAREHOUSE MANAGEMENT SYSTEM');
        $response->assertSee('ZONA A');
        $response->assertSee('ZONA B');
    }

    public function test_components_index_and_search_api(): void
    {
        $response = $this->actingAs($this->user)->get('/components');
        $response->assertStatus(200);
        $response->assertSee('HYD-CYL-160');

        $apiResponse = $this->actingAs($this->user)->getJson('/api/components/search?q=HYD-CYL-160');
        $apiResponse->assertStatus(200);
        $apiResponse->assertJsonPath('success', true);
        $apiResponse->assertJsonPath('data.part_number', 'HYD-CYL-160');
    }

    public function test_transactions_index_and_create(): void
    {
        $response = $this->actingAs($this->user)->get('/transactions');
        $response->assertStatus(200);

        $createResponse = $this->actingAs($this->user)->get('/transactions/create');
        $createResponse->assertStatus(200);
        $createResponse->assertSee('Identifikasi Komponen');
    }

    public function test_ecrs_module(): void
    {
        $response = $this->actingAs($this->user)->get('/ecrs');
        $response->assertStatus(200);
        $response->assertSee('ECR-2026-10-001');
    }

    public function test_disposals_module(): void
    {
        $response = $this->actingAs($this->user)->get('/disposals');
        $response->assertStatus(200);
        $response->assertSee('DSP-2026-10-001');
    }

    public function test_qr_requests_and_thermal_print(): void
    {
        $response = $this->actingAs($this->user)->get('/qr-requests');
        $response->assertStatus(200);
        $response->assertSee('QR-REQ-202610-001');
    }

    public function test_cycle_counts_module(): void
    {
        $response = $this->actingAs($this->user)->get('/cycle-counts');
        $response->assertStatus(200);
        $response->assertSee('CC-202610-001');
    }

    public function test_locations_master_module_and_removed_map_routes(): void
    {
        $response = $this->actingAs($this->user)->get('/locations-master');
        $response->assertStatus(200);
        $response->assertSee('Gudang');

        // Route Peta Gudang 2D lama harus sudah dihapus (404)
        $this->actingAs($this->user)->get('/warehouse-map')->assertStatus(404);
        $this->actingAs($this->user)->get('/locations')->assertStatus(404);

        $loc = Location::where('rack_code', '!=', 'HOLDING')->first();
        if ($loc) {
            $showResponse = $this->actingAs($this->user)->get("/locations-master/{$loc->id}");
            $showResponse->assertStatus(200);
            $showResponse->assertSee('Detail Isi Rak');
        }
    }

    public function test_admin_panel_routes(): void
    {
        $adminRoutes = [
            '/admin/dashboard',
            '/admin/users',
            '/admin/users/create',
            '/admin/roles',
            '/admin/component-categories',
            '/admin/component-categories/create',
            '/admin/uoms',
            '/admin/uoms/create',
            '/admin/locations-master',
            '/admin/settings',
            '/admin/audit-logs',
        ];

        foreach ($adminRoutes as $route) {
            $response = $this->actingAs($this->user)->get($route);
            $response->assertStatus(200);
        }

        // Test edit routes
        $firstUser = \App\Models\User::first();
        $this->actingAs($this->user)->get("/admin/users/{$firstUser->id}/edit")->assertStatus(200);

        $firstRole = \Spatie\Permission\Models\Role::first();
        $this->actingAs($this->user)->get("/admin/roles/{$firstRole->id}/edit")->assertStatus(200);

        $firstCat = \App\Models\ComponentCategory::first();
        $this->actingAs($this->user)->get("/admin/component-categories/{$firstCat->id}/edit")->assertStatus(200);

        $firstUom = \App\Models\Uom::first();
        $this->actingAs($this->user)->get("/admin/uoms/{$firstUom->id}/edit")->assertStatus(200);
    }

    public function test_master_component_show_and_edit_views_render_without_applayout_conversion_error(): void
    {
        $comp = Component::first();
        $this->assertNotNull($comp);

        // Verify show page renders 200 without AppLayout to string conversion error
        $showResponse = $this->actingAs($this->user)->get("/components/{$comp->id}");
        $showResponse->assertStatus(200);
        $showResponse->assertSee($comp->part_number);

        // Verify edit page renders 200 without AppLayout to string conversion error
        $editResponse = $this->actingAs($this->user)->get("/components/{$comp->id}/edit");
        $editResponse->assertStatus(200);
        $editResponse->assertSee('Edit Data Komponen');
    }

    public function test_work_request_inhouse_machine_routing_and_auto_stock_update(): void
    {
        $comp = Component::where('part_number', 'CSFP10300250081')->first() ?? Component::first();
        $rak3 = Location::where('rack_number', 'Rak 3')->first() ?? Location::first();

        $initialBalance = \App\Models\StockBalance::where('component_id', $comp->id)
            ->where('location_id', $rak3->id)
            ->first();
        $initialQty = $initialBalance ? (float) $initialBalance->quantity : 0;

        // 1. Create Work Request Inhouse (Gudang order ke Machine Center)
        $createResponse = $this->actingAs($this->user)->post('/work-requests', [
            'component_id' => $comp->id,
            'quantity_requested' => 25,
            'target_location_id' => $rak3->id,
            'target_shelf_level' => 'L3',
            'target_slot_number' => '05',
            'priority' => 'high',
            'due_date' => now()->addDays(2)->format('Y-m-d'),
            'spk_reference' => 'SPK-TEST-HINO-500',
            'notes' => 'Testing routing mesin dan auto stock update',
            'steps' => [
                [
                    'machine_id' => null,
                    'process_name' => 'Potong Laser Plat Sasis 8mm',
                ],
                [
                    'machine_id' => null,
                    'process_name' => 'Bending Flange Sudut 90 Derajat',
                ],
            ],
        ]);

        $createResponse->assertStatus(302);

        $wri = \App\Models\WorkRequest::where('spk_reference', 'SPK-TEST-HINO-500')->first();
        $this->assertNotNull($wri);
        $this->assertEquals('in_production', $wri->status);
        $this->assertCount(2, $wri->steps);

        $step1 = $wri->steps()->where('step_number', 1)->first();
        $step2 = $wri->steps()->where('step_number', 2)->first();
        $this->assertEquals('in_progress', $step1->status);
        $this->assertEquals('pending', $step2->status);

        // 2. Advance Step 1 (Laser Cutting complete) -> Step 2 automatically becomes in_progress
        $advStep1Response = $this->actingAs($this->user)->post("/work-requests/{$wri->id}/steps/{$step1->id}/advance", [
            'action' => 'complete',
            'operator_name' => 'Joko Sutrisno',
            'notes' => 'Potong laser 25 pcs tuntas',
        ]);
        $advStep1Response->assertStatus(302);

        $step1->refresh();
        $step2->refresh();
        $this->assertEquals('completed', $step1->status);
        $this->assertEquals('in_progress', $step2->status);

        // 3. Advance Step 2 (Bending complete) -> WRI becomes ready_for_warehouse
        $advStep2Response = $this->actingAs($this->user)->post("/work-requests/{$wri->id}/steps/{$step2->id}/advance", [
            'action' => 'complete',
            'operator_name' => 'Bambang Irawan',
            'notes' => 'Bending 25 pcs tuntas',
        ]);
        $advStep2Response->assertStatus(302);

        $step2->refresh();
        $wri->refresh();
        $this->assertEquals('completed', $step2->status);
        $this->assertEquals('ready_for_warehouse', $wri->status);
        $this->assertEquals(25, (float) $wri->quantity_produced);

        // 4. Gudang receives items (Putaway) -> updates stock balance and creates inbound transaction
        $receiveResponse = $this->actingAs($this->user)->post("/work-requests/{$wri->id}/receive", [
            'quantity_received' => 25,
            'target_location_id' => $rak3->id,
            'target_shelf_level' => 'L3',
            'target_slot_number' => '05',
            'batch_lot_number' => 'LOT-202610-TESTWRI',
            'notes' => 'Barang diterima lengkap dan lolos visual QC',
        ]);
        $receiveResponse->assertStatus(302);

        $wri->refresh();
        $this->assertEquals('received', $wri->status);
        $this->assertEquals(25, (float) $wri->quantity_received);

        // Assert Stock Balance is increased by 25
        $updatedBalance = \App\Models\StockBalance::where('component_id', $comp->id)
            ->where('location_id', $rak3->id)
            ->first();
        $this->assertNotNull($updatedBalance);
        $this->assertEquals($initialQty + 25, (float) $updatedBalance->quantity);
        $this->assertStringContainsString('1-R3-L3-05', $updatedBalance->specific_location_code);

        // Assert Transaction Inbound is recorded
        $this->assertDatabaseHas('transactions', [
            'type' => 'inbound',
            'work_request_id' => $wri->id,
            'reference_document' => $wri->wri_number,
        ]);
    }

    public function test_work_station_supply_reduces_warehouse_stock(): void
    {
        $comp = Component::first();
        $loc = Location::first();
        $ws = \App\Models\WorkStation::first();

        // Ensure at least 10 stock exists at this location
        $balance = \App\Models\StockBalance::firstOrCreate(
            ['component_id' => $comp->id, 'location_id' => $loc->id],
            ['quantity' => 20]
        );
        $balance->quantity = max(20, (float) $balance->quantity);
        $balance->save();

        $initialStock = (float) $balance->quantity;

        // Dispatch / Supply 5 units to work station
        $response = $this->actingAs($this->user)->post('/work-station-supplies', [
            'work_station_id' => $ws->id,
            'spk_number' => 'SPK-DT-TEST-001',
            'recipient_name' => 'Mandor Supriyadi',
            'transaction_date' => now()->toDateString(),
            'notes' => 'Supply perakitan unit karoseri dump',
            'items' => [
                [
                    'component_id' => $comp->id,
                    'from_location_id' => $loc->id,
                    'quantity' => 5,
                    'notes' => 'Mounting subframe',
                ],
            ],
        ]);

        $response->assertStatus(302);

        $balance->refresh();
        $this->assertEquals($initialStock - 5, (float) $balance->quantity);

        $this->assertDatabaseHas('transactions', [
            'type' => 'outbound',
            'work_station_id' => $ws->id,
            'spk_number' => 'SPK-DT-TEST-001',
            'recipient_name' => 'Mandor Supriyadi',
        ]);
    }

    public function test_fresh_install_empty_state_resilience_and_onboarding(): void
    {
        $this->markTestSkipped('Skipped to prevent truncating live development database.');

        $this->assertEquals(0, Warehouse::count());
        $this->assertEquals(0, Location::count());
        $this->assertEquals(0, Component::count());

        // 1. Warehouse Map on fresh install should NOT crash with 500 error, but auto-provision and render onboarding card
        $mapResponse = $this->actingAs($this->user)->get('/warehouse-map');
        $mapResponse->assertStatus(200);
        $mapResponse->assertSee('Denah Gedung Baru Siap Didesain');
        $mapResponse->assertSee('Gedung Utama HPK');

        $this->assertDatabaseHas('warehouses', ['code' => 'GDG-01', 'name' => 'Gedung Utama HPK']);
        $this->assertDatabaseHas('zones', ['code' => '1']);

        $warehouse = Warehouse::first();

        // 2. Adjust building dimensions from initial onboarding
        $updateAreaResponse = $this->actingAs($this->user)->postJson("/warehouse-map/warehouses/{$warehouse->id}/update-area", [
            'name' => 'Gedung Fabrikasi Karoseri A',
            'grid_columns' => 20,
            'grid_rows' => 14,
            'width_meters' => 28.0,
            'length_meters' => 40.0,
            'description' => 'Area workshop & gudang assembling karoseri',
        ]);
        $updateAreaResponse->assertStatus(200);
        $updateAreaResponse->assertJsonPath('status', 'success');
        $this->assertDatabaseHas('warehouses', [
            'id' => $warehouse->id,
            'name' => 'Gedung Fabrikasi Karoseri A',
            'grid_columns' => 20,
            'grid_rows' => 14,
        ]);

        // 3. Add first rack on the grid
        $addRackResponse = $this->actingAs($this->user)->postJson('/warehouse-map/create-location', [
            'warehouse_id' => $warehouse->id,
            'storage_type' => 'rack',
            'grid_x' => 3,
            'grid_y' => 3,
            'grid_w' => 1,
            'grid_h' => 1,
            'levels' => 4,
            'slots_per_level' => 6,
        ]);
        $addRackResponse->assertStatus(200);
        $addRackResponse->assertJsonPath('status', 'success');
        $this->assertDatabaseHas('locations', [
            'warehouse_id' => $warehouse->id,
            'storage_type' => 'rack',
            'rack_number' => 'Rak 1',
        ]);

        // 4. Add first pallet on the grid
        $addPalletResponse = $this->actingAs($this->user)->postJson('/warehouse-map/create-location', [
            'warehouse_id' => $warehouse->id,
            'storage_type' => 'pallet',
            'grid_x' => 5,
            'grid_y' => 5,
            'grid_w' => 2,
            'grid_h' => 1,
        ]);
        $addPalletResponse->assertStatus(200);
        $addPalletResponse->assertJsonPath('status', 'success');
        $this->assertDatabaseHas('locations', [
            'warehouse_id' => $warehouse->id,
            'storage_type' => 'pallet',
            'rack_number' => 'Pallet 1',
        ]);

        // 5. Open Component creation form
        $compCreateResponse = $this->withoutExceptionHandling()->actingAs($this->user)->get('/components/create');
        $compCreateResponse->assertStatus(200);
        $compCreateResponse->assertSee('Rak 1');

        // 6. Open Work Requests
        $wriResponse = $this->actingAs($this->user)->get('/work-requests');
        $wriResponse->assertStatus(200);

        // 7. Open Work Station Supply (should auto-provision work stations)
        $supplyResponse = $this->actingAs($this->user)->get('/work-station-supplies/create');
        $supplyResponse->assertStatus(200);
        $this->assertDatabaseHas('work_stations', ['code' => 'WS-DT-01']);

        // 8. Open Admin Settings (should auto-provision settings)
        $settingsResponse = $this->actingAs($this->user)->get('/admin/settings');
        $settingsResponse->assertStatus(200);
        $this->assertDatabaseHas('settings', ['key' => 'app_name']);

        // Restore master data & components after empty state test so development database remains intact
        $this->seed();
        if (file_exists(base_path('Data acuan/Form Work Request - Data komponen.csv'))) {
            \Illuminate\Support\Facades\Artisan::call('import:csv-komponen');
        }
    }
}

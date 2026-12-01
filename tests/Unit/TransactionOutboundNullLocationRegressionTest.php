<?php

namespace Tests\Unit;

use App\Http\Controllers\ComponentController;
use App\Http\Controllers\TransactionController;
use App\Models\Component;
use App\Models\Location;
use App\Models\StockBalance;
use App\Models\TransactionItem;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\Zone;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class TransactionOutboundNullLocationRegressionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('username')->nullable()->unique();
            $table->string('email')->nullable();
            $table->string('password');
            $table->string('role')->default('staff');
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
            $table->string('rack_number')->nullable();
            $table->string('storage_type')->default('rack');
            $table->string('rack_code')->nullable();
            $table->string('bin_level')->nullable();
            $table->integer('total_levels')->default(4);
            $table->integer('slots_per_level')->default(6);
            $table->text('description')->nullable();
            $table->integer('max_capacity')->default(100);
            $table->integer('grid_x')->default(1);
            $table->integer('grid_y')->default(1);
            $table->integer('grid_w')->default(1);
            $table->integer('grid_h')->default(1);
            $table->string('color')->nullable();
            $table->timestamps();
        });

        Schema::create('components', function (Blueprint $table) {
            $table->id();
            $table->string('part_number')->unique();
            $table->string('name');
            $table->string('category')->nullable();
            $table->string('uom')->default('PCS');
            $table->string('specification')->nullable();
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
            // Match production MySQL schema: NOT NULL!
            $table->unsignedBigInteger('location_id');
            $table->decimal('quantity', 12, 2)->default(0);
            $table->string('shelf_level')->nullable();
            $table->string('slot_number')->nullable();
            $table->string('specific_location_code')->nullable();
            $table->string('batch_lot_number')->nullable();
            $table->timestamps();
        });

        Schema::create('transactions', function (Blueprint $table) {
            $table->id();
            $table->string('transaction_number')->unique();
            $table->string('type');
            $table->string('spk_number')->nullable();
            $table->string('reference_document')->nullable();
            $table->unsignedBigInteger('work_request_id')->nullable();
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('user_id');
            $table->date('transaction_date');
            $table->string('status')->default('completed');
            $table->timestamps();
        });

        Schema::create('transaction_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('transaction_id');
            $table->unsignedBigInteger('component_id');
            $table->unsignedBigInteger('from_location_id')->nullable();
            $table->unsignedBigInteger('to_location_id')->nullable();
            $table->decimal('quantity', 12, 2);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('activity_logs', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('module')->nullable();
            $table->string('action_type')->nullable();
            $table->text('description')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('user_name')->nullable();
            $table->string('ip_address')->nullable();
            $table->string('user_agent')->nullable();
            $table->nullableMorphs('subject');
            $table->nullableMorphs('causer');
            $table->json('properties')->nullable();
            $table->timestamps();
        });
    }

    public function test_outbound_without_from_location_on_holding_stocked_component_succeeds_without_null_location_error(): void
    {
        $user = User::create([
            'name' => 'Pak Panji',
            'username' => 'panji_test',
            'password' => bcrypt('secret'),
        ]);
        $this->actingAs($user);

        $wh = Warehouse::create(['code' => 'WH-HPK-1', 'name' => 'Gudang Utama']);
        Zone::create(['warehouse_id' => $wh->id, 'code' => '1', 'name' => 'Area 1']);
        $holding = Location::ensureUnassignedLocationExists();

        // Component with NULL default_location_id and 299 pcs sitting in HOLDING (exact real-world case)
        $comp = Component::create([
            'part_number' => 'CSPP10360040040',
            'name' => 'COVER SIDE B',
            'default_location_id' => null,
            'source' => 'master',
        ]);
        StockBalance::create([
            'component_id' => $comp->id,
            'location_id' => $holding->id,
            'quantity' => 299,
            'batch_lot_number' => 'LOT-INIT-HOLDING',
        ]);

        // Verify create() & searchApi() pre-populate primary_stock_location_id for UI
        $createView = app(TransactionController::class)->create(Request::create('/transactions/create', 'GET', ['type' => 'outbound']));
        $compInView = $createView->getData()['components']->firstWhere('id', $comp->id);
        $this->assertEquals($holding->id, $compInView->primary_stock_location_id);
        $renderedHtml = $createView->render();
        $this->assertStringContainsString('resolveComponentLocation', $renderedHtml);

        $apiResp = app(ComponentController::class)->searchApi(Request::create('/api/components/search', 'GET', ['q' => 'CSPP10360040040']));
        $apiData = $apiResp->getData(true);
        $this->assertTrue($apiData['success']);
        $this->assertEquals($holding->id, $apiData['data']['primary_stock_location_id']);

        // Simulate empty from_location_id posted from form
        $req = Request::create('/transactions', 'POST', [
            'type' => 'outbound',
            'items' => [
                [
                    'component_id' => $comp->id,
                    'from_location_id' => '',
                    'to_location_id' => '',
                    'quantity' => 15,
                ],
            ],
        ]);

        $response = app(TransactionController::class)->store($req);
        $this->assertTrue($response->isRedirect());

        $this->assertEquals(284.0, (float) StockBalance::where('component_id', $comp->id)->where('location_id', $holding->id)->value('quantity'));
        $item = TransactionItem::first();
        $this->assertEquals($holding->id, $item->from_location_id);
        $this->assertNull($item->to_location_id);
    }

    public function test_outbound_and_inbound_with_zero_stock_and_null_default_location_never_crash_not_null_constraint(): void
    {
        $user = User::create([
            'name' => 'Pak Panji',
            'username' => 'panji_test_2',
            'password' => bcrypt('secret'),
        ]);
        $this->actingAs($user);

        $wh = Warehouse::create(['code' => 'WH-HPK-1', 'name' => 'Gudang Utama']);
        Zone::create(['warehouse_id' => $wh->id, 'code' => '1', 'name' => 'Area 1']);
        $holding = Location::ensureUnassignedLocationExists();
        $rackR6 = Location::create([
            'warehouse_id' => $wh->id,
            'zone_code' => '1',
            'zone_name' => 'Area 1',
            'rack_code' => 'R6',
            'rack_number' => 'Rak 6',
            'storage_type' => 'rack',
        ]);

        $comp = Component::create([
            'part_number' => 'CFSUN100099000',
            'name' => 'Side Lower Frame R (Stairs)',
            'default_location_id' => null,
            'source' => 'master',
        ]);

        // 1. Outbound on 0-stock unallocated component does not attempt INSERT with location_id = NULL
        $outReq = Request::create('/transactions', 'POST', [
            'type' => 'outbound',
            'items' => [
                [
                    'component_id' => $comp->id,
                    'from_location_id' => null,
                    'quantity' => 5,
                ],
            ],
        ]);
        app(TransactionController::class)->store($outReq);
        $this->assertEquals(0, StockBalance::where('component_id', $comp->id)->count());

        // 2. Inbound with null to_location_id safely lands in HOLDING
        $inReq = Request::create('/transactions', 'POST', [
            'type' => 'inbound',
            'items' => [
                [
                    'component_id' => $comp->id,
                    'to_location_id' => null,
                    'quantity' => 25,
                ],
            ],
        ]);
        app(TransactionController::class)->store($inReq);
        $this->assertEquals(25.0, (float) StockBalance::where('component_id', $comp->id)->where('location_id', $holding->id)->value('quantity'));

        // 3. Transfer with null from_location_id pulls from HOLDING and adds to rack R6 cleanly
        $trfReq = Request::create('/transactions', 'POST', [
            'type' => 'transfer',
            'items' => [
                [
                    'component_id' => $comp->id,
                    'from_location_id' => null,
                    'to_location_id' => $rackR6->id,
                    'quantity' => 10,
                ],
            ],
        ]);
        app(TransactionController::class)->store($trfReq);
        $this->assertEquals(15.0, (float) StockBalance::where('component_id', $comp->id)->where('location_id', $holding->id)->value('quantity'));
        $this->assertEquals(10.0, (float) StockBalance::where('component_id', $comp->id)->where('location_id', $rackR6->id)->value('quantity'));
    }
}

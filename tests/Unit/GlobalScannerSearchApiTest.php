<?php

namespace Tests\Unit;

use App\Http\Controllers\ComponentController;
use App\Models\Component;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class GlobalScannerSearchApiTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('stock_balances');
        Schema::dropIfExists('components');
        Schema::dropIfExists('locations');

        Schema::create('locations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('warehouse_id')->nullable();
            $table->unsignedBigInteger('zone_id')->nullable();
            $table->string('zone_code')->nullable();
            $table->string('zone_name')->nullable();
            $table->string('rack_number')->nullable();
            $table->string('shelf_level')->nullable();
            $table->string('location_code')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('components', function (Blueprint $table) {
            $table->id();
            $table->string('part_number')->unique();
            $table->string('name');
            $table->string('category')->default('subframe');
            $table->string('uom')->default('PCS');
            $table->text('specification')->nullable();
            $table->integer('min_stock')->default(0);
            $table->integer('max_stock')->nullable();
            $table->unsignedBigInteger('default_location_id')->nullable();
            $table->string('default_shelf_level')->nullable();
            $table->string('default_slot_number')->nullable();
            $table->string('image_path')->nullable();
            $table->string('source')->default('master');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('stock_balances', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('component_id');
            $table->unsignedBigInteger('location_id')->nullable();
            $table->string('shelf_level')->nullable();
            $table->string('slot_number')->nullable();
            $table->string('specific_location_code')->nullable();
            $table->decimal('quantity', 12, 2)->default(0);
            $table->timestamps();
        });
    }

    public function test_search_api_prioritizes_exact_part_number_over_similar_name_in_composite_qr(): void
    {
        // ID lebih kecil punya nama yang mengandung kata "BRACKET SUBFRAME"
        Component::create([
            'part_number' => 'COMP-001',
            'name' => 'BRACKET SUBFRAME ATAS KANAN',
            'category' => 'subframe',
            'uom' => 'PCS',
            'source' => 'master',
            'is_active' => true,
        ]);

        // ID lebih besar adalah part eksak yang dipindai lewat QR 3-in-1
        $target = Component::create([
            'part_number' => 'COMP-002',
            'name' => 'BRACKET SUBFRAME',
            'category' => 'subframe',
            'uom' => 'PCS',
            'source' => 'master',
            'is_active' => true,
        ]);

        // Uji format QR baru 2-in-1 (Nama;Kode tanpa rak)
        $controller = app(ComponentController::class);
        $response2in1 = $controller->searchApi(Request::create('/api/components/search', 'GET', [
            'q' => 'BRACKET SUBFRAME;COMP-002',
        ]));

        $payload2in1 = $response2in1->getData(true);

        $this->assertTrue($payload2in1['success']);
        $this->assertSame($target->id, $payload2in1['data']['id']);
        $this->assertSame('COMP-002', $payload2in1['data']['part_number']);

        // Uji kompatibilitas stiker lama 3-in-1 (Nama;Kode;Rak)
        $response3in1 = $controller->searchApi(Request::create('/api/components/search', 'GET', [
            'q' => 'BRACKET SUBFRAME;COMP-002;R1-L1-02',
        ]));

        $payload3in1 = $response3in1->getData(true);

        $this->assertTrue($payload3in1['success']);
        $this->assertSame($target->id, $payload3in1['data']['id']);
        $this->assertSame('COMP-002', $payload3in1['data']['part_number']);
    }

    public function test_search_api_supports_lowercase_exact_part_and_manual_name_fallback(): void
    {
        Component::create([
            'part_number' => 'HYD-CYL-160',
            'name' => 'Hydraulic Cylinder Presisi 160',
            'category' => 'hydraulic',
            'uom' => 'PCS',
            'source' => 'master',
            'is_active' => true,
        ]);

        $controller = app(ComponentController::class);

        $exactLowerResp = $controller->searchApi(Request::create('/api/components/search', 'GET', [
            'q' => 'hyd-cyl-160',
        ]))->getData(true);

        $this->assertTrue($exactLowerResp['success']);
        $this->assertSame('HYD-CYL-160', $exactLowerResp['data']['part_number']);

        $nameFallbackResp = $controller->searchApi(Request::create('/api/components/search', 'GET', [
            'q' => 'Cylinder Presisi',
        ]))->getData(true);

        $this->assertTrue($nameFallbackResp['success']);
        $this->assertSame('HYD-CYL-160', $nameFallbackResp['data']['part_number']);
    }
}

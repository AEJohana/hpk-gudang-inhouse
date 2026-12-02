<?php

namespace Tests\Unit;

use App\Http\Controllers\ConsignedComponentController;
use App\Models\Component;
use App\Models\ConsignedComponent;
use App\Models\ConsignedComponentPickup;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ConsignedComponentTest extends TestCase
{
    protected array $createdFiles = [];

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

        Schema::create('components', function (Blueprint $table) {
            $table->id();
            $table->string('part_number')->unique();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('consigned_components', function (Blueprint $table) {
            $table->id();
            $table->string('component_name');
            $table->decimal('initial_quantity', 12, 2);
            $table->decimal('remaining_quantity', 12, 2);
            $table->string('uom', 30)->default('PCS');
            $table->string('storage_note')->nullable();
            $table->string('photo_path')->nullable();
            $table->string('depositor_name');
            $table->string('signature_path');
            $table->date('deposited_at');
            $table->string('status', 30)->default('stored');
            $table->foreignId('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('consigned_component_pickups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('consigned_component_id');
            $table->decimal('quantity_taken', 12, 2);
            $table->string('picker_name');
            $table->string('signature_path');
            $table->dateTime('picked_up_at');
            $table->text('notes')->nullable();
            $table->foreignId('recorded_by')->nullable();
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

    protected function tearDown(): void
    {
        foreach ($this->createdFiles as $relativePath) {
            if ($relativePath && file_exists(public_path($relativePath))) {
                @unlink(public_path($relativePath));
            }
        }
        parent::tearDown();
    }

    protected function dummyBase64Png(): string
    {
        return 'data:image/png;base64,' . base64_encode(str_repeat('PNGDATA', 20));
    }

    public function test_store_and_partial_pickup_workflow_isolated_from_master_components(): void
    {
        $user = User::forceCreate(['name' => 'Gudang PIC', 'email' => 'gudang@test.local']);
        $this->actingAs($user);

        $controller = app(ConsignedComponentController::class);

        $validPng = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        $photo = UploadedFile::fake()->createWithContent('dinamo.png', $validPng);
        $storeRequest = Request::create('/komponen-titipan', 'POST', [
            'component_name' => 'Dinamo Wiper Titipan',
            'initial_quantity' => 10,
            'uom' => 'PCS',
            'storage_note' => 'Area Staging B',
            'deposited_at' => '2026-12-02',
            'depositor_name' => 'Pak Budi',
            'signature_data' => $this->dummyBase64Png(),
        ], [], ['photo' => $photo]);

        $response = $controller->store($storeRequest);
        $this->assertEquals(302, $response->getStatusCode());

        // Isolated from Master Components
        $this->assertEquals(0, Component::count());

        $consigned = ConsignedComponent::first();
        $this->assertNotNull($consigned);
        $this->createdFiles[] = $consigned->photo_path;
        $this->createdFiles[] = $consigned->signature_path;

        $this->assertEquals('Dinamo Wiper Titipan', $consigned->component_name);
        $this->assertEquals(10.0, (float) $consigned->initial_quantity);
        $this->assertEquals(10.0, (float) $consigned->remaining_quantity);
        $this->assertEquals('stored', $consigned->status);
        $this->assertFileExists(public_path($consigned->signature_path));
        $this->assertFileExists(public_path($consigned->photo_path));

        // 1. Over-pickup should be rejected without altering remaining_quantity
        $overRequest = Request::create("/komponen-titipan/{$consigned->id}/pickup", 'POST', [
            'quantity_taken' => 15,
            'picker_name' => 'Andi',
            'signature_data' => $this->dummyBase64Png(),
        ]);
        $controller->pickup($overRequest, $consigned);
        $this->assertEquals(10.0, (float) $consigned->fresh()->remaining_quantity);
        $this->assertEquals(0, ConsignedComponentPickup::count());

        // 2. Partial pickup (4 of 10)
        $partialRequest = Request::create("/komponen-titipan/{$consigned->id}/pickup", 'POST', [
            'quantity_taken' => 4,
            'picker_name' => 'Andi',
            'notes' => 'Ambil tahap 1',
            'signature_data' => $this->dummyBase64Png(),
        ]);
        $controller->pickup($partialRequest, $consigned);

        $consigned->refresh();
        $this->assertEquals(6.0, (float) $consigned->remaining_quantity);
        $this->assertEquals('partial', $consigned->status);
        $this->assertCount(1, $consigned->pickups);
        $this->createdFiles[] = $consigned->pickups[0]->signature_path;
        $this->assertFileExists(public_path($consigned->pickups[0]->signature_path));

        // 3. Final pickup (6 of 6)
        $finalRequest = Request::create("/komponen-titipan/{$consigned->id}/pickup", 'POST', [
            'quantity_taken' => 6,
            'picker_name' => 'Pak Budi',
            'signature_data' => $this->dummyBase64Png(),
        ]);
        $controller->pickup($finalRequest, $consigned);

        $consigned->refresh();
        $this->assertEquals(0.0, (float) $consigned->remaining_quantity);
        $this->assertEquals('picked_up', $consigned->status);
        $this->assertCount(2, $consigned->pickups);
        foreach ($consigned->pickups as $p) {
            $this->createdFiles[] = $p->signature_path;
        }
    }

    public function test_store_accepts_camera_photo_base64_snapshot(): void
    {
        $user = User::forceCreate(['name' => 'Kamera PIC', 'email' => 'cam@test.local']);
        $this->actingAs($user);

        $controller = app(ConsignedComponentController::class);
        $camData = 'data:image/jpeg;base64,' . base64_encode(str_repeat('JPGDATA', 20));

        $request = Request::create('/komponen-titipan', 'POST', [
            'component_name' => 'Sensor Kamera Titipan',
            'initial_quantity' => 2,
            'uom' => 'PCS',
            'deposited_at' => '2026-12-02',
            'depositor_name' => 'Pak Joko',
            'photo_base64' => $camData,
            'signature_data' => $this->dummyBase64Png(),
        ]);

        $response = $controller->store($request);
        $this->assertEquals(302, $response->getStatusCode());

        $consigned = ConsignedComponent::where('component_name', 'Sensor Kamera Titipan')->first();
        $this->assertNotNull($consigned);
        $this->assertNotNull($consigned->photo_path);
        $this->assertStringEndsWith('.jpg', $consigned->photo_path);
        $this->assertFileExists(public_path($consigned->photo_path));

        $this->createdFiles[] = $consigned->photo_path;
        $this->createdFiles[] = $consigned->signature_path;
    }
}

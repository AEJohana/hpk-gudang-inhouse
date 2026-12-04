<?php

namespace Tests\Feature;

use App\Models\Component;
use App\Models\Disposal;
use App\Models\Location;
use App\Models\StockBalance;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DisposalWorkflowTest extends TestCase
{
    protected User $staffGudang;
    protected User $approverGudang;
    protected Location $rack;
    protected Component $component;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createMinimalSchema();

        Permission::firstOrCreate(['name' => 'disposal.view', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'disposal.create', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'disposal.approve', 'guard_name' => 'web']);

        $roleStaff = Role::firstOrCreate(['name' => 'staff_gudang', 'guard_name' => 'web']);
        $roleStaff->givePermissionTo(['disposal.view', 'disposal.create']);

        $roleApprover = Role::firstOrCreate(['name' => 'supervisor', 'guard_name' => 'web']);
        $roleApprover->givePermissionTo(['disposal.view', 'disposal.create', 'disposal.approve']);

        $this->staffGudang = User::factory()->create(['work_area' => 'gudang']);
        $this->staffGudang->assignRole($roleStaff);

        $this->approverGudang = User::factory()->create(['work_area' => 'gudang']);
        $this->approverGudang->assignRole($roleApprover);

        $this->rack = Location::create([
            'rack_code' => 'R1',
            'rack_number' => 'Rak 1',
            'storage_type' => 'rack',
            'total_levels' => 2,
            'slots_per_level' => 2,
        ]);

        $this->component = Component::create([
            'part_number' => 'DSP-PART-01',
            'name' => 'Seal Silinder',
            'uom' => 'PCS',
            'source' => 'master',
            'is_active' => true,
        ]);

        StockBalance::create([
            'component_id' => $this->component->id,
            'location_id' => $this->rack->id,
            'specific_location_code' => 'R1-L1-01',
            'quantity' => 10,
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
            $table->primary(['role_id', 'model_id', 'model_type']);
        });

        Schema::create('model_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
            $table->primary(['permission_id', 'model_id', 'model_type']);
        });

        Schema::create('role_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->unsignedBigInteger('role_id');
            $table->primary(['permission_id', 'role_id']);
        });

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('username')->unique();
            $table->string('email')->nullable();
            $table->string('work_area')->default('gudang');
            $table->string('password');
            $table->string('role')->nullable();
            $table->unsignedBigInteger('department_id')->nullable();
            $table->string('department')->nullable();
            $table->boolean('is_active')->default(true);
            $table->rememberToken();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('components', function (Blueprint $table) {
            $table->id();
            $table->string('part_number')->unique();
            $table->string('name');
            $table->string('uom')->default('PCS');
            $table->string('source')->default('master');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('locations', function (Blueprint $table) {
            $table->id();
            $table->string('rack_code')->nullable();
            $table->string('rack_number')->nullable();
            $table->string('zone_code')->nullable();
            $table->string('zone_name')->nullable();
            $table->string('storage_type')->default('rack');
            $table->integer('total_levels')->default(1);
            $table->integer('slots_per_level')->default(1);
            $table->timestamps();
        });

        Schema::create('stock_balances', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('component_id');
            $table->unsignedBigInteger('location_id');
            $table->string('specific_location_code')->nullable();
            $table->decimal('quantity', 12, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('disposals', function (Blueprint $table) {
            $table->id();
            $table->string('disposal_number')->unique();
            $table->string('disposal_type');
            $table->text('reason');
            $table->decimal('estimated_weight_kg', 12, 2)->default(0);
            $table->decimal('estimated_salvage_value', 14, 2)->default(0);
            $table->string('status')->default('submitted');
            $table->boolean('deactivate_obsolete')->default(false);
            $table->unsignedBigInteger('requested_by')->nullable();
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->text('approval_notes')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('disposal_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('disposal_id');
            $table->unsignedBigInteger('component_id');
            $table->unsignedBigInteger('from_location_id');
            $table->string('specific_location_code', 100)->nullable();
            $table->decimal('quantity', 12, 2);
            $table->string('condition_description')->nullable();
            $table->string('proof_photo_path')->nullable();
            $table->timestamps();
        });

        Schema::create('transactions', function (Blueprint $table) {
            $table->id();
            $table->string('transaction_number')->unique();
            $table->string('type');
            $table->string('reference_document')->nullable();
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->date('transaction_date')->nullable();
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
            $table->string('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('user_name')->nullable();
            $table->string('user_role')->nullable();
            $table->string('module')->nullable();
            $table->string('action')->nullable();
            $table->string('subject_type')->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->text('description')->nullable();
            $table->text('properties')->nullable();
            $table->string('ip_address')->nullable();
            $table->string('user_agent')->nullable();
            $table->timestamps();
        });
    }

    public function test_disposal_rejects_excess_qty_and_completes_with_slot_deduction_transaction_and_obsolete_deactivation(): void
    {
        // 1. Cannot submit qty exceeding slot balance (10)
        $this->actingAs($this->staffGudang)->post(route('disposals.store'), [
            'disposal_type' => 'obsolete',
            'reason' => 'Stok mati',
            'deactivate_obsolete' => '1',
            'items' => [[
                'component_id' => $this->component->id,
                'from_location_id' => $this->rack->id,
                'specific_location_code' => 'R1-L1-01',
                'quantity' => 15,
            ]],
        ])->assertSessionHasErrors('items.0.quantity');

        // 2. Valid submission of full 10 pcs as obsolete + deactivate_obsolete
        $this->actingAs($this->staffGudang)->post(route('disposals.store'), [
            'disposal_type' => 'obsolete',
            'reason' => 'Sudah tidak dipakai lagi',
            'deactivate_obsolete' => '1',
            'items' => [[
                'component_id' => $this->component->id,
                'from_location_id' => $this->rack->id,
                'specific_location_code' => 'R1-L1-01',
                'quantity' => 10,
            ]],
        ])->assertRedirect();

        $disposal = Disposal::firstOrFail();
        $this->assertSame('submitted', $disposal->status);
        $this->assertTrue($disposal->deactivate_obsolete);

        // 3. Approve by Gudang Approver / Supervisor
        $this->actingAs($this->approverGudang)
            ->post(route('disposals.approve', $disposal))
            ->assertRedirect(route('disposals.show', $disposal));

        $disposal->refresh();
        $this->assertSame('approved_manager', $disposal->status);

        // 4. Complete execution: deducts slot balance, creates Transaction, deactivates obsolete component
        $this->actingAs($this->approverGudang)
            ->post(route('disposals.complete', $disposal))
            ->assertRedirect(route('disposals.show', $disposal));

        $this->assertDatabaseHas('stock_balances', [
            'component_id' => $this->component->id,
            'location_id' => $this->rack->id,
            'specific_location_code' => 'R1-L1-01',
            'quantity' => 0,
        ]);

        $this->assertDatabaseHas('transactions', [
            'type' => 'outbound',
            'reference_document' => $disposal->disposal_number,
        ]);

        $this->assertDatabaseHas('components', [
            'id' => $this->component->id,
            'is_active' => 0,
        ]);

        // 5. Idempotency: cannot complete again
        $this->actingAs($this->approverGudang)
            ->post(route('disposals.complete', $disposal))
            ->assertSessionHas('error');
    }

    public function test_disposal_can_be_rejected_without_deducting_stock(): void
    {
        $this->actingAs($this->staffGudang)->post(route('disposals.store'), [
            'disposal_type' => 'damaged_part',
            'reason' => 'Lecet ringan',
            'items' => [[
                'component_id' => $this->component->id,
                'from_location_id' => $this->rack->id,
                'specific_location_code' => 'R1-L1-01',
                'quantity' => 3,
            ]],
        ])->assertRedirect();

        $disposal = Disposal::firstOrFail();

        $this->actingAs($this->approverGudang)
            ->post(route('disposals.reject', $disposal), [
                'approval_notes' => 'Masih bisa diperbaiki/rework',
            ])
            ->assertRedirect(route('disposals.show', $disposal));

        $this->assertDatabaseHas('disposals', [
            'id' => $disposal->id,
            'status' => 'rejected',
            'approval_notes' => 'Masih bisa diperbaiki/rework',
        ]);

        $this->assertDatabaseHas('stock_balances', [
            'component_id' => $this->component->id,
            'specific_location_code' => 'R1-L1-01',
            'quantity' => 10,
        ]);
    }
}

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('component_generator_batches')) {
            Schema::create('component_generator_batches', function (Blueprint $table) {
                $table->id();
                $table->string('batch_number', 50)->unique();
                $table->string('title');
                $table->text('notes')->nullable();
                $table->string('status', 40)->default('submitted'); // submitted, pending_head_approval, approved_engineering, completed, closed_rejected
                $table->unsignedBigInteger('requested_by');
                $table->unsignedBigInteger('engineering_checked_by')->nullable();
                $table->timestamp('engineering_checked_at')->nullable();
                $table->unsignedBigInteger('head_approved_by')->nullable();
                $table->timestamp('head_approved_at')->nullable();
                $table->text('head_summary_notes')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('component_generator_items')) {
            Schema::create('component_generator_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('batch_id')->constrained('component_generator_batches')->cascadeOnDelete();

                // Tahap 1: Pengajuan Gudang
                $table->string('requested_name');
                $table->string('material_type', 120);
                $table->string('length_mm', 100)->nullable();
                $table->string('width_or_diameter_mm', 100)->nullable();
                $table->string('thickness_or_height_mm', 100)->nullable();
                $table->text('requester_notes')->nullable();

                // Tahap 2: Kode Otomatis & Verifikasi Engineering
                $table->string('generated_code', 100);
                $table->string('final_code', 100)->nullable();
                $table->string('final_name')->nullable();
                $table->string('photo_path')->nullable(); // staging: uploads/component_generator/...
                $table->unsignedBigInteger('duplicate_reference_component_id')->nullable();
                $table->text('engineering_notes')->nullable();

                // Tahap 3: Keputusan Kepala Engineering
                $table->text('head_approval_notes')->nullable();

                // Tahap 4: Finalisasi Staff Gudang menuju Master Komponen
                $table->string('category', 100)->nullable();
                $table->string('uom', 30)->nullable();
                $table->integer('minimum_stock')->nullable();
                $table->unsignedBigInteger('default_location_id')->nullable();
                $table->string('default_shelf_level', 15)->nullable();
                $table->string('default_slot_number', 15)->nullable();
                $table->text('warehouse_notes')->nullable();
                $table->unsignedBigInteger('finalized_by')->nullable();
                $table->timestamp('finalized_at')->nullable();
                $table->unsignedBigInteger('registered_component_id')->nullable();

                // Status per-item
                $table->string('item_status', 40)->default('pending_engineering');
                // pending_engineering, verified_engineering, eliminated_duplicate, approved_head, rejected_head, registered
                $table->timestamps();

                $table->index(['batch_id', 'item_status']);
                $table->index('generated_code');
                $table->index('final_code');
            });
        }

        // Demo Mode RBAC: buat 5 izin granular Generator Komponen, default hanya untuk admin_gudang
        if (Schema::hasTable('permissions') && Schema::hasTable('roles')) {
            $demoPermissions = [
                'generator-komponen.view',
                'generator-komponen.create',
                'generator-komponen.verify',
                'generator-komponen.approve',
                'generator-komponen.finalize',
            ];

            $permModels = [];
            foreach ($demoPermissions as $name) {
                $permModels[] = Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
            }

            if ($adminRole = Role::where('name', 'admin_gudang')->where('guard_name', 'web')->first()) {
                $adminRole->givePermissionTo($permModels);
            }

            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('component_generator_items');
        Schema::dropIfExists('component_generator_batches');
    }
};

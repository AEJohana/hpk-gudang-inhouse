<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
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
            $table->string('status', 30)->default('stored'); // stored | partial | picked_up
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('consigned_component_pickups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('consigned_component_id')->constrained('consigned_components')->cascadeOnDelete();
            $table->decimal('quantity_taken', 12, 2);
            $table->string('picker_name');
            $table->string('signature_path');
            $table->dateTime('picked_up_at');
            $table->text('notes')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('consigned_component_pickups');
        Schema::dropIfExists('consigned_components');
    }
};

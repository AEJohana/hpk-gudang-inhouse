<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Automatically split historical multi-item transactions into 1 component per transaction code.
     */
    public function up(): void
    {
        if (Schema::hasTable('transactions') && Schema::hasTable('transaction_items')) {
            Artisan::call('transactions:split-multi-items');
        }
    }

    /**
     * Reverse the migrations.
     * Intentionally a no-op to guarantee zero database regression.
     */
    public function down(): void
    {
        // No-op: tidak menghapus atau menggabungkan ulang data operasional yang sudah berjalan.
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('transaction_items')) {
            Schema::table('transaction_items', function (Blueprint $table) {
                if (!Schema::hasColumn('transaction_items', 'from_specific_code')) {
                    $table->string('from_specific_code', 60)->nullable()->after('from_location_id');
                }
                if (!Schema::hasColumn('transaction_items', 'to_specific_code')) {
                    $table->string('to_specific_code', 60)->nullable()->after('to_location_id');
                }
            });
        }

        // Izinkan locations.zone_name bernilai NULL lalu bersihkan teks dummy seeder (Zero Database Regression)
        if (Schema::hasTable('locations') && Schema::hasColumn('locations', 'zone_name')) {
            Schema::table('locations', function (Blueprint $table) {
                $table->string('zone_name')->nullable()->change();
            });

            DB::table('locations')
                ->whereIn('zone_name', [
                    'Area Fabrikasi & Staging Trailer',
                    'Area 1 - Pabrik Karoseri HPK',
                    'Area Penampungan Awal',
                ])
                ->update(['zone_name' => null]);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('transaction_items')) {
            Schema::table('transaction_items', function (Blueprint $table) {
                if (Schema::hasColumn('transaction_items', 'from_specific_code')) {
                    $table->dropColumn('from_specific_code');
                }
                if (Schema::hasColumn('transaction_items', 'to_specific_code')) {
                    $table->dropColumn('to_specific_code');
                }
            });
        }
    }
};

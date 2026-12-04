<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('disposals') && !Schema::hasColumn('disposals', 'deactivate_obsolete')) {
            Schema::table('disposals', function (Blueprint $table) {
                $table->boolean('deactivate_obsolete')->default(false)->after('status');
            });
        }

        if (Schema::hasTable('disposal_items') && !Schema::hasColumn('disposal_items', 'specific_location_code')) {
            Schema::table('disposal_items', function (Blueprint $table) {
                $table->string('specific_location_code', 100)->nullable()->after('from_location_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('disposals') && Schema::hasColumn('disposals', 'deactivate_obsolete')) {
            Schema::table('disposals', function (Blueprint $table) {
                $table->dropColumn('deactivate_obsolete');
            });
        }

        if (Schema::hasTable('disposal_items') && Schema::hasColumn('disposal_items', 'specific_location_code')) {
            Schema::table('disposal_items', function (Blueprint $table) {
                $table->dropColumn('specific_location_code');
            });
        }
    }
};

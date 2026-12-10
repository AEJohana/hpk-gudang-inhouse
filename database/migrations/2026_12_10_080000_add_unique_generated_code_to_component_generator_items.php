<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('component_generator_items')) {
            return;
        }

        $driver = DB::getDriverName();

        if ($driver === 'mysql') {
            $indexes = collect(DB::select("SHOW INDEX FROM `component_generator_items` WHERE Column_name = 'generated_code'"));
            $hasUnique = $indexes->contains(fn ($idx) => (int) ($idx->Non_unique ?? 1) === 0);
            $nonUniqueIndexNames = $indexes
                ->filter(fn ($idx) => (int) ($idx->Non_unique ?? 1) === 1)
                ->pluck('Key_name')
                ->unique()
                ->values();

            Schema::table('component_generator_items', function (Blueprint $table) use ($nonUniqueIndexNames, $hasUnique) {
                foreach ($nonUniqueIndexNames as $indexName) {
                    $table->dropIndex($indexName);
                }
                if (!$hasUnique) {
                    $table->unique('generated_code', 'component_generator_items_generated_code_unique');
                }
            });

            return;
        }

        Schema::table('component_generator_items', function (Blueprint $table) {
            try {
                $table->dropIndex(['generated_code']);
            } catch (\Throwable $e) {
                // Index non-unik mungkin tidak ada
            }

            $table->unique('generated_code', 'component_generator_items_generated_code_unique');
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('component_generator_items')) {
            return;
        }

        Schema::table('component_generator_items', function (Blueprint $table) {
            try {
                $table->dropUnique('component_generator_items_generated_code_unique');
            } catch (\Throwable $e) {
                // Abaikan jika unique index sudah tidak ada
            }

            $table->index('generated_code');
        });
    }
};

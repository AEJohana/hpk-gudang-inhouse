<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('generator_unit_types')) {
            Schema::create('generator_unit_types', function (Blueprint $table) {
                $table->id();
                $table->string('code', 80)->unique();
                $table->string('name', 120);
                $table->string('description', 255)->nullable();
                $table->integer('sort_order')->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->index(['is_active', 'sort_order']);
            });
        }

        if (Schema::hasTable('generator_unit_types') && DB::table('generator_unit_types')->count() === 0) {
            $now = now();
            $defaults = [
                [
                    'code' => 'dump_truck',
                    'name' => 'Dump Truck',
                    'description' => 'Komponen khusus unit karoseri Dump Truck.',
                    'sort_order' => 10,
                ],
                [
                    'code' => 'box_wingbox',
                    'name' => 'Box / Wingbox',
                    'description' => 'Komponen unit karoseri Box Besi, Aluminium, maupun Wingbox.',
                    'sort_order' => 20,
                ],
                [
                    'code' => 'trailer_flatbed',
                    'name' => 'Trailer / Flatbed',
                    'description' => 'Komponen unit Trailer, Lowbed, dan Flatbed.',
                    'sort_order' => 30,
                ],
                [
                    'code' => 'tangki',
                    'name' => 'Tangki',
                    'description' => 'Komponen unit karoseri Tangki air, BBM, atau cairan industri.',
                    'sort_order' => 40,
                ],
                [
                    'code' => 'self_loader_crane',
                    'name' => 'Self Loader / Crane',
                    'description' => 'Komponen unit Self Loader, Truck Crane, dan Towing.',
                    'sort_order' => 50,
                ],
                [
                    'code' => 'umum_universal',
                    'name' => 'Umum / Universal',
                    'description' => 'Komponen serbaguna yang dipakai lintas beberapa tipe unit karoseri.',
                    'sort_order' => 60,
                ],
            ];

            foreach ($defaults as $row) {
                DB::table('generator_unit_types')->insert([
                    'code' => $row['code'],
                    'name' => $row['name'],
                    'description' => $row['description'],
                    'sort_order' => $row['sort_order'],
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        if (Schema::hasTable('component_generator_items') && !Schema::hasColumn('component_generator_items', 'unit_type')) {
            Schema::table('component_generator_items', function (Blueprint $table) {
                $table->string('unit_type', 120)->nullable()->after('sub_assembly_type');
            });
        }

        if (Schema::hasTable('components') && !Schema::hasColumn('components', 'unit_type')) {
            Schema::table('components', function (Blueprint $table) {
                $table->string('unit_type', 120)->nullable()->after('sub_assembly_type');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('component_generator_items') && Schema::hasColumn('component_generator_items', 'unit_type')) {
            Schema::table('component_generator_items', function (Blueprint $table) {
                $table->dropColumn('unit_type');
            });
        }

        if (Schema::hasTable('components') && Schema::hasColumn('components', 'unit_type')) {
            Schema::table('components', function (Blueprint $table) {
                $table->dropColumn('unit_type');
            });
        }

        Schema::dropIfExists('generator_unit_types');
    }
};

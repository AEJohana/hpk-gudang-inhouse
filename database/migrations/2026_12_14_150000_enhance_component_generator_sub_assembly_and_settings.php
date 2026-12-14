<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('sub_assembly_types')) {
            Schema::create('sub_assembly_types', function (Blueprint $table) {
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

        // Seed 7 opsi awal standar karoseri HPK secara idempoten (hanya saat tabel masih kosong)
        if (Schema::hasTable('sub_assembly_types') && DB::table('sub_assembly_types')->count() === 0) {
            $now = now();
            $defaults = [
                [
                    'code' => 'main_frame',
                    'name' => 'Main Frame',
                    'description' => 'Rangka utama dan struktur sasis karoseri.',
                    'sort_order' => 10,
                ],
                [
                    'code' => 'subframe',
                    'name' => 'Subframe',
                    'description' => 'Subframe, long member, dan cross member penopang.',
                    'sort_order' => 20,
                ],
                [
                    'code' => 'dump_body',
                    'name' => 'Dump Body / Bak',
                    'description' => 'Komponen dinding, lantai, dan struktur bak atau bodi.',
                    'sort_order' => 30,
                ],
                [
                    'code' => 'hidrolik_hoist',
                    'name' => 'Hidrolik & Hoist',
                    'description' => 'Silinder, bracket hoist, PTO, dan mekanisme angkat.',
                    'sort_order' => 40,
                ],
                [
                    'code' => 'pintu_engsel',
                    'name' => 'Pintu & Engsel',
                    'description' => 'Pintu belakang, engsel, pengunci, dan mekanisme bukaan.',
                    'sort_order' => 50,
                ],
                [
                    'code' => 'aksesoris_mounting',
                    'name' => 'Aksesoris & Mounting',
                    'description' => 'Bracket, fender, pengaman samping, spakbor, dan mounting.',
                    'sort_order' => 60,
                ],
                [
                    'code' => 'umum_lainnya',
                    'name' => 'Umum / Lainnya',
                    'description' => 'Komponen umum atau di luar sub assembly spesifik.',
                    'sort_order' => 70,
                ],
            ];

            foreach ($defaults as $row) {
                DB::table('sub_assembly_types')->insert([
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

        if (Schema::hasTable('component_generator_items') && !Schema::hasColumn('component_generator_items', 'sub_assembly_type')) {
            Schema::table('component_generator_items', function (Blueprint $table) {
                $table->string('sub_assembly_type', 120)->nullable()->after('category');
            });
        }

        if (Schema::hasTable('components') && !Schema::hasColumn('components', 'sub_assembly_type')) {
            Schema::table('components', function (Blueprint $table) {
                $table->string('sub_assembly_type', 120)->nullable()->after('category');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('component_generator_items') && Schema::hasColumn('component_generator_items', 'sub_assembly_type')) {
            Schema::table('component_generator_items', function (Blueprint $table) {
                $table->dropColumn('sub_assembly_type');
            });
        }

        if (Schema::hasTable('components') && Schema::hasColumn('components', 'sub_assembly_type')) {
            Schema::table('components', function (Blueprint $table) {
                $table->dropColumn('sub_assembly_type');
            });
        }

        Schema::dropIfExists('sub_assembly_types');
    }
};

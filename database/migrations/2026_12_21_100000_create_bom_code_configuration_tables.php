<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('bom_code_masters')) {
            Schema::create('bom_code_masters', function (Blueprint $table) {
                $table->id();
                $table->string('group_key', 40);
                $table->string('code', 20);
                $table->string('name', 120);
                $table->string('description', 255)->nullable();
                $table->string('parent_group_key', 40)->nullable();
                $table->string('parent_code', 20)->nullable();
                $table->integer('sort_order')->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->index(['group_key', 'is_active', 'sort_order'], 'bom_masters_group_active_sort_idx');
                $table->index(['group_key', 'code'], 'bom_masters_group_code_idx');
                $table->index(['group_key', 'parent_code'], 'bom_masters_group_parent_idx');
            });
        }

        if (!Schema::hasTable('bom_code_structures')) {
            Schema::create('bom_code_structures', function (Blueprint $table) {
                $table->id();
                $table->string('level_code', 2); // A, S, C
                $table->string('sub_assembly_code', 20)->nullable(); // null untuk Level A & C, kode SA (SF, MF, ...) untuk Level S
                $table->string('name', 150);
                $table->string('description', 255)->nullable();
                $table->unsignedTinyInteger('total_length')->default(15);
                $table->json('segments');
                $table->integer('sort_order')->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->unique(['level_code', 'sub_assembly_code'], 'bom_structures_level_sa_unique');
                $table->index(['level_code', 'is_active', 'sort_order'], 'bom_structures_level_active_sort_idx');
            });
        }

        if (Schema::hasTable('component_generator_items')) {
            if (!Schema::hasColumn('component_generator_items', 'bom_level')) {
                Schema::table('component_generator_items', function (Blueprint $table) {
                    $table->string('bom_level', 2)->nullable()->after('unit_type');
                });
            }
            if (!Schema::hasColumn('component_generator_items', 'bom_sub_assembly_code')) {
                Schema::table('component_generator_items', function (Blueprint $table) {
                    $table->string('bom_sub_assembly_code', 20)->nullable()->after('bom_level');
                });
            }
            if (!Schema::hasColumn('component_generator_items', 'bom_segments_payload')) {
                Schema::table('component_generator_items', function (Blueprint $table) {
                    $table->json('bom_segments_payload')->nullable()->after('bom_sub_assembly_code');
                });
            }
        }

        $this->seedDefaultMasters();
        $this->seedDefaultStructures();
    }

    public function down(): void
    {
        if (Schema::hasTable('component_generator_items')) {
            $dropCols = [];
            foreach (['bom_level', 'bom_sub_assembly_code', 'bom_segments_payload'] as $col) {
                if (Schema::hasColumn('component_generator_items', $col)) {
                    $dropCols[] = $col;
                }
            }
            if (!empty($dropCols)) {
                Schema::table('component_generator_items', function (Blueprint $table) use ($dropCols) {
                    $table->dropColumn($dropCols);
                });
            }
        }

        Schema::dropIfExists('bom_code_structures');
        Schema::dropIfExists('bom_code_masters');
    }

    protected function seedDefaultMasters(): void
    {
        if (!Schema::hasTable('bom_code_masters') || DB::table('bom_code_masters')->count() > 0) {
            return;
        }

        $now = now();
        $rows = \App\Services\BomCodeGeneratorService::officialMasterSeedRows();

        foreach ($rows as $row) {
            DB::table('bom_code_masters')->insert([
                'group_key' => $row['group_key'],
                'code' => strtoupper($row['code']),
                'name' => $row['name'],
                'description' => $row['description'],
                'parent_group_key' => $row['parent_group_key'],
                'parent_code' => $row['parent_code'] !== null ? strtoupper($row['parent_code']) : null,
                'sort_order' => $row['sort_order'],
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    protected function seedDefaultStructures(): void
    {
        if (!Schema::hasTable('bom_code_structures') || DB::table('bom_code_structures')->count() > 0) {
            return;
        }

        $now = now();
        $structures = \App\Services\BomCodeGeneratorService::officialStructureSeedRows();

        foreach ($structures as $st) {
            DB::table('bom_code_structures')->insert([
                'level_code' => $st['level_code'],
                'sub_assembly_code' => $st['sub_assembly_code'],
                'name' => $st['name'],
                'description' => $st['description'],
                'total_length' => 15,
                'segments' => json_encode($st['segments']),
                'sort_order' => $st['sort_order'],
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }
};

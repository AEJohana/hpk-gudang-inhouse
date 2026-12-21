<?php

use App\Services\BomCodeGeneratorService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('bom_code_masters') || !Schema::hasTable('bom_code_structures')) {
            return;
        }

        DB::transaction(function () {
            $now = now();

            // 1. Bersihkan entri contoh placeholder dari migrasi awal (100000) yang tidak termasuk katalog resmi EPC-FO-018 Rev 0.3
            $obsoleteMasters = [
                ['karoseri', 'BX', null],
                ['karoseri', 'TR', null],
                ['body', 'ST', 'DT'],
                ['body', 'HD', 'DT'],
                ['body', 'BX', 'BX'],
                ['body', 'WB', 'BX'],
                ['body', 'FB', 'TR'],
                ['body', 'TK', 'TK'],
                ['sub_assembly', 'LG', null],
                ['sub_assembly', 'SD', null],
                ['sub_assembly', 'SL', null],
                ['material', 'P6', null],
                ['material', 'U1', null],
                ['material', 'H1', null],
                ['hydraulic', 'D5', null],
                ['hydraulic', '00', null],
                ['extra_material', 'KR', null],
                ['extra_material', '00', null],
                ['chassis', 'UD', null],
                ['chassis', '00', null],
                ['variant', '1', null],
                ['variant', '2', null],
                ['special_char', '0', null],
                ['special_char', 'L', 'SP'],
                ['special_char', 'R', 'SP'],
                ['special_char', 'M', 'RD'],
                ['special_char', 'H', 'RD'],
                ['special_char', 'A', 'MF'],
                ['special_char', 'A', 'FP'],
                ['special_char', 'A', 'LG'],
                ['special_char', 'A', 'SB'],
                ['special_char', 'A', 'SD'],
            ];

            foreach ($obsoleteMasters as [$groupKey, $code, $parentCode]) {
                $q = DB::table('bom_code_masters')
                    ->where('group_key', $groupKey)
                    ->where('code', $code);
                if ($parentCode === null) {
                    $q->whereNull('parent_code');
                } else {
                    $q->where('parent_code', $parentCode);
                }
                $q->delete();
            }

            // 2. Upsert seluruh 98 kode resmi PT Hydraxle Perkasa (Tabel C s/d Tabel P + catatan resmi Engineering)
            foreach (BomCodeGeneratorService::officialMasterSeedRows() as $row) {
                $code = strtoupper($row['code']);
                $parentCode = $row['parent_code'] !== null ? strtoupper($row['parent_code']) : null;

                $existingQuery = DB::table('bom_code_masters')
                    ->where('group_key', $row['group_key'])
                    ->where('code', $code);
                if ($parentCode === null) {
                    $existingQuery->whereNull('parent_code');
                } else {
                    $existingQuery->where('parent_code', $parentCode);
                }

                $existing = $existingQuery->first();

                $payload = [
                    'name' => $row['name'],
                    'description' => $row['description'],
                    'parent_group_key' => $row['parent_group_key'],
                    'parent_code' => $parentCode,
                    'sort_order' => $row['sort_order'],
                    'is_active' => true,
                    'updated_at' => $now,
                ];

                if ($existing) {
                    DB::table('bom_code_masters')->where('id', $existing->id)->update($payload);
                } else {
                    DB::table('bom_code_masters')->insert(array_merge($payload, [
                        'group_key' => $row['group_key'],
                        'code' => $code,
                        'created_at' => $now,
                    ]));
                }
            }

            // 3. Bersihkan 3 kode struktur Level 2 placeholder lama (LG -> LO, SD -> SR, SL -> SB; SB lama akan di-update ke Safety Block)
            DB::table('bom_code_structures')
                ->where('level_code', 'S')
                ->whereIn('sub_assembly_code', ['LG', 'SD', 'SL'])
                ->delete();

            // 4. Upsert seluruh 13 struktur resmi tepat 15 karakter (Tabel A & Tabel H)
            foreach (BomCodeGeneratorService::officialStructureSeedRows() as $st) {
                $existingQuery = DB::table('bom_code_structures')
                    ->where('level_code', $st['level_code']);
                if ($st['sub_assembly_code'] === null) {
                    $existingQuery->whereNull('sub_assembly_code');
                } else {
                    $existingQuery->where('sub_assembly_code', $st['sub_assembly_code']);
                }

                $existing = $existingQuery->first();

                $payload = [
                    'name' => $st['name'],
                    'description' => $st['description'],
                    'total_length' => 15,
                    'segments' => json_encode($st['segments']),
                    'sort_order' => $st['sort_order'],
                    'is_active' => true,
                    'updated_at' => $now,
                ];

                if ($existing) {
                    DB::table('bom_code_structures')->where('id', $existing->id)->update($payload);
                } else {
                    DB::table('bom_code_structures')->insert(array_merge($payload, [
                        'level_code' => $st['level_code'],
                        'sub_assembly_code' => $st['sub_assembly_code'],
                        'created_at' => $now,
                    ]));
                }
            }
        });
    }

    public function down(): void
    {
        // Sinkronisasi data resmi bersifat idempoten & non-destruktif; tidak perlu rollback data konfigurasi.
    }
};

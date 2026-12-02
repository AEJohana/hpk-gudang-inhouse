<?php

use App\Models\Location;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('locations')) {
            return;
        }

        DB::transaction(function () {
            // 1. Renumber duplicate rack_codes (e.g., Zona 2 R1/R2/R5) so all rack_codes are globally unique
            $maxRackSeq = 0;
            foreach (Location::pluck('rack_code') as $code) {
                if (preg_match('/^R(\d+)$/i', (string) $code, $m)) {
                    $maxRackSeq = max($maxRackSeq, (int) $m[1]);
                }
            }

            $seenCodes = [];
            $racks = Location::where('rack_code', '!=', 'HOLDING')
                ->where('storage_type', 'rack')
                ->orderBy('zone_code')
                ->orderBy('id')
                ->get();

            foreach ($racks as $rack) {
                $upper = strtoupper((string) $rack->rack_code);
                if (isset($seenCodes[$upper])) {
                    $maxRackSeq++;
                    $newCode = "R{$maxRackSeq}";
                    $rack->update([
                        'rack_code' => $newCode,
                        'rack_number' => "Rak {$maxRackSeq}",
                        'description' => "Rak {$maxRackSeq} ({$rack->total_levels} Lantai × {$rack->slots_per_level} Slot)",
                    ]);
                    $seenCodes[strtoupper($newCode)] = true;
                } else {
                    $seenCodes[$upper] = true;
                }
            }

            // 2. Convert legacy 'pallet' (PLT) locations (except HOLDING) to 'floor' (Floor 1, Floor 2, ...)
            $floorSeq = 0;
            foreach (Location::where('rack_code', '!=', 'HOLDING')->where('storage_type', 'floor')->pluck('rack_code') as $fc) {
                if (preg_match('/^Floor\s*(\d+)$/i', (string) $fc, $m)) {
                    $floorSeq = max($floorSeq, (int) $m[1]);
                }
            }

            $pallets = Location::where('rack_code', '!=', 'HOLDING')
                ->where('storage_type', 'pallet')
                ->orderBy('zone_code')
                ->orderBy('id')
                ->get();

            foreach ($pallets as $pallet) {
                $floorSeq++;
                $floorName = "Floor {$floorSeq}";
                $pallet->update([
                    'storage_type' => 'floor',
                    'rack_code' => $floorName,
                    'rack_number' => $floorName,
                    'bin_level' => 'Floor',
                    'total_levels' => 1,
                    'slots_per_level' => 1,
                    'description' => $floorName,
                ]);
            }

            // 3. Normalize stock_balances.specific_location_code (remove zone prefix & sync renumbered racks)
            if (Schema::hasTable('stock_balances')) {
                $locationsById = Location::all()->keyBy('id');
                $balances = DB::table('stock_balances')
                    ->whereNotNull('location_id')
                    ->whereNotNull('specific_location_code')
                    ->where('specific_location_code', '!=', 'HOLDING-TRANSIT')
                    ->get(['id', 'location_id', 'shelf_level', 'slot_number', 'specific_location_code']);

                foreach ($balances as $sb) {
                    $loc = $locationsById->get($sb->location_id);
                    if (!$loc || strtoupper((string) $loc->rack_code) === 'HOLDING') {
                        continue;
                    }

                    $newSpecCode = $loc->formatSpecificCode($sb->shelf_level, $sb->slot_number);
                    if ($newSpecCode !== $sb->specific_location_code) {
                        DB::table('stock_balances')
                            ->where('id', $sb->id)
                            ->update(['specific_location_code' => $newSpecCode]);
                    }
                }
            }
        });

        Cache::forget('dashboard_kpi_metrics');
    }

    public function down(): void
    {
        // Non-destructive data normalization; no automatic rollback needed.
    }
};

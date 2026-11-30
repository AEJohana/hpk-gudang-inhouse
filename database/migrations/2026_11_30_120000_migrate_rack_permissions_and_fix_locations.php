<?php

use App\Models\Location;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\Zone;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Ganti permission Peta Gudang 2D dengan permission terpadu Gudang & Lokasi Rak
        if (Schema::hasTable('permissions') && Schema::hasTable('roles')) {
            app()[PermissionRegistrar::class]->forgetCachedPermissions();

            $newPerms = [
                'lokasi-rak.view',
                'lokasi-rak.create',
                'lokasi-rak.edit',
                'lokasi-rak.delete',
            ];

            foreach ($newPerms as $permName) {
                Permission::firstOrCreate(['name' => $permName, 'guard_name' => 'web']);
            }

            foreach (['admin_gudang', 'supervisor'] as $roleName) {
                $role = Role::where('name', $roleName)->where('guard_name', 'web')->first();
                if ($role) {
                    $role->givePermissionTo($newPerms);
                }
            }

            // Khusus Staff Gudang mendapat akses kelola lokasi rak sesuai ketentuan otoritas
            if (Schema::hasTable('users')) {
                $warehouseStaffUsers = User::where('role', 'staff')
                    ->where('work_area', 'gudang')
                    ->get();

                foreach ($warehouseStaffUsers as $staffUser) {
                    $staffUser->givePermissionTo($newPerms);
                }
            }

            Permission::whereIn('name', [
                'peta-gudang.view',
                'peta-gudang.create',
                'peta-gudang.edit',
            ])->delete();

            app()[PermissionRegistrar::class]->forgetCachedPermissions();
        }

        // 2. Rapikan gedung, relasi zona, dan batas lantai/slot pada data lokasi rak eksisting (tanpa ubah stok)
        if (Schema::hasTable('locations') && Schema::hasTable('warehouses') && Schema::hasTable('zones')) {
            $wh1 = Warehouse::where('code', 'WH-HPK-1')->first();
            $wh2 = Warehouse::where('code', 'WH-HPK-2')->first();
            $zone1 = $wh1 ? Zone::where('warehouse_id', $wh1->id)->where('code', '1')->first() : null;
            $zone2 = $wh2 ? Zone::where('warehouse_id', $wh2->id)->where('code', '2')->first() : null;

            if ($wh2 && $zone2) {
                Location::where('zone_code', '2')->update([
                    'warehouse_id' => $wh2->id,
                    'zone_id' => $zone2->id,
                    'zone_name' => $zone2->name,
                ]);
            }

            if ($wh1 && $zone1) {
                Location::where('zone_code', '1')
                    ->whereNull('zone_id')
                    ->update([
                        'warehouse_id' => $wh1->id,
                        'zone_id' => $zone1->id,
                    ]);
            }

            // Pastikan BOX-BIRU tetap tampil rapi sebagai Area 1 - Box Biru
            Location::where('rack_code', 'BOX-BIRU')
                ->where(function ($q) {
                    $q->whereNull('rack_number')->orWhere('rack_number', '');
                })
                ->update(['rack_number' => 'Box Biru (Container)']);

            // Sesuaikan total_levels & slots_per_level agar minimal mencakup posisi stok aktual
            if (Schema::hasTable('stock_balances')) {
                $balances = DB::table('stock_balances')
                    ->select('location_id', 'shelf_level', 'slot_number')
                    ->get();

                $maxByLocation = [];
                foreach ($balances as $sb) {
                    $lvl = (int) preg_replace('/\D+/', '', (string) $sb->shelf_level);
                    $slot = (int) preg_replace('/\D+/', '', (string) $sb->slot_number);
                    $locId = (int) $sb->location_id;

                    $maxByLocation[$locId]['level'] = max($maxByLocation[$locId]['level'] ?? 1, $lvl ?: 1);
                    $maxByLocation[$locId]['slot'] = max($maxByLocation[$locId]['slot'] ?? 1, $slot ?: 1);
                }

                foreach ($maxByLocation as $locId => $maxUsed) {
                    $loc = Location::find($locId);
                    if (!$loc || $loc->rack_code === 'HOLDING') {
                        continue;
                    }

                    $newLevels = max((int) ($loc->total_levels ?? 1), $maxUsed['level']);
                    $newSlots = max((int) ($loc->slots_per_level ?? 1), $maxUsed['slot']);

                    if ($newLevels !== (int) $loc->total_levels || $newSlots !== (int) $loc->slots_per_level) {
                        $updates = [
                            'total_levels' => $newLevels,
                            'slots_per_level' => $newSlots,
                        ];
                        if (!$loc->is_pallet && $newLevels > 1) {
                            $updates['bin_level'] = "Lantai 1-{$newLevels}";
                        }
                        $loc->update($updates);
                    }
                }
            }
        }
    }

    public function down(): void
    {
        // Non-destructive migration: do not delete operational data or permissions automatically.
    }
};

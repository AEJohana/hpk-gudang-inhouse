<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('roles')) {
            Role::firstOrCreate(['name' => 'kepala', 'guard_name' => 'web']);
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }

    public function down(): void
    {
        // Sengaja tidak menghapus role eksisting agar tidak memutus relasi akun operasional
    }
};

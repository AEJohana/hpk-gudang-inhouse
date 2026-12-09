<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ecrs')) {
            Schema::table('ecrs', function (Blueprint $table) {
                if (!Schema::hasColumn('ecrs', 'revision_code')) {
                    $table->string('revision_code', 20)->nullable()->after('ecr_number');
                }
                if (!Schema::hasColumn('ecrs', 'old_name')) {
                    $table->string('old_name')->nullable()->after('revision_type');
                }
                if (!Schema::hasColumn('ecrs', 'new_name')) {
                    $table->string('new_name')->nullable()->after('old_name');
                }
                if (!Schema::hasColumn('ecrs', 'old_dimensions')) {
                    $table->json('old_dimensions')->nullable()->after('new_name');
                }
                if (!Schema::hasColumn('ecrs', 'new_dimensions')) {
                    $table->json('new_dimensions')->nullable()->after('old_dimensions');
                }
                if (!Schema::hasColumn('ecrs', 'old_document_path')) {
                    $table->string('old_document_path')->nullable()->after('document_path');
                }
                if (!Schema::hasColumn('ecrs', 'apply_document_to_master')) {
                    $table->boolean('apply_document_to_master')->default(false)->after('old_document_path');
                }
                if (!Schema::hasColumn('ecrs', 'replacement_component_id')) {
                    $table->unsignedBigInteger('replacement_component_id')->nullable()->after('apply_document_to_master');
                }
                if (!Schema::hasColumn('ecrs', 'impact_snapshot')) {
                    $table->json('impact_snapshot')->nullable()->after('stock_policy');
                }
            });
        }

        if (Schema::hasTable('components')) {
            Schema::table('components', function (Blueprint $table) {
                if (!Schema::hasColumn('components', 'current_revision')) {
                    $table->string('current_revision', 20)->nullable()->after('specification');
                }
                if (!Schema::hasColumn('components', 'replaced_by_component_id')) {
                    $table->unsignedBigInteger('replaced_by_component_id')->nullable()->after('current_revision');
                }
            });
        }

        // Sinkronisasi RBAC non-destruktif (append-only) untuk izin default ECR
        if (Schema::hasTable('permissions') && Schema::hasTable('roles')) {
            $ecrView = Permission::firstOrCreate(['name' => 'ecr.view', 'guard_name' => 'web']);
            $ecrCreate = Permission::firstOrCreate(['name' => 'ecr.create', 'guard_name' => 'web']);
            $ecrApprove = Permission::firstOrCreate(['name' => 'ecr.approve', 'guard_name' => 'web']);

            if ($supervisorRole = Role::where('name', 'supervisor')->where('guard_name', 'web')->first()) {
                $supervisorRole->givePermissionTo([$ecrView, $ecrCreate, $ecrApprove]);
            }

            if ($adminRole = Role::where('name', 'admin_gudang')->where('guard_name', 'web')->first()) {
                $adminRole->givePermissionTo([$ecrView, $ecrCreate, $ecrApprove]);
            }

            if (Schema::hasTable('users')) {
                $staffGudangUsers = User::where('work_area', 'gudang')
                    ->whereHas('roles', fn ($q) => $q->where('name', 'staff'))
                    ->get();

                foreach ($staffGudangUsers as $user) {
                    $user->givePermissionTo([$ecrView, $ecrCreate, $ecrApprove]);
                }

                $operatorGudangUsers = User::where('work_area', 'gudang')
                    ->whereHas('roles', fn ($q) => $q->where('name', 'operator'))
                    ->get();

                foreach ($operatorGudangUsers as $user) {
                    $user->givePermissionTo([$ecrView, $ecrCreate]);
                }
            }

            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('ecrs')) {
            Schema::table('ecrs', function (Blueprint $table) {
                $cols = array_filter([
                    'revision_code',
                    'old_name',
                    'new_name',
                    'old_dimensions',
                    'new_dimensions',
                    'old_document_path',
                    'apply_document_to_master',
                    'replacement_component_id',
                    'impact_snapshot',
                ], fn ($col) => Schema::hasColumn('ecrs', $col));

                if (!empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }

        if (Schema::hasTable('components')) {
            Schema::table('components', function (Blueprint $table) {
                $cols = array_filter([
                    'current_revision',
                    'replaced_by_component_id',
                ], fn ($col) => Schema::hasColumn('components', $col));

                if (!empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }
    }
};

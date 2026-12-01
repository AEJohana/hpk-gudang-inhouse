<?php

namespace Tests\Unit;

use App\Models\Component;
use App\Models\StockBalance;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use OpenSpout\Reader\XLSX\Reader;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ComponentExportExcelTest extends TestCase
{
    protected User $admin;
    protected User $staffGudang;
    protected User $operatorNoExport;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('username')->nullable()->unique();
            $table->string('email')->nullable();
            $table->string('password');
            $table->string('role')->default('staff');
            $table->string('work_area')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('roles', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('name');
            $table->string('guard_name')->default('web');
            $table->timestamps();
        });

        Schema::create('permissions', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('name');
            $table->string('guard_name')->default('web');
            $table->timestamps();
        });

        Schema::create('model_has_roles', function (Blueprint $table) {
            $table->unsignedBigInteger('role_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
            $table->index(['model_id', 'model_type']);
        });

        Schema::create('model_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
            $table->index(['model_id', 'model_type']);
        });

        Schema::create('role_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->unsignedBigInteger('role_id');
        });

        Schema::create('components', function (Blueprint $table) {
            $table->id();
            $table->string('part_number')->unique();
            $table->string('name');
            $table->string('category')->nullable();
            $table->string('uom')->default('PCS');
            $table->text('specification')->nullable();
            $table->integer('minimum_stock')->nullable()->default(0);
            $table->unsignedBigInteger('default_location_id')->nullable();
            $table->boolean('is_active')->default(true);
            $table->string('source', 20)->default('master');
            $table->timestamps();
        });

        Schema::create('stock_balances', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('component_id');
            $table->unsignedBigInteger('location_id')->default(1);
            $table->decimal('quantity', 12, 2)->default(0);
            $table->timestamps();
        });

        $permView = Permission::create(['name' => 'master-komponen.view', 'guard_name' => 'web']);
        $permExport = Permission::create(['name' => 'master-komponen.export', 'guard_name' => 'web']);

        $adminRole = Role::create(['name' => 'admin_gudang', 'guard_name' => 'web']);
        $adminRole->givePermissionTo([$permView, $permExport]);

        $this->admin = User::create([
            'name' => 'Admin Gudang',
            'username' => 'admin_exp',
            'password' => bcrypt('secret'),
            'role' => 'admin_gudang',
            'work_area' => 'gudang',
        ]);
        $this->admin->assignRole($adminRole);

        $this->staffGudang = User::create([
            'name' => 'Staf Gudang',
            'username' => 'staff_exp',
            'password' => bcrypt('secret'),
            'role' => 'staff',
            'work_area' => 'gudang',
        ]);
        $this->staffGudang->givePermissionTo([$permView, $permExport]);

        $this->operatorNoExport = User::create([
            'name' => 'Operator Biasa',
            'username' => 'op_no_exp',
            'password' => bcrypt('secret'),
            'role' => 'operator',
            'work_area' => 'gudang',
        ]);
        $this->operatorNoExport->givePermissionTo($permView);
    }

    public function test_export_permission_enforced_and_xlsx_contains_three_exact_columns_without_wr_adhoc(): void
    {
        $c1 = Component::create([
            'part_number' => 'PART-M-01',
            'name' => 'Bracket Subframe',
            'category' => 'subframe',
            'source' => 'master',
        ]);
        StockBalance::create(['component_id' => $c1->id, 'location_id' => 1, 'quantity' => 25]);

        $c2 = Component::create([
            'part_number' => 'PART-M-02',
            'name' => 'Handle Assy',
            'category' => 'assy',
            'source' => 'master',
        ]);
        // c2 has 0 stock

        // Ad-hoc WR component must NEVER appear in export
        $cAdhoc = Component::create([
            'part_number' => 'NEW-20261201-WR99',
            'name' => 'Adhoc WR Part',
            'category' => 'subframe',
            'source' => 'wr_adhoc',
        ]);
        StockBalance::create(['component_id' => $cAdhoc->id, 'location_id' => 1, 'quantity' => 10]);

        // 1. Operator without master-komponen.export is forbidden (403)
        $this->actingAs($this->operatorNoExport)
            ->get('/components/export')
            ->assertStatus(403);

        // 2. Staff Gudang with master-komponen.export succeeds (200)
        $response = $this->actingAs($this->staffGudang)
            ->get('/components/export?scope=all');
        $response->assertStatus(200);

        $filePath = $response->getFile()->getPathname();
        $reader = new Reader();
        $reader->open($filePath);

        $rows = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = $row->toArray();
            }
        }
        $reader->close();

        // Header + 2 master components (wr_adhoc excluded)
        $this->assertCount(3, $rows);
        $this->assertSame(['Kode Komponen', 'Nama Komponen', 'Saldo Komponen'], $rows[0]);
        $this->assertSame(['PART-M-01', 'Bracket Subframe', 25], $rows[1]);
        $this->assertSame(['PART-M-02', 'Handle Assy', 0], $rows[2]);

        // 3. Custom filter: stock_condition=positive -> only PART-M-01
        $responseFiltered = $this->actingAs($this->admin)
            ->get('/components/export?scope=custom&category=subframe&stock_condition=positive');
        $responseFiltered->assertStatus(200);

        $reader2 = new Reader();
        $reader2->open($responseFiltered->getFile()->getPathname());
        $filteredRows = [];
        foreach ($reader2->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $filteredRows[] = $row->toArray();
            }
        }
        $reader2->close();

        $this->assertCount(2, $filteredRows);
        $this->assertSame(['PART-M-01', 'Bracket Subframe', 25], $filteredRows[1]);
    }
}

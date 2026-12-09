<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class MasterComponentImportModalTest extends TestCase
{
    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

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
            $table->primary(['permission_id', 'role_id']);
        });

        Schema::create('departments', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('name');
            $table->string('alias')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('username')->unique();
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->string('password');
            $table->string('work_area')->nullable();
            $table->string('department')->nullable();
            $table->unsignedBigInteger('department_id')->nullable();
            $table->boolean('can_access_all_departments')->default(false);
            $table->boolean('is_active')->default(true);
            $table->rememberToken();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('locations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('warehouse_id')->nullable();
            $table->unsignedBigInteger('zone_id')->nullable();
            $table->string('zone_code')->nullable();
            $table->string('rack_code')->nullable();
            $table->string('code')->nullable();
            $table->string('name')->nullable();
            $table->timestamps();
        });

        Schema::create('component_categories', function (Blueprint $table) {
            $table->id();
            $table->string('code')->nullable();
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('components', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('part_number')->nullable();
            $table->string('uom')->default('PCS');
            $table->string('category')->nullable();
            $table->unsignedBigInteger('component_category_id')->nullable();
            $table->string('specification')->nullable();
            $table->string('length_mm')->nullable();
            $table->string('width_or_diameter_mm')->nullable();
            $table->string('thickness_or_height_mm')->nullable();
            $table->decimal('minimum_stock', 12, 2)->default(0);
            $table->unsignedBigInteger('default_location_id')->nullable();
            $table->string('default_shelf_level')->nullable();
            $table->string('default_slot_number')->nullable();
            $table->string('image_path')->nullable();
            $table->boolean('is_active')->default(true);
            $table->string('source')->default('master');
            $table->timestamps();
        });

        Schema::create('stock_balances', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('component_id');
            $table->unsignedBigInteger('location_id')->nullable();
            $table->string('shelf_level')->nullable();
            $table->string('slot_number')->nullable();
            $table->decimal('quantity', 12, 2)->default(0);
            $table->timestamps();
        });

        $role = Role::create(['name' => 'admin_gudang', 'guard_name' => 'web']);
        foreach (['master-komponen.view', 'master-komponen.create', 'master-komponen.edit'] as $permName) {
            $perm = Permission::create(['name' => $permName, 'guard_name' => 'web']);
            $role->givePermissionTo($perm);
        }

        $dept = Department::create(['code' => '11', 'name' => 'Dept Gudang']);
        $this->admin = User::create([
            'name' => 'Admin Komponen',
            'username' => 'admin_comp_test',
            'password' => bcrypt('password'),
            'department_id' => $dept->id,
            'department' => $dept->name,
            'work_area' => 'gudang',
            'can_access_all_departments' => true,
            'is_active' => true,
        ]);
        $this->admin->assignRole($role);
    }

    public function test_import_modal_error_popup_and_steps_have_valid_alpine_dom_hierarchy(): void
    {
        $this->withoutExceptionHandling();

        $response = $this->actingAs($this->admin)->get(route('components.index'));
        $response->assertOk();

        $html = $response->getContent();

        $dom = new DOMDocument();
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8" ?>' . $html);
        libxml_clear_errors();

        $xpath = new DOMXPath($dom);

        $importRootNodes = $xpath->query("//div[@x-data='componentImportModal()']");
        $this->assertSame(1, $importRootNodes->length, 'Root x-data componentImportModal() harus ada tepat 1.');
        $importRoot = $importRootNodes->item(0);

        // 1. Pop-up error harus berada DI DALAM scope x-data="componentImportModal()"
        $errorPopupInside = $xpath->query(".//div[@x-show='errorPopup.show']", $importRoot);
        $this->assertSame(1, $errorPopupInside->length, 'Modal errorPopup.show harus berada di dalam scope componentImportModal().');

        $errorPopupGlobal = $xpath->query("//div[@x-show='errorPopup.show']");
        $this->assertSame(1, $errorPopupGlobal->length, 'Tidak boleh ada duplikasi modal errorPopup.show di luar scope.');

        $errorTitleInside = $xpath->query(".//h4[contains(@x-text, 'errorPopup.title')]", $importRoot);
        $errorMsgInside = $xpath->query(".//p[@x-text='errorPopup.message']", $importRoot);
        $this->assertSame(1, $errorTitleInside->length);
        $this->assertSame(1, $errorMsgInside->length);

        // 2. Step 1, Step 2, dan Step 3 harus sejajar (Step 3 TIDAK boleh berada di dalam Step 2)
        $step2Nodes = $xpath->query(".//div[@x-show='step === 2']", $importRoot);
        $step3Nodes = $xpath->query(".//div[@x-show='step === 3']", $importRoot);
        $this->assertSame(1, $step2Nodes->length);
        $this->assertSame(1, $step3Nodes->length);

        $step3NestedInStep2 = $xpath->query(".//div[@x-show='step === 3']", $step2Nodes->item(0));
        $this->assertSame(0, $step3NestedInStep2->length, 'Step 3 tidak boleh terjebak di dalam container Step 2.');
        $this->assertTrue(
            $step2Nodes->item(0)->parentNode->isSameNode($step3Nodes->item(0)->parentNode),
            'Step 2 dan Step 3 harus berada pada parent container (Modal Body) yang sama.'
        );
    }

    public function test_import_modal_partial_has_balanced_single_root_div(): void
    {
        $content = file_get_contents(resource_path('views/master_components/partials/import_modal.blade.php'));
        $lines = preg_split('/\R/', $content);

        $depth = 0;
        $minDepth = 0;
        $rootBlocks = 0;

        foreach ($lines as $line) {
            $opens = preg_match_all('/<div\b/i', $line);
            $closes = preg_match_all('/<\/div>/i', $line);

            if ($opens > 0 && $depth === 0) {
                $rootBlocks++;
            }

            $depth += ($opens - $closes);
            if ($depth < $minDepth) {
                $minDepth = $depth;
            }
        }

        $this->assertSame(0, $depth, 'Tag <div> pada import_modal.blade.php harus seimbang (depth = 0).');
        $this->assertSame(0, $minDepth, 'Tidak boleh ada penutup </div> berlebih di tengah file.');
        $this->assertSame(1, $rootBlocks, 'Partial import_modal.blade.php harus memiliki tepat 1 root <div> pembungkus x-data.');
    }
}

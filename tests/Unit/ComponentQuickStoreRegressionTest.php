<?php

namespace Tests\Unit;

use App\Http\Controllers\ComponentController;
use App\Models\User;
use App\Services\ComponentPhotoStorageService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class ComponentQuickStoreRegressionTest extends TestCase
{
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

        Schema::create('component_categories', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('name');
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('components', function (Blueprint $table) {
            $table->id();
            $table->string('part_number')->unique();
            $table->string('name');
            $table->string('category')->nullable();
            $table->unsignedBigInteger('component_category_id')->nullable();
            $table->string('uom')->default('Pcs');
            $table->string('length_mm', 100)->nullable();
            $table->string('width_or_diameter_mm', 100)->nullable();
            $table->string('thickness_or_height_mm', 100)->nullable();
            $table->text('specification')->nullable();
            $table->integer('minimum_stock')->nullable()->default(0);
            $table->integer('maximum_stock')->nullable();
            $table->unsignedBigInteger('default_location_id')->nullable();
            $table->string('image_path')->nullable();
            $table->string('qr_code_payload')->nullable();
            $table->boolean('is_active')->default(true);
            $table->string('source', 20)->default('master');
            $table->timestamps();
        });
    }

    public function test_quick_store_without_uom_and_with_unwritable_mirror_falls_back_gracefully(): void
    {
        Permission::create(['name' => 'work-request.create', 'guard_name' => 'web']);
        $user = User::create([
            'name' => 'Operator WR',
            'username' => 'op_wr',
            'email' => 'op_wr@example.com',
            'password' => bcrypt('password'),
            'role' => 'operator',
        ]);
        $user->givePermissionTo('work-request.create');
        $this->actingAs($user);

        $fallbackDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'hpk_fallback_' . uniqid();
        @mkdir($fallbackDir, 0775, true);

        $mockStorage = new class($fallbackDir) extends ComponentPhotoStorageService {
            public function __construct(private string $fallback) {}
            public function getMirrorDirectory(): string
            {
                return '/non_existent_unwritable_dir_' . uniqid();
            }
            public function getExternalDirectory(): string
            {
                return '';
            }
            public function getUncDirectory(): string
            {
                return '';
            }
            public function getFallbackStorageDirectory(): string
            {
                return $this->fallback;
            }
            public function isDirectoryWritable(?string $dir): bool
            {
                if ($dir && str_contains($dir, 'non_existent_unwritable_dir')) {
                    return false;
                }
                return parent::isDirectoryWritable($dir);
            }
        };

        $this->app->instance(ComponentPhotoStorageService::class, $mockStorage);

        $file = UploadedFile::fake()->create('drawing.pdf', 120, 'application/pdf');
        $request = Request::create('/api/components/quick-store', 'POST', [
            'name' => 'BRACKET CUSTOM WR',
            'category' => 'subframe',
            'length_mm' => '250',
            'width_or_diameter_mm' => '100',
            'thickness_or_height_mm' => '6',
            'specification' => 'SS400',
        ], [], [
            'image' => $file,
        ]);

        $controller = new ComponentController();
        $response = $controller->quickStore($request);

        $this->assertEquals(200, $response->getStatusCode());
        $data = $response->getData(true);
        $this->assertTrue($data['success']);
        $this->assertEquals('PCS', $data['component']['uom']);
        $this->assertDatabaseHas('components', [
            'name' => 'BRACKET CUSTOM WR',
            'source' => 'wr_adhoc',
            'uom' => 'PCS',
        ]);

        // Cleanup temp fallback dir
        array_map('unlink', glob($fallbackDir . DIRECTORY_SEPARATOR . '*'));
        @rmdir($fallbackDir);
    }

    public function test_new_wr_component_files_are_stored_in_new_komponen_wr_subdirectory(): void
    {
        $baseTemp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'hpk_ext_' . uniqid();
        $mirrorTemp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'hpk_mirror_' . uniqid();
        @mkdir($baseTemp, 0775, true);
        @mkdir($mirrorTemp, 0775, true);

        $service = new class($baseTemp, $mirrorTemp) extends ComponentPhotoStorageService {
            public function __construct(private string $ext, private string $mirror) {}
            public function getExternalDirectory(): string
            {
                return $this->ext;
            }
            public function getUncDirectory(): string
            {
                return '';
            }
            public function getMirrorDirectory(): string
            {
                return $this->mirror;
            }
        };

        $file = UploadedFile::fake()->create('wr_part.pdf', 50, 'application/pdf');
        $service->storeUploadedFile($file, 'NEW-20261201-WR01', isNewWr: true);
        $this->assertFileExists($baseTemp . DIRECTORY_SEPARATOR . 'NewKomponenWR' . DIRECTORY_SEPARATOR . 'NEW-20261201-WR01.pdf');

        $service->storeBinary('binary-jpg-data', 'NEW-20261201-WR02', 'jpg', isNewWr: true);
        $this->assertFileExists($baseTemp . DIRECTORY_SEPARATOR . 'NewKomponenWR' . DIRECTORY_SEPARATOR . 'NEW-20261201-WR02.jpg');

        // Cleanup
        @unlink($baseTemp . DIRECTORY_SEPARATOR . 'NewKomponenWR' . DIRECTORY_SEPARATOR . 'NEW-20261201-WR01.pdf');
        @unlink($baseTemp . DIRECTORY_SEPARATOR . 'NewKomponenWR' . DIRECTORY_SEPARATOR . 'NEW-20261201-WR02.jpg');
        @rmdir($baseTemp . DIRECTORY_SEPARATOR . 'NewKomponenWR');
        @rmdir($baseTemp);
        array_map('unlink', glob($mirrorTemp . DIRECTORY_SEPARATOR . '*'));
        @rmdir($mirrorTemp);
    }
}

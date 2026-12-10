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

    public function test_quick_store_returns_clear_indonesian_error_when_php_upload_fails_with_ini_size(): void
    {
        Permission::create(['name' => 'work-request.create', 'guard_name' => 'web']);
        $user = User::create([
            'name' => 'Operator WR Upload',
            'username' => 'op_wr_upload_err',
            'email' => 'op_wr_upload_err@example.com',
            'password' => bcrypt('password'),
            'role' => 'operator',
        ]);
        $user->givePermissionTo('work-request.create');
        $this->actingAs($user);

        $tmpFile = tempnam(sys_get_temp_dir(), 'cg_ini_err_');
        file_put_contents($tmpFile, 'fake-image-content');

        try {
            // Simulasi UPLOAD_ERR_INI_SIZE (error code 1) persis seperti saat foto > upload_max_filesize di PHP-FPM
            $failedUpload = new \Symfony\Component\HttpFoundation\File\UploadedFile(
                $tmpFile,
                'kamera_besar.jpg',
                'image/jpeg',
                UPLOAD_ERR_INI_SIZE,
                false
            );

            $request = Request::create('/api/components/quick-store', 'POST', [
                'name' => 'PLAT BESAR TEST',
            ], [], [
                'image' => $failedUpload,
            ]);

            $controller = new ComponentController();
            $response = $controller->quickStore($request);

            $this->assertEquals(422, $response->getStatusCode());
            $data = $response->getData(true);
            $this->assertFalse($data['success']);
            $this->assertStringContainsString('melebihi batas upload PHP server', $data['message']);
            $this->assertStringNotContainsString('The image failed to upload', $data['message']);
            $this->assertDatabaseMissing('components', ['name' => 'PLAT BESAR TEST']);
        } finally {
            @unlink($tmpFile);
        }
    }

    public function test_quick_store_returns_error_when_all_photo_storages_unwritable(): void
    {
        Permission::create(['name' => 'work-request.create', 'guard_name' => 'web']);
        $user = User::create([
            'name' => 'Operator WR NoWrite',
            'username' => 'op_wr_nowrite',
            'email' => 'op_wr_nowrite@example.com',
            'password' => bcrypt('password'),
            'role' => 'operator',
        ]);
        $user->givePermissionTo('work-request.create');
        $this->actingAs($user);

        $mockStorage = new class extends ComponentPhotoStorageService {
            public function storeUploadedFile(UploadedFile $file, string $partNumber, bool $isNewWr = false): ?string
            {
                return null;
            }
        };
        $this->app->instance(ComponentPhotoStorageService::class, $mockStorage);

        $file = UploadedFile::fake()->create('gambar_part.jpg', 100, 'image/jpeg');
        $request = Request::create('/api/components/quick-store', 'POST', [
            'name' => 'PART GAGAL SIMPAN FOTO',
        ], [], [
            'image' => $file,
        ]);

        $controller = new ComponentController();
        $response = $controller->quickStore($request);

        $this->assertEquals(500, $response->getStatusCode());
        $data = $response->getData(true);
        $this->assertFalse($data['success']);
        $this->assertStringContainsString('Gagal menyimpan file foto/PDF', $data['message']);
        $this->assertDatabaseMissing('components', ['name' => 'PART GAGAL SIMPAN FOTO']);
    }

    public function test_find_local_photo_resolves_fallback_storage_even_without_public_mirror(): void
    {
        $fallbackDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'hpk_fb_direct_' . uniqid();
        @mkdir($fallbackDir, 0775, true);
        $filePath = $fallbackDir . DIRECTORY_SEPARATOR . 'NEW-20261210-TEST.jpg';
        file_put_contents($filePath, str_repeat('A', 200));

        try {
            $service = new class($fallbackDir) extends ComponentPhotoStorageService {
                public function __construct(private string $fb) {}
                public function getExternalDirectory(): string { return ''; }
                public function getUncDirectory(): string { return ''; }
                public function getMirrorDirectory(): string { return '/nonexistent_mirror_' . uniqid(); }
                public function getFallbackStorageDirectory(): string { return $this->fb; }
                // Simulasikan dir_index cache basi (kosong) agar Prioritas 3 direct lookup diuji secara langsung
                public function getDirectoryIndex(string $dir): array { return []; }
            };

            $resolved = $service->findLocalPhoto('NEW-20261210-TEST', 'uploads/components/NEW-20261210-TEST.jpg');
            $this->assertNotNull($resolved);
            $this->assertEquals(realpath($filePath), realpath($resolved));
        } finally {
            @unlink($filePath);
            @rmdir($fallbackDir);
        }
    }

    public function test_external_directory_auto_resolves_komonpen_sibling_when_configured_path_missing(): void
    {
        $base = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'hpk_nas_mount_' . uniqid();
        $actualDir = $base . DIRECTORY_SEPARATOR . 'Komonpen Gudang In House';
        $typoConfiguredDir = $base . DIRECTORY_SEPARATOR . 'Gudang Komponen In House';
        @mkdir($actualDir, 0775, true);

        $previousConfig = config('services.components.photo_dir');
        config(['services.components.photo_dir' => $typoConfiguredDir]);
        ComponentPhotoStorageService::clearDirectoryIndexCache();

        try {
            $service = new ComponentPhotoStorageService();
            $this->assertSame($actualDir, $service->getExternalDirectory());
        } finally {
            config(['services.components.photo_dir' => $previousConfig]);
            ComponentPhotoStorageService::clearDirectoryIndexCache();
            @rmdir($actualDir);
            @rmdir($base);
        }
    }
}

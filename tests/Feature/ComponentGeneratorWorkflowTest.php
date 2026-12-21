<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\ComponentGeneratorController;
use App\Models\BomCodeMaster;
use App\Models\Component;
use App\Models\ComponentCategory;
use App\Models\ComponentGeneratorBatch;
use App\Models\ComponentGeneratorItem;
use App\Models\Department;
use App\Models\GeneratorUnitType;
use App\Models\Location;
use App\Models\StockBalance;
use App\Models\SubAssemblyType;
use App\Models\User;
use App\Services\ComponentPhotoStorageService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ComponentGeneratorWorkflowTest extends TestCase
{
    protected User $admin;
    protected User $normalUser;
    protected array $cleanupFiles = [];

    protected function tearDown(): void
    {
        foreach ($this->cleanupFiles as $filePath) {
            if (is_file($filePath)) {
                @unlink($filePath);
            }
        }
        $this->cleanupFiles = [];

        parent::tearDown();
    }

    protected function makeTestPng(string $name = 'part.png'): UploadedFile
    {
        $dummyPng = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
        $tmp = tempnam(sys_get_temp_dir(), 'cg_test_');
        $path = $tmp . '.png';
        @rename($tmp, $path);
        file_put_contents($path, $dummyPng);
        $this->cleanupFiles[] = $path;

        return new UploadedFile($path, $name, 'image/png', null, true);
    }

    protected function installIsolatedPhotoStorage(): ComponentPhotoStorageService
    {
        $cleanupRef = &$this->cleanupFiles;
        $fakeStorage = new class($cleanupRef) extends ComponentPhotoStorageService {
            public array $promotedParts = [];
            private array $filesRef;

            public function __construct(array &$filesRef)
            {
                $this->filesRef = &$filesRef;
            }

            public function storeUploadedFile(UploadedFile $file, string $partNumber, bool $isNewWr = false): ?string
            {
                $this->promotedParts[] = $partNumber;
                $cleanPn = $this->sanitizePartNumber($partNumber);
                $ext = strtolower($file->getClientOriginalExtension() ?: 'png');
                $dir = public_path('uploads/components');
                if (!is_dir($dir)) {
                    @mkdir($dir, 0775, true);
                }
                $fileName = "{$cleanPn}.{$ext}";
                $file->move($dir, $fileName);
                $this->filesRef[] = $dir . DIRECTORY_SEPARATOR . $fileName;

                return "uploads/components/{$fileName}";
            }
        };
        $this->app->instance(ComponentPhotoStorageService::class, $fakeStorage);

        return $fakeStorage;
    }

    protected function trackBatchStagingFiles(ComponentGeneratorBatch $batch): void
    {
        $batch->load('items');
        foreach ($batch->items as $it) {
            if (!empty($it->photo_path)) {
                $this->cleanupFiles[] = public_path($it->photo_path);
            }
        }
    }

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
            $table->string('signature_path')->nullable();
            $table->boolean('is_active')->default(true);
            $table->rememberToken();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('locations', function (Blueprint $table) {
            $table->id();
            $table->string('zone_code')->nullable();
            $table->string('zone_name')->nullable();
            $table->string('rack_code')->nullable();
            $table->string('rack_number')->nullable();
            $table->string('code')->nullable();
            $table->string('name')->nullable();
            $table->string('storage_type')->default('rack');
            $table->integer('total_levels')->default(3);
            $table->integer('slots_per_level')->default(5);
            $table->timestamps();
        });

        Schema::create('component_categories', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('name');
            $table->text('description')->nullable();
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->integer('order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->boolean('has_expiry')->default(false);
            $table->integer('default_min_stock')->default(0);
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('sub_assembly_types', function (Blueprint $table) {
            $table->id();
            $table->string('code', 80)->unique();
            $table->string('name', 120);
            $table->string('description', 255)->nullable();
            $table->integer('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('generator_unit_types', function (Blueprint $table) {
            $table->id();
            $table->string('code', 80)->unique();
            $table->string('name', 120);
            $table->string('description', 255)->nullable();
            $table->integer('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('components', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('part_number')->nullable()->unique();
            $table->string('uom')->default('PCS');
            $table->string('category')->nullable();
            $table->string('sub_assembly_type', 120)->nullable();
            $table->string('unit_type', 120)->nullable();
            $table->unsignedBigInteger('component_category_id')->nullable();
            $table->text('specification')->nullable();
            $table->string('current_revision', 20)->nullable();
            $table->unsignedBigInteger('replaced_by_component_id')->nullable();
            $table->string('length_mm')->nullable();
            $table->string('width_or_diameter_mm')->nullable();
            $table->string('thickness_or_height_mm')->nullable();
            $table->integer('minimum_stock')->default(0);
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

        Schema::create('component_generator_batches', function (Blueprint $table) {
            $table->id();
            $table->string('batch_number', 50)->unique();
            $table->string('title');
            $table->text('notes')->nullable();
            $table->string('status', 40)->default('submitted');
            $table->unsignedBigInteger('requested_by');
            $table->unsignedBigInteger('engineering_checked_by')->nullable();
            $table->timestamp('engineering_checked_at')->nullable();
            $table->unsignedBigInteger('head_approved_by')->nullable();
            $table->timestamp('head_approved_at')->nullable();
            $table->text('head_summary_notes')->nullable();
            $table->timestamps();
        });

        Schema::create('component_generator_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('batch_id');
            $table->string('requested_name');
            $table->string('material_type', 120);
            $table->string('length_mm', 100)->nullable();
            $table->string('width_or_diameter_mm', 100)->nullable();
            $table->string('thickness_or_height_mm', 100)->nullable();
            $table->text('requester_notes')->nullable();
            $table->string('generated_code', 100)->unique();
            $table->string('final_code', 100)->nullable();
            $table->string('final_name')->nullable();
            $table->string('photo_path')->nullable();
            $table->unsignedBigInteger('duplicate_reference_component_id')->nullable();
            $table->text('engineering_notes')->nullable();
            $table->text('head_approval_notes')->nullable();
            $table->string('category', 100)->nullable();
            $table->string('sub_assembly_type', 120)->nullable();
            $table->string('unit_type', 120)->nullable();
            $table->string('uom', 30)->nullable();
            $table->integer('minimum_stock')->nullable();
            $table->unsignedBigInteger('default_location_id')->nullable();
            $table->string('default_shelf_level', 15)->nullable();
            $table->string('default_slot_number', 15)->nullable();
            $table->text('warehouse_notes')->nullable();
            $table->unsignedBigInteger('finalized_by')->nullable();
            $table->timestamp('finalized_at')->nullable();
            $table->unsignedBigInteger('registered_component_id')->nullable();
            $table->string('item_status', 40)->default('pending_engineering');
            $table->timestamps();
        });

        Schema::create('activity_log', function (Blueprint $table) {
            $table->id();
            $table->string('log_name')->nullable();
            $table->text('description');
            $table->nullableMorphs('subject');
            $table->string('event')->nullable();
            $table->nullableMorphs('causer');
            $table->json('properties')->nullable();
            $table->uuid('batch_uuid')->nullable();
            $table->timestamps();
        });

        $perms = [
            'master-komponen.view',
            'generator-komponen.view',
            'generator-komponen.create',
            'generator-komponen.verify',
            'generator-komponen.approve',
            'generator-komponen.finalize',
        ];
        foreach ($perms as $p) {
            Permission::create(['name' => $p, 'guard_name' => 'web']);
        }

        $roleAdmin = Role::create(['name' => 'admin_gudang', 'guard_name' => 'web']);
        $roleAdmin->syncPermissions($perms);

        $roleStaff = Role::create(['name' => 'staff', 'guard_name' => 'web']);

        $dept = Department::create(['code' => '11', 'name' => 'Dept Gudang']);

        $this->admin = User::create([
            'name' => 'Admin Demo',
            'username' => 'admin_demo_cg',
            'password' => bcrypt('password'),
            'department_id' => $dept->id,
            'department' => $dept->name,
            'work_area' => 'semua',
            'can_access_all_departments' => true,
            'is_active' => true,
        ]);
        $this->admin->assignRole($roleAdmin);

        $this->normalUser = User::create([
            'name' => 'Staff Tanpa Izin Demo',
            'username' => 'staff_no_cg',
            'password' => bcrypt('password'),
            'department_id' => $dept->id,
            'department' => $dept->name,
            'work_area' => 'gudang',
            'is_active' => true,
        ]);
        $this->normalUser->assignRole($roleStaff);

        foreach ([
            ['code' => 'subframe', 'name' => 'Subframe', 'order' => 1],
            ['code' => 'assy', 'name' => 'Assy', 'order' => 2],
            ['code' => 'accessories', 'name' => 'Aksesoris', 'order' => 3],
            ['code' => 'pto', 'name' => 'PTO', 'order' => 4],
            ['code' => 'potong_chassis', 'name' => 'Potong Chassis', 'order' => 5],
            ['code' => 'spo', 'name' => 'SPO', 'order' => 6],
        ] as $cat) {
            ComponentCategory::create($cat + ['is_active' => true]);
        }

        foreach ([
            ['code' => 'main_frame', 'name' => 'Main Frame', 'sort_order' => 10],
            ['code' => 'subframe', 'name' => 'Subframe', 'sort_order' => 20],
            ['code' => 'dump_body', 'name' => 'Dump Body / Bak', 'sort_order' => 30],
            ['code' => 'hidrolik_hoist', 'name' => 'Hidrolik & Hoist', 'sort_order' => 40],
        ] as $sa) {
            SubAssemblyType::create($sa + ['is_active' => true]);
        }

        foreach ([
            ['code' => 'dump_truck', 'name' => 'Dump Truck', 'sort_order' => 10],
            ['code' => 'box_wingbox', 'name' => 'Box / Wingbox', 'sort_order' => 20],
            ['code' => 'trailer_flatbed', 'name' => 'Trailer / Flatbed', 'sort_order' => 30],
            ['code' => 'umum_universal', 'name' => 'Umum / Universal', 'sort_order' => 60],
        ] as $ut) {
            GeneratorUnitType::create($ut + ['is_active' => true]);
        }

        // Jalankan migrasi BoM Single Source of Truth (EPC-FO-018 Rev 0.3)
        $bomMigration = require database_path('migrations/2026_12_21_100000_create_bom_code_configuration_tables.php');
        $bomMigration->up();
    }

    public function test_demo_mode_rbac_defaults_only_to_admin_and_blocks_unauthorized_users(): void
    {
        // User tanpa izin generator-komponen.view diblokir 403
        $this->actingAs($this->normalUser)
            ->get(route('component-generators.index'))
            ->assertStatus(403);

        // Admin dapat membuka halaman index & create
        $this->actingAs($this->admin)
            ->get(route('component-generators.index'))
            ->assertStatus(200)
            ->assertSee('Generator Komponen')
            ->assertSee('Demo');

        // Pastikan preset default di UserController mengecualikan generator-komponen.* dari supervisor, staff, operator
        $controller = new class extends UserController {
            public function exposePresets(): array
            {
                return $this->getPermissionPresets();
            }
        };
        $presets = $controller->exposePresets();

        $this->assertContains('generator-komponen.view', $presets['admin_gudang']);
        $this->assertNotContains('generator-komponen.view', $presets['supervisor']);
        $this->assertNotContains('generator-komponen.create', $presets['staff']['gudang']);
        $this->assertNotContains('generator-komponen.create', $presets['operator']['gudang']);

        // Default preset Engineering: Staff -> verify (eliminasi/cross-check), Kepala -> approve
        $this->assertContains('generator-komponen.view', $presets['staff']['engineering']);
        $this->assertContains('generator-komponen.verify', $presets['staff']['engineering']);
        $this->assertNotContains('generator-komponen.approve', $presets['staff']['engineering']);

        $this->assertContains('generator-komponen.view', $presets['kepala']['engineering']);
        $this->assertContains('generator-komponen.approve', $presets['kepala']['engineering']);
        $this->assertNotContains('generator-komponen.verify', $presets['kepala']['engineering']);

        // Admin dapat membuat akun Staff Engineering & Kepala Engineering lewat Manajemen User
        $this->actingAs($this->admin)->post(route('admin.users.store'), [
            'name' => 'Andi Staff Eng',
            'username' => 'andi_eng_staff',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'role' => 'staff',
            'work_area' => 'engineering',
            'is_active' => 1,
            'permissions' => ['master-komponen.view', 'generator-komponen.view', 'generator-komponen.verify'],
        ])->assertRedirect(route('admin.users.index'));

        $this->actingAs($this->admin)->post(route('admin.users.store'), [
            'name' => 'Budi Kepala Eng',
            'username' => 'budi_eng_kepala',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'role' => 'kepala',
            'work_area' => 'engineering',
            'is_active' => 1,
            'permissions' => ['master-komponen.view', 'generator-komponen.view', 'generator-komponen.approve'],
        ])->assertRedirect(route('admin.users.index'));

        $staffEng = User::where('username', 'andi_eng_staff')->firstOrFail();
        $kepalaEng = User::where('username', 'budi_eng_kepala')->firstOrFail();

        $this->assertSame('engineering', $staffEng->work_area);
        $this->assertSame('Engineering', $staffEng->work_area_label);
        $this->assertSame('Staff Engineering', $staffEng->role_badge);
        $this->assertTrue($staffEng->can('generator-komponen.verify'));
        $this->assertFalse($staffEng->can('generator-komponen.approve'));

        $this->assertSame('engineering', $kepalaEng->work_area);
        $this->assertSame('Engineering', $kepalaEng->work_area_label);
        $this->assertSame('Kepala Engineering', $kepalaEng->role_badge);
        $this->assertTrue($kepalaEng->can('generator-komponen.approve'));
        $this->assertFalse($kepalaEng->can('generator-komponen.verify'));

        // Role kepala ditolak jika work_area bukan engineering
        $this->actingAs($this->admin)->post(route('admin.users.store'), [
            'name' => 'Invalid Kepala Gudang',
            'username' => 'invalid_kepala_gudang',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'role' => 'kepala',
            'work_area' => 'gudang',
            'is_active' => 1,
        ])->assertSessionHasErrors('work_area');

        // UI Tambah User menyembunyikan role Kepala kecuali saat workArea === 'engineering'
        $this->actingAs($this->admin)
            ->get(route('admin.users.create'))
            ->assertStatus(200)
            ->assertSee("x-show=\"workArea === 'engineering'\"", false);
    }

    public function test_full_4_stage_multi_component_generator_workflow_to_master_component(): void
    {
        $this->installIsolatedPhotoStorage();

        $rack = Location::create([
            'zone_code' => '1',
            'rack_code' => 'R1',
            'rack_number' => 'Rak 1',
            'code' => '1-R1',
        ]);

        $existingPart = Component::create([
            'part_number' => 'EXISTING-PIN-01',
            'name' => 'Pin Engsel Dump Existing',
            'uom' => 'Pcs',
            'source' => 'master',
            'is_active' => true,
        ]);

        // TAHAP 1: Pengajuan Multi-Komponen (3 komponen dalam 1 batch, tanpa input title manual -> auto-title)
        $storeRes = $this->actingAs($this->admin)->post(route('component-generators.store'), [
            'items' => [
                [
                    'requested_name' => 'Bracket Dudukan Silinder',
                    'category' => 'subframe',
                    'sub_assembly_type' => 'Hidrolik & Hoist',
                    'unit_type' => 'Dump Truck',
                    'material_type' => 'Plat Baja SS400',
                    'length_mm' => '300',
                    'width_or_diameter_mm' => '150',
                    'thickness_or_height_mm' => '10',
                    'requester_notes' => 'Dipakai 2 pcs per unit',
                    'photo' => $this->makeTestPng('brk.png'),
                ],
                [
                    'requested_name' => 'Pin Engsel Dump Existing',
                    'category' => 'accessories',
                    'sub_assembly_type' => 'Dump Body / Bak',
                    'unit_type' => 'Dump Truck',
                    'material_type' => 'As Bulat S45C',
                    'length_mm' => '120',
                    'width_or_diameter_mm' => '⌀ 32',
                    'thickness_or_height_mm' => 'PEJAL',
                    'photo' => $this->makeTestPng('pin.png'),
                ],
                [
                    'requested_name' => 'Plat Penguat Samping',
                    'category' => 'subframe',
                    'sub_assembly_type' => 'Main Frame',
                    'unit_type' => 'Umum / Universal',
                    'material_type' => 'Plat Baja ST37',
                    'length_mm' => '800',
                    'width_or_diameter_mm' => '200',
                    'thickness_or_height_mm' => '6',
                    'photo' => $this->makeTestPng('plat.png'),
                ],
            ],
        ]);

        $batch = ComponentGeneratorBatch::with('items')->firstOrFail();
        $this->trackBatchStagingFiles($batch);
        $storeRes->assertRedirect(route('component-generators.show', $batch));
        $this->assertSame('CG-' . date('Ym') . '-001', $batch->batch_number);
        $this->assertSame('Bracket Dudukan Silinder (+2 komponen lainnya)', $batch->title);
        $this->assertSame('submitted', $batch->status);
        $this->assertCount(3, $batch->items);

        [$item1, $item2, $item3] = $batch->items->all();
        $this->assertSame('subframe', $item1->category);
        $this->assertSame('Hidrolik & Hoist', $item1->sub_assembly_type);
        $this->assertSame('GEN-' . date('Ym') . '-001', $item1->generated_code);
        $this->assertSame('GEN-' . date('Ym') . '-002', $item2->generated_code);
        $this->assertSame('GEN-' . date('Ym') . '-003', $item3->generated_code);

        // Tidak boleh kirim ke Ka. Engineering selama masih ada item pending_engineering
        $this->actingAs($this->admin)
            ->post(route('component-generators.submit-to-head', $batch))
            ->assertSessionHas('error');

        // TAHAP 2: Verifikasi & Eliminasi Engineering
        // Item 1: Lolos Verifikasi dengan kode final baru
        $this->actingAs($this->admin)->post(route('component-generators.verify-item', [$batch, $item1]), [
            'action' => 'verify',
            'final_code' => 'HPK-BRK-10T-01',
            'final_name' => 'Bracket Dudukan Silinder Dump 10T',
            'material_type' => 'Plat Baja SS400',
            'length_mm' => '300',
            'width_or_diameter_mm' => '150',
            'thickness_or_height_mm' => '10',
            'engineering_notes' => 'Sudah dicek di ERP, kode belum dipakai',
        ])->assertRedirect(route('component-generators.show', $batch));

        // Item 2: Eliminasi (Sudah Ada di DB/ERP)
        $this->actingAs($this->admin)->post(route('component-generators.verify-item', [$batch, $item2]), [
            'action' => 'eliminate',
            'duplicate_reference_component_id' => $existingPart->id,
            'engineering_notes' => 'Sudah ada di Master dengan kode EXISTING-PIN-01, tinggal gunakan part lama.',
        ])->assertRedirect(route('component-generators.show', $batch));

        // Item 3: Lolos Verifikasi Engineering
        $this->actingAs($this->admin)->post(route('component-generators.verify-item', [$batch, $item3]), [
            'action' => 'verify',
            'final_code' => 'HPK-PLT-10T-02',
            'final_name' => 'Plat Penguat Samping 10T',
            'material_type' => 'Plat Baja ST37',
            'length_mm' => '800',
            'width_or_diameter_mm' => '200',
            'thickness_or_height_mm' => '6',
        ])->assertRedirect(route('component-generators.show', $batch));

        // Kirim ke Approval Kepala Engineering
        $this->actingAs($this->admin)
            ->post(route('component-generators.submit-to-head', $batch))
            ->assertRedirect(route('component-generators.show', $batch));

        $batch->refresh();
        $this->assertSame('pending_head_approval', $batch->status);

        // TAHAP 3: Approval Kepala Engineering (Item 1 Setujui, Item 3 Tolak + Alasan)
        $this->actingAs($this->admin)->post(route('component-generators.head-decision', $batch), [
            'head_summary_notes' => 'Setujui bracket, plat penguat ditunda',
            'decisions' => [
                $item1->id => ['decision' => 'approve', 'notes' => 'Sesuai standar gambar'],
                $item3->id => ['decision' => 'reject', 'notes' => 'Desain masih akan direvisi'],
            ],
        ])->assertRedirect(route('component-generators.show', $batch));

        $batch->refresh();
        $item1->refresh();
        $item2->refresh();
        $item3->refresh();
        $this->assertSame('approved_engineering', $batch->status);
        $this->assertSame('approved_head', $item1->item_status);
        $this->assertSame('eliminated_duplicate', $item2->item_status);
        $this->assertSame('rejected_head', $item3->item_status);

        // Pastikan BELUM masuk ke Master Komponen sebelum Staff Gudang finalisasi!
        $this->assertDatabaseMissing('components', ['part_number' => 'HPK-BRK-10T-01']);

        // TAHAP 4: Finalisasi Staff Gudang -> Masuk Master Komponen
        $this->actingAs($this->admin)->post(route('component-generators.finalize-item', [$batch, $item1]), [
            'category' => 'subframe',
            'uom' => 'Pcs',
            'minimum_stock' => 15,
            'default_location_id' => $rack->id,
            'default_shelf_level' => '2',
            'default_slot_number' => '5',
            'warehouse_notes' => 'Simpan dekat area pengelasan',
        ])->assertRedirect(route('component-generators.show', $batch));

        $batch->refresh();
        $item1->refresh();
        $this->assertSame('completed', $batch->status);
        $this->assertSame('registered', $item1->item_status);
        $this->assertNotNull($item1->registered_component_id);

        $registered = Component::findOrFail($item1->registered_component_id);
        $this->assertSame('HPK-BRK-10T-01', $registered->part_number);
        $this->assertSame('Bracket Dudukan Silinder Dump 10T', $registered->name);
        $this->assertSame('master', $registered->source);
        $this->assertTrue($registered->is_active);
        $this->assertSame('subframe', $registered->category);
        $this->assertSame('Hidrolik & Hoist', $registered->sub_assembly_type);
        $this->assertSame('Dump Truck', $registered->unit_type);
        $this->assertNotNull($registered->component_category_id);
        $this->assertSame(15, $registered->minimum_stock);
        $this->assertSame('L2', $registered->default_shelf_level);
        $this->assertSame('05', $registered->default_slot_number);

        // Live filter _live=1 bekerja di halaman index
        $liveRes = $this->actingAs($this->admin)->get(route('component-generators.index', [
            '_live' => 1,
            'status' => 'completed',
            'search' => 'HPK-BRK-10T-01',
        ]));
        $liveRes->assertStatus(200);
        $liveRes->assertDontSee('<!DOCTYPE html>', false);
        $liveRes->assertSee($batch->batch_number);

        // Audit log tercatat
        $this->assertGreaterThanOrEqual(5, DB::table('activity_log')->where('log_name', 'generator_komponen')->count());
    }

    public function test_staging_photos_cleanup_on_head_decision_and_master_finalization(): void
    {
        $createdMasterFiles = [];
        $createdStagingFiles = [];

        // Isolasi ComponentPhotoStorageService agar test tidak pernah menyentuh NAS produksi (Drive Z:)
        $fakeStorage = new class($createdMasterFiles) extends ComponentPhotoStorageService {
            public array $promotedParts = [];
            private array $masterFilesRef;

            public function __construct(array &$masterFilesRef)
            {
                $this->masterFilesRef = &$masterFilesRef;
            }

            public function storeUploadedFile(UploadedFile $file, string $partNumber, bool $isNewWr = false): ?string
            {
                $this->promotedParts[] = $partNumber;
                $cleanPn = $this->sanitizePartNumber($partNumber);
                $ext = strtolower($file->getClientOriginalExtension() ?: 'png');
                $dir = public_path('uploads/components');
                if (!is_dir($dir)) {
                    @mkdir($dir, 0775, true);
                }
                $fileName = "{$cleanPn}.{$ext}";
                $file->move($dir, $fileName);
                $this->masterFilesRef[] = $dir . DIRECTORY_SEPARATOR . $fileName;

                return "uploads/components/{$fileName}";
            }
        };
        $this->app->instance(ComponentPhotoStorageService::class, $fakeStorage);

        $dummyPng = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');

        try {
            $makeUpload = function (string $name) use ($dummyPng): UploadedFile {
                $tmp = tempnam(sys_get_temp_dir(), 'cg_test_');
                $path = $tmp . '.png';
                @rename($tmp, $path);
                file_put_contents($path, $dummyPng);

                return new UploadedFile($path, $name, 'image/png', null, true);
            };

            // Tahap 1: Submit 3 item masing-masing dengan foto staging & seluruh kolom wajib
            $this->actingAs($this->admin)->post(route('component-generators.store'), [
                'items' => [
                    [
                        'requested_name' => 'Part Lolos Master',
                        'category' => 'subframe',
                        'sub_assembly_type' => 'Subframe',
                        'unit_type' => 'Dump Truck',
                        'material_type' => 'Plat Baja SS400',
                        'length_mm' => '500',
                        'width_or_diameter_mm' => '100',
                        'thickness_or_height_mm' => '8',
                        'photo' => $makeUpload('lolos.png'),
                    ],
                    [
                        'requested_name' => 'Part Duplikat Eliminasi',
                        'category' => 'subframe',
                        'sub_assembly_type' => 'Main Frame',
                        'unit_type' => 'Dump Truck',
                        'material_type' => 'Plat Baja SS400',
                        'length_mm' => '400',
                        'width_or_diameter_mm' => '80',
                        'thickness_or_height_mm' => '6',
                        'photo' => $makeUpload('eliminasi.png'),
                    ],
                    [
                        'requested_name' => 'Part Ditolak Ka Eng',
                        'category' => 'assy',
                        'sub_assembly_type' => 'Dump Body / Bak',
                        'unit_type' => 'Box / Wingbox',
                        'material_type' => 'Plat Baja ST37',
                        'length_mm' => '300',
                        'width_or_diameter_mm' => '60',
                        'thickness_or_height_mm' => '5',
                        'photo' => $makeUpload('tolak.png'),
                    ],
                ],
            ])->assertRedirect();

            $batch = ComponentGeneratorBatch::with('items')->latest('id')->firstOrFail();
            [$itemMaster, $itemElim, $itemReject] = $batch->items->all();

            foreach ([$itemMaster, $itemElim, $itemReject] as $it) {
                $this->assertNotNull($it->photo_path);
                $this->assertStringStartsWith('uploads/component_generator/', $it->photo_path);
                $full = public_path($it->photo_path);
                $createdStagingFiles[] = $full;
                $this->assertFileExists($full);
            }

            $elimStagingFullPath = public_path($itemElim->photo_path);
            $rejectStagingFullPath = public_path($itemReject->photo_path);
            $masterInitialStagingFullPath = public_path($itemMaster->photo_path);

            // Tahap 2: Verifikasi item 1 & 3, Eliminasi item 2
            // Upload foto baru pada item 1 -> foto staging awal item 1 wajib terhapus
            $this->actingAs($this->admin)->post(route('component-generators.verify-item', [$batch, $itemMaster]), [
                'action' => 'verify',
                'final_code' => 'TEST-CG-CLEAN-01',
                'final_name' => 'Part Lolos Master Final',
                'material_type' => 'Plat Baja SS400',
                'photo' => $makeUpload('lolos_rev.png'),
            ])->assertRedirect(route('component-generators.show', $batch));

            $itemMaster->refresh();
            $masterReplacedStagingFullPath = public_path($itemMaster->photo_path);
            $createdStagingFiles[] = $masterReplacedStagingFullPath;
            $this->assertFileDoesNotExist($masterInitialStagingFullPath);
            $this->assertFileExists($masterReplacedStagingFullPath);

            // Eliminasi item 2 -> foto staging BELUM dihapus sebelum headDecision()
            $this->actingAs($this->admin)->post(route('component-generators.verify-item', [$batch, $itemElim]), [
                'action' => 'eliminate',
                'engineering_notes' => 'Part sudah tersedia di ERP dengan kode lama.',
            ])->assertRedirect(route('component-generators.show', $batch));
            $this->assertFileExists($elimStagingFullPath);

            // Verifikasi item 3
            $this->actingAs($this->admin)->post(route('component-generators.verify-item', [$batch, $itemReject]), [
                'action' => 'verify',
                'final_code' => 'TEST-CG-REJ-01',
                'final_name' => 'Part Akan Ditolak',
                'material_type' => 'Plat Baja ST37',
            ])->assertRedirect(route('component-generators.show', $batch));

            // Kirim ke Ka. Engineering
            $this->actingAs($this->admin)
                ->post(route('component-generators.submit-to-head', $batch))
                ->assertRedirect(route('component-generators.show', $batch));

            // Tahap 3: Approval Ka. Engineering (Item 1 Setujui, Item 3 Tolak)
            $this->actingAs($this->admin)->post(route('component-generators.head-decision', $batch), [
                'decisions' => [
                    $itemMaster->id => ['decision' => 'approve', 'notes' => 'OK'],
                    $itemReject->id => ['decision' => 'reject', 'notes' => 'Desain dibatalkan'],
                ],
            ])->assertRedirect(route('component-generators.show', $batch));

            // Foto staging item dieliminasi & item ditolak WAJIB langsung terhapus pasca headDecision
            $itemElim->refresh();
            $itemReject->refresh();
            $itemMaster->refresh();
            $this->assertNull($itemElim->photo_path);
            $this->assertNull($itemReject->photo_path);
            $this->assertFileDoesNotExist($elimStagingFullPath);
            $this->assertFileDoesNotExist($rejectStagingFullPath);
            // Foto staging item yang disetujui masih utuh menunggu finalisasi
            $this->assertFileExists($masterReplacedStagingFullPath);

            // Tahap 4: Finalisasi item 1 ke Master -> foto dipromote ke Master & file staging dihapus
            $this->actingAs($this->admin)->post(route('component-generators.finalize-item', [$batch, $itemMaster]), [
                'category' => 'subframe',
                'uom' => 'Pcs',
                'minimum_stock' => 5,
            ])->assertRedirect(route('component-generators.show', $batch));

            $itemMaster->refresh();
            $component = Component::findOrFail($itemMaster->registered_component_id);

            $this->assertSame(['TEST-CG-CLEAN-01'], $fakeStorage->promotedParts);
            $this->assertSame('uploads/components/TEST-CG-CLEAN-01.png', $component->image_path);
            $this->assertSame('uploads/components/TEST-CG-CLEAN-01.png', $itemMaster->photo_path);
            $this->assertFileExists(public_path('uploads/components/TEST-CG-CLEAN-01.png'));
            $this->assertFileDoesNotExist($masterReplacedStagingFullPath);
            $this->assertStringContainsString('uploads/components/TEST-CG-CLEAN-01.png', (string) $itemMaster->photo_url);
        } finally {
            foreach ($createdStagingFiles as $f) {
                if (is_file($f)) {
                    @unlink($f);
                }
            }
            foreach ($createdMasterFiles as $f) {
                if (is_file($f)) {
                    @unlink($f);
                }
            }
        }
    }

    public function test_finalize_does_not_promote_photo_when_part_number_already_exists_and_dead_code_removed(): void
    {
        // Pastikan dead code camera_snapshot helper sudah dihapus
        $this->assertFalse(method_exists(ComponentGeneratorController::class, 'storeStagingBase64Photo'));

        $promoteCalled = false;
        $fakeStorage = new class($promoteCalled) extends ComponentPhotoStorageService {
            private bool $calledRef;

            public function __construct(bool &$calledRef)
            {
                $this->calledRef = &$calledRef;
            }

            public function storeUploadedFile(UploadedFile $file, string $partNumber, bool $isNewWr = false): ?string
            {
                $this->calledRef = true;

                return parent::storeUploadedFile($file, $partNumber, $isNewWr);
            }
        };
        $this->app->instance(ComponentPhotoStorageService::class, $fakeStorage);

        $batch = ComponentGeneratorBatch::create([
            'batch_number' => 'CG-' . date('Ym') . '-999',
            'title' => 'Batch Uji Rollback',
            'status' => 'approved_engineering',
            'requested_by' => $this->admin->id,
        ]);

        $item = ComponentGeneratorItem::create([
            'batch_id' => $batch->id,
            'requested_name' => 'Part Bentrok',
            'material_type' => 'Plat Baja SS400',
            'generated_code' => 'GEN-' . date('Ym') . '-999',
            'final_code' => 'DUP-MASTER-99',
            'final_name' => 'Part Bentrok',
            'item_status' => 'approved_head',
        ]);

        // Simulasikan kode sudah lebih dulu terdaftar di Master Komponen
        Component::create([
            'part_number' => 'DUP-MASTER-99',
            'name' => 'Existing Master Part',
            'uom' => 'Pcs',
            'source' => 'master',
            'is_active' => true,
        ]);

        $this->actingAs($this->admin)->post(route('component-generators.finalize-item', [$batch, $item]), [
            'uom' => 'Pcs',
        ])->assertSessionHas('error');

        $this->assertFalse($promoteCalled, 'Promote ke NAS/Mirror tidak boleh dipanggil jika pendaftaran Master gagal.');

        // Pastikan constraint UNIQUE pada generated_code aktif di level database
        $this->expectException(\Illuminate\Database\QueryException::class);
        ComponentGeneratorItem::create([
            'batch_id' => $batch->id,
            'requested_name' => 'Part Duplikat Generated Code',
            'material_type' => 'Plat Baja SS400',
            'generated_code' => 'GEN-' . date('Ym') . '-999',
            'item_status' => 'pending_engineering',
        ]);
    }

    public function test_legacy_create_and_show_routes_redirect_to_index_modal_with_rbac(): void
    {
        // View halaman terpisah lama sudah dibersihkan (Guardrail #8)
        $this->assertFileDoesNotExist(resource_path('views/component_generators/create.blade.php'));
        $this->assertFileDoesNotExist(resource_path('views/component_generators/show.blade.php'));

        // User tanpa izin create tetap ditolak 403 di route /create
        $this->actingAs($this->normalUser)
            ->get(route('component-generators.create'))
            ->assertStatus(403);

        // Admin mengakses /create -> smart redirect membuka Pop-up Ajukan di index
        $this->actingAs($this->admin)
            ->get(route('component-generators.create'))
            ->assertRedirect(route('component-generators.index', ['open_create' => 1]));

        $batch = ComponentGeneratorBatch::create([
            'batch_number' => 'CG-' . date('Ym') . '-701',
            'title' => 'Batch Smart Redirect',
            'status' => 'submitted',
            'requested_by' => $this->admin->id,
        ]);

        // Mengakses /generator-komponen/{batch} -> smart redirect membuka Pop-up Detail + mempertahankan flash message
        $this->actingAs($this->admin)
            ->withSession(['success' => 'Pesan uji reflash'])
            ->get(route('component-generators.show', $batch))
            ->assertRedirect(route('component-generators.index', ['open_batch' => $batch->id]))
            ->assertSessionHas('success', 'Pesan uji reflash');
    }

    public function test_turn_based_visibility_and_modal_endpoint_authorization_across_roles(): void
    {
        $dept = Department::firstOrFail();

        $staffEng = User::create([
            'name' => 'Staff Eng Turn',
            'username' => 'staff_eng_turn',
            'password' => bcrypt('password'),
            'department_id' => $dept->id,
            'work_area' => 'engineering',
            'is_active' => true,
        ]);
        $staffEng->givePermissionTo(['generator-komponen.view', 'generator-komponen.verify']);

        $kepalaEng = User::create([
            'name' => 'Kepala Eng Turn',
            'username' => 'kepala_eng_turn',
            'password' => bcrypt('password'),
            'department_id' => $dept->id,
            'work_area' => 'engineering',
            'is_active' => true,
        ]);
        $kepalaEng->givePermissionTo(['generator-komponen.view', 'generator-komponen.approve']);

        $staffGudang = User::create([
            'name' => 'Staff Gudang Turn',
            'username' => 'staff_gdg_turn',
            'password' => bcrypt('password'),
            'department_id' => $dept->id,
            'work_area' => 'gudang',
            'is_active' => true,
        ]);
        $staffGudang->givePermissionTo(['generator-komponen.view', 'generator-komponen.create', 'generator-komponen.finalize']);

        $batch = ComponentGeneratorBatch::create([
            'batch_number' => 'CG-' . date('Ym') . '-702',
            'title' => 'Batch Uji Giliran Role',
            'status' => 'submitted',
            'requested_by' => $staffGudang->id,
        ]);
        $item = ComponentGeneratorItem::create([
            'batch_id' => $batch->id,
            'requested_name' => 'Bushing Lengan Ayun',
            'material_type' => 'As Bulat S45C',
            'generated_code' => 'GEN-' . date('Ym') . '-702',
            'final_code' => 'GEN-' . date('Ym') . '-702',
            'final_name' => 'Bushing Lengan Ayun',
            'item_status' => 'pending_engineering',
        ]);
        $batch->load('items');

        // 1. Tahap submitted -> giliran Staff Engineering
        $this->assertSame('verify', $batch->getAvailableActionForUser($staffEng)['mode']);
        $this->assertNull($batch->getAvailableActionForUser($kepalaEng));
        $this->assertNull($batch->getAvailableActionForUser($staffGudang));

        $this->actingAs($staffEng)->get(route('component-generators.index'))
            ->assertStatus(200)
            ->assertSee('Cek Engineering (0/1)');

        $this->actingAs($staffEng)->getJson(route('component-generators.modal', [$batch, 'verify']))
            ->assertStatus(200)
            ->assertJsonPath('ok', true)
            ->assertJsonPath('mode', 'verify');

        $this->actingAs($staffEng)->getJson(route('component-generators.modal', [$batch, 'approve']))
            ->assertStatus(403);
        $this->actingAs($staffEng)->getJson(route('component-generators.modal', [$batch, 'finalize']))
            ->assertStatus(403);

        // Kepala Engineering hanya melihat mode pemantauan saat tahap submitted
        $this->actingAs($kepalaEng)->get(route('component-generators.index'))
            ->assertStatus(200)
            ->assertDontSee('Cek Engineering (0/1)');
        $this->actingAs($kepalaEng)->getJson(route('component-generators.modal', [$batch, 'verify']))
            ->assertStatus(403);
        $detailJson = $this->actingAs($kepalaEng)->getJson(route('component-generators.modal', [$batch, 'detail']))
            ->assertStatus(200)
            ->assertJsonPath('mode', 'detail')
            ->json();
        $this->assertStringContainsString('Mode Pemantauan', $detailJson['html']);

        // 2. Tahap pending_head_approval -> giliran Kepala Engineering, Staff Eng fallback ke detail
        $item->update(['item_status' => 'verified_engineering']);
        $batch->update(['status' => 'pending_head_approval']);
        $batch->refresh()->load('items');

        $this->assertSame('approve', $batch->getAvailableActionForUser($kepalaEng)['mode']);
        $this->assertNull($batch->getAvailableActionForUser($staffEng));

        $this->actingAs($kepalaEng)->getJson(route('component-generators.modal', [$batch, 'approve']))
            ->assertStatus(200)
            ->assertJsonPath('mode', 'approve');

        // Fallback aman saat Staff Eng memanggil /modal/verify pada tahap yang sudah lewat
        $this->actingAs($staffEng)->getJson(route('component-generators.modal', [$batch, 'verify']))
            ->assertStatus(200)
            ->assertJsonPath('mode', 'detail')
            ->assertJsonPath('requested_mode', 'verify');

        // 3. Tahap approved_engineering -> giliran Staff Gudang
        $item->update(['item_status' => 'approved_head']);
        $batch->update(['status' => 'approved_engineering']);
        $batch->refresh()->load('items');

        $this->assertSame('finalize', $batch->getAvailableActionForUser($staffGudang)['mode']);
        $this->actingAs($staffGudang)->getJson(route('component-generators.modal', [$batch, 'finalize']))
            ->assertStatus(200)
            ->assertJsonPath('mode', 'finalize');
        $this->actingAs($staffGudang)->getJson(route('component-generators.modal', [$batch, 'approve']))
            ->assertStatus(403);

        // 4. Tahap completed -> tidak ada giliran aktif; /modal/finalize fallback ke detail
        $item->update(['item_status' => 'registered']);
        $batch->update(['status' => 'completed']);
        $batch->refresh()->load('items');

        $this->assertNull($batch->getAvailableActionForUser($staffGudang));
        $this->actingAs($staffGudang)->getJson(route('component-generators.modal', [$batch, 'finalize']))
            ->assertStatus(200)
            ->assertJsonPath('mode', 'detail');
    }

    public function test_full_4_stage_ajax_popup_workflow_updates_modal_html_and_summary_in_place(): void
    {
        $this->installIsolatedPhotoStorage();

        // TAHAP 1: Pengajuan Multi-Komponen via AJAX Pop-up Create (tanpa title -> auto-title)
        $createRes = $this->actingAs($this->admin)->postJson(route('component-generators.store'), [
            'items' => [
                [
                    'requested_name' => 'Plat Penahan Bak A',
                    'category' => 'subframe',
                    'sub_assembly_type' => 'Dump Body / Bak',
                    'unit_type' => 'Dump Truck',
                    'material_type' => 'Plat Baja SS400',
                    'length_mm' => '400',
                    'width_or_diameter_mm' => '120',
                    'thickness_or_height_mm' => '8',
                    'photo' => $this->makeTestPng('bak_a.png'),
                ],
                [
                    'requested_name' => 'Plat Penahan Bak B',
                    'category' => 'assy',
                    'sub_assembly_type' => 'Subframe',
                    'unit_type' => 'Trailer / Flatbed',
                    'material_type' => 'Plat Baja ST37',
                    'length_mm' => '500',
                    'width_or_diameter_mm' => '150',
                    'thickness_or_height_mm' => '10',
                    'photo' => $this->makeTestPng('bak_b.png'),
                ],
            ],
        ]);

        $createRes->assertStatus(201)
            ->assertJsonPath('ok', true)
            ->assertJsonPath('mode', 'detail')
            ->assertJsonPath('batch_status', 'submitted')
            ->assertJsonPath('summary.submitted_count', 1);

        $batch = ComponentGeneratorBatch::with('items')->findOrFail($createRes->json('batch_id'));
        $this->trackBatchStagingFiles($batch);
        $this->assertSame('Plat Penahan Bak A (+1 komponen lainnya)', $batch->title);
        [$item1, $item2] = $batch->items->all();

        // TAHAP 2: Verifikasi per item via AJAX -> modal tetap terbuka di mode verify
        $v1 = $this->actingAs($this->admin)->postJson(route('component-generators.verify-item', [$batch, $item1]), [
            'action' => 'verify',
            'final_code' => 'HPK-AJAX-01',
            'final_name' => 'Plat Penahan Bak A Final',
            'material_type' => 'Plat Baja SS400',
            'length_mm' => '400',
        ]);
        $v1->assertStatus(200)
            ->assertJsonPath('ok', true)
            ->assertJsonPath('mode', 'verify');
        $this->assertStringContainsString('1 / 2 Selesai Dicek', $v1->json('html'));

        // Submit ke Head saat masih ada 1 item pending -> ditolak 422 JSON
        $this->actingAs($this->admin)->postJson(route('component-generators.submit-to-head', $batch))
            ->assertStatus(422)
            ->assertJsonPath('ok', false);

        $v2 = $this->actingAs($this->admin)->postJson(route('component-generators.verify-item', [$batch, $item2]), [
            'action' => 'verify',
            'final_code' => 'HPK-AJAX-02',
            'final_name' => 'Plat Penahan Bak B Final',
            'material_type' => 'Plat Baja ST37',
            'length_mm' => '500',
        ]);
        $v2->assertStatus(200)
            ->assertJsonPath('mode', 'verify');
        $this->assertStringContainsString('2 / 2 Selesai Dicek', $v2->json('html'));

        // Kirim ke Approval Kepala Engineering via AJAX -> beralih ke detail & summary ter-update
        $this->actingAs($this->admin)->postJson(route('component-generators.submit-to-head', $batch))
            ->assertStatus(200)
            ->assertJsonPath('ok', true)
            ->assertJsonPath('mode', 'detail')
            ->assertJsonPath('batch_status', 'pending_head_approval')
            ->assertJsonPath('summary.submitted_count', 0)
            ->assertJsonPath('summary.pending_head_count', 1);

        // TAHAP 3: Approval Kepala Engineering via AJAX (setujui kedua item)
        $this->actingAs($this->admin)->postJson(route('component-generators.head-decision', $batch), [
            'head_summary_notes' => 'Disetujui penuh via pop-up',
            'decisions' => [
                $item1->id => ['decision' => 'approve', 'notes' => 'OK'],
                $item2->id => ['decision' => 'approve', 'notes' => 'OK'],
            ],
        ])->assertStatus(200)
            ->assertJsonPath('ok', true)
            ->assertJsonPath('mode', 'detail')
            ->assertJsonPath('batch_status', 'approved_engineering')
            ->assertJsonPath('summary.pending_head_count', 0)
            ->assertJsonPath('summary.approved_eng_count', 1);

        // TAHAP 4: Finalisasi item #1 -> masih ada 1 item, modal TETAP terbuka di mode finalize
        $f1 = $this->actingAs($this->admin)->postJson(route('component-generators.finalize-item', [$batch, $item1]), [
            'category' => 'subframe',
            'uom' => 'Pcs',
            'minimum_stock' => 5,
        ]);
        $f1->assertStatus(200)
            ->assertJsonPath('ok', true)
            ->assertJsonPath('mode', 'finalize')
            ->assertJsonPath('batch_status', 'approved_engineering')
            ->assertJsonPath('summary.approved_eng_count', 1);
        $this->assertStringContainsString('1 / 2 Terdaftar Master', $f1->json('html'));

        // Finalisasi item #2 (terakhir) -> batch selesai, modal beralih ke mode detail & KPI completed = 1
        $f2 = $this->actingAs($this->admin)->postJson(route('component-generators.finalize-item', [$batch, $item2]), [
            'category' => 'subframe',
            'uom' => 'Pcs',
            'minimum_stock' => 10,
        ]);
        $f2->assertStatus(200)
            ->assertJsonPath('ok', true)
            ->assertJsonPath('mode', 'detail')
            ->assertJsonPath('batch_status', 'completed')
            ->assertJsonPath('summary.approved_eng_count', 0)
            ->assertJsonPath('summary.completed_count', 1);

        $this->assertDatabaseHas('components', [
            'part_number' => 'HPK-AJAX-01',
            'source' => 'master',
            'category' => 'subframe',
            'sub_assembly_type' => 'Dump Body / Bak',
            'unit_type' => 'Dump Truck',
        ]);
        $this->assertDatabaseHas('components', [
            'part_number' => 'HPK-AJAX-02',
            'source' => 'master',
            'category' => 'subframe',
            'sub_assembly_type' => 'Subframe',
            'unit_type' => 'Trailer / Flatbed',
        ]);
    }

    public function test_stage_1_strict_validation_all_required_except_notes_and_ui_removes_batch_info_section(): void
    {
        // 1. Verifikasi UI aktual: Seksi "1. Informasi Batch Pengajuan" sudah dihapus, dropdown dinamis (Single Source of Truth BoM) & Split-View Radar tampil, dan hanya ada 1 tombol addCreateRow()
        $indexRes = $this->actingAs($this->admin)->get(route('component-generators.index'));
        $indexRes->assertStatus(200)
            ->assertDontSee('1. Informasi Batch Pengajuan')
            ->assertDontSee('name="title"', false)
            ->assertDontSee('Tambah Baris Lain')
            ->assertSee('Tipe Sub Assembly')
            ->assertSee('Untuk Unit')
            ->assertSee('[DT] Dump Truck')
            ->assertSee('[TK] Tanki')
            ->assertSee('[SP] SPO')
            ->assertSee('Umum / Universal')
            ->assertSee('Radar Cek Database Gudang')
            ->assertSee('[SF] Subframe')
            ->assertSee('[LO] Lodge')
            ->assertSee('[SA] Spatbor')
            ->assertSee('[SR] Side Protector')
            ->assertSee('[SB] Safety Block')
            ->assertSee('checkSimilarUrl', false)
            ->assertSee('check-similar', false);

        $createModalBlade = (string) file_get_contents(resource_path('views/component_generators/partials/_create_modal.blade.php'));
        $this->assertSame(1, substr_count($createModalBlade, '@click="addCreateRow()"'), 'Tombol tambah baris duplikat harus dihapus sehingga hanya tersisa 1 tombol di sticky footer.');

        // 2. Uji setiap kolom wajib: jika 1 saja kosong, backend menolak 422
        $requiredFields = [
            'requested_name',
            'category',
            'sub_assembly_type',
            'unit_type',
            'material_type',
            'length_mm',
            'width_or_diameter_mm',
            'thickness_or_height_mm',
            'photo',
        ];

        foreach ($requiredFields as $missingField) {
            $payload = [
                'requested_name' => 'Komponen Uji Validasi',
                'category' => 'subframe',
                'sub_assembly_type' => 'Main Frame',
                'unit_type' => 'Dump Truck',
                'material_type' => 'Plat Baja SS400',
                'length_mm' => '500',
                'width_or_diameter_mm' => '100',
                'thickness_or_height_mm' => '8',
                'photo' => $this->makeTestPng("valid_{$missingField}.png"),
            ];
            unset($payload[$missingField]);

            $this->actingAs($this->admin)
                ->postJson(route('component-generators.store'), ['items' => [$payload]])
                ->assertStatus(422)
                ->assertJsonValidationErrors("items.0.{$missingField}");
        }

        // 3. Submit 1 item tanpa title dan tanpa requester_notes -> SUKSES (201) & auto-title tunggal
        $okRes = $this->actingAs($this->admin)->postJson(route('component-generators.store'), [
            'items' => [[
                'requested_name' => 'Bracket Tunggal Wajib Lengkap',
                'category' => 'pto',
                'sub_assembly_type' => 'Hidrolik & Hoist',
                'unit_type' => 'Umum / Universal',
                'material_type' => 'Plat Baja SS400',
                'length_mm' => '250',
                'width_or_diameter_mm' => '120',
                'thickness_or_height_mm' => '10',
                'photo' => $this->makeTestPng('single_ok.png'),
            ]],
        ]);
        $okRes->assertStatus(201)->assertJsonPath('ok', true);

        $singleBatch = ComponentGeneratorBatch::with('items')->findOrFail($okRes->json('batch_id'));
        $this->trackBatchStagingFiles($singleBatch);
        $this->assertSame('Bracket Tunggal Wajib Lengkap', $singleBatch->title);
        $this->assertNull($singleBatch->items->first()->requester_notes);
        $this->assertSame('pto', $singleBatch->items->first()->category);
        $this->assertSame('Hidrolik & Hoist', $singleBatch->items->first()->sub_assembly_type);
        $this->assertSame('Umum / Universal', $singleBatch->items->first()->unit_type);
    }

    public function test_check_similar_detects_name_and_combined_pxlxt_dimensions_pending_batches_and_isolates_wr_adhoc(): void
    {
        $rack = Location::create([
            'zone_code' => '1',
            'rack_code' => 'R3',
            'rack_number' => 'Rak 3',
            'code' => '1-R3',
        ]);

        // Master 1: Nama & Dimensi P×L×T sama persis
        $masterExact = Component::create([
            'part_number' => 'HPK-BRK-600',
            'name' => 'Bracket Dudukan Silinder Hoist',
            'category' => 'subframe',
            'sub_assembly_type' => 'Hidrolik & Hoist',
            'uom' => 'Pcs',
            'length_mm' => '600',
            'width_or_diameter_mm' => '150',
            'thickness_or_height_mm' => '10',
            'default_location_id' => $rack->id,
            'default_shelf_level' => 'L1',
            'default_slot_number' => '02',
            'source' => 'master',
            'is_active' => true,
        ]);
        StockBalance::create([
            'component_id' => $masterExact->id,
            'location_id' => $rack->id,
            'shelf_level' => 'L1',
            'slot_number' => '02',
            'quantity' => 24,
        ]);

        // Master 2: Nama beda, tapi Dimensi P×L×T sama setelah normalisasi unit + P/L tertukar!
        Component::create([
            'part_number' => 'HPK-PLT-SWAP',
            'name' => 'Plat Penyangga Khusus',
            'category' => 'assy',
            'uom' => 'Pcs',
            'length_mm' => '150 mm',
            'width_or_diameter_mm' => '600.0',
            'thickness_or_height_mm' => '10mm',
            'source' => 'master',
            'is_active' => true,
        ]);

        // Komponen WR Ad-hoc (NON-MASTER): WAJIB 100% terisolasi sesuai Guardrail #7!
        Component::create([
            'part_number' => 'NEW-ADHOC-999',
            'name' => 'Bracket Dudukan Silinder Hoist',
            'category' => 'subframe',
            'uom' => 'Pcs',
            'length_mm' => '600',
            'width_or_diameter_mm' => '150',
            'thickness_or_height_mm' => '10',
            'source' => 'wr_adhoc',
            'is_active' => true,
        ]);

        // Pengajuan aktif di batch Generator lain
        $otherBatch = ComponentGeneratorBatch::create([
            'batch_number' => 'CG-' . date('Ym') . '-888',
            'title' => 'Bracket Dudukan Silinder Hoist',
            'status' => 'submitted',
            'requested_by' => $this->admin->id,
        ]);
        ComponentGeneratorItem::create([
            'batch_id' => $otherBatch->id,
            'requested_name' => 'Bracket Dudukan Silinder Hoist',
            'category' => 'subframe',
            'sub_assembly_type' => 'Hidrolik & Hoist',
            'material_type' => 'Plat Baja SS400',
            'length_mm' => '600',
            'width_or_diameter_mm' => '150',
            'thickness_or_height_mm' => '10',
            'generated_code' => 'GEN-' . date('Ym') . '-888',
            'final_code' => 'GEN-' . date('Ym') . '-888',
            'final_name' => 'Bracket Dudukan Silinder Hoist',
            'item_status' => 'pending_engineering',
        ]);

        // Unauthorized user ditolak 403
        $this->actingAs($this->normalUser)
            ->getJson(route('component-generators.check-similar', ['name' => 'Bracket']))
            ->assertStatus(403);

        // Query kombinasi Nama + Dimensi (600.0 x 150mm x 10)
        $res = $this->actingAs($this->admin)->getJson(route('component-generators.check-similar', [
            'name' => 'Bracket Dudukan Silinder Hoist',
            'length_mm' => '600.0',
            'width_or_diameter_mm' => '150mm',
            'thickness_or_height_mm' => '10',
        ]));

        $res->assertStatus(200)->assertJsonPath('ok', true);
        $masterMatches = $res->json('master_matches');
        $pendingMatches = $res->json('pending_matches');

        $partNumbers = array_column($masterMatches, 'part_number');
        $this->assertContains('HPK-BRK-600', $partNumbers);
        $this->assertContains('HPK-PLT-SWAP', $partNumbers);
        $this->assertNotContains('NEW-ADHOC-999', $partNumbers, 'Komponen wr_adhoc DILARANG tampil pada hasil deteksi Master Komponen.');

        // Urutan #1 harus exact_both lengkap dengan stok, rak, dan dimensi gabungan P×L×T
        $this->assertSame('HPK-BRK-600', $masterMatches[0]['part_number']);
        $this->assertSame('exact_both', $masterMatches[0]['match_type']);
        $this->assertSame('600 × 150 × 10 mm', $masterMatches[0]['dimensions_combined']);
        $this->assertSame('R3-L1-02', $masterMatches[0]['location_code']);
        $this->assertEquals(24, $masterMatches[0]['total_stock']);

        // Urutan #2 harus exact_dimension (P/L tertukar + normalisasi unit)
        $swapMatch = collect($masterMatches)->firstWhere('part_number', 'HPK-PLT-SWAP');
        $this->assertNotNull($swapMatch);
        $this->assertSame('exact_dimension', $swapMatch['match_type']);

        // Pengajuan aktif di batch lain juga ikut terdeteksi
        $this->assertNotEmpty($pendingMatches);
        $this->assertSame($otherBatch->batch_number, $pendingMatches[0]['batch_number']);

        // Uji dimensi-only tanpa nama
        $dimOnly = $this->actingAs($this->admin)->getJson(route('component-generators.check-similar', [
            'length_mm' => '600',
            'width_or_diameter_mm' => '150',
            'thickness_or_height_mm' => '10',
        ]))->assertStatus(200);
        $this->assertContains('HPK-BRK-600', array_column($dimOnly->json('master_matches'), 'part_number'));
    }

    public function test_admin_generator_settings_crud_toggle_sync_and_safe_delete(): void
    {
        // Guardrail #8: Rute lama Sub Assembly & Tipe Unit yang terduplikasi wajib sudah dihapus
        $this->assertFalse(Route::has('admin.generator-settings.sub-assemblies.store'));
        $this->assertFalse(Route::has('admin.generator-settings.unit-types.store'));

        // Non-admin diblokir 403
        $this->actingAs($this->normalUser)
            ->get(route('admin.generator-settings.index'))
            ->assertStatus(403);

        // Redirect aman dari bookmark tab lama ke Tab 2 Master Kode BoM
        $this->actingAs($this->admin)
            ->get(route('admin.generator-settings.index', ['tab' => 'sub_assembly']))
            ->assertRedirect(route('admin.generator-settings.index', ['tab' => 'bom_master', 'bom_group' => 'sub_assembly']));

        // Admin membuka halaman Admin Panel -> Generator Komponen (3 Tab Bersih)
        $this->actingAs($this->admin)
            ->get(route('admin.generator-settings.index', ['tab' => 'bom_master', 'bom_group' => 'sub_assembly']))
            ->assertStatus(200)
            ->assertSee('Pengaturan Generator Komponen')
            ->assertSee('Main Frame')
            ->assertDontSee('confirm(');

        // Tambah Tipe Sub Assembly baru lewat Tab 2 Master Kode BoM (Single Source of Truth)
        $this->actingAs($this->admin)
            ->post(route('admin.generator-settings.bom-masters.store'), [
                '_tab' => 'bom_master',
                'group_key' => 'sub_assembly',
                'code' => 'BD',
                'name' => 'Side Board Bak',
                'description' => 'Dinding samping bak dump truck',
                'sort_order' => 120,
            ])
            ->assertRedirect(route('admin.generator-settings.index', ['tab' => 'bom_master', 'bom_group' => 'sub_assembly']))
            ->assertSessionHas('success');

        $created = BomCodeMaster::forGroup('sub_assembly')->where('code', 'BD')->firstOrFail();
        $this->assertSame('Side Board Bak', $created->name);
        $this->assertTrue($created->is_active);

        // Langsung tampil di dropdown Tahap 1 Generator Komponen
        $this->actingAs($this->admin)
            ->get(route('component-generators.index'))
            ->assertSee('[BD] Side Board Bak');

        // Buat 1 item aktif dan 1 item final memakai opsi ini untuk uji sinkronisasi rename & proteksi hapus
        $batch = ComponentGeneratorBatch::create([
            'batch_number' => 'CG-' . date('Ym') . '-950',
            'title' => 'Uji Sync Sub Assembly',
            'status' => 'submitted',
            'requested_by' => $this->admin->id,
        ]);
        $pendingItem = ComponentGeneratorItem::create([
            'batch_id' => $batch->id,
            'requested_name' => 'Engsel Side Board Aktif',
            'category' => 'accessories',
            'sub_assembly_type' => 'Side Board Bak',
            'material_type' => 'Plat Hitam',
            'generated_code' => 'GEN-' . date('Ym') . '-951',
            'item_status' => 'pending_engineering',
        ]);
        $registeredItem = ComponentGeneratorItem::create([
            'batch_id' => $batch->id,
            'requested_name' => 'Engsel Side Board Selesai',
            'category' => 'accessories',
            'sub_assembly_type' => 'Side Board Bak',
            'material_type' => 'Plat Hitam',
            'generated_code' => 'GEN-' . date('Ym') . '-952',
            'item_status' => 'registered',
        ]);

        // Edit nama -> item aktif tersinkron, item final tetap histori asli
        $this->actingAs($this->admin)
            ->put(route('admin.generator-settings.bom-masters.update', $created), [
                '_tab' => 'bom_master',
                'code' => 'BD',
                'name' => 'Side Board & Dinding',
                'description' => 'Dinding samping & pengunci bak',
                'sort_order' => 121,
                'is_active' => 1,
            ])
            ->assertRedirect(route('admin.generator-settings.index', ['tab' => 'bom_master', 'bom_group' => 'sub_assembly']))
            ->assertSessionHas('success');

        $created->refresh();
        $pendingItem->refresh();
        $registeredItem->refresh();
        $this->assertSame('Side Board & Dinding', $created->name);
        $this->assertSame('Side Board & Dinding', $pendingItem->sub_assembly_type);
        $this->assertSame('Side Board Bak', $registeredItem->sub_assembly_type);

        // Hapus aman: ditolak karena masih dipakai pada pendingItem
        $this->actingAs($this->admin)
            ->delete(route('admin.generator-settings.bom-masters.destroy', $created))
            ->assertRedirect(route('admin.generator-settings.index', ['tab' => 'bom_master', 'bom_group' => 'sub_assembly']))
            ->assertSessionHas('error');
        $this->assertDatabaseHas('bom_code_masters', ['id' => $created->id]);

        // Toggle nonaktif -> hilang dari dropdown Generator Komponen
        $this->actingAs($this->admin)
            ->post(route('admin.generator-settings.bom-masters.toggle', $created))
            ->assertRedirect(route('admin.generator-settings.index', ['tab' => 'bom_master', 'bom_group' => 'sub_assembly']));
        $created->refresh();
        $this->assertFalse($created->is_active);
        $this->actingAs($this->admin)
            ->get(route('component-generators.index'))
            ->assertDontSee('[BD] Side Board &amp; Dinding', false);

        // Hapus opsi yang BELUM pernah dipakai -> sukses dihapus
        $unused = BomCodeMaster::create([
            'group_key' => 'sub_assembly',
            'code' => 'ZZ',
            'name' => 'Opsi Uji Hapus',
            'sort_order' => 199,
            'is_active' => true,
        ]);
        $this->actingAs($this->admin)
            ->delete(route('admin.generator-settings.bom-masters.destroy', $unused))
            ->assertRedirect(route('admin.generator-settings.index', ['tab' => 'bom_master', 'bom_group' => 'sub_assembly']))
            ->assertSessionHas('success');
        $this->assertDatabaseMissing('bom_code_masters', ['id' => $unused->id]);
    }

    public function test_master_component_show_view_displays_sub_assembly_type_when_present(): void
    {
        $component = Component::create([
            'part_number' => 'HPK-SUB-SHOW-01',
            'name' => 'Bracket Sub Assembly Show Test',
            'category' => 'subframe',
            'sub_assembly_type' => 'Hidrolik & Hoist',
            'uom' => 'Pcs',
            'length_mm' => '320',
            'width_or_diameter_mm' => '140',
            'thickness_or_height_mm' => '10',
            'specification' => 'Bahan: Plat Baja SS400 | Sub Assembly: Hidrolik & Hoist',
            'source' => 'master',
            'is_active' => true,
        ]);

        $this->actingAs($this->admin);
        $html = view('master_components.show', [
            'componentItem' => $component,
            'component' => $component,
            'recentTransactions' => collect(),
            'allTransactionsCount' => 0,
            'transactionLimit' => '10',
            'rackHistory' => collect(),
            'activeEcrs' => collect(),
        ])->render();

        $this->assertStringContainsString('Sub Assembly: Hidrolik &amp; Hoist', $html);
        $this->assertStringContainsString('Tipe Sub Assembly', $html);
    }

    public function test_check_similar_detects_partial_2_of_3_dims_near_tolerance_and_material_with_anti_noise_guard(): void
    {
        Component::create([
            'part_number' => 'HPK-SS400-600',
            'name' => 'Bracket Dudukan Silinder',
            'category' => 'subframe',
            'sub_assembly_type' => 'Hidrolik & Hoist',
            'unit_type' => 'Dump Truck',
            'uom' => 'Pcs',
            'length_mm' => '600',
            'width_or_diameter_mm' => '150',
            'thickness_or_height_mm' => '10',
            'specification' => 'Bahan: Plat Baja SS400 | Unit: Dump Truck',
            'source' => 'master',
            'is_active' => true,
        ]);

        // 1. Anti-noise guard: bahan saja tanpa nama & tanpa minimal 2 dimensi TIDAK boleh memunculkan spam
        $materialOnlyRes = $this->actingAs($this->admin)->getJson(route('component-generators.check-similar', [
            'material_type' => 'Plat Baja SS400',
        ]))->assertStatus(200);
        $this->assertSame([], $materialOnlyRes->json('master_matches'));

        // 2. Partial 2/3 dimensi (baru isi P & L tanpa T) + Bahan cocok -> langsung terdeteksi!
        $partialRes = $this->actingAs($this->admin)->getJson(route('component-generators.check-similar', [
            'material_type' => 'Plat Baja SS400',
            'length_mm' => '600',
            'width_or_diameter_mm' => '150',
        ]))->assertStatus(200);
        $partialMatch = collect($partialRes->json('master_matches'))->firstWhere('part_number', 'HPK-SS400-600');
        $this->assertNotNull($partialMatch);
        $this->assertSame('partial', $partialMatch['dimension_level']);
        $this->assertTrue($partialMatch['material_matched']);
        $this->assertContains('Dimensi 2/3 Sama', $partialMatch['match_reasons']);
        $this->assertContains('Bahan Cocok', $partialMatch['match_reasons']);

        // 3. Dimensi mendekati dalam toleransi +-10% (610 x 150 x 10.5 vs 600 x 150 x 10)
        $nearRes = $this->actingAs($this->admin)->getJson(route('component-generators.check-similar', [
            'length_mm' => '610',
            'width_or_diameter_mm' => '150',
            'thickness_or_height_mm' => '10.5',
            'material_type' => 'Plat Baja SS400',
        ]))->assertStatus(200);
        $nearMatch = collect($nearRes->json('master_matches'))->firstWhere('part_number', 'HPK-SS400-600');
        $this->assertNotNull($nearMatch);
        $this->assertSame('near', $nearMatch['dimension_level']);
        $this->assertTrue($nearMatch['material_matched']);
        $this->assertContains('Dimensi Mendekati (±10%)', $nearMatch['match_reasons']);
    }

    public function test_admin_generator_settings_categories_and_unit_types_tabs_crud_and_sync(): void
    {
        // 1. TAB KATEGORI KOMPONEN (Single Source of Truth -> component_categories)
        $this->actingAs($this->admin)
            ->post(route('admin.generator-settings.categories.store'), [
                'name' => 'Elektronik Sensor',
                'description' => 'Sensor dan modul kendali karoseri',
                'order' => 15,
            ])
            ->assertRedirect(route('admin.generator-settings.index', ['tab' => 'category']))
            ->assertSessionHas('success');

        $cat = ComponentCategory::where('name', 'Elektronik Sensor')->firstOrFail();
        $this->assertSame('elektronik_sensor', $cat->code);

        // Edit nama -> code tetap stabil
        $this->actingAs($this->admin)
            ->put(route('admin.generator-settings.categories.update', $cat), [
                'name' => 'Sensor & Elektrikal',
                'description' => 'Sensor karoseri & panel listrik',
                'order' => 16,
                'is_active' => 1,
            ])
            ->assertRedirect(route('admin.generator-settings.index', ['tab' => 'category']))
            ->assertSessionHas('success');

        $cat->refresh();
        $this->assertSame('Sensor & Elektrikal', $cat->name);
        $this->assertSame('elektronik_sensor', $cat->code);

        // Toggle nonaktif & hapus aman saat belum dipakai
        $this->actingAs($this->admin)
            ->post(route('admin.generator-settings.categories.toggle', $cat))
            ->assertRedirect(route('admin.generator-settings.index', ['tab' => 'category']));
        $this->assertFalse((bool) $cat->fresh()->is_active);

        $this->actingAs($this->admin)
            ->delete(route('admin.generator-settings.categories.destroy', $cat))
            ->assertRedirect(route('admin.generator-settings.index', ['tab' => 'category']))
            ->assertSessionHas('success');

        // Kategori yang sudah dipakai di Master tidak boleh dihapus
        $usedCat = ComponentCategory::where('code', 'subframe')->firstOrFail();
        Component::create([
            'part_number' => 'CAT-LOCK-01',
            'name' => 'Part Pengunci Kategori',
            'category' => 'subframe',
            'component_category_id' => $usedCat->id,
            'uom' => 'Pcs',
            'source' => 'master',
            'is_active' => true,
        ]);
        $this->actingAs($this->admin)
            ->delete(route('admin.generator-settings.categories.destroy', $usedCat))
            ->assertRedirect(route('admin.generator-settings.index', ['tab' => 'category']))
            ->assertSessionHas('error');

        // 2. TAB MASTER KODE BoM GRUP KAROSERI ("Untuk Unit" Single Source of Truth)
        $this->actingAs($this->admin)
            ->get(route('admin.generator-settings.index', ['tab' => 'unit']))
            ->assertRedirect(route('admin.generator-settings.index', ['tab' => 'bom_master', 'bom_group' => 'karoseri']));

        $this->actingAs($this->admin)
            ->post(route('admin.generator-settings.bom-masters.store'), [
                '_tab' => 'bom_master',
                'group_key' => 'karoseri',
                'code' => 'MX',
                'name' => 'Mixer Beton',
                'description' => 'Unit karoseri molen/mixer beton',
                'sort_order' => 45,
            ])
            ->assertRedirect(route('admin.generator-settings.index', ['tab' => 'bom_master', 'bom_group' => 'karoseri']))
            ->assertSessionHas('success');

        $unit = BomCodeMaster::forGroup('karoseri')->where('code', 'MX')->firstOrFail();
        $this->assertSame('Mixer Beton', $unit->name);

        // Langsung muncul di dropdown Untuk Unit Tahap 1 Generator Komponen
        $this->actingAs($this->admin)
            ->get(route('component-generators.index'))
            ->assertSee('[MX] Mixer Beton');

        // Uji sinkronisasi rename pada pengajuan aktif & proteksi hapus
        $batch = ComponentGeneratorBatch::create([
            'batch_number' => 'CG-' . date('Ym') . '-960',
            'title' => 'Uji Sync Karoseri Unit',
            'status' => 'submitted',
            'requested_by' => $this->admin->id,
        ]);
        $pendingUnitItem = ComponentGeneratorItem::create([
            'batch_id' => $batch->id,
            'requested_name' => 'Corong Mixer Aktif',
            'category' => 'assy',
            'sub_assembly_type' => 'Main Frame',
            'unit_type' => 'Mixer Beton',
            'material_type' => 'Plat Hitam',
            'generated_code' => 'GEN-' . date('Ym') . '-961',
            'item_status' => 'pending_engineering',
        ]);

        $this->actingAs($this->admin)
            ->put(route('admin.generator-settings.bom-masters.update', $unit), [
                '_tab' => 'bom_master',
                'code' => 'MX',
                'name' => 'Truck Mixer',
                'description' => 'Unit karoseri truck mixer',
                'sort_order' => 46,
                'is_active' => 1,
            ])
            ->assertRedirect(route('admin.generator-settings.index', ['tab' => 'bom_master', 'bom_group' => 'karoseri']))
            ->assertSessionHas('success');

        $this->assertSame('Truck Mixer', $unit->fresh()->name);
        $this->assertSame('Truck Mixer', $pendingUnitItem->fresh()->unit_type);

        // Ditolak hapus karena dipakai pendingUnitItem
        $this->actingAs($this->admin)
            ->delete(route('admin.generator-settings.bom-masters.destroy', $unit))
            ->assertRedirect(route('admin.generator-settings.index', ['tab' => 'bom_master', 'bom_group' => 'karoseri']))
            ->assertSessionHas('error');

        // Hapus opsi karoseri yang belum dipakai -> sukses
        $unusedUnit = BomCodeMaster::create([
            'group_key' => 'karoseri',
            'code' => 'ZZ',
            'name' => 'Unit Uji Hapus',
            'sort_order' => 99,
            'is_active' => true,
        ]);
        $this->actingAs($this->admin)
            ->delete(route('admin.generator-settings.bom-masters.destroy', $unusedUnit))
            ->assertRedirect(route('admin.generator-settings.index', ['tab' => 'bom_master', 'bom_group' => 'karoseri']))
            ->assertSessionHas('success');
        $this->assertDatabaseMissing('bom_code_masters', ['id' => $unusedUnit->id]);
    }

    public function test_master_component_show_view_displays_unit_type_when_present(): void
    {
        $component = Component::create([
            'part_number' => 'HPK-UNIT-SHOW-01',
            'name' => 'Bracket Unit Show Test',
            'category' => 'subframe',
            'sub_assembly_type' => 'Hidrolik & Hoist',
            'unit_type' => 'Dump Truck',
            'uom' => 'Pcs',
            'source' => 'master',
            'is_active' => true,
        ]);

        $this->actingAs($this->admin);
        $html = view('master_components.show', [
            'componentItem' => $component,
            'component' => $component,
            'recentTransactions' => collect(),
            'allTransactionsCount' => 0,
            'transactionLimit' => '10',
            'rackHistory' => collect(),
            'activeEcrs' => collect(),
        ])->render();

        $this->assertStringContainsString('Unit: Dump Truck', $html);
        $this->assertStringContainsString('Untuk Unit', $html);
    }
}

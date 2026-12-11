<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\ComponentGeneratorController;
use App\Models\Component;
use App\Models\ComponentGeneratorBatch;
use App\Models\ComponentGeneratorItem;
use App\Models\Department;
use App\Models\Location;
use App\Models\User;
use App\Services\ComponentPhotoStorageService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ComponentGeneratorWorkflowTest extends TestCase
{
    protected User $admin;
    protected User $normalUser;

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

        Schema::create('components', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('part_number')->nullable()->unique();
            $table->string('uom')->default('PCS');
            $table->string('category')->nullable();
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

        // TAHAP 1: Pengajuan Multi-Komponen (3 komponen dalam 1 batch)
        $storeRes = $this->actingAs($this->admin)->post(route('component-generators.store'), [
            'title' => 'Batch Part Baru Dump 10T',
            'notes' => 'Kebutuhan unit baru Desember',
            'items' => [
                [
                    'requested_name' => 'Bracket Dudukan Silinder',
                    'material_type' => 'Plat Baja SS400',
                    'length_mm' => '300',
                    'width_or_diameter_mm' => '150',
                    'thickness_or_height_mm' => '10',
                    'requester_notes' => 'Dipakai 2 pcs per unit',
                ],
                [
                    'requested_name' => 'Pin Engsel Dump Existing',
                    'material_type' => 'As Bulat S45C',
                    'length_mm' => '120',
                    'width_or_diameter_mm' => '⌀ 32',
                    'thickness_or_height_mm' => 'PEJAL',
                ],
                [
                    'requested_name' => 'Plat Penguat Samping',
                    'material_type' => 'Plat Baja ST37',
                    'length_mm' => '800',
                    'width_or_diameter_mm' => '200',
                    'thickness_or_height_mm' => '6',
                ],
            ],
        ]);

        $batch = ComponentGeneratorBatch::with('items')->firstOrFail();
        $storeRes->assertRedirect(route('component-generators.show', $batch));
        $this->assertSame('CG-' . date('Ym') . '-001', $batch->batch_number);
        $this->assertSame('submitted', $batch->status);
        $this->assertCount(3, $batch->items);

        [$item1, $item2, $item3] = $batch->items->all();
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

            // Tahap 1: Submit 3 item masing-masing dengan foto staging
            $this->actingAs($this->admin)->post(route('component-generators.store'), [
                'title' => 'Batch Uji Pembersihan Staging',
                'items' => [
                    [
                        'requested_name' => 'Part Lolos Master',
                        'material_type' => 'Plat Baja SS400',
                        'photo' => $makeUpload('lolos.png'),
                    ],
                    [
                        'requested_name' => 'Part Duplikat Eliminasi',
                        'material_type' => 'Plat Baja SS400',
                        'photo' => $makeUpload('eliminasi.png'),
                    ],
                    [
                        'requested_name' => 'Part Ditolak Ka Eng',
                        'material_type' => 'Plat Baja ST37',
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
        // TAHAP 1: Pengajuan Multi-Komponen via AJAX Pop-up Create
        $createRes = $this->actingAs($this->admin)->postJson(route('component-generators.store'), [
            'title' => 'Batch AJAX Pop-up 2 Item',
            'notes' => 'Uji alur pop-up penuh',
            'items' => [
                [
                    'requested_name' => 'Plat Penahan Bak A',
                    'material_type' => 'Plat Baja SS400',
                    'length_mm' => '400',
                    'width_or_diameter_mm' => '120',
                    'thickness_or_height_mm' => '8',
                ],
                [
                    'requested_name' => 'Plat Penahan Bak B',
                    'material_type' => 'Plat Baja ST37',
                    'length_mm' => '500',
                    'width_or_diameter_mm' => '150',
                    'thickness_or_height_mm' => '10',
                ],
            ],
        ]);

        $createRes->assertStatus(201)
            ->assertJsonPath('ok', true)
            ->assertJsonPath('mode', 'detail')
            ->assertJsonPath('batch_status', 'submitted')
            ->assertJsonPath('summary.submitted_count', 1);

        $batch = ComponentGeneratorBatch::with('items')->findOrFail($createRes->json('batch_id'));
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

        $this->assertDatabaseHas('components', ['part_number' => 'HPK-AJAX-01', 'source' => 'master']);
        $this->assertDatabaseHas('components', ['part_number' => 'HPK-AJAX-02', 'source' => 'master']);
    }
}

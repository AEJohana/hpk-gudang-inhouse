<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class UserController extends Controller
{
    /**
     * Define the standard display roles and their system role names.
     */
    protected array $standardRoles = [
        'supervisor' => 'Supervisor',
        'admin_gudang' => 'Admin',
        'kepala' => 'Kepala',
        'staff' => 'Staff',
        'operator' => 'Operator',
    ];

    /**
     * Define the operational work areas.
     */
    protected array $workAreas = [
        'gudang' => 'Gudang',
        'mesin_center' => 'Mesin Center',
        'material_handling' => 'Material Handling',
        'engineering' => 'Engineering',
    ];

    public function index(Request $request)
    {
        $query = User::with(['roles', 'permissions', 'departmentRel']);

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('username', 'like', "%{$search}%")
                  ->orWhere('phone', 'like', "%{$search}%");
            });
        }

        if ($request->filled('role')) {
            $roleFilter = $request->role === 'admin' ? 'admin_gudang' : $request->role;
            $query->role($roleFilter);
        }

        if ($request->filled('work_area')) {
            $query->where('work_area', $request->work_area);
        }

        if ($request->filled('department_id')) {
            $query->where('department_id', $request->department_id);
        }

        if ($request->filled('status')) {
            if ($request->status === 'active') {
                $query->where('is_active', true);
            } elseif ($request->status === 'inactive') {
                $query->where('is_active', false);
            }
        }

        $users = $query->latest()->paginate($this->resolvePerPage($request, 15))->withQueryString();
        $roles = $this->standardRoles;
        $workAreas = $this->workAreas;
        $departments = Department::active()->orderBy('id')->get();

        return view('admin.users.index', compact('users', 'roles', 'workAreas', 'departments'))
            ->fragmentIf($request->boolean('_live'), 'results');
    }

    public function create()
    {
        $roles = $this->standardRoles;
        $workAreas = $this->workAreas;
        $departments = Department::active()->orderBy('id')->get();
        $gudangDept = Department::where('code', '11')->orWhere('name', 'like', '%Gudang%')->first();
        $machineDepartments = Department::active()
            ->where('code', '!=', '11')
            ->where('name', 'not like', '%Gudang%')
            ->orderBy('id')
            ->get();

        $permissions = Permission::all()->groupBy(function($perm) {
            return explode('.', $perm->name)[0] ?? 'lainnya';
        });

        $presets = $this->getPermissionPresets();

        return view('admin.users.create', compact('roles', 'workAreas', 'departments', 'gudangDept', 'machineDepartments', 'permissions', 'presets'));
    }

    public function store(Request $request)
    {
        $isGlobalRole = in_array($request->role, ['supervisor', 'admin_gudang', 'admin']);

        $rules = [
            'name' => 'required|string|max:255',
            'username' => 'required|string|max:255|unique:users,username',
            'password' => 'required|string|min:8|confirmed',
            'role' => 'required|string|in:supervisor,admin_gudang,admin,kepala,staff,operator',
            'can_access_all_departments' => 'nullable|boolean',
            'signature_file' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
            'phone' => 'nullable|string|max:20',
            'is_active' => 'boolean',
            'permissions' => 'nullable|array',
            'permissions.*' => 'string|exists:permissions,name',
        ];

        if ($isGlobalRole) {
            $rules['work_area'] = 'nullable|string';
            $rules['department_id'] = 'nullable';
        } elseif ($request->role === 'kepala') {
            $rules['work_area'] = 'required|string|in:engineering';
            $rules['department_id'] = 'nullable';
        } else {
            $rules['work_area'] = 'required|string|in:gudang,mesin_center,material_handling,engineering';
            if ($request->work_area === 'mesin_center') {
                $rules['department_id'] = 'required|exists:departments,id';
            } else {
                $rules['department_id'] = 'nullable';
            }
        }

        $validated = $request->validate($rules);

        $roleName = $validated['role'] === 'admin' ? 'admin_gudang' : $validated['role'];
        $gudangDept = Department::where('code', '11')->orWhere('name', 'like', '%Gudang%')->first();

        if ($isGlobalRole) {
            $finalWorkArea = 'semua';
            $finalDeptId = $gudangDept?->id;
            $deptName = 'Seluruh Departemen';
            $canAccessAll = true;
        } else {
            $finalWorkArea = $validated['work_area'];
            if ($finalWorkArea === 'mesin_center') {
                $finalDeptId = $validated['department_id'];
                $deptModel = Department::find($finalDeptId);
                $deptName = $deptModel?->name ?? 'Dept Mesin Center';
                $canAccessAll = $request->boolean('can_access_all_departments');
            } elseif ($finalWorkArea === 'engineering') {
                $finalDeptId = null;
                $deptName = 'Dept Engineering';
                $canAccessAll = $request->boolean('can_access_all_departments');
            } else {
                $finalDeptId = $gudangDept?->id;
                $deptName = $gudangDept?->name ?? 'Dept Gudang';
                $canAccessAll = $request->boolean('can_access_all_departments');
            }
        }

        $signaturePath = null;
        if ($request->hasFile('signature_file')) {
            $signaturePath = $request->file('signature_file')->store('signatures', 'public');
        }

        $user = User::create([
            'name' => $validated['name'],
            'username' => $validated['username'],
            'password' => bcrypt($validated['password']),
            'work_area' => $finalWorkArea,
            'department_id' => $finalDeptId,
            'department' => $deptName,
            'can_access_all_departments' => $canAccessAll,
            'signature_path' => $signaturePath,
            'phone' => $validated['phone'] ?? null,
            'is_active' => $request->has('is_active'),
        ]);

        // Sync Spatie role (pastikan role sudah terdaftar)
        Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
        $user->syncRoles([$roleName]);

        // Sync Direct Permissions selected in checklist
        $user->syncPermissions($request->permissions ?? []);

        // Reset Spatie cached permissions
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        return redirect()->route('admin.users.index')->with('success', 'User dan hak akses otorisasi berhasil dibuat.');
    }

    public function edit(User $user)
    {
        $roles = $this->standardRoles;
        $workAreas = $this->workAreas;
        $departments = Department::active()->orderBy('id')->get();
        $gudangDept = Department::where('code', '11')->orWhere('name', 'like', '%Gudang%')->first();
        $machineDepartments = Department::active()
            ->where('code', '!=', '11')
            ->where('name', 'not like', '%Gudang%')
            ->orderBy('id')
            ->get();

        $permissions = Permission::all()->groupBy(function($perm) {
            return explode('.', $perm->name)[0] ?? 'lainnya';
        });

        // Current assigned permissions (direct + inherited)
        $userPermissions = $user->getAllPermissions()->pluck('name')->toArray();
        $presets = $this->getPermissionPresets();

        return view('admin.users.edit', compact('user', 'roles', 'workAreas', 'departments', 'gudangDept', 'machineDepartments', 'permissions', 'userPermissions', 'presets'));
    }

    public function update(Request $request, User $user)
    {
        $isGlobalRole = in_array($request->role, ['supervisor', 'admin_gudang', 'admin']);

        $rules = [
            'name' => 'required|string|max:255',
            'username' => 'required|string|max:255|unique:users,username,'.$user->id,
            'password' => 'nullable|string|min:8|confirmed',
            'role' => 'required|string|in:supervisor,admin_gudang,admin,kepala,staff,operator',
            'can_access_all_departments' => 'nullable|boolean',
            'signature_file' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
            'phone' => 'nullable|string|max:20',
            'is_active' => 'boolean',
            'permissions' => 'nullable|array',
            'permissions.*' => 'string|exists:permissions,name',
        ];

        if ($isGlobalRole) {
            $rules['work_area'] = 'nullable|string';
            $rules['department_id'] = 'nullable';
        } elseif ($request->role === 'kepala') {
            $rules['work_area'] = 'required|string|in:engineering';
            $rules['department_id'] = 'nullable';
        } else {
            $rules['work_area'] = 'required|string|in:gudang,mesin_center,material_handling,engineering';
            if ($request->work_area === 'mesin_center') {
                $rules['department_id'] = 'required|exists:departments,id';
            } else {
                $rules['department_id'] = 'nullable';
            }
        }

        $validated = $request->validate($rules);

        if ($user->id === auth()->id() && !$request->has('is_active')) {
            return back()->with('error', 'Anda tidak dapat menonaktifkan akun Anda sendiri.');
        }

        $roleName = $validated['role'] === 'admin' ? 'admin_gudang' : $validated['role'];
        $gudangDept = Department::where('code', '11')->orWhere('name', 'like', '%Gudang%')->first();

        if ($isGlobalRole) {
            $finalWorkArea = 'semua';
            $finalDeptId = $gudangDept?->id;
            $deptName = 'Seluruh Departemen';
            $canAccessAll = true;
        } else {
            $finalWorkArea = $validated['work_area'];
            if ($finalWorkArea === 'mesin_center') {
                $finalDeptId = $validated['department_id'];
                $deptModel = Department::find($finalDeptId);
                $deptName = $deptModel?->name ?? 'Dept Mesin Center';
                $canAccessAll = $request->boolean('can_access_all_departments');
            } elseif ($finalWorkArea === 'engineering') {
                $finalDeptId = null;
                $deptName = 'Dept Engineering';
                $canAccessAll = $request->boolean('can_access_all_departments');
            } else {
                $finalDeptId = $gudangDept?->id;
                $deptName = $gudangDept?->name ?? 'Dept Gudang';
                $canAccessAll = $request->boolean('can_access_all_departments');
            }
        }

        $updateData = [
            'name' => $validated['name'],
            'username' => $validated['username'],
            'work_area' => $finalWorkArea,
            'department_id' => $finalDeptId,
            'department' => $deptName,
            'can_access_all_departments' => $canAccessAll,
            'phone' => $validated['phone'] ?? null,
            'is_active' => $request->has('is_active'),
        ];

        if ($request->hasFile('signature_file')) {
            if ($user->signature_path) {
                Storage::disk('public')->delete($user->signature_path);
            }
            $updateData['signature_path'] = $request->file('signature_file')->store('signatures', 'public');
        }

        if (!empty($validated['password'])) {
            $updateData['password'] = bcrypt($validated['password']);
        }

        $user->update($updateData);

        // Sync Spatie role (pastikan role sudah terdaftar)
        Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
        $user->syncRoles([$roleName]);

        // Sync Direct Permissions selected in checklist
        $user->syncPermissions($request->permissions ?? []);

        // Reset Spatie cached permissions
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        return redirect()->route('admin.users.index')->with('success', 'User dan hak akses otorisasi berhasil diperbarui.');
    }

    public function destroy(User $user)
    {
        if ($user->id === auth()->id()) {
            return back()->with('error', 'Anda tidak dapat menghapus akun Anda sendiri.');
        }

        // Prevent deleting the last admin_gudang
        if ($user->hasRole('admin_gudang') && User::role('admin_gudang')->count() <= 1) {
            return back()->with('error', 'Tidak dapat menghapus satu-satunya Admin Gudang.');
        }

        $user->delete();

        return redirect()->route('admin.users.index')->with('success', 'User berhasil dihapus.');
    }

    /**
     * 1-Klik Reset kata sandi pengguna ke default (Adr12345) oleh Admin/Supervisor.
     */
    public function quickResetPassword(Request $request, User $user)
    {
        $defaultPassword = 'Adr12345';

        $user->update([
            'password' => Hash::make($defaultPassword),
        ]);

        // Catat ke Audit Log
        ActivityLogger::system(
            'password_reset',
            "Administrator " . auth()->user()->name . " mereset kata sandi pengguna {$user->name} (@{$user->username}) ke default ({$defaultPassword}).",
            $user,
            [
                'target_user_id' => $user->id,
                'target_username' => $user->username,
                'reset_by' => auth()->id(),
                'default_password' => $defaultPassword,
            ],
            auth()->user()
        );

        return redirect()->route('admin.users.index')
            ->with('success', "Kata sandi untuk pengguna {$user->name} (@{$user->username}) berhasil di-reset ke default: {$defaultPassword}");
    }

    /**
     * Returns preset permission lists mapped to role + work_area.
     */
    protected function getPermissionPresets(): array
    {
        $allPermissions = Permission::pluck('name')->toArray();
        // Demo Mode: Generator Komponen secara default hanya diberikan ke Admin (admin_gudang)
        $supervisorDefaultPermissions = array_values(array_filter(
            $allPermissions,
            fn (string $perm) => !str_starts_with($perm, 'generator-komponen.')
        ));

        return [
            'all' => $allPermissions,
            'supervisor' => $supervisorDefaultPermissions,
            'admin_gudang' => $allPermissions,
            'kepala' => [
                'engineering' => [
                    'master-komponen.view',
                    'generator-komponen.view', 'generator-komponen.approve',
                    'ecr.view', 'ecr.create', 'ecr.approve',
                    'work-request.view',
                    'audit-log.view',
                ],
            ],
            'staff' => [
                'gudang' => [
                    'master-komponen.view', 'master-komponen.create', 'master-komponen.edit', 'master-komponen.export',
                    'transaksi-komponen.view', 'transaksi-komponen.create',
                    'lokasi-rak.view', 'lokasi-rak.create', 'lokasi-rak.edit', 'lokasi-rak.delete',
                    'label-qr.view', 'label-qr.create', 'label-qr.print',
                    'ecr.view', 'ecr.create', 'ecr.approve',
                    'cycle-count.view', 'cycle-count.create',
                    'audit-log.view',
                    'work-request.view', 'work-request.create', 'work-request.print',
                ],
                'mesin_center' => [
                    'work-request.view', 'work-request.approve', 'work-request.process', 'work-request.print',
                    'master-komponen.view',
                ],
                'material_handling' => [
                    'material-handling.view', 'material-handling.manage', 'material-handling.process',
                    'work-request.view',
                    'label-qr.view', 'label-qr.print',
                ],
                'engineering' => [
                    'master-komponen.view',
                    'generator-komponen.view', 'generator-komponen.verify',
                    'ecr.view', 'ecr.create',
                    'work-request.view',
                ],
            ],
            'operator' => [
                'gudang' => [
                    'master-komponen.view',
                    'transaksi-komponen.view', 'transaksi-komponen.create',
                    'ecr.view', 'ecr.create',
                    'cycle-count.view', 'cycle-count.create',
                    'label-qr.view', 'label-qr.create', 'label-qr.print',
                    'work-request.view', 'work-request.create', 'work-request.print',
                ],
                'mesin_center' => [
                    'work-request.view', 'work-request.process', 'work-request.print',
                    'master-komponen.view',
                ],
                'material_handling' => [
                    'material-handling.view', 'material-handling.manage', 'material-handling.process',
                    'work-request.view',
                    'label-qr.view', 'label-qr.print',
                ],
                'engineering' => [
                    'master-komponen.view',
                    'generator-komponen.view',
                    'work-request.view',
                ],
            ],
        ];
    }
}


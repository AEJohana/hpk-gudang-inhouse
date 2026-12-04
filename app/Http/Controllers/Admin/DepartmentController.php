<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\User;
use App\Models\WorkRequest;
use App\Models\WorkRequestStep;
use App\Services\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class DepartmentController extends Controller
{
    /**
     * Display all departments & fabrication stations.
     */
    public function index()
    {
        $departments = Department::withCount('users')
            ->get()
            ->sortBy(fn (Department $dept) => (int) preg_replace('/\D/', '', (string) $dept->code) ?: PHP_INT_MAX)
            ->values();

        return view('admin.departments.index', compact('departments'));
    }

    /**
     * Show form to create a new fabrication station / department.
     */
    public function create()
    {
        $maxCode = Department::pluck('code')
            ->map(fn ($code) => (int) preg_replace('/\D/', '', (string) $code))
            ->max() ?? 0;

        $suggestedCode = (string) ($maxCode + 1);

        return view('admin.departments.create', compact('suggestedCode'));
    }

    /**
     * Store a newly created department.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'code' => 'required|string|max:20|unique:departments,code',
            'name' => 'required|string|max:100',
            'alias' => 'nullable|string|max:120',
            'is_active' => 'nullable|boolean',
        ], [
            'code.required' => 'Kode stasiun / departemen wajib diisi.',
            'code.unique' => 'Kode stasiun / departemen sudah terdaftar.',
            'name.required' => 'Nama stasiun / departemen wajib diisi.',
        ]);

        $normalizedName = $this->normalizeDepartmentName($validated['name']);

        if (Department::whereRaw('LOWER(name) = ?', [strtolower($normalizedName)])->exists()) {
            return back()
                ->withInput()
                ->withErrors(['name' => "Nama departemen {$normalizedName} sudah terdaftar."]);
        }

        $department = Department::create([
            'code' => trim($validated['code']),
            'name' => $normalizedName,
            'alias' => !empty($validated['alias']) ? trim($validated['alias']) : null,
            'is_active' => $request->boolean('is_active', true),
        ]);

        ActivityLogger::system(
            'created',
            "Menambahkan stasiun mesin / departemen baru: [{$department->code}] {$department->name}" . ($department->alias ? " ({$department->alias})" : '') . '.',
            $department
        );

        return redirect()->route('admin.departments.index')
            ->with('success', "Stasiun mesin [{$department->code}] {$department->name} berhasil ditambahkan.");
    }

    /**
     * Show form to edit an existing department.
     */
    public function edit(Department $department)
    {
        $isSystemGudang = $department->code === '11';
        $activeWrCount = WorkRequest::where('is_final', false)
            ->where(function ($q) use ($department) {
                $q->where('dept_pengaju', $department->name)
                    ->orWhere('dept_penerima', $department->name);
            })
            ->count();
        $userCount = $department->users()->count();

        return view('admin.departments.edit', compact(
            'department',
            'isSystemGudang',
            'activeWrCount',
            'userCount'
        ));
    }

    /**
     * Update department with Opsi A policy:
     * - Code is locked (read-only).
     * - Dept Gudang (code '11') name & active status are protected; only alias can be updated.
     * - Changing name syncs bound Users and active (is_final = false) WorkRequests/Steps, preserving completed history.
     */
    public function update(Request $request, Department $department)
    {
        $isSystemGudang = $department->code === '11';

        $validated = $request->validate([
            'name' => [
                $isSystemGudang ? 'nullable' : 'required',
                'string',
                'max:100',
            ],
            'alias' => 'nullable|string|max:120',
            'is_active' => 'nullable|boolean',
        ], [
            'name.required' => 'Nama stasiun / departemen wajib diisi.',
        ]);

        $oldName = (string) $department->name;
        $newName = $isSystemGudang
            ? $oldName
            : $this->normalizeDepartmentName($validated['name']);

        if (!$isSystemGudang && strtolower($oldName) !== strtolower($newName)) {
            $duplicate = Department::where('id', '!=', $department->id)
                ->whereRaw('LOWER(name) = ?', [strtolower($newName)])
                ->exists();

            if ($duplicate) {
                return back()
                    ->withInput()
                    ->withErrors(['name' => "Nama departemen {$newName} sudah digunakan oleh stasiun lain."]);
            }
        }

        $newAlias = !empty($validated['alias']) ? trim($validated['alias']) : null;
        $newActive = $isSystemGudang ? true : $request->boolean('is_active', true);

        $syncStats = ['users' => 0, 'work_requests' => 0, 'steps' => 0];

        DB::transaction(function () use ($department, $oldName, $newName, $newAlias, $newActive, &$syncStats) {
            $department->update([
                'name' => $newName,
                'alias' => $newAlias,
                'is_active' => $newActive,
            ]);

            if ($oldName !== $newName) {
                $syncStats = $this->syncActiveWorkRequestsAndUsers($department, $oldName, $newName);
            }
        });

        Cache::forget('dashboard_kpi_metrics');

        $detailMsg = $oldName !== $newName
            ? " (Rename '{$oldName}' -> '{$newName}': {$syncStats['users']} user, {$syncStats['work_requests']} WR aktif, {$syncStats['steps']} langkah routing disinkronkan; histori selesai tetap utuh)"
            : '';

        ActivityLogger::system(
            'updated',
            "Memperbarui stasiun mesin [{$department->code}] {$department->name}{$detailMsg}.",
            $department
        );

        return redirect()->route('admin.departments.index')
            ->with('success', "Stasiun mesin [{$department->code}] {$department->name} berhasil diperbarui.{$detailMsg}");
    }

    /**
     * Toggle active status of a department (protected for system Gudang code '11').
     */
    public function toggleStatus(Department $department)
    {
        if ($department->code === '11') {
            return back()->with('error', 'Dept Gudang (kode 11) adalah departemen sistem inti dan tidak dapat dinonaktifkan.');
        }

        $department->update(['is_active' => !$department->is_active]);
        $statusLabel = $department->is_active ? 'diaktifkan' : 'dinonaktifkan';

        ActivityLogger::system(
            'updated',
            "Stasiun mesin [{$department->code}] {$department->name} {$statusLabel}.",
            $department
        );

        return back()->with('success', "Stasiun mesin [{$department->code}] {$department->name} berhasil {$statusLabel}.");
    }

    /**
     * Delete department only if unused by any User or WorkRequest/Step.
     */
    public function destroy(Department $department)
    {
        if ($department->code === '11') {
            return back()->with('error', 'Dept Gudang (kode 11) adalah departemen sistem inti dan tidak dapat dihapus.');
        }

        if ($department->users()->exists()) {
            return back()->with('error', "Stasiun [{$department->code}] {$department->name} masih memiliki akun pengguna terdaftar. Nonaktifkan saja agar data user tetap aman.");
        }

        $usedInWr = WorkRequest::where('dept_pengaju', $department->name)
            ->orWhere('dept_penerima', $department->name)
            ->exists();
        $usedInSteps = WorkRequestStep::where('process_name', $department->name)->exists();

        if ($usedInWr || $usedInSteps) {
            return back()->with('error', "Stasiun [{$department->code}] {$department->name} memiliki riwayat Work Request. Gunakan tombol Nonaktifkan agar histori tiket tetap terjaga.");
        }

        $label = "[{$department->code}] {$department->name}";
        $department->delete();

        ActivityLogger::system('deleted', "Menghapus stasiun mesin {$label}.");

        return redirect()->route('admin.departments.index')
            ->with('success', "Stasiun mesin {$label} berhasil dihapus.");
    }

    /**
     * Ensure department name follows the standard "Dept ..." convention used across WR routing.
     */
    private function normalizeDepartmentName(string $rawName): string
    {
        $trimmed = trim(preg_replace('/\s+/', ' ', $rawName) ?? '');
        if ($trimmed === '') {
            return 'Dept Baru';
        }

        if (preg_match('/^dept\s+/i', $trimmed)) {
            return 'Dept ' . trim((string) preg_replace('/^dept\s+/i', '', $trimmed));
        }

        return 'Dept ' . $trimmed;
    }

    /**
     * Synchronize bound users and active (is_final = false) WorkRequests/Steps on department rename.
     * Completed WorkRequests (is_final = true) are intentionally left untouched for audit integrity.
     *
     * @return array{users: int, work_requests: int, steps: int}
     */
    private function syncActiveWorkRequestsAndUsers(Department $department, string $oldName, string $newName): array
    {
        $updatedUsers = User::where('department_id', $department->id)
            ->update(['department' => $newName]);

        $activeWrIds = WorkRequest::where('is_final', false)
            ->where(function ($q) use ($oldName) {
                $q->where('dept_pengaju', $oldName)
                    ->orWhere('dept_penerima', $oldName)
                    ->orWhere('routing_text', 'like', "%{$oldName}%")
                    ->orWhereHas('steps', fn ($sq) => $sq->where('process_name', $oldName));
            })
            ->pluck('id');

        $updatedPengaju = WorkRequest::where('is_final', false)
            ->where('dept_pengaju', $oldName)
            ->update(['dept_pengaju' => $newName]);

        $updatedPenerima = WorkRequest::where('is_final', false)
            ->where('dept_penerima', $oldName)
            ->update(['dept_penerima' => $newName]);

        $updatedSteps = 0;
        if ($activeWrIds->isNotEmpty()) {
            $updatedSteps = WorkRequestStep::whereIn('work_request_id', $activeWrIds)
                ->where('process_name', $oldName)
                ->update(['process_name' => $newName]);

            $activeWrs = WorkRequest::whereIn('id', $activeWrIds)
                ->where('routing_text', 'like', "%{$oldName}%")
                ->get(['id', 'routing_text']);

            foreach ($activeWrs as $wr) {
                $segments = array_map(
                    fn ($seg) => trim($seg) === $oldName ? $newName : trim($seg),
                    explode('->', (string) $wr->routing_text)
                );
                WorkRequest::where('id', $wr->id)->update([
                    'routing_text' => implode(' -> ', $segments),
                ]);
            }
        }

        return [
            'users' => $updatedUsers,
            'work_requests' => max($updatedPengaju, $updatedPenerima, $activeWrIds->count()),
            'steps' => $updatedSteps,
        ];
    }
}

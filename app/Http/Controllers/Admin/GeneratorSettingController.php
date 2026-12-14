<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Component;
use App\Models\ComponentCategory;
use App\Models\ComponentGeneratorItem;
use App\Models\SubAssemblyType;
use App\Services\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class GeneratorSettingController extends Controller
{
    public function index()
    {
        $subAssemblyTypes = SubAssemblyType::ordered()->get();

        $generatorCounts = [];
        if (Schema::hasTable('component_generator_items') && Schema::hasColumn('component_generator_items', 'sub_assembly_type')) {
            $generatorCounts = DB::table('component_generator_items')
                ->whereNotNull('sub_assembly_type')
                ->where('sub_assembly_type', '!=', '')
                ->selectRaw('sub_assembly_type, COUNT(*) as total')
                ->groupBy('sub_assembly_type')
                ->pluck('total', 'sub_assembly_type')
                ->all();
        }

        $componentCounts = [];
        if (Schema::hasTable('components') && Schema::hasColumn('components', 'sub_assembly_type')) {
            $componentCounts = DB::table('components')
                ->whereNotNull('sub_assembly_type')
                ->where('sub_assembly_type', '!=', '')
                ->selectRaw('sub_assembly_type, COUNT(*) as total')
                ->groupBy('sub_assembly_type')
                ->pluck('total', 'sub_assembly_type')
                ->all();
        }

        $activeCategoryCount = Schema::hasTable('component_categories')
            ? ComponentCategory::where('is_active', true)->count()
            : 0;

        $nextSortOrder = ((int) ($subAssemblyTypes->max('sort_order') ?? 0)) + 10;

        return view('admin.generator_settings.index', compact(
            'subAssemblyTypes',
            'generatorCounts',
            'componentCounts',
            'activeCategoryCount',
            'nextSortOrder'
        ));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:120',
            'code' => 'nullable|string|max:80',
            'description' => 'nullable|string|max:255',
            'sort_order' => 'nullable|integer|min:0|max:9999',
            'is_active' => 'nullable|boolean',
        ], [
            'name.required' => 'Nama Tipe Sub Assembly wajib diisi.',
            'name.max' => 'Nama Tipe Sub Assembly maksimal 120 karakter.',
            'sort_order.integer' => 'Urutan tampil harus berupa angka.',
        ]);

        $cleanName = trim((string) preg_replace('/\s+/', ' ', $validated['name']));
        if ($cleanName === '') {
            return back()->withInput()->withErrors(['name' => 'Nama Tipe Sub Assembly wajib diisi.']);
        }

        $duplicateName = SubAssemblyType::whereRaw('LOWER(name) = ?', [strtolower($cleanName)])->exists();
        if ($duplicateName) {
            return back()
                ->withInput()
                ->withErrors(['name' => "Tipe Sub Assembly \"{$cleanName}\" sudah terdaftar."]);
        }

        $baseCode = !empty($validated['code'])
            ? Str::slug(trim((string) $validated['code']), '_')
            : Str::slug($cleanName, '_');
        if ($baseCode === '') {
            $baseCode = 'sub_assembly_' . time();
        }

        $code = substr($baseCode, 0, 72);
        $suffix = 2;
        while (SubAssemblyType::where('code', $code)->exists()) {
            $code = substr($baseCode, 0, 68) . '_' . $suffix;
            $suffix++;
        }

        $sortOrder = isset($validated['sort_order']) && $validated['sort_order'] !== null && $validated['sort_order'] !== ''
            ? (int) $validated['sort_order']
            : ((int) (SubAssemblyType::max('sort_order') ?? 0) + 10);

        $subAssembly = SubAssemblyType::create([
            'code' => $code,
            'name' => $cleanName,
            'description' => !empty($validated['description']) ? trim((string) $validated['description']) : null,
            'sort_order' => $sortOrder,
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : true,
        ]);

        ActivityLogger::system(
            'created',
            "Menambahkan Tipe Sub Assembly Generator Komponen baru: [{$subAssembly->code}] {$subAssembly->name}.",
            $subAssembly
        );

        return redirect()
            ->route('admin.generator-settings.index')
            ->with('success', "Tipe Sub Assembly \"{$subAssembly->name}\" berhasil ditambahkan.");
    }

    public function update(Request $request, SubAssemblyType $subAssemblyType)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:120',
            'description' => 'nullable|string|max:255',
            'sort_order' => 'nullable|integer|min:0|max:9999',
            'is_active' => 'nullable|boolean',
        ], [
            'name.required' => 'Nama Tipe Sub Assembly wajib diisi.',
        ]);

        $cleanName = trim((string) preg_replace('/\s+/', ' ', $validated['name']));
        if ($cleanName === '') {
            return back()->withInput()->withErrors(['name' => 'Nama Tipe Sub Assembly wajib diisi.']);
        }

        $duplicate = SubAssemblyType::where('id', '!=', $subAssemblyType->id)
            ->whereRaw('LOWER(name) = ?', [strtolower($cleanName)])
            ->exists();
        if ($duplicate) {
            return back()
                ->withInput()
                ->withErrors(['name' => "Tipe Sub Assembly \"{$cleanName}\" sudah digunakan oleh opsi lain."]);
        }

        $oldName = (string) $subAssemblyType->name;
        $syncedPendingCount = 0;

        DB::transaction(function () use ($subAssemblyType, $cleanName, $validated, $request, $oldName, &$syncedPendingCount) {
            $subAssemblyType->update([
                'name' => $cleanName,
                'description' => !empty($validated['description']) ? trim((string) $validated['description']) : null,
                'sort_order' => isset($validated['sort_order']) && $validated['sort_order'] !== null && $validated['sort_order'] !== ''
                    ? (int) $validated['sort_order']
                    : $subAssemblyType->sort_order,
                'is_active' => $request->boolean('is_active', $subAssemblyType->is_active),
            ]);

            if ($oldName !== $cleanName && Schema::hasTable('component_generator_items') && Schema::hasColumn('component_generator_items', 'sub_assembly_type')) {
                $syncedPendingCount = ComponentGeneratorItem::where('sub_assembly_type', $oldName)
                    ->whereIn('item_status', ['pending_engineering', 'verified_engineering', 'approved_head'])
                    ->update(['sub_assembly_type' => $cleanName]);
            }
        });

        $syncNote = $syncedPendingCount > 0
            ? " ({$syncedPendingCount} item pengajuan aktif ikut disinkronkan; data final tetap utuh)"
            : '';

        ActivityLogger::system(
            'updated',
            "Memperbarui Tipe Sub Assembly [{$subAssemblyType->code}] dari \"{$oldName}\" menjadi \"{$subAssemblyType->name}\"{$syncNote}.",
            $subAssemblyType
        );

        return redirect()
            ->route('admin.generator-settings.index')
            ->with('success', "Tipe Sub Assembly \"{$subAssemblyType->name}\" berhasil diperbarui.{$syncNote}");
    }

    public function toggleStatus(SubAssemblyType $subAssemblyType)
    {
        $subAssemblyType->update([
            'is_active' => !$subAssemblyType->is_active,
        ]);

        $label = $subAssemblyType->is_active ? 'diaktifkan' : 'dinonaktifkan';

        ActivityLogger::system(
            'updated',
            "Tipe Sub Assembly [{$subAssemblyType->code}] {$subAssemblyType->name} {$label}.",
            $subAssemblyType
        );

        return redirect()
            ->route('admin.generator-settings.index')
            ->with('success', "Tipe Sub Assembly \"{$subAssemblyType->name}\" berhasil {$label}.");
    }

    public function destroy(SubAssemblyType $subAssemblyType)
    {
        $usedInGenerator = Schema::hasTable('component_generator_items')
            && Schema::hasColumn('component_generator_items', 'sub_assembly_type')
            && ComponentGeneratorItem::where('sub_assembly_type', $subAssemblyType->name)->exists();

        $usedInMaster = Schema::hasTable('components')
            && Schema::hasColumn('components', 'sub_assembly_type')
            && Component::where('sub_assembly_type', $subAssemblyType->name)->exists();

        if ($usedInGenerator || $usedInMaster) {
            return redirect()
                ->route('admin.generator-settings.index')
                ->with('error', "Tipe Sub Assembly \"{$subAssemblyType->name}\" sudah dipakai pada data Generator Komponen / Master Komponen. Gunakan tombol Nonaktifkan agar histori tetap terjaga.");
        }

        $label = "[{$subAssemblyType->code}] {$subAssemblyType->name}";
        $subAssemblyType->delete();

        ActivityLogger::system('deleted', "Menghapus Tipe Sub Assembly {$label}.");

        return redirect()
            ->route('admin.generator-settings.index')
            ->with('success', "Tipe Sub Assembly {$label} berhasil dihapus.");
    }
}

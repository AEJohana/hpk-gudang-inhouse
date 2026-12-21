<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Component;
use App\Models\ComponentCategory;
use App\Models\ComponentGeneratorItem;
use App\Models\GeneratorUnitType;
use App\Models\SubAssemblyType;
use App\Services\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class GeneratorSettingController extends Controller
{
    public function index(Request $request)
    {
        $requestedTab = (string) old('_tab', $request->query('tab', 'sub_assembly'));
        $activeTab = in_array($requestedTab, ['sub_assembly', 'category', 'unit'], true)
            ? $requestedTab
            : 'sub_assembly';

        $subAssemblyTypes = Schema::hasTable('sub_assembly_types')
            ? SubAssemblyType::ordered()->get()
            : collect();

        $categories = Schema::hasTable('component_categories')
            ? ComponentCategory::orderBy('order')->orderBy('name')->get()
            : collect();

        $unitTypes = Schema::hasTable('generator_unit_types')
            ? GeneratorUnitType::ordered()->get()
            : collect();

        // 1. Pemakaian Tipe Sub Assembly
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

        // 2. Pemakaian Kategori Komponen (Single Source of Truth -> component_categories)
        $catGeneratorCounts = [];
        $catComponentCounts = [];
        if ($categories->isNotEmpty()) {
            $genByCatCode = [];
            if (Schema::hasTable('component_generator_items') && Schema::hasColumn('component_generator_items', 'category')) {
                $rows = DB::table('component_generator_items')
                    ->whereNotNull('category')
                    ->where('category', '!=', '')
                    ->selectRaw('LOWER(category) as cat_key, COUNT(*) as total')
                    ->groupBy(DB::raw('LOWER(category)'))
                    ->get();
                foreach ($rows as $row) {
                    $genByCatCode[(string) $row->cat_key] = (int) $row->total;
                }
            }

            $compByCatId = [];
            $compByCatCodeOnly = [];
            if (Schema::hasTable('components')) {
                $hasCatIdCol = Schema::hasColumn('components', 'component_category_id');
                $hasCatCodeCol = Schema::hasColumn('components', 'category');

                if ($hasCatIdCol) {
                    $compByCatId = DB::table('components')
                        ->whereNotNull('component_category_id')
                        ->selectRaw('component_category_id, COUNT(*) as total')
                        ->groupBy('component_category_id')
                        ->pluck('total', 'component_category_id')
                        ->all();
                }

                if ($hasCatCodeCol) {
                    $codeQuery = DB::table('components')
                        ->whereNotNull('category')
                        ->where('category', '!=', '');
                    if ($hasCatIdCol) {
                        $codeQuery->whereNull('component_category_id');
                    }
                    $rows = $codeQuery
                        ->selectRaw('LOWER(category) as cat_key, COUNT(*) as total')
                        ->groupBy(DB::raw('LOWER(category)'))
                        ->get();
                    foreach ($rows as $row) {
                        $compByCatCodeOnly[(string) $row->cat_key] = (int) $row->total;
                    }
                }
            }

            foreach ($categories as $cat) {
                $codeKey = strtolower(trim((string) $cat->code));
                $catGeneratorCounts[$cat->id] = (int) ($genByCatCode[$codeKey] ?? 0);
                $catComponentCounts[$cat->id] = (int) ($compByCatId[$cat->id] ?? 0) + (int) ($compByCatCodeOnly[$codeKey] ?? 0);
            }
        }

        // 3. Pemakaian Tipe Unit
        $unitGeneratorCounts = [];
        if (Schema::hasTable('component_generator_items') && Schema::hasColumn('component_generator_items', 'unit_type')) {
            $unitGeneratorCounts = DB::table('component_generator_items')
                ->whereNotNull('unit_type')
                ->where('unit_type', '!=', '')
                ->selectRaw('unit_type, COUNT(*) as total')
                ->groupBy('unit_type')
                ->pluck('total', 'unit_type')
                ->all();
        }

        $unitComponentCounts = [];
        if (Schema::hasTable('components') && Schema::hasColumn('components', 'unit_type')) {
            $unitComponentCounts = DB::table('components')
                ->whereNotNull('unit_type')
                ->where('unit_type', '!=', '')
                ->selectRaw('unit_type, COUNT(*) as total')
                ->groupBy('unit_type')
                ->pluck('total', 'unit_type')
                ->all();
        }

        $activeCategoryCount = $categories->where('is_active', true)->count();
        $nextSortOrder = ((int) ($subAssemblyTypes->max('sort_order') ?? 0)) + 10;
        $nextCategoryOrder = ((int) ($categories->max('order') ?? 0)) + 1;
        $nextUnitSortOrder = ((int) ($unitTypes->max('sort_order') ?? 0)) + 10;

        return view('admin.generator_settings.index', compact(
            'activeTab',
            'subAssemblyTypes',
            'categories',
            'unitTypes',
            'generatorCounts',
            'componentCounts',
            'catGeneratorCounts',
            'catComponentCounts',
            'unitGeneratorCounts',
            'unitComponentCounts',
            'activeCategoryCount',
            'nextSortOrder',
            'nextCategoryOrder',
            'nextUnitSortOrder'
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

    // =========================================================================
    // TAB 2: KATEGORI KOMPONEN (Single Source of Truth -> component_categories)
    // =========================================================================

    public function storeCategory(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:120',
            'code' => 'nullable|string|max:80',
            'description' => 'nullable|string|max:255',
            'order' => 'nullable|integer|min:0|max:9999',
            'is_active' => 'nullable|boolean',
        ], [
            'name.required' => 'Nama Kategori Komponen wajib diisi.',
            'name.max' => 'Nama Kategori Komponen maksimal 120 karakter.',
            'order.integer' => 'Urutan tampil harus berupa angka.',
        ]);

        $cleanName = trim((string) preg_replace('/\s+/', ' ', $validated['name']));
        if ($cleanName === '') {
            return redirect()
                ->route('admin.generator-settings.index', ['tab' => 'category'])
                ->withInput()
                ->withErrors(['name' => 'Nama Kategori Komponen wajib diisi.']);
        }

        $duplicateName = ComponentCategory::whereRaw('LOWER(name) = ?', [strtolower($cleanName)])->exists();
        if ($duplicateName) {
            return redirect()
                ->route('admin.generator-settings.index', ['tab' => 'category'])
                ->withInput()
                ->withErrors(['name' => "Kategori Komponen \"{$cleanName}\" sudah terdaftar."]);
        }

        $baseCode = !empty($validated['code'])
            ? Str::slug(trim((string) $validated['code']), '_')
            : Str::slug($cleanName, '_');
        if ($baseCode === '') {
            $baseCode = 'kategori_' . time();
        }

        $code = substr($baseCode, 0, 72);
        $suffix = 2;
        while (ComponentCategory::withTrashed()->where('code', $code)->exists()) {
            $code = substr($baseCode, 0, 68) . '_' . $suffix;
            $suffix++;
        }

        $order = isset($validated['order']) && $validated['order'] !== null && $validated['order'] !== ''
            ? (int) $validated['order']
            : ((int) (ComponentCategory::max('order') ?? 0) + 1);

        $category = ComponentCategory::create([
            'code' => $code,
            'name' => $cleanName,
            'description' => !empty($validated['description']) ? trim((string) $validated['description']) : null,
            'order' => $order,
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : true,
            'has_expiry' => false,
            'default_min_stock' => 0,
        ]);

        ActivityLogger::system(
            'created',
            "Menambahkan Kategori Komponen baru via Pengaturan Generator: [{$category->code}] {$category->name}.",
            $category
        );

        return redirect()
            ->route('admin.generator-settings.index', ['tab' => 'category'])
            ->with('success', "Kategori Komponen \"{$category->name}\" berhasil ditambahkan dan langsung sinkron ke Generator & Master Komponen.");
    }

    public function updateCategory(Request $request, ComponentCategory $componentCategory)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:120',
            'description' => 'nullable|string|max:255',
            'order' => 'nullable|integer|min:0|max:9999',
            'is_active' => 'nullable|boolean',
        ], [
            'name.required' => 'Nama Kategori Komponen wajib diisi.',
        ]);

        $cleanName = trim((string) preg_replace('/\s+/', ' ', $validated['name']));
        if ($cleanName === '') {
            return redirect()
                ->route('admin.generator-settings.index', ['tab' => 'category'])
                ->withInput()
                ->withErrors(['name' => 'Nama Kategori Komponen wajib diisi.']);
        }

        $duplicate = ComponentCategory::where('id', '!=', $componentCategory->id)
            ->whereRaw('LOWER(name) = ?', [strtolower($cleanName)])
            ->exists();
        if ($duplicate) {
            return redirect()
                ->route('admin.generator-settings.index', ['tab' => 'category'])
                ->withInput()
                ->withErrors(['name' => "Kategori Komponen \"{$cleanName}\" sudah digunakan oleh kategori lain."]);
        }

        $oldName = (string) $componentCategory->name;

        // Kode (code) dijaga tetap stabil agar relasi Master Komponen & histori Generator tidak putus
        $componentCategory->update([
            'name' => $cleanName,
            'description' => !empty($validated['description']) ? trim((string) $validated['description']) : null,
            'order' => isset($validated['order']) && $validated['order'] !== null && $validated['order'] !== ''
                ? (int) $validated['order']
                : $componentCategory->order,
            'is_active' => $request->boolean('is_active', (bool) $componentCategory->is_active),
        ]);

        ActivityLogger::system(
            'updated',
            "Memperbarui Kategori Komponen [{$componentCategory->code}] dari \"{$oldName}\" menjadi \"{$componentCategory->name}\" via Pengaturan Generator.",
            $componentCategory
        );

        return redirect()
            ->route('admin.generator-settings.index', ['tab' => 'category'])
            ->with('success', "Kategori Komponen \"{$componentCategory->name}\" berhasil diperbarui.");
    }

    public function toggleCategory(ComponentCategory $componentCategory)
    {
        $componentCategory->update([
            'is_active' => !$componentCategory->is_active,
        ]);

        $label = $componentCategory->is_active ? 'diaktifkan' : 'dinonaktifkan';

        ActivityLogger::system(
            'updated',
            "Kategori Komponen [{$componentCategory->code}] {$componentCategory->name} {$label} via Pengaturan Generator.",
            $componentCategory
        );

        return redirect()
            ->route('admin.generator-settings.index', ['tab' => 'category'])
            ->with('success', "Kategori Komponen \"{$componentCategory->name}\" berhasil {$label}.");
    }

    public function destroyCategory(ComponentCategory $componentCategory)
    {
        $codeLower = strtolower(trim((string) $componentCategory->code));

        $usedInComponents = Schema::hasTable('components') && Component::where(function ($q) use ($componentCategory, $codeLower) {
            if (Schema::hasColumn('components', 'component_category_id')) {
                $q->orWhere('component_category_id', $componentCategory->id);
            }
            if (Schema::hasColumn('components', 'category') && $codeLower !== '') {
                $q->orWhereRaw('LOWER(category) = ?', [$codeLower]);
            }
        })->exists();

        $usedInGenerator = Schema::hasTable('component_generator_items')
            && Schema::hasColumn('component_generator_items', 'category')
            && $codeLower !== ''
            && ComponentGeneratorItem::whereRaw('LOWER(category) = ?', [$codeLower])->exists();

        if ($usedInComponents || $usedInGenerator) {
            return redirect()
                ->route('admin.generator-settings.index', ['tab' => 'category'])
                ->with('error', "Kategori Komponen \"{$componentCategory->name}\" sudah dipakai pada data Master Komponen / Generator. Gunakan tombol Nonaktifkan agar histori tetap terjaga.");
        }

        $label = "[{$componentCategory->code}] {$componentCategory->name}";
        $componentCategory->delete();

        ActivityLogger::system('deleted', "Menghapus Kategori Komponen {$label} via Pengaturan Generator.");

        return redirect()
            ->route('admin.generator-settings.index', ['tab' => 'category'])
            ->with('success', "Kategori Komponen {$label} berhasil dihapus.");
    }

    // =========================================================================
    // TAB 3: TIPE UNIT ("UNTUK UNIT APA" -> generator_unit_types)
    // =========================================================================

    public function storeUnitType(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:120',
            'code' => 'nullable|string|max:80',
            'description' => 'nullable|string|max:255',
            'sort_order' => 'nullable|integer|min:0|max:9999',
            'is_active' => 'nullable|boolean',
        ], [
            'name.required' => 'Nama Tipe Unit wajib diisi.',
            'name.max' => 'Nama Tipe Unit maksimal 120 karakter.',
            'sort_order.integer' => 'Urutan tampil harus berupa angka.',
        ]);

        $cleanName = trim((string) preg_replace('/\s+/', ' ', $validated['name']));
        if ($cleanName === '') {
            return redirect()
                ->route('admin.generator-settings.index', ['tab' => 'unit'])
                ->withInput()
                ->withErrors(['name' => 'Nama Tipe Unit wajib diisi.']);
        }

        $duplicateName = GeneratorUnitType::whereRaw('LOWER(name) = ?', [strtolower($cleanName)])->exists();
        if ($duplicateName) {
            return redirect()
                ->route('admin.generator-settings.index', ['tab' => 'unit'])
                ->withInput()
                ->withErrors(['name' => "Tipe Unit \"{$cleanName}\" sudah terdaftar."]);
        }

        $baseCode = !empty($validated['code'])
            ? Str::slug(trim((string) $validated['code']), '_')
            : Str::slug($cleanName, '_');
        if ($baseCode === '') {
            $baseCode = 'unit_' . time();
        }

        $code = substr($baseCode, 0, 72);
        $suffix = 2;
        while (GeneratorUnitType::where('code', $code)->exists()) {
            $code = substr($baseCode, 0, 68) . '_' . $suffix;
            $suffix++;
        }

        $sortOrder = isset($validated['sort_order']) && $validated['sort_order'] !== null && $validated['sort_order'] !== ''
            ? (int) $validated['sort_order']
            : ((int) (GeneratorUnitType::max('sort_order') ?? 0) + 10);

        $unitType = GeneratorUnitType::create([
            'code' => $code,
            'name' => $cleanName,
            'description' => !empty($validated['description']) ? trim((string) $validated['description']) : null,
            'sort_order' => $sortOrder,
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : true,
        ]);

        ActivityLogger::system(
            'created',
            "Menambahkan Tipe Unit Generator Komponen baru: [{$unitType->code}] {$unitType->name}.",
            $unitType
        );

        return redirect()
            ->route('admin.generator-settings.index', ['tab' => 'unit'])
            ->with('success', "Tipe Unit \"{$unitType->name}\" berhasil ditambahkan.");
    }

    public function updateUnitType(Request $request, GeneratorUnitType $generatorUnitType)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:120',
            'description' => 'nullable|string|max:255',
            'sort_order' => 'nullable|integer|min:0|max:9999',
            'is_active' => 'nullable|boolean',
        ], [
            'name.required' => 'Nama Tipe Unit wajib diisi.',
        ]);

        $cleanName = trim((string) preg_replace('/\s+/', ' ', $validated['name']));
        if ($cleanName === '') {
            return redirect()
                ->route('admin.generator-settings.index', ['tab' => 'unit'])
                ->withInput()
                ->withErrors(['name' => 'Nama Tipe Unit wajib diisi.']);
        }

        $duplicate = GeneratorUnitType::where('id', '!=', $generatorUnitType->id)
            ->whereRaw('LOWER(name) = ?', [strtolower($cleanName)])
            ->exists();
        if ($duplicate) {
            return redirect()
                ->route('admin.generator-settings.index', ['tab' => 'unit'])
                ->withInput()
                ->withErrors(['name' => "Tipe Unit \"{$cleanName}\" sudah digunakan oleh opsi lain."]);
        }

        $oldName = (string) $generatorUnitType->name;
        $syncedPendingCount = 0;

        DB::transaction(function () use ($generatorUnitType, $cleanName, $validated, $request, $oldName, &$syncedPendingCount) {
            $generatorUnitType->update([
                'name' => $cleanName,
                'description' => !empty($validated['description']) ? trim((string) $validated['description']) : null,
                'sort_order' => isset($validated['sort_order']) && $validated['sort_order'] !== null && $validated['sort_order'] !== ''
                    ? (int) $validated['sort_order']
                    : $generatorUnitType->sort_order,
                'is_active' => $request->boolean('is_active', $generatorUnitType->is_active),
            ]);

            if ($oldName !== $cleanName && Schema::hasTable('component_generator_items') && Schema::hasColumn('component_generator_items', 'unit_type')) {
                $syncedPendingCount = ComponentGeneratorItem::where('unit_type', $oldName)
                    ->whereIn('item_status', ['pending_engineering', 'verified_engineering', 'approved_head'])
                    ->update(['unit_type' => $cleanName]);
            }
        });

        $syncNote = $syncedPendingCount > 0
            ? " ({$syncedPendingCount} item pengajuan aktif ikut disinkronkan; data final tetap utuh)"
            : '';

        ActivityLogger::system(
            'updated',
            "Memperbarui Tipe Unit [{$generatorUnitType->code}] dari \"{$oldName}\" menjadi \"{$generatorUnitType->name}\"{$syncNote}.",
            $generatorUnitType
        );

        return redirect()
            ->route('admin.generator-settings.index', ['tab' => 'unit'])
            ->with('success', "Tipe Unit \"{$generatorUnitType->name}\" berhasil diperbarui.{$syncNote}");
    }

    public function toggleUnitType(GeneratorUnitType $generatorUnitType)
    {
        $generatorUnitType->update([
            'is_active' => !$generatorUnitType->is_active,
        ]);

        $label = $generatorUnitType->is_active ? 'diaktifkan' : 'dinonaktifkan';

        ActivityLogger::system(
            'updated',
            "Tipe Unit [{$generatorUnitType->code}] {$generatorUnitType->name} {$label}.",
            $generatorUnitType
        );

        return redirect()
            ->route('admin.generator-settings.index', ['tab' => 'unit'])
            ->with('success', "Tipe Unit \"{$generatorUnitType->name}\" berhasil {$label}.");
    }

    public function destroyUnitType(GeneratorUnitType $generatorUnitType)
    {
        $usedInGenerator = Schema::hasTable('component_generator_items')
            && Schema::hasColumn('component_generator_items', 'unit_type')
            && ComponentGeneratorItem::where('unit_type', $generatorUnitType->name)->exists();

        $usedInMaster = Schema::hasTable('components')
            && Schema::hasColumn('components', 'unit_type')
            && Component::where('unit_type', $generatorUnitType->name)->exists();

        if ($usedInGenerator || $usedInMaster) {
            return redirect()
                ->route('admin.generator-settings.index', ['tab' => 'unit'])
                ->with('error', "Tipe Unit \"{$generatorUnitType->name}\" sudah dipakai pada data Generator Komponen / Master Komponen. Gunakan tombol Nonaktifkan agar histori tetap terjaga.");
        }

        $label = "[{$generatorUnitType->code}] {$generatorUnitType->name}";
        $generatorUnitType->delete();

        ActivityLogger::system('deleted', "Menghapus Tipe Unit {$label}.");

        return redirect()
            ->route('admin.generator-settings.index', ['tab' => 'unit'])
            ->with('success', "Tipe Unit {$label} berhasil dihapus.");
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BomCodeMaster;
use App\Models\BomCodeStructure;
use App\Models\Component;
use App\Models\ComponentCategory;
use App\Models\ComponentGeneratorItem;
use App\Services\ActivityLogger;
use App\Services\BomCodeGeneratorService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class GeneratorSettingController extends Controller
{
    public function __construct(
        protected BomCodeGeneratorService $bomGenerator
    ) {
    }

    public function index(Request $request)
    {
        // Smart redirect untuk bookmark / tautan lama (?tab=sub_assembly & ?tab=unit) ke Master Kode BoM (Single Source of Truth)
        $queryTab = (string) $request->query('tab', '');
        if ($queryTab === 'sub_assembly') {
            return redirect()->route('admin.generator-settings.index', [
                'tab' => 'bom_master',
                'bom_group' => 'sub_assembly',
            ]);
        }
        if ($queryTab === 'unit') {
            return redirect()->route('admin.generator-settings.index', [
                'tab' => 'bom_master',
                'bom_group' => 'karoseri',
            ]);
        }

        $requestedTab = (string) old('_tab', $queryTab !== '' ? $queryTab : 'category');
        $activeTab = in_array($requestedTab, ['category', 'bom_master', 'bom_structure'], true)
            ? $requestedTab
            : 'category';

        $bomGroupDefs = BomCodeGeneratorService::groupDefinitions();
        $requestedBomGroup = (string) old('group_key', $request->query('bom_group', 'karoseri'));
        $activeBomGroup = array_key_exists($requestedBomGroup, $bomGroupDefs)
            ? $requestedBomGroup
            : 'karoseri';

        $categories = Schema::hasTable('component_categories')
            ? ComponentCategory::orderBy('order')->orderBy('name')->get()
            : collect();

        // 1. Pemakaian Kategori Komponen (Single Source of Truth -> component_categories)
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

        // Pemakaian nama Sub Assembly & Karoseri pada pengajuan Generator & Master Komponen
        $saGeneratorCounts = [];
        $saComponentCounts = [];
        $unitGeneratorCounts = [];
        $unitComponentCounts = [];

        if (Schema::hasTable('component_generator_items')) {
            if (Schema::hasColumn('component_generator_items', 'sub_assembly_type')) {
                $saGeneratorCounts = DB::table('component_generator_items')
                    ->whereNotNull('sub_assembly_type')
                    ->where('sub_assembly_type', '!=', '')
                    ->selectRaw('sub_assembly_type, COUNT(*) as total')
                    ->groupBy('sub_assembly_type')
                    ->pluck('total', 'sub_assembly_type')
                    ->all();
            }
            if (Schema::hasColumn('component_generator_items', 'unit_type')) {
                $unitGeneratorCounts = DB::table('component_generator_items')
                    ->whereNotNull('unit_type')
                    ->where('unit_type', '!=', '')
                    ->selectRaw('unit_type, COUNT(*) as total')
                    ->groupBy('unit_type')
                    ->pluck('total', 'unit_type')
                    ->all();
            }
        }

        if (Schema::hasTable('components')) {
            if (Schema::hasColumn('components', 'sub_assembly_type')) {
                $saComponentCounts = DB::table('components')
                    ->whereNotNull('sub_assembly_type')
                    ->where('sub_assembly_type', '!=', '')
                    ->selectRaw('sub_assembly_type, COUNT(*) as total')
                    ->groupBy('sub_assembly_type')
                    ->pluck('total', 'sub_assembly_type')
                    ->all();
            }
            if (Schema::hasColumn('components', 'unit_type')) {
                $unitComponentCounts = DB::table('components')
                    ->whereNotNull('unit_type')
                    ->where('unit_type', '!=', '')
                    ->selectRaw('unit_type, COUNT(*) as total')
                    ->groupBy('unit_type')
                    ->pluck('total', 'unit_type')
                    ->all();
            }
        }

        $activeCategoryCount = $categories->where('is_active', true)->count();
        $nextCategoryOrder = ((int) ($categories->max('order') ?? 0)) + 1;

        // 2. Master Kode BoM (9 Grup Kamus Resmi EPC-FO-018)
        $allBomMasters = Schema::hasTable('bom_code_masters')
            ? BomCodeMaster::ordered()->get()
            : collect();

        $bomMastersByGroup = [];
        $bomMasterCounts = [];
        $bomMasterActiveCounts = [];
        foreach (array_keys($bomGroupDefs) as $gk) {
            $groupItems = $allBomMasters->where('group_key', $gk)->values();
            $bomMastersByGroup[$gk] = $groupItems;
            $bomMasterCounts[$gk] = $groupItems->count();
            $bomMasterActiveCounts[$gk] = $groupItems->where('is_active', true)->count();
        }
        $bomMastersTotal = $allBomMasters->count();
        $bomMastersActive = $allBomMasters->where('is_active', true)->count();

        // 3. Struktur Kode BoM (Level 1 A, Level 2 S Dinamis, Level 3 C)
        $bomStructures = Schema::hasTable('bom_code_structures')
            ? BomCodeStructure::ordered()->get()
            : collect();
        $bomStructuresActive = $bomStructures->where('is_active', true)->count();

        // Pemetaan referensi & pemakaian operasional Master Kode BoM (untuk proteksi hapus & kunci kode aman)
        $bomMasterRefCounts = [];
        $bomMasterUsageCounts = [];
        foreach ($allBomMasters as $m) {
            $bomRefs = 0;
            $genUsed = 0;
            $compUsed = 0;

            if ($m->group_key === 'karoseri') {
                $bomRefs += $allBomMasters->where('group_key', 'body')->where('parent_code', $m->code)->count();
                $genUsed = (int) ($unitGeneratorCounts[$m->name] ?? 0);
                $compUsed = (int) ($unitComponentCounts[$m->name] ?? 0);
            } elseif ($m->group_key === 'sub_assembly') {
                $bomRefs += $allBomMasters->where('group_key', 'special_char')->where('parent_code', $m->code)->count();
                $bomRefs += $bomStructures->where('level_code', 'S')->where('sub_assembly_code', $m->code)->count();
                $genUsed = (int) ($saGeneratorCounts[$m->name] ?? 0);
                $compUsed = (int) ($saComponentCounts[$m->name] ?? 0);
            }

            $bomMasterRefCounts[$m->id] = $bomRefs;
            $bomMasterUsageCounts[$m->id] = [
                'gen' => $genUsed,
                'comp' => $compUsed,
                'total' => $genUsed + $compUsed,
            ];
        }

        $bomBuilderConfig = $this->bomGenerator->getBuilderConfigPayload();
        $bomSegmentTypes = BomCodeGeneratorService::segmentTypes();
        $bomPreviewUrl = route('component-generators.bom.preview');

        $existingLevel2SaCodes = $bomStructures
            ->where('level_code', 'S')
            ->pluck('sub_assembly_code')
            ->filter()
            ->map(fn ($c) => strtoupper((string) $c))
            ->all();

        $bomAvailableLevel2SubAssemblies = ($bomMastersByGroup['sub_assembly'] ?? collect())
            ->filter(fn ($sa) => !in_array(strtoupper((string) $sa->code), $existingLevel2SaCodes, true))
            ->values();

        $nextBomMasterSortOrders = [];
        foreach (array_keys($bomGroupDefs) as $gk) {
            $nextBomMasterSortOrders[$gk] = ((int) ($bomMastersByGroup[$gk]->max('sort_order') ?? 0)) + 10;
        }
        $nextBomStructureOrder = ((int) ($bomStructures->max('sort_order') ?? 30)) + 1;

        return view('admin.generator_settings.index', compact(
            'activeTab',
            'activeBomGroup',
            'categories',
            'catGeneratorCounts',
            'catComponentCounts',
            'activeCategoryCount',
            'nextCategoryOrder',
            'bomGroupDefs',
            'bomMastersByGroup',
            'bomMasterCounts',
            'bomMasterActiveCounts',
            'bomMastersTotal',
            'bomMastersActive',
            'bomMasterRefCounts',
            'bomMasterUsageCounts',
            'bomStructures',
            'bomStructuresActive',
            'bomBuilderConfig',
            'bomSegmentTypes',
            'bomPreviewUrl',
            'bomAvailableLevel2SubAssemblies',
            'nextBomMasterSortOrders',
            'nextBomStructureOrder'
        ));
    }

    // =========================================================================
    // TAB 1: KATEGORI KOMPONEN (Single Source of Truth -> component_categories)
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
    // TAB 2: MASTER KODE BoM (9 GRUP KAMUS RESMI EPC-FO-018)
    // =========================================================================

    public function storeBomMaster(Request $request)
    {
        $groupDefs = BomCodeGeneratorService::groupDefinitions();
        $validGroups = implode(',', array_keys($groupDefs));

        $validated = $request->validate([
            'group_key' => "required|string|in:{$validGroups}",
            'code' => 'required|string|max:20',
            'name' => 'required|string|max:120',
            'description' => 'nullable|string|max:255',
            'parent_code' => 'nullable|string|max:20',
            'sort_order' => 'nullable|integer|min:0|max:9999',
            'is_active' => 'nullable|boolean',
        ], [
            'group_key.required' => 'Grup Master Kode BoM wajib dipilih.',
            'code.required' => 'Kode BoM wajib diisi.',
            'name.required' => 'Nama Master Kode BoM wajib diisi.',
        ]);

        $groupKey = $validated['group_key'];
        $def = $groupDefs[$groupKey];
        $expectedLen = (int) $def['code_length'];
        $cleanCode = strtoupper(trim((string) $validated['code']));
        $cleanName = trim((string) preg_replace('/\s+/', ' ', $validated['name']));

        if (!preg_match('/^[A-Z0-9]{' . $expectedLen . '}$/', $cleanCode)) {
            return redirect()
                ->route('admin.generator-settings.index', ['tab' => 'bom_master', 'bom_group' => $groupKey])
                ->withInput()
                ->withErrors(['code' => "Kode pada grup {$def['label']} wajib tepat {$expectedLen} karakter huruf kapital/angka (A–Z, 0–9)."]);
        }

        if ($cleanName === '') {
            return redirect()
                ->route('admin.generator-settings.index', ['tab' => 'bom_master', 'bom_group' => $groupKey])
                ->withInput()
                ->withErrors(['name' => 'Nama Master Kode BoM wajib diisi.']);
        }

        $parentGroupKey = $def['parent_group'] ?? null;
        $parentCode = null;

        if ($parentGroupKey !== null) {
            $rawParent = strtoupper(trim((string) ($validated['parent_code'] ?? '')));
            if ($groupKey === 'body' && $rawParent === '') {
                return redirect()
                    ->route('admin.generator-settings.index', ['tab' => 'bom_master', 'bom_group' => $groupKey])
                    ->withInput()
                    ->withErrors(['parent_code' => 'Tipe Karoseri induk wajib dipilih untuk Tipe Body.']);
            }
            if ($rawParent !== '') {
                $parentExists = BomCodeMaster::forGroup($parentGroupKey)->where('code', $rawParent)->exists();
                if (!$parentExists) {
                    return redirect()
                        ->route('admin.generator-settings.index', ['tab' => 'bom_master', 'bom_group' => $groupKey])
                        ->withInput()
                        ->withErrors(['parent_code' => "Kode induk \"{$rawParent}\" tidak terdaftar pada grup {$def['parent_label']}."]);
                }
                $parentCode = $rawParent;
            }
        }

        $dupQuery = BomCodeMaster::forGroup($groupKey)->where('code', $cleanCode);
        if ($parentCode === null) {
            $dupQuery->whereNull('parent_code');
        } else {
            $dupQuery->where('parent_code', $parentCode);
        }

        if ($dupQuery->exists()) {
            $scopeLabel = $parentCode ? " (induk {$parentCode})" : '';

            return redirect()
                ->route('admin.generator-settings.index', ['tab' => 'bom_master', 'bom_group' => $groupKey])
                ->withInput()
                ->withErrors(['code' => "Kode \"{$cleanCode}\"{$scopeLabel} sudah terdaftar pada grup {$def['label']}."]);
        }

        $sortOrder = isset($validated['sort_order']) && $validated['sort_order'] !== null && $validated['sort_order'] !== ''
            ? (int) $validated['sort_order']
            : ((int) (BomCodeMaster::forGroup($groupKey)->max('sort_order') ?? 0) + 10);

        $master = BomCodeMaster::create([
            'group_key' => $groupKey,
            'code' => $cleanCode,
            'name' => $cleanName,
            'description' => !empty($validated['description']) ? trim((string) $validated['description']) : null,
            'parent_group_key' => $parentGroupKey,
            'parent_code' => $parentCode,
            'sort_order' => $sortOrder,
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : true,
        ]);

        ActivityLogger::system(
            'created',
            "Menambahkan Master Kode BoM ({$def['label']}): [{$master->code}] {$master->name}" . ($master->parent_code ? " (induk: {$master->parent_code})" : '') . '.',
            $master
        );

        return redirect()
            ->route('admin.generator-settings.index', ['tab' => 'bom_master', 'bom_group' => $groupKey])
            ->with('success', "Master Kode BoM [{$master->code}] {$master->name} ({$def['label']}) berhasil ditambahkan.");
    }

    public function updateBomMaster(Request $request, BomCodeMaster $bomCodeMaster)
    {
        $groupDefs = BomCodeGeneratorService::groupDefinitions();
        $groupKey = $bomCodeMaster->group_key;
        $def = $groupDefs[$groupKey] ?? ['label' => $groupKey, 'code_length' => strlen((string) $bomCodeMaster->code), 'parent_group' => $bomCodeMaster->parent_group_key, 'parent_label' => 'Induk'];
        $expectedLen = (int) $def['code_length'];

        $validated = $request->validate([
            'code' => 'required|string|max:20',
            'name' => 'required|string|max:120',
            'description' => 'nullable|string|max:255',
            'parent_code' => 'nullable|string|max:20',
            'sort_order' => 'nullable|integer|min:0|max:9999',
            'is_active' => 'nullable|boolean',
        ], [
            'code.required' => 'Kode BoM wajib diisi.',
            'name.required' => 'Nama Master Kode BoM wajib diisi.',
        ]);

        $cleanCode = strtoupper(trim((string) $validated['code']));
        $cleanName = trim((string) preg_replace('/\s+/', ' ', $validated['name']));

        if (!preg_match('/^[A-Z0-9]{' . $expectedLen . '}$/', $cleanCode)) {
            return redirect()
                ->route('admin.generator-settings.index', ['tab' => 'bom_master', 'bom_group' => $groupKey])
                ->withInput()
                ->withErrors(['code' => "Kode pada grup {$def['label']} wajib tepat {$expectedLen} karakter huruf kapital/angka."]);
        }

        if ($cleanName === '') {
            return redirect()
                ->route('admin.generator-settings.index', ['tab' => 'bom_master', 'bom_group' => $groupKey])
                ->withInput()
                ->withErrors(['name' => 'Nama Master Kode BoM wajib diisi.']);
        }

        // Lindungi perubahan kode jika sudah dirujuk oleh struktur / anak master
        if ($cleanCode !== $bomCodeMaster->code && $this->isBomMasterReferenced($bomCodeMaster)) {
            return redirect()
                ->route('admin.generator-settings.index', ['tab' => 'bom_master', 'bom_group' => $groupKey])
                ->withInput()
                ->withErrors(['code' => "Kode \"{$bomCodeMaster->code}\" sudah dirujuk oleh Master anak / Struktur Kode BoM sehingga kodenya tidak dapat diganti. Anda tetap dapat mengubah Nama, Deskripsi, Urutan, atau Status."]);
        }

        $parentGroupKey = $def['parent_group'] ?? null;
        $parentCode = null;
        if ($parentGroupKey !== null) {
            $rawParent = strtoupper(trim((string) ($validated['parent_code'] ?? '')));
            if ($groupKey === 'body' && $rawParent === '') {
                return redirect()
                    ->route('admin.generator-settings.index', ['tab' => 'bom_master', 'bom_group' => $groupKey])
                    ->withInput()
                    ->withErrors(['parent_code' => 'Tipe Karoseri induk wajib dipilih untuk Tipe Body.']);
            }
            if ($rawParent !== '') {
                if (!BomCodeMaster::forGroup($parentGroupKey)->where('code', $rawParent)->exists()) {
                    return redirect()
                        ->route('admin.generator-settings.index', ['tab' => 'bom_master', 'bom_group' => $groupKey])
                        ->withInput()
                        ->withErrors(['parent_code' => "Kode induk \"{$rawParent}\" tidak terdaftar pada grup {$def['parent_label']}."]);
                }
                $parentCode = $rawParent;
            }
        }

        $dupQuery = BomCodeMaster::forGroup($groupKey)
            ->where('id', '!=', $bomCodeMaster->id)
            ->where('code', $cleanCode);
        if ($parentCode === null) {
            $dupQuery->whereNull('parent_code');
        } else {
            $dupQuery->where('parent_code', $parentCode);
        }

        if ($dupQuery->exists()) {
            return redirect()
                ->route('admin.generator-settings.index', ['tab' => 'bom_master', 'bom_group' => $groupKey])
                ->withInput()
                ->withErrors(['code' => "Kode \"{$cleanCode}\" sudah dipakai oleh item lain pada grup {$def['label']}."]);
        }

        $oldName = (string) $bomCodeMaster->name;
        $syncedPendingCount = 0;

        DB::transaction(function () use ($bomCodeMaster, $cleanCode, $cleanName, $validated, $parentGroupKey, $parentCode, $request, $groupKey, $oldName, &$syncedPendingCount) {
            $bomCodeMaster->update([
                'code' => $cleanCode,
                'name' => $cleanName,
                'description' => !empty($validated['description']) ? trim((string) $validated['description']) : null,
                'parent_group_key' => $parentGroupKey,
                'parent_code' => $parentCode,
                'sort_order' => isset($validated['sort_order']) && $validated['sort_order'] !== null && $validated['sort_order'] !== ''
                    ? (int) $validated['sort_order']
                    : $bomCodeMaster->sort_order,
                'is_active' => $request->boolean('is_active', (bool) $bomCodeMaster->is_active),
            ]);

            // Single Source of Truth: sinkronkan item pengajuan aktif bila nama Sub Assembly / Karoseri diubah (histori final tetap utuh)
            if ($oldName !== $cleanName && Schema::hasTable('component_generator_items')) {
                if ($groupKey === 'sub_assembly' && Schema::hasColumn('component_generator_items', 'sub_assembly_type')) {
                    $syncedPendingCount = ComponentGeneratorItem::where('sub_assembly_type', $oldName)
                        ->whereIn('item_status', ['pending_engineering', 'verified_engineering', 'approved_head'])
                        ->update(['sub_assembly_type' => $cleanName]);
                } elseif ($groupKey === 'karoseri' && Schema::hasColumn('component_generator_items', 'unit_type')) {
                    $syncedPendingCount = ComponentGeneratorItem::where('unit_type', $oldName)
                        ->whereIn('item_status', ['pending_engineering', 'verified_engineering', 'approved_head'])
                        ->update(['unit_type' => $cleanName]);
                }
            }
        });

        $syncNote = $syncedPendingCount > 0
            ? " ({$syncedPendingCount} item pengajuan aktif ikut disinkronkan; histori final tetap utuh)"
            : '';

        ActivityLogger::system(
            'updated',
            "Memperbarui Master Kode BoM ({$def['label']}): [{$bomCodeMaster->code}] {$bomCodeMaster->name}{$syncNote}.",
            $bomCodeMaster
        );

        return redirect()
            ->route('admin.generator-settings.index', ['tab' => 'bom_master', 'bom_group' => $groupKey])
            ->with('success', "Master Kode BoM [{$bomCodeMaster->code}] {$bomCodeMaster->name} berhasil diperbarui.{$syncNote}");
    }

    public function toggleBomMaster(BomCodeMaster $bomCodeMaster)
    {
        $bomCodeMaster->update([
            'is_active' => !$bomCodeMaster->is_active,
        ]);

        $label = $bomCodeMaster->is_active ? 'diaktifkan' : 'dinonaktifkan';

        ActivityLogger::system(
            'updated',
            "Master Kode BoM [{$bomCodeMaster->group_key}:{$bomCodeMaster->code}] {$bomCodeMaster->name} {$label}.",
            $bomCodeMaster
        );

        return redirect()
            ->route('admin.generator-settings.index', ['tab' => 'bom_master', 'bom_group' => $bomCodeMaster->group_key])
            ->with('success', "Master Kode BoM [{$bomCodeMaster->code}] {$bomCodeMaster->name} berhasil {$label}.");
    }

    public function destroyBomMaster(BomCodeMaster $bomCodeMaster)
    {
        $groupKey = $bomCodeMaster->group_key;

        if ($this->isBomMasterReferenced($bomCodeMaster)) {
            return redirect()
                ->route('admin.generator-settings.index', ['tab' => 'bom_master', 'bom_group' => $groupKey])
                ->with('error', "Master Kode BoM [{$bomCodeMaster->code}] {$bomCodeMaster->name} masih dirujuk oleh Master anak atau Struktur Kode BoM. Gunakan tombol Nonaktifkan agar konfigurasi tetap utuh.");
        }

        if ($this->isBomMasterUsedInOperations($bomCodeMaster)) {
            return redirect()
                ->route('admin.generator-settings.index', ['tab' => 'bom_master', 'bom_group' => $groupKey])
                ->with('error', "Master Kode BoM [{$bomCodeMaster->code}] {$bomCodeMaster->name} sudah dipakai pada data Generator Komponen / Master Komponen. Gunakan tombol Nonaktifkan agar histori tetap terjaga.");
        }

        $label = "[{$bomCodeMaster->code}] {$bomCodeMaster->name}";
        $bomCodeMaster->delete();

        ActivityLogger::system('deleted', "Menghapus Master Kode BoM ({$groupKey}) {$label}.");

        return redirect()
            ->route('admin.generator-settings.index', ['tab' => 'bom_master', 'bom_group' => $groupKey])
            ->with('success', "Master Kode BoM {$label} berhasil dihapus.");
    }

    // =========================================================================
    // TAB 3: STRUKTUR KODE BoM (CONFIGURATION-DRIVEN 15 KARAKTER)
    // =========================================================================

    public function storeBomStructure(Request $request)
    {
        $validated = $request->validate([
            'sub_assembly_code' => 'required|string|max:20',
            'name' => 'required|string|max:150',
            'description' => 'nullable|string|max:255',
            'sort_order' => 'nullable|integer|min:0|max:9999',
            'segments_json' => 'required|string',
            'is_active' => 'nullable|boolean',
        ], [
            'sub_assembly_code.required' => 'Tipe Sub Assembly untuk struktur Level 2 wajib dipilih.',
            'name.required' => 'Nama struktur kode wajib diisi.',
            'segments_json.required' => 'Definisi segmen struktur kode wajib diisi.',
        ]);

        $saCode = strtoupper(trim((string) $validated['sub_assembly_code']));
        if (!BomCodeMaster::forGroup('sub_assembly')->where('code', $saCode)->exists()) {
            return redirect()
                ->route('admin.generator-settings.index', ['tab' => 'bom_structure'])
                ->withInput()
                ->withErrors(['sub_assembly_code' => "Kode Sub Assembly \"{$saCode}\" belum terdaftar di Master Kode BoM."]);
        }

        if (BomCodeStructure::where('level_code', 'S')->where('sub_assembly_code', $saCode)->exists()) {
            return redirect()
                ->route('admin.generator-settings.index', ['tab' => 'bom_structure'])
                ->withInput()
                ->withErrors(['sub_assembly_code' => "Struktur kode Level 2 untuk Sub Assembly \"{$saCode}\" sudah ada. Gunakan tombol Edit Segmen pada baris tersebut."]);
        }

        $rawSegments = json_decode((string) $validated['segments_json'], true);
        if (!is_array($rawSegments)) {
            return redirect()
                ->route('admin.generator-settings.index', ['tab' => 'bom_structure'])
                ->withInput()
                ->withErrors(['segments' => 'Format JSON segmen struktur tidak valid.']);
        }

        try {
            $normalizedSegments = $this->bomGenerator->validateSegmentsDefinition($rawSegments, 15, 'S', $saCode);
        } catch (ValidationException $e) {
            return redirect()
                ->route('admin.generator-settings.index', ['tab' => 'bom_structure'])
                ->withInput()
                ->withErrors($e->errors());
        }

        $sortOrder = isset($validated['sort_order']) && $validated['sort_order'] !== null && $validated['sort_order'] !== ''
            ? (int) $validated['sort_order']
            : ((int) (BomCodeStructure::max('sort_order') ?? 30) + 1);

        $structure = BomCodeStructure::create([
            'level_code' => 'S',
            'sub_assembly_code' => $saCode,
            'name' => trim((string) $validated['name']),
            'description' => !empty($validated['description']) ? trim((string) $validated['description']) : null,
            'total_length' => 15,
            'segments' => $normalizedSegments,
            'sort_order' => $sortOrder,
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : true,
        ]);

        ActivityLogger::system(
            'created',
            "Menambahkan Struktur Kode BoM baru: {$structure->name} (Level {$structure->level_code}, SA: {$structure->sub_assembly_code}, 15 karakter).",
            $structure
        );

        return redirect()
            ->route('admin.generator-settings.index', ['tab' => 'bom_structure'])
            ->with('success', "Struktur Kode BoM \"{$structure->name}\" (15 karakter) berhasil ditambahkan.");
    }

    public function updateBomStructure(Request $request, BomCodeStructure $bomCodeStructure)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:150',
            'description' => 'nullable|string|max:255',
            'sort_order' => 'nullable|integer|min:0|max:9999',
            'segments_json' => 'required|string',
            'is_active' => 'nullable|boolean',
        ], [
            'name.required' => 'Nama struktur kode wajib diisi.',
            'segments_json.required' => 'Definisi segmen struktur kode wajib diisi.',
        ]);

        $rawSegments = json_decode((string) $validated['segments_json'], true);
        if (!is_array($rawSegments)) {
            return redirect()
                ->route('admin.generator-settings.index', ['tab' => 'bom_structure'])
                ->withInput()
                ->withErrors(['segments' => 'Format JSON segmen struktur tidak valid.']);
        }

        try {
            $normalizedSegments = $this->bomGenerator->validateSegmentsDefinition(
                $rawSegments,
                15,
                $bomCodeStructure->level_code,
                $bomCodeStructure->sub_assembly_code
            );
        } catch (ValidationException $e) {
            return redirect()
                ->route('admin.generator-settings.index', ['tab' => 'bom_structure'])
                ->withInput()
                ->withErrors($e->errors());
        }

        $bomCodeStructure->update([
            'name' => trim((string) $validated['name']),
            'description' => !empty($validated['description']) ? trim((string) $validated['description']) : null,
            'total_length' => 15,
            'segments' => $normalizedSegments,
            'sort_order' => isset($validated['sort_order']) && $validated['sort_order'] !== null && $validated['sort_order'] !== ''
                ? (int) $validated['sort_order']
                : $bomCodeStructure->sort_order,
            'is_active' => $request->boolean('is_active', (bool) $bomCodeStructure->is_active),
        ]);

        ActivityLogger::system(
            'updated',
            "Memperbarui Struktur Kode BoM: {$bomCodeStructure->name} (Level {$bomCodeStructure->level_code}" . ($bomCodeStructure->sub_assembly_code ? " / {$bomCodeStructure->sub_assembly_code}" : '') . ').',
            $bomCodeStructure
        );

        return redirect()
            ->route('admin.generator-settings.index', ['tab' => 'bom_structure'])
            ->with('success', "Struktur Kode BoM \"{$bomCodeStructure->name}\" berhasil diperbarui (15 karakter tervalidasi).");
    }

    public function toggleBomStructure(BomCodeStructure $bomCodeStructure)
    {
        $bomCodeStructure->update([
            'is_active' => !$bomCodeStructure->is_active,
        ]);

        $label = $bomCodeStructure->is_active ? 'diaktifkan' : 'dinonaktifkan';

        ActivityLogger::system(
            'updated',
            "Struktur Kode BoM \"{$bomCodeStructure->name}\" {$label}.",
            $bomCodeStructure
        );

        return redirect()
            ->route('admin.generator-settings.index', ['tab' => 'bom_structure'])
            ->with('success', "Struktur Kode BoM \"{$bomCodeStructure->name}\" berhasil {$label}.");
    }

    public function destroyBomStructure(BomCodeStructure $bomCodeStructure)
    {
        if ($bomCodeStructure->is_core_static) {
            return redirect()
                ->route('admin.generator-settings.index', ['tab' => 'bom_structure'])
                ->with('error', "Struktur inti \"{$bomCodeStructure->name}\" (Level {$bomCodeStructure->level_code}) tidak dapat dihapus permanen. Gunakan Edit Segmen jika ingin menyesuaikan aturan.");
        }

        $name = $bomCodeStructure->name;
        $bomCodeStructure->delete();

        ActivityLogger::system('deleted', "Menghapus Struktur Kode BoM \"{$name}\".");

        return redirect()
            ->route('admin.generator-settings.index', ['tab' => 'bom_structure'])
            ->with('success', "Struktur Kode BoM \"{$name}\" berhasil dihapus.");
    }

    protected function isBomMasterReferenced(BomCodeMaster $master): bool
    {
        if ($master->group_key === 'karoseri') {
            return BomCodeMaster::forGroup('body')->where('parent_code', $master->code)->exists();
        }

        if ($master->group_key === 'sub_assembly') {
            $usedBySpecial = BomCodeMaster::forGroup('special_char')->where('parent_code', $master->code)->exists();
            $usedByStructure = BomCodeStructure::where('level_code', 'S')->where('sub_assembly_code', $master->code)->exists();

            return $usedBySpecial || $usedByStructure;
        }

        return false;
    }

    protected function isBomMasterUsedInOperations(BomCodeMaster $master): bool
    {
        if ($master->group_key === 'sub_assembly') {
            $inGenerator = Schema::hasTable('component_generator_items')
                && Schema::hasColumn('component_generator_items', 'sub_assembly_type')
                && ComponentGeneratorItem::where('sub_assembly_type', $master->name)->exists();
            $inMaster = Schema::hasTable('components')
                && Schema::hasColumn('components', 'sub_assembly_type')
                && Component::where('sub_assembly_type', $master->name)->exists();

            return $inGenerator || $inMaster;
        }

        if ($master->group_key === 'karoseri') {
            $inGenerator = Schema::hasTable('component_generator_items')
                && Schema::hasColumn('component_generator_items', 'unit_type')
                && ComponentGeneratorItem::where('unit_type', $master->name)->exists();
            $inMaster = Schema::hasTable('components')
                && Schema::hasColumn('components', 'unit_type')
                && Component::where('unit_type', $master->name)->exists();

            return $inGenerator || $inMaster;
        }

        return false;
    }
}

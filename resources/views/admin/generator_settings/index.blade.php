<x-admin-layout>
    <div x-data="{
            activeTab: @js($activeTab ?? 'category'),
            activeBomGroup: @js($activeBomGroup ?? 'karoseri'),
            editModalOpen: false,
            editItem: {
                id: null,
                tab: 'category',
                title: 'Edit Kategori Komponen',
                nameLabel: 'Nama Kategori Komponen',
                renameNote: '',
                orderField: 'order',
                code: '',
                name: '',
                description: '',
                sort_order: 1,
                is_active: true,
                updateUrl: ''
            },
            switchTab(tab) {
                this.activeTab = tab;
                try {
                    const url = new URL(window.location.href);
                    url.searchParams.set('tab', tab);
                    if (tab === 'bom_master') {
                        url.searchParams.set('bom_group', this.activeBomGroup);
                    } else {
                        url.searchParams.delete('bom_group');
                    }
                    window.history.replaceState({}, '', url.toString());
                } catch (e) {}
            },
            switchBomGroup(groupKey) {
                this.activeBomGroup = groupKey;
                this.activeTab = 'bom_master';
                try {
                    const url = new URL(window.location.href);
                    url.searchParams.set('tab', 'bom_master');
                    url.searchParams.set('bom_group', groupKey);
                    window.history.replaceState({}, '', url.toString());
                } catch (e) {}
            },
            openEditModal(item) {
                this.editItem = {
                    id: item.id,
                    tab: item.tab || this.activeTab,
                    title: item.title || 'Edit Opsi',
                    nameLabel: item.nameLabel || 'Nama',
                    renameNote: item.renameNote || '',
                    orderField: item.orderField || 'sort_order',
                    code: item.code || '',
                    name: item.name || '',
                    description: item.description || '',
                    sort_order: item.sort_order ?? 10,
                    is_active: Boolean(item.is_active),
                    updateUrl: item.updateUrl
                };
                this.editModalOpen = true;
            }
         }"
         class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-4 pb-12 space-y-6">

        <!-- 1. HERO SECTION WITH CURVED WAVE HEADER -->
        <div class="relative -mt-4 -mx-4 sm:-mx-6 lg:-mx-8 mb-4 overflow-hidden">
            <div class="wave-header" style="height: 245px;">
                <div class="wave-shape-2"></div>
            </div>

            <div class="relative z-10 pt-6 pb-12 px-4 sm:px-6 lg:px-8">
                <div class="flex items-center space-x-2.5 mb-3">
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-black bg-amber-400 text-slate-950 uppercase tracking-widest shadow-xs">
                        <i class="fa-solid fa-wand-magic-sparkles me-1 text-[9px]"></i> KONFIGURASI GENERATOR
                    </span>
                    <span class="text-xs font-semibold text-teal-300 uppercase tracking-wider">
                        Pengaturan Generator Komponen
                    </span>
                </div>

                <div class="flex flex-col md:flex-row md:items-end md:justify-between gap-4">
                    <div class="flex flex-col items-start gap-1.5">
                        <div>
                            <a href="{{ route('admin.dashboard') }}"
                               class="inline-flex items-center space-x-1.5 px-2.5 py-1 bg-white/10 hover:bg-white/20 text-white border border-white/20 rounded-lg text-xs font-bold transition shadow-2xs cursor-pointer shrink-0"
                               title="Kembali ke Pusat Kendali Administrator">
                                <i class="fa-solid fa-arrow-left text-[11px] text-amber-300"></i>
                                <span>Kembali</span>
                            </a>
                        </div>
                        <h1 class="font-black text-xl sm:text-3xl text-white tracking-wide leading-tight">
                            Pengaturan Generator Komponen
                        </h1>
                        <p class="text-xs text-slate-200 max-w-2xl">
                            Pusat konfigurasi <em>Single Source of Truth</em> Generator Komponen &amp; standar <strong>ID Number BoM 15 Karakter</strong> (<code>EPC-FO-018</code> Rev 0.3):
                            <span class="font-bold text-teal-300">Kategori Komponen</span>,
                            <span class="font-bold text-violet-300">Master Kode BoM (9 Grup Resmi)</span>, dan
                            <span class="font-bold text-amber-200">Struktur Kode 15 Karakter</span>.
                        </p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2.5">
                        <a href="{{ route('admin.component-categories.index') }}"
                           class="inline-flex items-center px-3.5 py-2 rounded-xl bg-white/10 hover:bg-white/20 text-white border border-white/20 font-bold text-xs transition"
                           title="Buka halaman lanjutan Master Kategori (Parent & Expiry)">
                            <i class="fa-solid fa-arrow-up-right-from-square me-2 text-teal-300 text-[11px]"></i>
                            Master Kategori Lanjutan
                        </a>
                        @can('generator-komponen.view')
                            <a href="{{ route('component-generators.index') }}"
                               class="inline-flex items-center px-4 py-2 rounded-xl bg-amber-400 hover:bg-amber-300 text-slate-950 font-bold text-xs shadow-md transition">
                                <i class="fa-solid fa-wand-magic-sparkles me-2"></i>
                                Buka Generator Komponen
                            </a>
                        @endcan
                    </div>
                </div>
            </div>
        </div>

        <!-- 2. 3 KARTU KPI INTERAKTIF (SINGLE SOURCE OF TRUTH — 1 KLIK PINDAH TAB) -->
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <button type="button"
                    @click="switchTab('category')"
                    :class="activeTab === 'category' ? 'border-teal-400 ring-2 ring-teal-400/30 bg-teal-50/20' : 'border-slate-200/80 hover:border-teal-300'"
                    class="relative overflow-hidden text-left bg-white rounded-2xl border shadow-xs hover:shadow-md transition p-4 flex items-center justify-between gap-3 cursor-pointer">
                <div class="min-w-0">
                    <div class="text-[11px] font-bold uppercase tracking-wider text-teal-700 truncate">1. Kategori Komponen</div>
                    <div class="text-2xl font-black text-slate-900 mt-1">
                        {{ $categories->where('is_active', true)->count() }}
                        <span class="text-xs font-semibold text-slate-400">/ {{ $categories->count() }}</span>
                    </div>
                    <div class="text-[11px] text-slate-500 mt-0.5 truncate">Sinkron langsung ke Master Komponen</div>
                </div>
                <div class="w-11 h-11 rounded-xl flex items-center justify-center text-lg shrink-0"
                     :class="activeTab === 'category' ? 'bg-teal-600 text-white shadow-sm' : 'bg-teal-50 text-teal-600'">
                    <i class="fa-solid fa-tags"></i>
                </div>
                <div x-show="activeTab === 'category'" class="absolute bottom-0 left-0 right-0 h-1 bg-teal-600"></div>
            </button>

            <button type="button"
                    @click="switchTab('bom_master')"
                    :class="activeTab === 'bom_master' ? 'border-violet-400 ring-2 ring-violet-400/30 bg-violet-50/20' : 'border-slate-200/80 hover:border-violet-300'"
                    class="relative overflow-hidden text-left bg-white rounded-2xl border shadow-xs hover:shadow-md transition p-4 flex items-center justify-between gap-3 cursor-pointer">
                <div class="min-w-0">
                    <div class="text-[11px] font-bold uppercase tracking-wider text-violet-700 truncate">2. Master Kode BoM</div>
                    <div class="text-2xl font-black text-slate-900 mt-1">
                        {{ $bomMastersActive }}
                        <span class="text-xs font-semibold text-slate-400">/ {{ $bomMastersTotal }}</span>
                    </div>
                    <div class="text-[11px] text-slate-500 mt-0.5 truncate">9 Grup Resmi • Sumber Dropdown Tahap 1</div>
                </div>
                <div class="w-11 h-11 rounded-xl flex items-center justify-center text-lg shrink-0"
                     :class="activeTab === 'bom_master' ? 'bg-violet-600 text-white shadow-sm' : 'bg-violet-50 text-violet-600'">
                    <i class="fa-solid fa-database"></i>
                </div>
                <div x-show="activeTab === 'bom_master'" class="absolute bottom-0 left-0 right-0 h-1 bg-violet-600"></div>
            </button>

            <button type="button"
                    @click="switchTab('bom_structure')"
                    :class="activeTab === 'bom_structure' ? 'border-amber-400 ring-2 ring-amber-400/30 bg-amber-50/20' : 'border-slate-200/80 hover:border-amber-300'"
                    class="relative overflow-hidden text-left bg-white rounded-2xl border shadow-xs hover:shadow-md transition p-4 flex items-center justify-between gap-3 cursor-pointer">
                <div class="min-w-0">
                    <div class="text-[11px] font-bold uppercase tracking-wider text-amber-700 truncate">3. Struktur Kode 15 Char</div>
                    <div class="text-2xl font-black text-slate-900 mt-1">
                        {{ $bomStructuresActive }}
                        <span class="text-xs font-semibold text-slate-400">/ {{ $bomStructures->count() }}</span>
                    </div>
                    <div class="text-[11px] text-slate-500 mt-0.5 truncate">13 Pola Resmi + Simulator Live</div>
                </div>
                <div class="w-11 h-11 rounded-xl flex items-center justify-center text-lg shrink-0"
                     :class="activeTab === 'bom_structure' ? 'bg-amber-500 text-slate-950 shadow-sm' : 'bg-amber-50 text-amber-600'">
                    <i class="fa-solid fa-barcode"></i>
                </div>
                <div x-show="activeTab === 'bom_structure'" class="absolute bottom-0 left-0 right-0 h-1 bg-amber-500"></div>
            </button>
        </div>

        <!-- 3. SEGMENTED 3-TAB BAR -->
        <div class="flex justify-center">
            <div class="inline-flex flex-wrap items-center justify-center gap-1.5 p-1.5 bg-white rounded-2xl border border-slate-200/90 shadow-xs">
                <button type="button"
                        @click="switchTab('category')"
                        :class="activeTab === 'category' ? 'bg-[#0a2342] text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900'"
                        class="px-4 py-2 rounded-xl text-xs font-bold transition inline-flex items-center gap-2 cursor-pointer">
                    <i class="fa-solid fa-tags text-[11px]" :class="activeTab === 'category' ? 'text-teal-300' : 'text-teal-500'"></i>
                    <span>Kategori Komponen</span>
                    <span class="px-1.5 py-0.2 rounded-full text-[10px] font-black"
                          :class="activeTab === 'category' ? 'bg-teal-400 text-slate-950' : 'bg-slate-100 text-slate-700'">
                        {{ $categories->count() }}
                    </span>
                </button>

                <button type="button"
                        @click="switchTab('bom_master')"
                        :class="activeTab === 'bom_master' ? 'bg-[#0a2342] text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900'"
                        class="px-4 py-2 rounded-xl text-xs font-bold transition inline-flex items-center gap-2 cursor-pointer">
                    <i class="fa-solid fa-database text-[11px]" :class="activeTab === 'bom_master' ? 'text-violet-300' : 'text-violet-500'"></i>
                    <span>Master Kode BoM</span>
                    <span class="px-1.5 py-0.2 rounded-full text-[10px] font-black"
                          :class="activeTab === 'bom_master' ? 'bg-violet-400 text-slate-950' : 'bg-slate-100 text-slate-700'">
                        {{ $bomMastersTotal }}
                    </span>
                </button>

                <button type="button"
                        @click="switchTab('bom_structure')"
                        :class="activeTab === 'bom_structure' ? 'bg-[#0a2342] text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900'"
                        class="px-4 py-2 rounded-xl text-xs font-bold transition inline-flex items-center gap-2 cursor-pointer">
                    <i class="fa-solid fa-barcode text-[11px]" :class="activeTab === 'bom_structure' ? 'text-amber-300' : 'text-amber-600'"></i>
                    <span>Struktur Kode 15 Char</span>
                    <span class="px-1.5 py-0.2 rounded-full text-[10px] font-black"
                          :class="activeTab === 'bom_structure' ? 'bg-amber-400 text-slate-950' : 'bg-slate-100 text-slate-700'">
                        {{ $bomStructures->count() }}
                    </span>
                </button>
            </div>
        </div>

        @if ($errors->any())
            <div class="bg-rose-50 border border-rose-200 text-rose-800 rounded-2xl p-4 text-xs font-semibold">
                <div class="font-extrabold mb-1 flex items-center gap-1.5">
                    <i class="fa-solid fa-circle-exclamation text-rose-600"></i>
                    <span>Mohon periksa kembali input Anda:</span>
                </div>
                <ul class="list-disc ps-5 space-y-0.5">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <!-- =============================================================== -->
        <!-- TAB 1: KATEGORI KOMPONEN (Single Source of Truth)               -->
        <!-- =============================================================== -->
        <div x-show="activeTab === 'category'" x-cloak class="space-y-6">
            <div class="bg-white rounded-2xl border border-slate-200/80 shadow-sm p-6">
                <div class="pb-4 mb-5 border-b border-slate-100">
                    <h3 class="font-extrabold text-slate-900 text-base flex items-center gap-2">
                        <i class="fa-solid fa-tags text-teal-600"></i>
                        <span>Tambah Kategori Komponen Baru</span>
                    </h3>
                    <p class="text-xs text-slate-500 mt-0.5">
                        Langsung tersimpan ke tabel resmi <strong>Kategori Komponen</strong> (*Single Source of Truth*) — otomatis sinkron ke Generator Komponen dan Master Komponen.
                    </p>
                </div>

                <form action="{{ route('admin.generator-settings.categories.store') }}" method="POST" class="grid grid-cols-1 md:grid-cols-12 gap-4 items-end">
                    @csrf
                    <input type="hidden" name="_tab" value="category">
                    <div class="md:col-span-4">
                        <label for="new_category_name" class="block text-xs font-bold text-slate-700 mb-1.5">
                            Nama Kategori Komponen <span class="text-rose-500">*</span>
                        </label>
                        <input id="new_category_name"
                               type="text"
                               name="name"
                               value="{{ old('_tab') === 'category' ? old('name') : '' }}"
                               required
                               maxlength="120"
                               placeholder="Contoh: Subframe / Aksesoris / PTO / Hidrolik"
                               class="w-full px-3.5 py-2.5 text-sm border border-slate-300 rounded-xl focus:ring-2 focus:ring-teal-500 focus:border-teal-500">
                    </div>

                    <div class="md:col-span-4">
                        <label for="new_category_desc" class="block text-xs font-bold text-slate-700 mb-1.5">
                            Keterangan (Opsional)
                        </label>
                        <input id="new_category_desc"
                               type="text"
                               name="description"
                               value="{{ old('_tab') === 'category' ? old('description') : '' }}"
                               maxlength="255"
                               placeholder="Contoh: Kelompok komponen pendukung karoseri"
                               class="w-full px-3.5 py-2.5 text-sm border border-slate-300 rounded-xl focus:ring-2 focus:ring-teal-500 focus:border-teal-500">
                    </div>

                    <div class="md:col-span-2">
                        <label for="new_category_order" class="block text-xs font-bold text-slate-700 mb-1.5">
                            Urutan Tampil
                        </label>
                        <input id="new_category_order"
                               type="number"
                               name="order"
                               value="{{ old('_tab') === 'category' ? old('order', $nextCategoryOrder) : $nextCategoryOrder }}"
                               min="0"
                               max="9999"
                               class="w-full px-3.5 py-2.5 text-sm border border-slate-300 rounded-xl focus:ring-2 focus:ring-teal-500 focus:border-teal-500">
                    </div>

                    <div class="md:col-span-2">
                        <button type="submit"
                                class="w-full px-4 py-2.5 bg-teal-600 hover:bg-teal-700 text-white font-bold text-xs rounded-xl shadow-md transition inline-flex items-center justify-center gap-2 cursor-pointer">
                            <i class="fa-solid fa-plus"></i>
                            <span>Tambah Kategori</span>
                        </button>
                    </div>
                </form>
            </div>

            <div class="bg-white rounded-2xl border border-slate-200/80 shadow-sm p-6 space-y-4">
                <div class="pb-3 border-b border-slate-100">
                    <h3 class="font-extrabold text-slate-900 text-base">Daftar Master Kategori Komponen</h3>
                    <p class="text-xs text-slate-500">
                        Kode kategori dijaga tetap stabil saat nama diedit agar relasi data Master Komponen dan histori Generator tetap 100% utuh.
                    </p>
                </div>

                <div class="overflow-x-auto rounded-xl border border-slate-200/80 shadow-xs">
                    <table class="w-full text-left text-xs whitespace-nowrap">
                        <thead class="bg-slate-50 uppercase tracking-wider text-slate-600 font-extrabold border-b border-slate-200">
                            <tr>
                                <th class="px-4 py-3.5 text-center w-16">Urutan</th>
                                <th class="px-4 py-3.5">Kode</th>
                                <th class="px-4 py-3.5">Nama Kategori Komponen</th>
                                <th class="px-4 py-3.5">Keterangan</th>
                                <th class="px-4 py-3.5 text-center">Pemakaian</th>
                                <th class="px-4 py-3.5 text-center">Status</th>
                                <th class="px-4 py-3.5 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 font-medium text-slate-700">
                            @forelse ($categories as $cat)
                                @php
                                    $genUsed = (int) ($catGeneratorCounts[$cat->id] ?? 0);
                                    $compUsed = (int) ($catComponentCounts[$cat->id] ?? 0);
                                    $totalUsed = $genUsed + $compUsed;
                                    $editPayload = [
                                        'id' => $cat->id,
                                        'tab' => 'category',
                                        'title' => 'Edit Kategori Komponen',
                                        'nameLabel' => 'Nama Kategori Komponen',
                                        'renameNote' => 'Kode kategori tetap dipertahankan agar relasi Master Komponen & pengajuan aktif tetap sinkron.',
                                        'orderField' => 'order',
                                        'code' => $cat->code,
                                        'name' => $cat->name,
                                        'description' => $cat->description,
                                        'sort_order' => (int) ($cat->order ?? 0),
                                        'is_active' => (bool) $cat->is_active,
                                        'updateUrl' => route('admin.generator-settings.categories.update', $cat),
                                    ];
                                @endphp
                                <tr class="hover:bg-slate-50/80 transition">
                                    <td class="px-4 py-3.5 text-center">
                                        <span class="font-mono font-bold text-slate-600 bg-slate-100 px-2 py-0.5 rounded-md border border-slate-200">{{ (int) ($cat->order ?? 0) }}</span>
                                    </td>
                                    <td class="px-4 py-3.5">
                                        <span class="font-mono font-bold text-teal-900 bg-teal-50 px-2.5 py-1 rounded-lg border border-teal-200 text-[11px]">{{ $cat->code }}</span>
                                    </td>
                                    <td class="px-4 py-3.5"><span class="font-extrabold text-slate-900">{{ $cat->name }}</span></td>
                                    <td class="px-4 py-3.5 text-slate-500 max-w-xs truncate" title="{{ $cat->description }}">{{ $cat->description ?: '-' }}</td>
                                    <td class="px-4 py-3.5 text-center">
                                        @if ($totalUsed > 0)
                                            <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-teal-50 text-teal-700 border border-teal-200">
                                                <span>{{ $genUsed }} Ajuan</span>
                                                <span class="text-teal-300">&bull;</span>
                                                <span>{{ $compUsed }} Master</span>
                                            </span>
                                        @else
                                            <span class="text-[11px] text-slate-400">Belum dipakai</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3.5 text-center">
                                        @if ($cat->is_active)
                                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 mr-1.5"></span> Aktif
                                            </span>
                                        @else
                                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-slate-100 text-slate-500 border border-slate-200">
                                                <span class="w-1.5 h-1.5 rounded-full bg-slate-400 mr-1.5"></span> Nonaktif
                                            </span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3.5 text-right">
                                        <div class="inline-flex items-center gap-1.5">
                                            <button type="button"
                                                    @click="openEditModal({{ \Illuminate\Support\Js::from($editPayload) }})"
                                                    class="px-2.5 py-1.5 bg-amber-50 hover:bg-amber-100 text-amber-800 border border-amber-200 font-bold text-[11px] rounded-lg transition inline-flex items-center gap-1 cursor-pointer">
                                                <i class="fa-solid fa-pen text-[10px]"></i>
                                                <span>Edit</span>
                                            </button>

                                            <form action="{{ route('admin.generator-settings.categories.toggle', $cat) }}" method="POST" class="inline">
                                                @csrf
                                                <button type="submit"
                                                        class="px-2.5 py-1.5 font-bold text-[11px] rounded-lg border transition inline-flex items-center gap-1 cursor-pointer {{ $cat->is_active ? 'bg-slate-100 hover:bg-slate-200 text-slate-700 border-slate-200' : 'bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border-emerald-200' }}">
                                                    <i class="fa-solid {{ $cat->is_active ? 'fa-eye-slash' : 'fa-eye' }} text-[10px]"></i>
                                                    <span>{{ $cat->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</span>
                                                </button>
                                            </form>

                                            @if ($totalUsed === 0)
                                                <button type="button"
                                                        @click="$dispatch('open-confirm-modal', {
                                                            title: 'Hapus Kategori Komponen?',
                                                            message: 'Anda yakin ingin menghapus kategori &quot;{{ addslashes($cat->name) }}&quot;? Kategori ini belum dipakai oleh komponen maupun pengajuan.',
                                                            confirmText: 'Ya, Hapus',
                                                            cancelText: 'Batal',
                                                            type: 'danger',
                                                            icon: 'fa-solid fa-trash-can',
                                                            actionUrl: '{{ route('admin.generator-settings.categories.destroy', $cat) }}',
                                                            method: 'DELETE'
                                                        })"
                                                        class="px-2.5 py-1.5 bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 font-bold text-[11px] rounded-lg transition inline-flex items-center gap-1 cursor-pointer"
                                                        title="Hapus kategori">
                                                    <i class="fa-solid fa-trash-can text-[10px]"></i>
                                                </button>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" class="p-0">
                                        <x-empty-state icon="fa-solid fa-tags" title="Belum ada Kategori Komponen" description="Tambahkan kategori komponen resmi menggunakan formulir di atas." />
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- =============================================================== -->
        <!-- TAB 2 & TAB 3: MASTER KODE BoM & STRUKTUR KODE 15 KARAKTER      -->
        <!-- =============================================================== -->
        @include('admin.generator_settings.partials._tab_bom_masters')
        @include('admin.generator_settings.partials._tab_bom_structures')

        <!-- 4. MODAL EDIT KATEGORI KOMPONEN -->
        <div x-show="editModalOpen"
             x-cloak
             style="display: none;"
             :class="{ 'pointer-events-none': !editModalOpen }"
             class="fixed inset-0 z-50 overflow-y-auto bg-slate-950/70 backdrop-blur-xs flex items-center justify-center p-4">
            <div @click.away="editModalOpen = false"
                 class="bg-white rounded-2xl shadow-2xl border border-slate-200 max-w-lg w-full overflow-hidden">
                <div class="px-6 py-4 bg-slate-900 text-white flex items-center justify-between">
                    <div>
                        <h3 class="font-extrabold text-sm" x-text="editItem.title"></h3>
                        <p class="text-[11px] text-slate-300 font-mono" x-text="'Kode: ' + editItem.code"></p>
                    </div>
                    <button type="button" @click="editModalOpen = false" class="text-slate-400 hover:text-white p-1.5 rounded-lg cursor-pointer">
                        <i class="fa-solid fa-xmark text-base"></i>
                    </button>
                </div>

                <form :action="editItem.updateUrl" method="POST" class="p-6 space-y-4">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="_tab" :value="editItem.tab">

                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1.5">
                            <span x-text="editItem.nameLabel"></span> <span class="text-rose-500">*</span>
                        </label>
                        <input type="text"
                               name="name"
                               x-model="editItem.name"
                               required
                               maxlength="120"
                               class="w-full px-3.5 py-2.5 text-sm border border-slate-300 rounded-xl focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500">
                        <p class="text-[11px] text-slate-500 mt-1" x-text="editItem.renameNote"></p>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1.5">
                            Keterangan / Cakupan (Opsional)
                        </label>
                        <input type="text"
                               name="description"
                               x-model="editItem.description"
                               maxlength="255"
                               class="w-full px-3.5 py-2.5 text-sm border border-slate-300 rounded-xl focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500">
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 items-center">
                        <div>
                            <label class="block text-xs font-bold text-slate-700 mb-1.5">Urutan Tampil</label>
                            <input type="number"
                                   :name="editItem.orderField"
                                   x-model="editItem.sort_order"
                                   min="0"
                                   max="9999"
                                   class="w-full px-3.5 py-2.5 text-sm border border-slate-300 rounded-xl focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500">
                        </div>

                        <div class="pt-4">
                            <label class="inline-flex items-center gap-2.5 cursor-pointer select-none">
                                <input type="hidden" name="is_active" value="0">
                                <input type="checkbox"
                                       name="is_active"
                                       value="1"
                                       x-model="editItem.is_active"
                                       class="w-4 h-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500">
                                <span class="text-xs font-bold text-slate-700">Aktif di Dropdown Pengajuan</span>
                            </label>
                        </div>
                    </div>

                    <div class="pt-4 border-t border-slate-100 flex items-center justify-end gap-2">
                        <button type="button"
                                @click="editModalOpen = false"
                                class="px-4 py-2 rounded-xl border border-slate-300 text-slate-700 hover:bg-slate-50 font-bold text-xs transition cursor-pointer">
                            Batal
                        </button>
                        <button type="submit"
                                class="px-5 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-xs shadow-md transition cursor-pointer">
                            Simpan Perubahan
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</x-admin-layout>

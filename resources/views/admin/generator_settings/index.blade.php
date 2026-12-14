<x-admin-layout>
    <div x-data="{
            editModalOpen: false,
            editItem: { id: null, code: '', name: '', description: '', sort_order: 10, is_active: true, updateUrl: '' },
            openEditModal(item) {
                this.editItem = {
                    id: item.id,
                    code: item.code,
                    name: item.name,
                    description: item.description || '',
                    sort_order: item.sort_order ?? 10,
                    is_active: Boolean(item.is_active),
                    updateUrl: item.updateUrl
                };
                this.editModalOpen = true;
            }
         }"
         class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-4 pb-12 space-y-8">

        <!-- 1. HERO SECTION WITH CURVED WAVE HEADER -->
        <div class="relative -mt-4 -mx-4 sm:-mx-6 lg:-mx-8 mb-6 overflow-hidden">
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
                            Kelola daftar pilihan dropdown <span class="font-bold text-amber-300">Tipe Sub Assembly</span> untuk pengajuan komponen baru Tahap 1 hingga Master Komponen.
                        </p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2.5">
                        <a href="{{ route('admin.component-categories.index') }}"
                           class="inline-flex items-center px-3.5 py-2 rounded-xl bg-white/10 hover:bg-white/20 text-white border border-white/20 font-bold text-xs transition">
                            <i class="fa-solid fa-tags me-2 text-teal-300"></i>
                            Kategori Komponen ({{ $activeCategoryCount }})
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

        <!-- 2. KPI RINGKAS -->
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs p-5 flex items-center justify-between">
                <div>
                    <div class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Total Tipe Sub Assembly</div>
                    <div class="text-2xl font-black text-slate-900 mt-1">{{ $subAssemblyTypes->count() }}</div>
                    <div class="text-[11px] text-slate-400 mt-0.5">Terdaftar di database master</div>
                </div>
                <div class="w-11 h-11 rounded-xl bg-indigo-50 text-indigo-600 flex items-center justify-center text-lg">
                    <i class="fa-solid fa-layer-group"></i>
                </div>
            </div>

            <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs p-5 flex items-center justify-between">
                <div>
                    <div class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Opsi Aktif di Form</div>
                    <div class="text-2xl font-black text-emerald-600 mt-1">{{ $subAssemblyTypes->where('is_active', true)->count() }}</div>
                    <div class="text-[11px] text-slate-400 mt-0.5">Tampil pada dropdown Tahap 1</div>
                </div>
                <div class="w-11 h-11 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center text-lg">
                    <i class="fa-solid fa-circle-check"></i>
                </div>
            </div>

            <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs p-5 flex items-center justify-between">
                <div>
                    <div class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Kategori Komponen Aktif</div>
                    <div class="text-2xl font-black text-teal-600 mt-1">{{ $activeCategoryCount }}</div>
                    <div class="text-[11px] text-slate-400 mt-0.5">Tersinkron otomatis dari Master Kategori</div>
                </div>
                <div class="w-11 h-11 rounded-xl bg-teal-50 text-teal-600 flex items-center justify-center text-lg">
                    <i class="fa-solid fa-tags"></i>
                </div>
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

        <!-- 3. FORM TAMBAH TIPE SUB ASSEMBLY BARU -->
        <div class="bg-white rounded-2xl border border-slate-200/80 shadow-sm p-6">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 pb-4 mb-5 border-b border-slate-100">
                <div>
                    <h3 class="font-extrabold text-slate-900 text-base flex items-center gap-2">
                        <i class="fa-solid fa-plus-circle text-indigo-600"></i>
                        <span>Tambah Tipe Sub Assembly Baru</span>
                    </h3>
                    <p class="text-xs text-slate-500 mt-0.5">
                        Opsi baru yang ditambahkan langsung tersedia pada dropdown <strong>Tipe Sub Assembly</strong> di menu Generator Komponen.
                    </p>
                </div>
            </div>

            <form action="{{ route('admin.generator-settings.sub-assemblies.store') }}" method="POST" class="grid grid-cols-1 md:grid-cols-12 gap-4 items-end">
                @csrf
                <div class="md:col-span-4">
                    <label for="new_sub_assembly_name" class="block text-xs font-bold text-slate-700 mb-1.5">
                        Nama Tipe Sub Assembly <span class="text-rose-500">*</span>
                    </label>
                    <input id="new_sub_assembly_name"
                           type="text"
                           name="name"
                           value="{{ old('name') }}"
                           required
                           maxlength="120"
                           placeholder="Contoh: Tangki Hidrolik / Rear Gate / Side Board"
                           class="w-full px-3.5 py-2.5 text-sm border border-slate-300 rounded-xl focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500">
                </div>

                <div class="md:col-span-4">
                    <label for="new_sub_assembly_desc" class="block text-xs font-bold text-slate-700 mb-1.5">
                        Keterangan / Cakupan (Opsional)
                    </label>
                    <input id="new_sub_assembly_desc"
                           type="text"
                           name="description"
                           value="{{ old('description') }}"
                           maxlength="255"
                           placeholder="Contoh: Komponen dinding samping bak dump truck"
                           class="w-full px-3.5 py-2.5 text-sm border border-slate-300 rounded-xl focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500">
                </div>

                <div class="md:col-span-2">
                    <label for="new_sub_assembly_order" class="block text-xs font-bold text-slate-700 mb-1.5">
                        Urutan Tampil
                    </label>
                    <input id="new_sub_assembly_order"
                           type="number"
                           name="sort_order"
                           value="{{ old('sort_order', $nextSortOrder) }}"
                           min="0"
                           max="9999"
                           class="w-full px-3.5 py-2.5 text-sm border border-slate-300 rounded-xl focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500">
                </div>

                <div class="md:col-span-2">
                    <button type="submit"
                            class="w-full px-4 py-2.5 bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-xs rounded-xl shadow-md transition inline-flex items-center justify-center gap-2 cursor-pointer">
                        <i class="fa-solid fa-plus"></i>
                        <span>Tambah Opsi</span>
                    </button>
                </div>
            </form>
        </div>

        <!-- 4. TABEL DAFTAR TIPE SUB ASSEMBLY -->
        <div class="bg-white rounded-2xl border border-slate-200/80 shadow-sm p-6 space-y-4">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 pb-3 border-b border-slate-100">
                <div>
                    <h3 class="font-extrabold text-slate-900 text-base">Daftar Master Tipe Sub Assembly</h3>
                    <p class="text-xs text-slate-500">
                        Jika opsi sudah dipakai pada transaksi pengajuan/Master Komponen, sistem melindungi data histori dengan mencegah hapus permanen — gunakan tombol <strong>Nonaktifkan</strong>.
                    </p>
                </div>
            </div>

            <div class="overflow-x-auto rounded-xl border border-slate-200/80 shadow-xs">
                <table class="w-full text-left text-xs whitespace-nowrap">
                    <thead class="bg-slate-50 uppercase tracking-wider text-slate-600 font-extrabold border-b border-slate-200">
                        <tr>
                            <th class="px-4 py-3.5 text-center w-16">Urutan</th>
                            <th class="px-4 py-3.5">Kode</th>
                            <th class="px-4 py-3.5">Nama Tipe Sub Assembly</th>
                            <th class="px-4 py-3.5">Keterangan</th>
                            <th class="px-4 py-3.5 text-center">Pemakaian</th>
                            <th class="px-4 py-3.5 text-center">Status</th>
                            <th class="px-4 py-3.5 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 font-medium text-slate-700">
                        @forelse ($subAssemblyTypes as $type)
                            @php
                                $genUsed = (int) ($generatorCounts[$type->name] ?? 0);
                                $compUsed = (int) ($componentCounts[$type->name] ?? 0);
                                $totalUsed = $genUsed + $compUsed;
                                $editPayload = [
                                    'id' => $type->id,
                                    'code' => $type->code,
                                    'name' => $type->name,
                                    'description' => $type->description,
                                    'sort_order' => $type->sort_order,
                                    'is_active' => $type->is_active,
                                    'updateUrl' => route('admin.generator-settings.sub-assemblies.update', $type),
                                ];
                            @endphp
                            <tr class="hover:bg-slate-50/80 transition">
                                <td class="px-4 py-3.5 text-center">
                                    <span class="font-mono font-bold text-slate-600 bg-slate-100 px-2 py-0.5 rounded-md border border-slate-200">
                                        {{ $type->sort_order }}
                                    </span>
                                </td>
                                <td class="px-4 py-3.5">
                                    <span class="font-mono font-bold text-slate-800 bg-slate-100 px-2.5 py-1 rounded-lg border border-slate-200 text-[11px]">
                                        {{ $type->code }}
                                    </span>
                                </td>
                                <td class="px-4 py-3.5">
                                    <span class="font-extrabold text-slate-900">{{ $type->name }}</span>
                                </td>
                                <td class="px-4 py-3.5 text-slate-500 max-w-xs truncate" title="{{ $type->description }}">
                                    {{ $type->description ?: '-' }}
                                </td>
                                <td class="px-4 py-3.5 text-center">
                                    @if ($totalUsed > 0)
                                        <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200"
                                              title="{{ $genUsed }} item Generator, {{ $compUsed }} Master Komponen">
                                            <span>{{ $genUsed }} Ajuan</span>
                                            <span class="text-indigo-300">&bull;</span>
                                            <span>{{ $compUsed }} Master</span>
                                        </span>
                                    @else
                                        <span class="text-[11px] text-slate-400">Belum dipakai</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3.5 text-center">
                                    @if ($type->is_active)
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
                                                @click='openEditModal(@json($editPayload))'
                                                class="px-2.5 py-1.5 bg-amber-50 hover:bg-amber-100 text-amber-800 border border-amber-200 font-bold text-[11px] rounded-lg transition inline-flex items-center gap-1 cursor-pointer"
                                                title="Edit Tipe Sub Assembly">
                                            <i class="fa-solid fa-pen text-[10px]"></i>
                                            <span>Edit</span>
                                        </button>

                                        <form action="{{ route('admin.generator-settings.sub-assemblies.toggle', $type) }}" method="POST" class="inline">
                                            @csrf
                                            <button type="submit"
                                                    class="px-2.5 py-1.5 font-bold text-[11px] rounded-lg border transition inline-flex items-center gap-1 cursor-pointer {{ $type->is_active ? 'bg-slate-100 hover:bg-slate-200 text-slate-700 border-slate-200' : 'bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border-emerald-200' }}"
                                                    title="{{ $type->is_active ? 'Sembunyikan dari dropdown pengajuan baru' : 'Tampilkan kembali di dropdown' }}">
                                                <i class="fa-solid {{ $type->is_active ? 'fa-eye-slash' : 'fa-eye' }} text-[10px]"></i>
                                                <span>{{ $type->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</span>
                                            </button>
                                        </form>

                                        @if ($totalUsed === 0)
                                            <button type="button"
                                                    @click="$dispatch('open-confirm-modal', {
                                                        title: 'Hapus Tipe Sub Assembly?',
                                                        message: 'Anda yakin ingin menghapus opsi &quot;{{ addslashes($type->name) }}&quot;? Opsi ini belum dipakai oleh pengajuan maupun Master Komponen.',
                                                        confirmText: 'Ya, Hapus',
                                                        cancelText: 'Batal',
                                                        type: 'danger',
                                                        icon: 'fa-solid fa-trash-can',
                                                        actionUrl: '{{ route('admin.generator-settings.sub-assemblies.destroy', $type) }}',
                                                        method: 'DELETE'
                                                    })"
                                                    class="px-2.5 py-1.5 bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 font-bold text-[11px] rounded-lg transition inline-flex items-center gap-1 cursor-pointer"
                                                    title="Hapus permanen (hanya tersedia bila belum pernah dipakai)">
                                                <i class="fa-solid fa-trash-can text-[10px]"></i>
                                            </button>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="px-5 py-10 text-center text-slate-500">
                                    Belum ada Tipe Sub Assembly yang terdaftar. Silakan tambahkan menggunakan form di atas.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <!-- 5. MODAL EDIT TIPE SUB ASSEMBLY -->
        <div x-show="editModalOpen"
             x-cloak
             style="display: none;"
             class="fixed inset-0 z-50 overflow-y-auto bg-slate-950/70 backdrop-blur-xs flex items-center justify-center p-4">
            <div @click.away="editModalOpen = false"
                 class="bg-white rounded-2xl shadow-2xl border border-slate-200 max-w-lg w-full overflow-hidden">
                <div class="px-6 py-4 bg-slate-900 text-white flex items-center justify-between">
                    <div>
                        <h3 class="font-extrabold text-sm">Edit Tipe Sub Assembly</h3>
                        <p class="text-[11px] text-slate-300 font-mono" x-text="'Kode: ' + editItem.code"></p>
                    </div>
                    <button type="button" @click="editModalOpen = false" class="text-slate-400 hover:text-white p-1.5 rounded-lg cursor-pointer">
                        <i class="fa-solid fa-xmark text-base"></i>
                    </button>
                </div>

                <form :action="editItem.updateUrl" method="POST" class="p-6 space-y-4">
                    @csrf
                    @method('PUT')

                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1.5">
                            Nama Tipe Sub Assembly <span class="text-rose-500">*</span>
                        </label>
                        <input type="text"
                               name="name"
                               x-model="editItem.name"
                               required
                               maxlength="120"
                               class="w-full px-3.5 py-2.5 text-sm border border-slate-300 rounded-xl focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500">
                        <p class="text-[11px] text-slate-500 mt-1">
                            Jika nama diubah, item pengajuan yang masih aktif akan ikut diperbarui otomatis sementara histori Master tetap utuh.
                        </p>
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
                                   name="sort_order"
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

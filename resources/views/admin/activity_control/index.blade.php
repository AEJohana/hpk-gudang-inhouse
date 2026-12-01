<x-admin-layout>
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-4 pb-12 space-y-6" x-data="activityControlApp()">

        <!-- 1. HERO SECTION WITH CURVED WAVE HEADER -->
        <div class="relative -mt-4 -mx-4 sm:-mx-6 lg:-mx-8 mb-6 overflow-hidden">
            <div class="wave-header !h-[230px] sm:!h-[250px]">
                <div class="wave-shape-2"></div>
            </div>

            <div class="relative z-10 pt-6 pb-10 px-4 sm:px-6 lg:px-8">
                <div class="flex items-center space-x-2.5 mb-3">
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-black bg-amber-400 text-slate-950 uppercase tracking-widest shadow-xs">
                        <i class="fa-solid fa-screwdriver-wrench me-1 text-[9px]"></i> KONTROL AKTIVITAS
                    </span>
                    <span class="text-xs font-semibold text-teal-300 uppercase tracking-wider">
                        Super-Admin Command Center &bull; Auto-Reversal Stok
                    </span>
                </div>

                <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
                    <div class="flex items-center space-x-3 min-w-0">
                        <a href="{{ route('admin.dashboard') }}"
                           class="w-9 h-9 sm:w-10 sm:h-10 rounded-xl bg-white/10 hover:bg-white/20 text-white border border-white/20 flex items-center justify-center transition shadow-2xs shrink-0 cursor-pointer"
                           title="Kembali ke Pusat Kendali Administrator">
                            <i class="fa-solid fa-arrow-left text-sm text-amber-300"></i>
                        </a>
                        <div>
                            <h1 class="text-xl sm:text-2xl font-black text-white tracking-tight">Pusat Kontrol Aktivitas Sistem</h1>
                            <p class="text-xs sm:text-sm text-slate-200 mt-0.5">
                                Override, bulk delete aman, auto-reversal stok, dan koreksi WRI, Transaksi Gudang, serta ECR/Disposal.
                            </p>
                        </div>
                    </div>

                    <div class="flex items-center space-x-2 text-xs">
                        <a href="{{ route('admin.audit-logs.index') }}"
                           class="px-3.5 py-2 rounded-xl bg-white/15 hover:bg-white/25 text-white border border-white/20 font-bold transition flex items-center space-x-1.5">
                            <i class="fa-solid fa-clipboard-list text-amber-300"></i>
                            <span>Lihat Audit Log</span>
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <!-- FLASH MESSAGES -->
        @if(session('success'))
            <div class="bg-emerald-50 border border-emerald-200 text-emerald-900 px-4 py-3 rounded-2xl text-xs font-bold flex items-center space-x-2.5 shadow-xs">
                <i class="fa-solid fa-circle-check text-emerald-600 text-base"></i>
                <span>{{ session('success') }}</span>
            </div>
        @endif
        @if(session('error'))
            <div class="bg-rose-50 border border-rose-200 text-rose-900 px-4 py-3 rounded-2xl text-xs font-bold flex items-center space-x-2.5 shadow-xs">
                <i class="fa-solid fa-triangle-exclamation text-rose-600 text-base"></i>
                <span>{{ session('error') }}</span>
            </div>
        @endif
        @if($errors->any())
            <div class="bg-rose-50 border border-rose-200 text-rose-900 px-4 py-3 rounded-2xl text-xs space-y-1 shadow-xs">
                <div class="font-extrabold flex items-center space-x-1.5">
                    <i class="fa-solid fa-circle-exclamation text-rose-600"></i>
                    <span>Validasi Gagal:</span>
                </div>
                <ul class="list-disc list-inside">
                    @foreach($errors->all() as $err)
                        <li>{{ $err }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <!-- GUARDRAIL BANNER -->
        <div class="bg-amber-50/80 border border-amber-200/80 rounded-2xl p-3.5 sm:px-5 flex items-start space-x-3 shadow-2xs">
            <div class="w-9 h-9 rounded-xl bg-amber-100 text-amber-700 flex items-center justify-center shrink-0">
                <i class="fa-solid fa-shield-halved"></i>
            </div>
            <div class="text-xs text-amber-950 leading-relaxed">
                <strong class="font-extrabold">Proteksi Saldo Stok & Jejak Audit Aktif:</strong>
                Setiap koreksi atau penghapusan (satuan maupun massal) otomatis menyinkronkan/membalikkan saldo rak (<code class="font-mono bg-amber-100 px-1 rounded">stock_balances</code>) secara atomik dan mencatat alasan ke <strong>Audit Log</strong>.
            </div>
        </div>

        <!-- MULTI-TAB NAVIGATION -->
        <div class="bg-white rounded-2xl border border-slate-200 shadow-xs p-2 flex flex-wrap gap-2">
            <a href="{{ route('admin.activity-control.index', ['tab' => 'wri']) }}"
               class="flex-1 min-w-[180px] px-4 py-2.5 rounded-xl text-xs font-extrabold transition flex items-center justify-center space-x-2 {{ $tab === 'wri' ? 'bg-[#0a2342] text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100' }}">
                <i class="fa-solid fa-gears"></i>
                <span>Work Request (WRI)</span>
                <span class="px-2 py-0.5 rounded-full text-[10px] {{ $tab === 'wri' ? 'bg-amber-400 text-slate-950' : 'bg-slate-200 text-slate-700' }}">
                    {{ $totalWri }}
                </span>
            </a>
            <a href="{{ route('admin.activity-control.index', ['tab' => 'transactions']) }}"
               class="flex-1 min-w-[180px] px-4 py-2.5 rounded-xl text-xs font-extrabold transition flex items-center justify-center space-x-2 {{ $tab === 'transactions' ? 'bg-[#0a2342] text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100' }}">
                <i class="fa-solid fa-right-left"></i>
                <span>Transaksi Gudang</span>
                <span class="px-2 py-0.5 rounded-full text-[10px] {{ $tab === 'transactions' ? 'bg-amber-400 text-slate-950' : 'bg-slate-200 text-slate-700' }}">
                    {{ $totalTransactions }}
                </span>
            </a>
            <a href="{{ route('admin.activity-control.index', ['tab' => 'ecr_disposal']) }}"
               class="flex-1 min-w-[180px] px-4 py-2.5 rounded-xl text-xs font-extrabold transition flex items-center justify-center space-x-2 {{ $tab === 'ecr_disposal' ? 'bg-[#0a2342] text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100' }}">
                <i class="fa-solid fa-file-shield"></i>
                <span>ECR & Disposal</span>
                <span class="px-2 py-0.5 rounded-full text-[10px] {{ $tab === 'ecr_disposal' ? 'bg-amber-400 text-slate-950' : 'bg-slate-200 text-slate-700' }}">
                    {{ $totalEcrDisposal }}
                </span>
            </a>
        </div>

        <!-- FILTER & SEARCH BAR -->
        <form method="GET" action="{{ route('admin.activity-control.index') }}" class="bg-white p-3 rounded-2xl border border-slate-200 shadow-xs flex flex-wrap items-center gap-2.5">
            <input type="hidden" name="tab" value="{{ $tab }}">
            <div class="relative flex-1 min-w-[220px]">
                <i class="fa-solid fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-xs"></i>
                <input type="text"
                       name="search"
                       value="{{ $search }}"
                       placeholder="{{ $tab === 'wri' ? 'Cari No. WRI, komponen, SPK, departemen...' : ($tab === 'transactions' ? 'Cari No. Transaksi, komponen, SPK, catatan...' : 'Cari No. ECR / Disposal, judul, komponen...') }}"
                       class="w-full pl-9 pr-3 py-2 text-xs bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:ring-2 focus:ring-amber-500 focus:outline-none">
            </div>

            @if($tab === 'wri')
                <select name="status" class="py-2 px-3 bg-slate-50 border border-slate-200 rounded-xl text-xs font-bold text-slate-700">
                    <option value="all" @selected($statusFilter === 'all')>Semua Status</option>
                    <option value="menunggu" @selected($statusFilter === 'menunggu')>Menunggu Approval</option>
                    <option value="proses" @selected($statusFilter === 'proses')>Sedang Proses</option>
                    <option value="selesai" @selected($statusFilter === 'selesai')>Selesai (Final)</option>
                    <option value="ditolak" @selected($statusFilter === 'ditolak')>Ditolak / Batal</option>
                </select>
            @elseif($tab === 'transactions')
                <select name="type" class="py-2 px-3 bg-slate-50 border border-slate-200 rounded-xl text-xs font-bold text-slate-700">
                    <option value="all" @selected($typeFilter === 'all')>Semua Tipe</option>
                    <option value="inbound" @selected($typeFilter === 'inbound')>Barang Masuk (Inbound)</option>
                    <option value="outbound" @selected($typeFilter === 'outbound')>Barang Keluar (Outbound)</option>
                    <option value="transfer" @selected($typeFilter === 'transfer')>Transfer Rak</option>
                    <option value="return" @selected($typeFilter === 'return')>Return</option>
                </select>
            @endif

            <button type="submit"
                    style="background-color: #0a2342; color: #ffffff;"
                    class="px-4 py-2 rounded-xl text-xs font-bold hover:opacity-95 transition cursor-pointer">
                Terapkan Filter
            </button>
            @if($search !== '' || $statusFilter !== 'all' || $typeFilter !== 'all')
                <a href="{{ route('admin.activity-control.index', ['tab' => $tab]) }}"
                   class="px-3 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold transition">
                    Reset
                </a>
            @endif
        </form>

        <!-- TAB CONTENT: WRI -->
        @if($tab === 'wri')
            @php
                $wriIdsOnPage = $workRequests->pluck('id')->values()->all();
            @endphp
            <div x-show="selectedWriIds.length > 0" x-cloak style="display: none;"
                 class="bg-rose-50 border border-rose-200 rounded-2xl px-4 py-2.5 flex items-center justify-between gap-3">
                <span class="text-xs font-extrabold text-rose-900">
                    <i class="fa-solid fa-check-double mr-1.5"></i>
                    <span x-text="selectedWriIds.length"></span> tiket WRI dipilih
                </span>
                <button type="button"
                        @click="bulkWriModal.open = true"
                        class="px-3.5 py-1.5 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-extrabold transition cursor-pointer">
                    <i class="fa-solid fa-trash-can mr-1"></i>Hapus Terpilih
                </button>
            </div>

            <div class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-xs">
                        <thead class="bg-slate-50 text-slate-600 uppercase text-[10px] font-extrabold tracking-wider">
                            <tr>
                                <th class="py-3 px-3 text-center w-10">
                                    <input type="checkbox"
                                           @change="toggleAllWri($event.target.checked, @js($wriIdsOnPage))"
                                           :checked="selectedWriIds.length > 0 && selectedWriIds.length === {{ count($wriIdsOnPage) }}"
                                           class="rounded border-slate-300 text-rose-600">
                                </th>
                                <th class="py-3 px-4 text-left">No. WRI & Tanggal</th>
                                <th class="py-3 px-4 text-left">Komponen</th>
                                <th class="py-3 px-4 text-left">Alur / Approval</th>
                                <th class="py-3 px-4 text-left">Qty / Progress</th>
                                <th class="py-3 px-4 text-left">Status</th>
                                <th class="py-3 px-4 text-right">Aksi Admin</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse($workRequests as $wr)
                                @php
                                    $editWriPayload = [
                                        'wriNumber' => $wr->wri_number,
                                        'componentName' => $wr->component?->name ?? '-',
                                        'qty' => (float) $wr->quantity_requested,
                                        'qtyProduced' => (float) $wr->quantity_produced,
                                        'qtyReceived' => (float) $wr->quantity_received,
                                        'uom' => $wr->component?->uom ?? 'PCS',
                                        'priority' => $wr->priority ?: 'normal',
                                        'status' => $wr->status ?: 'Dalam antrian',
                                        'approvalPengaju' => $wr->approval_pengaju ?: 'Menunggu',
                                        'approvalPenerima' => $wr->approval_penerima ?: 'Menunggu',
                                        'deptPenerima' => $wr->dept_penerima ?? '',
                                        'assignedOperator' => $wr->assigned_operator_name ?? '',
                                        'isFinal' => (bool) $wr->is_final,
                                        'notes' => $wr->notes ?? '',
                                        'actionUrl' => route('admin.activity-control.work-requests.update', $wr),
                                    ];
                                    $deleteWriPayload = [
                                        'wriNumber' => $wr->wri_number,
                                        'componentName' => $wr->component?->name ?? '-',
                                        'receivedQty' => (float) $wr->quantity_received,
                                        'actionUrl' => route('admin.activity-control.work-requests.destroy', $wr),
                                    ];
                                @endphp
                                <tr class="hover:bg-slate-50/70 transition">
                                    <td class="py-3 px-3 text-center align-top">
                                        <input type="checkbox"
                                               value="{{ $wr->id }}"
                                               x-model.number="selectedWriIds"
                                               class="rounded border-slate-300 text-rose-600">
                                    </td>
                                    <td class="py-3 px-4 align-top">
                                        <div class="font-mono font-bold text-slate-900">{{ $wr->wri_number }}</div>
                                        <div class="text-[10px] text-slate-400 mt-0.5">{{ $wr->created_at?->format('d M Y H:i') }}</div>
                                    </td>
                                    <td class="py-3 px-4 align-top">
                                        <div class="font-bold text-slate-900">{{ $wr->component?->name ?? '-' }}</div>
                                        <div class="font-mono text-[10px] text-slate-500">{{ $wr->component?->part_number ?? '-' }}</div>
                                    </td>
                                    <td class="py-3 px-4 align-top">
                                        <div class="text-slate-700 font-semibold">{{ $wr->dept_pengaju ?: '-' }} → {{ $wr->dept_penerima ?: '-' }}</div>
                                        <div class="text-[10px] text-slate-500 mt-0.5">
                                            Pengaju: <strong>{{ $wr->approval_pengaju }}</strong> &bull; Penerima: <strong>{{ $wr->approval_penerima }}</strong>
                                        </div>
                                    </td>
                                    <td class="py-3 px-4 align-top">
                                        <span class="font-extrabold text-slate-900">{{ number_format($wr->quantity_requested, 0) }}</span>
                                        <span class="text-[10px] text-slate-500">{{ $wr->component?->uom ?? 'PCS' }}</span>
                                        <div class="text-[10px] text-slate-400">
                                            Prod: {{ number_format($wr->quantity_produced, 0) }} &bull; Terima: {{ number_format($wr->quantity_received, 0) }}
                                        </div>
                                    </td>
                                    <td class="py-3 px-4 align-top">
                                        <span class="inline-flex px-2 py-0.5 rounded-lg text-[10px] font-bold bg-slate-100 text-slate-800 border border-slate-200">
                                            {{ $wr->status }}
                                        </span>
                                        @if($wr->is_final)
                                            <span class="ml-1 inline-flex px-1.5 py-0.5 rounded text-[9px] font-bold bg-emerald-100 text-emerald-800">FINAL</span>
                                        @endif
                                    </td>
                                    <td class="py-3 px-4 align-top text-right whitespace-nowrap space-x-1">
                                        <button type="button"
                                                @click='openEditWriModal(@json($editWriPayload))'
                                                class="px-2.5 py-1.5 rounded-lg bg-amber-50 hover:bg-amber-100 text-amber-800 border border-amber-200 font-bold text-[11px] transition cursor-pointer">
                                            <i class="fa-solid fa-pencil mr-1"></i>Override
                                        </button>
                                        <button type="button"
                                                @click='openDeleteWriModal(@json($deleteWriPayload))'
                                                class="px-2.5 py-1.5 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 font-bold text-[11px] transition cursor-pointer">
                                            <i class="fa-solid fa-trash-can mr-1"></i>Hapus
                                        </button>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" class="py-10 text-center text-slate-400 text-xs">Tidak ada data Work Request yang sesuai filter.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="px-4 py-3 border-t border-slate-100">
                    {{ $workRequests->links() }}
                </div>
            </div>
        @endif

        <!-- TAB CONTENT: TRANSACTIONS -->
        @if($tab === 'transactions')
            @php
                $txIdsOnPage = $transactions->pluck('id')->values()->all();
            @endphp
            <div x-show="selectedTxIds.length > 0" x-cloak style="display: none;"
                 class="bg-rose-50 border border-rose-200 rounded-2xl px-4 py-2.5 flex items-center justify-between gap-3">
                <span class="text-xs font-extrabold text-rose-900">
                    <i class="fa-solid fa-check-double mr-1.5"></i>
                    <span x-text="selectedTxIds.length"></span> transaksi gudang dipilih
                </span>
                <button type="button"
                        @click="bulkTxModal.open = true"
                        class="px-3.5 py-1.5 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-extrabold transition cursor-pointer">
                    <i class="fa-solid fa-trash-can mr-1"></i>Hapus Terpilih & Reverse Stok
                </button>
            </div>

            <div class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-xs">
                        <thead class="bg-slate-50 text-slate-600 uppercase text-[10px] font-extrabold tracking-wider">
                            <tr>
                                <th class="py-3 px-3 text-center w-10">
                                    <input type="checkbox"
                                           @change="toggleAllTx($event.target.checked, @js($txIdsOnPage))"
                                           :checked="selectedTxIds.length > 0 && selectedTxIds.length === {{ count($txIdsOnPage) }}"
                                           class="rounded border-slate-300 text-rose-600">
                                </th>
                                <th class="py-3 px-4 text-left">No. Transaksi & Tanggal</th>
                                <th class="py-3 px-4 text-left">Tipe</th>
                                <th class="py-3 px-4 text-left">Item Komponen & Rak</th>
                                <th class="py-3 px-4 text-left">Petugas & Catatan</th>
                                <th class="py-3 px-4 text-right">Aksi Admin</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse($transactions as $tx)
                                @php
                                    $editTxPayload = [
                                        'txNumber' => $tx->transaction_number,
                                        'type' => strtoupper($tx->type),
                                        'notes' => $tx->notes ?? '',
                                        'items' => $tx->items->map(fn ($i) => [
                                            'id' => $i->id,
                                            'name' => $i->component?->name ?? 'Komponen',
                                            'part_number' => $i->component?->part_number ?? '-',
                                            'uom' => $i->component?->uom ?? 'PCS',
                                            'quantity' => (float) $i->quantity,
                                        ])->values()->all(),
                                        'actionUrl' => route('admin.activity-control.transactions.update', $tx),
                                    ];
                                    $deleteTxPayload = [
                                        'txNumber' => $tx->transaction_number,
                                        'type' => strtoupper($tx->type),
                                        'itemCount' => $tx->items->count(),
                                        'actionUrl' => route('admin.activity-control.transactions.destroy', $tx),
                                    ];
                                @endphp
                                <tr class="hover:bg-slate-50/70 transition">
                                    <td class="py-3 px-3 text-center align-top">
                                        <input type="checkbox"
                                               value="{{ $tx->id }}"
                                               x-model.number="selectedTxIds"
                                               class="rounded border-slate-300 text-rose-600">
                                    </td>
                                    <td class="py-3 px-4 align-top">
                                        <div class="font-mono font-bold text-slate-900">{{ $tx->transaction_number }}</div>
                                        <div class="text-[10px] text-slate-400 mt-0.5">{{ $tx->created_at?->format('d M Y H:i') }}</div>
                                    </td>
                                    <td class="py-3 px-4 align-top">
                                        <span class="inline-flex px-2 py-0.5 rounded-lg text-[10px] font-extrabold uppercase {{ $tx->type === 'inbound' ? 'bg-emerald-100 text-emerald-800' : ($tx->type === 'outbound' ? 'bg-rose-100 text-rose-800' : 'bg-blue-100 text-blue-800') }}">
                                            {{ $tx->type }}
                                        </span>
                                    </td>
                                    <td class="py-3 px-4 align-top space-y-1">
                                        @foreach($tx->items as $item)
                                            <div class="text-[11px]">
                                                <span class="font-bold text-slate-900">{{ $item->component?->name ?? '-' }}</span>
                                                <span class="font-extrabold text-blue-700 ml-1">({{ number_format($item->quantity, 0) }} {{ $item->component?->uom ?? 'PCS' }})</span>
                                                <div class="text-[10px] text-slate-400">
                                                    @if($item->fromLocation) Dari: {{ $item->fromLocation->full_location_code }} @endif
                                                    @if($item->toLocation) Ke: {{ $item->toLocation->full_location_code }} @endif
                                                </div>
                                            </div>
                                        @endforeach
                                    </td>
                                    <td class="py-3 px-4 align-top">
                                        <div class="font-semibold text-slate-700">{{ $tx->user?->name ?? '-' }}</div>
                                        <div class="text-[10px] text-slate-400 max-w-[220px] truncate" title="{{ $tx->notes }}">{{ $tx->notes ?: '-' }}</div>
                                    </td>
                                    <td class="py-3 px-4 align-top text-right whitespace-nowrap space-x-1">
                                        <button type="button"
                                                @click='openEditTxModal(@json($editTxPayload))'
                                                class="px-2.5 py-1.5 rounded-lg bg-amber-50 hover:bg-amber-100 text-amber-800 border border-amber-200 font-bold text-[11px] transition cursor-pointer">
                                            <i class="fa-solid fa-pencil mr-1"></i>Edit
                                        </button>
                                        <button type="button"
                                                @click='openDeleteTxModal(@json($deleteTxPayload))'
                                                class="px-2.5 py-1.5 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 font-bold text-[11px] transition cursor-pointer">
                                            <i class="fa-solid fa-trash-can mr-1"></i>Hapus
                                        </button>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="py-10 text-center text-slate-400 text-xs">Tidak ada data Transaksi Gudang yang sesuai filter.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="px-4 py-3 border-t border-slate-100">
                    {{ $transactions->links() }}
                </div>
            </div>
        @endif

        <!-- TAB CONTENT: ECR & DISPOSAL -->
        @if($tab === 'ecr_disposal')
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
                <!-- ECR Panel -->
                <div class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
                    <div class="px-4 py-3 bg-slate-50 border-b border-slate-200 flex items-center justify-between">
                        <h3 class="text-xs font-extrabold text-slate-900 uppercase tracking-wider">Engineering Change Request (ECR)</h3>
                    </div>
                    <div class="divide-y divide-slate-100">
                        @forelse($ecrs as $ecr)
                            @php
                                $editEcrPayload = [
                                    'number' => $ecr->ecr_number,
                                    'status' => $ecr->status,
                                    'notes' => $ecr->approval_notes ?? '',
                                    'actionUrl' => route('admin.activity-control.ecrs.update', $ecr),
                                ];
                                $deleteEcrPayload = [
                                    'number' => $ecr->ecr_number,
                                    'title' => $ecr->title,
                                    'actionUrl' => route('admin.activity-control.ecrs.destroy', $ecr),
                                ];
                            @endphp
                            <div class="p-3.5 flex items-start justify-between gap-3 text-xs">
                                <div class="min-w-0">
                                    <div class="font-mono font-bold text-slate-900">{{ $ecr->ecr_number }}</div>
                                    <div class="font-bold text-slate-800 truncate">{{ $ecr->title }}</div>
                                    <div class="text-[10px] text-slate-500">Status: <strong>{{ $ecr->status }}</strong> &bull; Pengaju: {{ $ecr->requestedBy?->name ?? '-' }}</div>
                                </div>
                                <div class="flex items-center space-x-1 shrink-0">
                                    <button type="button" @click='openEditEcrModal(@json($editEcrPayload))' class="px-2 py-1 rounded-lg bg-amber-50 hover:bg-amber-100 text-amber-800 border border-amber-200 font-bold text-[11px] cursor-pointer">Edit</button>
                                    <button type="button" @click='openDeleteSimpleModal(@json($deleteEcrPayload), "Hapus ECR")' class="px-2 py-1 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 font-bold text-[11px] cursor-pointer">Hapus</button>
                                </div>
                            </div>
                        @empty
                            <div class="p-8 text-center text-xs text-slate-400">Belum ada data ECR.</div>
                        @endforelse
                    </div>
                    <div class="px-4 py-2.5 border-t border-slate-100">{{ $ecrs->links() }}</div>
                </div>

                <!-- Disposal Panel -->
                <div class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
                    <div class="px-4 py-3 bg-slate-50 border-b border-slate-200 flex items-center justify-between">
                        <h3 class="text-xs font-extrabold text-slate-900 uppercase tracking-wider">Disposal / Scrap Barang</h3>
                    </div>
                    <div class="divide-y divide-slate-100">
                        @forelse($disposals as $disp)
                            @php
                                $editDispPayload = [
                                    'number' => $disp->disposal_number,
                                    'status' => $disp->status,
                                    'notes' => $disp->approval_notes ?? '',
                                    'actionUrl' => route('admin.activity-control.disposals.update', $disp),
                                ];
                                $deleteDispPayload = [
                                    'number' => $disp->disposal_number,
                                    'title' => $disp->reason ?: $disp->disposal_type,
                                    'actionUrl' => route('admin.activity-control.disposals.destroy', $disp),
                                ];
                            @endphp
                            <div class="p-3.5 flex items-start justify-between gap-3 text-xs">
                                <div class="min-w-0">
                                    <div class="font-mono font-bold text-slate-900">{{ $disp->disposal_number }}</div>
                                    <div class="font-bold text-slate-800 truncate">{{ $disp->reason ?: $disp->disposal_type }}</div>
                                    <div class="text-[10px] text-slate-500">Status: <strong>{{ $disp->status }}</strong> &bull; Pengaju: {{ $disp->requestedBy?->name ?? '-' }}</div>
                                </div>
                                <div class="flex items-center space-x-1 shrink-0">
                                    <button type="button" @click='openEditDisposalModal(@json($editDispPayload))' class="px-2 py-1 rounded-lg bg-amber-50 hover:bg-amber-100 text-amber-800 border border-amber-200 font-bold text-[11px] cursor-pointer">Edit</button>
                                    <button type="button" @click='openDeleteSimpleModal(@json($deleteDispPayload), "Hapus Disposal")' class="px-2 py-1 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 font-bold text-[11px] cursor-pointer">Hapus</button>
                                </div>
                            </div>
                        @empty
                            <div class="p-8 text-center text-xs text-slate-400">Belum ada data Disposal.</div>
                        @endforelse
                    </div>
                    <div class="px-4 py-2.5 border-t border-slate-100">{{ $disposals->links() }}</div>
                </div>
            </div>
        @endif

        <!-- MODAL 1: FULL WRI OVERRIDE -->
        <div x-show="editWriModal.open" x-cloak style="display: none;" class="fixed inset-0 z-50 overflow-y-auto bg-slate-950/60 backdrop-blur-xs flex items-center justify-center p-4">
            <div class="bg-white rounded-3xl max-w-lg w-full p-5 shadow-2xl border border-slate-200 space-y-4" @click.outside="editWriModal.open = false">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                    <h3 class="text-sm font-extrabold text-slate-900">Full Override WRI: <span class="font-mono text-blue-700" x-text="editWriModal.wriNumber"></span></h3>
                    <button type="button" @click="editWriModal.open = false" class="text-slate-400 hover:text-slate-700"><i class="fa-solid fa-xmark"></i></button>
                </div>
                <form :action="editWriModal.actionUrl" method="POST" class="space-y-3">
                    @csrf
                    @method('PUT')
                    <div class="grid grid-cols-3 gap-2">
                        <div>
                            <label class="block text-[11px] font-bold text-slate-700 mb-1">Qty Request *</label>
                            <input type="number" name="quantity_requested" x-model="editWriModal.qty" min="0.1" step="any" required class="w-full px-2.5 py-2 text-xs font-bold border border-slate-300 rounded-xl">
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-slate-700 mb-1">Qty Produksi</label>
                            <input type="number" name="quantity_produced" x-model="editWriModal.qtyProduced" min="0" step="any" class="w-full px-2.5 py-2 text-xs font-bold border border-slate-300 rounded-xl">
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-slate-700 mb-1">Qty Diterima</label>
                            <input type="number" name="quantity_received" x-model="editWriModal.qtyReceived" min="0" step="any" class="w-full px-2.5 py-2 text-xs font-bold border border-slate-300 rounded-xl">
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-2.5">
                        <div>
                            <label class="block text-[11px] font-bold text-slate-700 mb-1">Approval Pengaju</label>
                            <select name="approval_pengaju" x-model="editWriModal.approvalPengaju" class="w-full px-2.5 py-2 text-xs font-bold border border-slate-300 rounded-xl">
                                <option value="Menunggu">Menunggu</option>
                                <option value="Diterima">Diterima</option>
                                <option value="Ditolak">Ditolak</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-slate-700 mb-1">Approval Penerima</label>
                            <select name="approval_penerima" x-model="editWriModal.approvalPenerima" class="w-full px-2.5 py-2 text-xs font-bold border border-slate-300 rounded-xl">
                                <option value="Menunggu">Menunggu</option>
                                <option value="Diterima">Diterima</option>
                                <option value="Ditolak">Ditolak</option>
                            </select>
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-2.5">
                        <div>
                            <label class="block text-[11px] font-bold text-slate-700 mb-1">Dept Penerima</label>
                            <input type="text" name="dept_penerima" x-model="editWriModal.deptPenerima" class="w-full px-2.5 py-2 text-xs font-bold border border-slate-300 rounded-xl">
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-slate-700 mb-1">Operator Pelaksana</label>
                            <input type="text" name="assigned_operator_name" x-model="editWriModal.assignedOperator" class="w-full px-2.5 py-2 text-xs border border-slate-300 rounded-xl">
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-2.5">
                        <div>
                            <label class="block text-[11px] font-bold text-slate-700 mb-1">Prioritas *</label>
                            <select name="priority" x-model="editWriModal.priority" class="w-full px-2.5 py-2 text-xs font-bold border border-slate-300 rounded-xl">
                                <option value="normal">Normal</option>
                                <option value="urgent_line_stop">Urgent</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-slate-700 mb-1">Status Tiket *</label>
                            <input type="text" name="status" x-model="editWriModal.status" required class="w-full px-2.5 py-2 text-xs font-bold border border-slate-300 rounded-xl">
                        </div>
                    </div>
                    <label class="flex items-center space-x-2 text-xs font-bold text-slate-700 cursor-pointer">
                        <input type="hidden" name="is_final" value="0">
                        <input type="checkbox" name="is_final" value="1" x-model="editWriModal.isFinal" class="rounded border-slate-300 text-blue-600">
                        <span>Tandai Tiket Sudah Selesai / Final (hilangkan centang untuk rollback)</span>
                    </label>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-700 mb-1">Catatan</label>
                        <input type="text" name="notes" x-model="editWriModal.notes" class="w-full px-3 py-2 text-xs border border-slate-300 rounded-xl">
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-700 mb-1">Alasan Override Admin <span class="text-rose-500">*</span></label>
                        <textarea name="reason" rows="2" required placeholder="Wajib diisi untuk Audit Log..." class="w-full px-3 py-2 text-xs border border-slate-300 rounded-xl"></textarea>
                    </div>
                    <div class="pt-2 flex justify-end space-x-2">
                        <button type="button" @click="editWriModal.open = false" class="px-4 py-2 rounded-xl bg-slate-100 text-slate-700 text-xs font-bold">Batal</button>
                        <button type="submit" style="background-color: #0a2342; color: #fff;" class="px-4 py-2 rounded-xl text-xs font-extrabold cursor-pointer">Simpan Override</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- MODAL 2: DELETE WRI -->
        <div x-show="deleteWriModal.open" x-cloak style="display: none;" class="fixed inset-0 z-50 overflow-y-auto bg-slate-950/60 backdrop-blur-xs flex items-center justify-center p-4">
            <div class="bg-white rounded-3xl max-w-md w-full p-5 shadow-2xl border border-slate-200 space-y-4" @click.outside="deleteWriModal.open = false">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                    <h3 class="text-sm font-extrabold text-rose-700">Hapus WRI: <span class="font-mono" x-text="deleteWriModal.wriNumber"></span></h3>
                    <button type="button" @click="deleteWriModal.open = false" class="text-slate-400 hover:text-slate-700"><i class="fa-solid fa-xmark"></i></button>
                </div>
                <form :action="deleteWriModal.actionUrl" method="POST" class="space-y-3">
                    @csrf
                    @method('DELETE')
                    <p class="text-xs text-slate-600">Tiket <strong x-text="deleteWriModal.wriNumber"></strong> (<span x-text="deleteWriModal.componentName"></span>) beserta riwayat log & step-nya akan dihapus permanen.</p>
                    <template x-if="deleteWriModal.receivedQty > 0">
                        <label class="flex items-start space-x-2 p-3 rounded-xl bg-amber-50 border border-amber-200 text-xs text-amber-900 cursor-pointer">
                            <input type="checkbox" name="reverse_stock" value="1" checked class="mt-0.5 rounded border-amber-400 text-amber-600">
                            <span>Tiket ini sudah masuk stok gudang (<strong x-text="deleteWriModal.receivedQty"></strong>). Centang untuk sekaligus membalikkan saldo stok terkait.</span>
                        </label>
                    </template>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Alasan Penghapusan <span class="text-rose-500">*</span></label>
                        <textarea name="reason" rows="2" required placeholder="Wajib diisi untuk Audit Log..." class="w-full px-3 py-2 text-xs border border-slate-300 rounded-xl"></textarea>
                    </div>
                    <div class="pt-2 flex justify-end space-x-2">
                        <button type="button" @click="deleteWriModal.open = false" class="px-4 py-2 rounded-xl bg-slate-100 text-slate-700 text-xs font-bold">Batal</button>
                        <button type="submit" class="px-4 py-2 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-extrabold cursor-pointer">Ya, Hapus Aman</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- MODAL 2B: BULK DELETE WRI -->
        <div x-show="bulkWriModal.open" x-cloak style="display: none;" class="fixed inset-0 z-50 overflow-y-auto bg-slate-950/60 backdrop-blur-xs flex items-center justify-center p-4">
            <div class="bg-white rounded-3xl max-w-md w-full p-5 shadow-2xl border border-slate-200 space-y-4" @click.outside="bulkWriModal.open = false">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                    <h3 class="text-sm font-extrabold text-rose-700">Hapus Massal (<span x-text="selectedWriIds.length"></span> WRI)</h3>
                    <button type="button" @click="bulkWriModal.open = false" class="text-slate-400 hover:text-slate-700"><i class="fa-solid fa-xmark"></i></button>
                </div>
                <form action="{{ route('admin.activity-control.work-requests.bulk-destroy') }}" method="POST" class="space-y-3">
                    @csrf
                    <template x-for="id in selectedWriIds" :key="id">
                        <input type="hidden" name="ids[]" :value="id">
                    </template>
                    <label class="flex items-start space-x-2 p-3 rounded-xl bg-amber-50 border border-amber-200 text-xs text-amber-900 cursor-pointer">
                        <input type="checkbox" name="reverse_stock" value="1" checked class="mt-0.5 rounded border-amber-400 text-amber-600">
                        <span>Balikkan saldo stok secara otomatis jika ada WRI yang sudah diterima ke gudang.</span>
                    </label>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Alasan Hapus Massal <span class="text-rose-500">*</span></label>
                        <textarea name="reason" rows="2" required placeholder="Wajib diisi untuk Audit Log..." class="w-full px-3 py-2 text-xs border border-slate-300 rounded-xl"></textarea>
                    </div>
                    <div class="pt-2 flex justify-end space-x-2">
                        <button type="button" @click="bulkWriModal.open = false" class="px-4 py-2 rounded-xl bg-slate-100 text-slate-700 text-xs font-bold">Batal</button>
                        <button type="submit" class="px-4 py-2 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-extrabold cursor-pointer">Hapus Semua Terpilih</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- MODAL 3: EDIT TRANSACTION -->
        <div x-show="editTxModal.open" x-cloak style="display: none;" class="fixed inset-0 z-50 overflow-y-auto bg-slate-950/60 backdrop-blur-xs flex items-center justify-center p-4">
            <div class="bg-white rounded-3xl max-w-lg w-full p-5 shadow-2xl border border-slate-200 space-y-4" @click.outside="editTxModal.open = false">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                    <h3 class="text-sm font-extrabold text-slate-900">Edit Transaksi: <span class="font-mono text-blue-700" x-text="editTxModal.txNumber"></span></h3>
                    <button type="button" @click="editTxModal.open = false" class="text-slate-400 hover:text-slate-700"><i class="fa-solid fa-xmark"></i></button>
                </div>
                <form :action="editTxModal.actionUrl" method="POST" class="space-y-3">
                    @csrf
                    @method('PUT')
                    <div class="p-2.5 rounded-xl bg-blue-50 border border-blue-200 text-[11px] text-blue-900 font-semibold">
                        <i class="fa-solid fa-arrows-rotate mr-1"></i> Saldo stok di rak akan otomatis disinkronkan sesuai selisih Qty baru.
                    </div>
                    <div class="space-y-2 max-h-56 overflow-y-auto">
                        <template x-for="(item, idx) in editTxModal.items" :key="item.id">
                            <div class="p-2.5 rounded-xl bg-slate-50 border border-slate-200 flex items-center justify-between gap-3">
                                <input type="hidden" :name="'items[' + idx + '][id]'" :value="item.id">
                                <div class="min-w-0 flex-1">
                                    <div class="text-xs font-bold text-slate-900 truncate" x-text="item.name"></div>
                                    <div class="text-[10px] font-mono text-slate-500" x-text="item.part_number"></div>
                                </div>
                                <div class="w-28 shrink-0">
                                    <input type="number" :name="'items[' + idx + '][quantity]'" x-model="item.quantity" min="0.01" step="any" required class="w-full px-2.5 py-1.5 text-xs font-extrabold text-center border border-slate-300 rounded-lg bg-white">
                                </div>
                            </div>
                        </template>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Catatan Transaksi</label>
                        <input type="text" name="notes" x-model="editTxModal.notes" class="w-full px-3 py-2 text-xs border border-slate-300 rounded-xl">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Alasan Koreksi Admin <span class="text-rose-500">*</span></label>
                        <textarea name="reason" rows="2" required placeholder="Wajib diisi untuk Audit Log..." class="w-full px-3 py-2 text-xs border border-slate-300 rounded-xl"></textarea>
                    </div>
                    <div class="pt-2 flex justify-end space-x-2">
                        <button type="button" @click="editTxModal.open = false" class="px-4 py-2 rounded-xl bg-slate-100 text-slate-700 text-xs font-bold">Batal</button>
                        <button type="submit" style="background-color: #0a2342; color: #fff;" class="px-4 py-2 rounded-xl text-xs font-extrabold cursor-pointer">Simpan & Sync Stok</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- MODAL 4: DELETE TRANSACTION -->
        <div x-show="deleteTxModal.open" x-cloak style="display: none;" class="fixed inset-0 z-50 overflow-y-auto bg-slate-950/60 backdrop-blur-xs flex items-center justify-center p-4">
            <div class="bg-white rounded-3xl max-w-md w-full p-5 shadow-2xl border border-slate-200 space-y-4" @click.outside="deleteTxModal.open = false">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                    <h3 class="text-sm font-extrabold text-rose-700">Hapus Transaksi: <span class="font-mono" x-text="deleteTxModal.txNumber"></span></h3>
                    <button type="button" @click="deleteTxModal.open = false" class="text-slate-400 hover:text-slate-700"><i class="fa-solid fa-xmark"></i></button>
                </div>
                <form :action="deleteTxModal.actionUrl" method="POST" class="space-y-3">
                    @csrf
                    @method('DELETE')
                    <div class="p-3 rounded-xl bg-amber-50 border border-amber-200 text-xs text-amber-900">
                        <i class="fa-solid fa-shield-halved mr-1"></i>
                        Menghapus transaksi <strong x-text="deleteTxModal.type"></strong> ini akan otomatis membalikkan (<em>reverse</em>) saldo stok di rak terkait.
                    </div>
                    <label class="flex items-start space-x-2 p-2.5 rounded-xl bg-rose-50/70 border border-rose-200 text-[11px] text-rose-900 cursor-pointer">
                        <input type="checkbox" name="force_zero" value="1" class="mt-0.5 rounded border-rose-300 text-rose-600">
                        <span><strong>Mode Paksa:</strong> Set saldo rak menjadi <code>0</code> jika stok saat ini kurang dari jumlah reversal (khusus data testing/lama).</span>
                    </label>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Alasan Penghapusan <span class="text-rose-500">*</span></label>
                        <textarea name="reason" rows="2" required placeholder="Wajib diisi untuk Audit Log..." class="w-full px-3 py-2 text-xs border border-slate-300 rounded-xl"></textarea>
                    </div>
                    <div class="pt-2 flex justify-end space-x-2">
                        <button type="button" @click="deleteTxModal.open = false" class="px-4 py-2 rounded-xl bg-slate-100 text-slate-700 text-xs font-bold">Batal</button>
                        <button type="submit" class="px-4 py-2 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-extrabold cursor-pointer">Hapus & Reverse Stok</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- MODAL 4B: BULK DELETE TRANSACTIONS -->
        <div x-show="bulkTxModal.open" x-cloak style="display: none;" class="fixed inset-0 z-50 overflow-y-auto bg-slate-950/60 backdrop-blur-xs flex items-center justify-center p-4">
            <div class="bg-white rounded-3xl max-w-md w-full p-5 shadow-2xl border border-slate-200 space-y-4" @click.outside="bulkTxModal.open = false">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                    <h3 class="text-sm font-extrabold text-rose-700">Hapus Massal (<span x-text="selectedTxIds.length"></span> Transaksi)</h3>
                    <button type="button" @click="bulkTxModal.open = false" class="text-slate-400 hover:text-slate-700"><i class="fa-solid fa-xmark"></i></button>
                </div>
                <form action="{{ route('admin.activity-control.transactions.bulk-destroy') }}" method="POST" class="space-y-3">
                    @csrf
                    <template x-for="id in selectedTxIds" :key="id">
                        <input type="hidden" name="ids[]" :value="id">
                    </template>
                    <label class="flex items-start space-x-2 p-2.5 rounded-xl bg-rose-50/70 border border-rose-200 text-[11px] text-rose-900 cursor-pointer">
                        <input type="checkbox" name="force_zero" value="1" class="mt-0.5 rounded border-rose-300 text-rose-600">
                        <span><strong>Mode Paksa:</strong> Set saldo rak menjadi <code>0</code> jika stok saat ini kurang dari jumlah reversal.</span>
                    </label>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Alasan Hapus Massal <span class="text-rose-500">*</span></label>
                        <textarea name="reason" rows="2" required placeholder="Wajib diisi untuk Audit Log..." class="w-full px-3 py-2 text-xs border border-slate-300 rounded-xl"></textarea>
                    </div>
                    <div class="pt-2 flex justify-end space-x-2">
                        <button type="button" @click="bulkTxModal.open = false" class="px-4 py-2 rounded-xl bg-slate-100 text-slate-700 text-xs font-bold">Batal</button>
                        <button type="submit" class="px-4 py-2 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-extrabold cursor-pointer">Hapus & Reverse Semua</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- MODAL 5: EDIT ECR / DISPOSAL -->
        <div x-show="editSimpleModal.open" x-cloak style="display: none;" class="fixed inset-0 z-50 overflow-y-auto bg-slate-950/60 backdrop-blur-xs flex items-center justify-center p-4">
            <div class="bg-white rounded-3xl max-w-md w-full p-5 shadow-2xl border border-slate-200 space-y-4" @click.outside="editSimpleModal.open = false">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                    <h3 class="text-sm font-extrabold text-slate-900"><span x-text="editSimpleModal.title"></span>: <span class="font-mono text-blue-700" x-text="editSimpleModal.number"></span></h3>
                    <button type="button" @click="editSimpleModal.open = false" class="text-slate-400 hover:text-slate-700"><i class="fa-solid fa-xmark"></i></button>
                </div>
                <form :action="editSimpleModal.actionUrl" method="POST" class="space-y-3">
                    @csrf
                    @method('PUT')
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Status *</label>
                        <select name="status" x-model="editSimpleModal.status" class="w-full px-3 py-2 text-xs font-bold border border-slate-300 rounded-xl">
                            <template x-for="opt in editSimpleModal.options" :key="opt">
                                <option :value="opt" x-text="opt"></option>
                            </template>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Catatan Approval</label>
                        <input type="text" name="approval_notes" x-model="editSimpleModal.notes" class="w-full px-3 py-2 text-xs border border-slate-300 rounded-xl">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Alasan Koreksi Admin <span class="text-rose-500">*</span></label>
                        <textarea name="reason" rows="2" required class="w-full px-3 py-2 text-xs border border-slate-300 rounded-xl"></textarea>
                    </div>
                    <div class="pt-2 flex justify-end space-x-2">
                        <button type="button" @click="editSimpleModal.open = false" class="px-4 py-2 rounded-xl bg-slate-100 text-slate-700 text-xs font-bold">Batal</button>
                        <button type="submit" style="background-color: #0a2342; color: #fff;" class="px-4 py-2 rounded-xl text-xs font-extrabold cursor-pointer">Simpan Perubahan</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- MODAL 6: DELETE ECR / DISPOSAL -->
        <div x-show="deleteSimpleModal.open" x-cloak style="display: none;" class="fixed inset-0 z-50 overflow-y-auto bg-slate-950/60 backdrop-blur-xs flex items-center justify-center p-4">
            <div class="bg-white rounded-3xl max-w-md w-full p-5 shadow-2xl border border-slate-200 space-y-4" @click.outside="deleteSimpleModal.open = false">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                    <h3 class="text-sm font-extrabold text-rose-700"><span x-text="deleteSimpleModal.label"></span>: <span class="font-mono" x-text="deleteSimpleModal.number"></span></h3>
                    <button type="button" @click="deleteSimpleModal.open = false" class="text-slate-400 hover:text-slate-700"><i class="fa-solid fa-xmark"></i></button>
                </div>
                <form :action="deleteSimpleModal.actionUrl" method="POST" class="space-y-3">
                    @csrf
                    @method('DELETE')
                    <p class="text-xs text-slate-600">Dokumen <strong x-text="deleteSimpleModal.number"></strong> (<span x-text="deleteSimpleModal.title"></span>) akan dihapus permanen dan dicatat di Audit Log.</p>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Alasan Penghapusan <span class="text-rose-500">*</span></label>
                        <textarea name="reason" rows="2" required class="w-full px-3 py-2 text-xs border border-slate-300 rounded-xl"></textarea>
                    </div>
                    <div class="pt-2 flex justify-end space-x-2">
                        <button type="button" @click="deleteSimpleModal.open = false" class="px-4 py-2 rounded-xl bg-slate-100 text-slate-700 text-xs font-bold">Batal</button>
                        <button type="submit" class="px-4 py-2 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-extrabold cursor-pointer">Ya, Hapus</button>
                    </div>
                </form>
            </div>
        </div>

    </div>

    <script>
        function activityControlApp() {
            return {
                selectedWriIds: [],
                selectedTxIds: [],
                editWriModal: { open: false, wriNumber: '', componentName: '', qty: '', qtyProduced: 0, qtyReceived: 0, uom: 'PCS', priority: 'normal', status: '', approvalPengaju: 'Menunggu', approvalPenerima: 'Menunggu', deptPenerima: '', assignedOperator: '', isFinal: false, notes: '', actionUrl: '' },
                deleteWriModal: { open: false, wriNumber: '', componentName: '', receivedQty: 0, actionUrl: '' },
                bulkWriModal: { open: false },
                editTxModal: { open: false, txNumber: '', type: '', notes: '', items: [], actionUrl: '' },
                deleteTxModal: { open: false, txNumber: '', type: '', itemCount: 0, actionUrl: '' },
                bulkTxModal: { open: false },
                editSimpleModal: { open: false, title: '', number: '', status: '', notes: '', options: [], actionUrl: '' },
                deleteSimpleModal: { open: false, label: '', number: '', title: '', actionUrl: '' },

                toggleAllWri(checked, ids) {
                    this.selectedWriIds = checked ? [...ids] : [];
                },
                toggleAllTx(checked, ids) {
                    this.selectedTxIds = checked ? [...ids] : [];
                },
                openEditWriModal(data) {
                    this.editWriModal = { open: true, ...data };
                },
                openDeleteWriModal(data) {
                    this.deleteWriModal = { open: true, ...data };
                },
                openEditTxModal(data) {
                    this.editTxModal = { open: true, ...data, items: JSON.parse(JSON.stringify(data.items || [])) };
                },
                openDeleteTxModal(data) {
                    this.deleteTxModal = { open: true, ...data };
                },
                openEditEcrModal(data) {
                    this.editSimpleModal = { open: true, title: 'Edit ECR', options: ['submitted', 'reviewed_qc', 'approved', 'rejected'], ...data };
                },
                openEditDisposalModal(data) {
                    this.editSimpleModal = { open: true, title: 'Edit Disposal', options: ['submitted', 'approved_qc', 'approved_manager', 'completed', 'rejected'], ...data };
                },
                openDeleteSimpleModal(data, label) {
                    this.deleteSimpleModal = { open: true, label: label, ...data };
                }
            };
        }
    </script>
</x-admin-layout>

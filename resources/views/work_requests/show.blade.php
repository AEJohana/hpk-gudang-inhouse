<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div class="flex flex-col items-start gap-1 sm:gap-1.5">
                <div>
                    <a href="{{ route('work-requests.index') }}" 
                       class="inline-flex items-center space-x-1.5 px-2.5 py-1 bg-white hover:bg-slate-100 text-slate-700 border border-slate-300 rounded-lg text-xs font-bold transition shadow-2xs cursor-pointer shrink-0" 
                       title="Kembali ke Antrian WRI">
                        <i class="fa-solid fa-arrow-left text-[11px] text-slate-500"></i>
                        <span>Kembali</span>
                    </a>
                </div>
                <div>
                    <div class="flex flex-wrap items-center gap-1.5 sm:gap-2">
                        <span class="font-mono text-xs font-bold text-slate-900 bg-slate-100 px-2.5 py-0.5 rounded border border-slate-200">
                            {{ $workRequest->wri_number }}
                        </span>
                        <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] {{ $workRequest->priority_badge['class'] }}">
                            {{ $workRequest->priority_badge['label'] }}
                        </span>
                        <span class="inline-flex items-center px-2.5 py-0.5 rounded text-[10px] border {{ $workRequest->status_badge['class'] }}">
                            {{ $workRequest->status_badge['label'] }}
                        </span>
                        @if($workRequest->quantity_defect > 0)
                        <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold bg-rose-100 text-rose-800 border border-rose-300">
                            <i class="fa-solid fa-triangle-exclamation me-1"></i> Defect: {{ number_format($workRequest->quantity_defect, 0) }}
                        </span>
                        @endif
                        @if($workRequest->spk_reference)
                        <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold bg-purple-100 text-purple-900 border border-purple-300">
                            <i class="fa-solid fa-file-contract me-1 text-purple-600"></i> SPK: {{ $workRequest->spk_reference }}
                        </span>
                        @endif
                    </div>
                    <h2 class="font-extrabold text-2xl text-slate-900 leading-tight mt-1">
                        {{ $workRequest->component->name }}
                    </h2>
                    <p class="text-xs text-slate-500 mt-0.5">
                        <span class="font-semibold text-slate-700">{{ $workRequest->dept_pengaju ?: 'Gudang' }}</span> &rarr; 
                        <span class="font-semibold text-slate-700">{{ $workRequest->dept_penerima ?: 'Mesin Shop' }}</span> &bull; 
                        Pemohon: <span class="font-semibold text-slate-700">{{ $workRequest->requestedBy?->name ?? 'User Dihapus' }}</span> &bull; 
                        Tgl: {{ $workRequest->created_at->format('d M Y, H:i') }}
                        @if($workRequest->due_date)
                            &bull; Target: <span class="font-bold text-amber-800">{{ $workRequest->due_date->format('d M Y') }}</span>
                        @endif
                    </p>
                </div>
            </div>

            <div class="flex flex-wrap sm:flex-nowrap items-center gap-2 w-full sm:w-auto self-start sm:self-auto">
                @can('work-request.print')
                <a href="{{ route('work-requests.print-sheet', $workRequest) }}" target="_blank" class="flex-1 sm:flex-initial px-3.5 py-2 bg-amber-500 hover:bg-amber-400 text-slate-950 font-bold text-xs rounded-xl shadow-xs transition flex items-center justify-center">
                    <i class="fa-solid fa-print me-1.5"></i>
                    <span>Cetak Kartu WRI</span>
                </a>
                @endcan
                @can('material-handling.view')
                <a href="{{ route('work-station-supplies.index') }}" class="flex-1 sm:flex-initial px-3.5 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-xs rounded-xl transition flex items-center justify-center">
                    <i class="fa-solid fa-truck-ramp-box me-1.5 text-blue-600"></i>
                    <span>Material Handling</span>
                </a>
                @endcan
            </div>
        </div>
    </x-slot>

    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6" 
         x-data="{ 
             showDefectForm: false, 
             showAdvancedForm: false, 
             actionModal: false,
             availableQty: {{ (float) $workRequest->quantity_requested }},
             defectQty: 0,
             defectReason: '',
             notes: '',
             processQty: {{ (float) $workRequest->quantity_requested }},
             isWrScanRequired: {{ ($isWrScanRequired ?? false) ? 'true' : 'false' }},
             isPhysicalStep: {{ (stripos($nextStatus, '(In)') !== false || stripos($nextStatus, '(Out)') !== false || stripos($nextStatus, 'Pickup') !== false || stripos($nextStatus, 'Menuju Pengaju') !== false || stripos($nextStatus, 'Sudah Diambil') !== false) ? 'true' : 'false' }},
             isScanVerified: {{ !($isWrScanRequired ?? false) ? 'true' : 'false' }},
             scannedCode: '',
             scanErrorMessage: '',
             targetWriNumber: '{{ $workRequest->wri_number }}',
             targetPartNumber: '{{ $workRequest->component?->part_number ?? '' }}',
             qrZoomModal: false,
             qrZoomData: {
                 qrUrl: '',
                 wriNumber: '',
                 componentName: ''
             },
             openQrZoom(qrUrl, wriNumber, componentName) {
                 this.qrZoomData = {
                     qrUrl: qrUrl || '',
                     wriNumber: wriNumber || '',
                     componentName: componentName || ''
                 };
                 this.qrZoomModal = true;
             },
             closeQrZoom() {
                 this.qrZoomModal = false;
             },
             processCameraModalOpen: false,
             html5ProcessQrCode: null,
             gunScanBuffer: '',
             gunScanStartTime: 0,
             gunLastCharTime: 0,
             gunScanHandler: null,
             processData: {
                 wriNumber: '{{ $workRequest->wri_number }}',
                 componentName: '{{ addslashes($workRequest->component->name) }}'
             },
             openActionModal() {
                 this.actionModal = true;
                 if (this.isWrScanRequired && this.isPhysicalStep && !this.isScanVerified) {
                     this.attachGunScannerListener();
                 }
             },
             closeActionModal() {
                 this.detachGunScannerListener();
                 if (this.processCameraModalOpen) {
                     this.closeProcessCameraModal();
                 }
                 this.actionModal = false;
             },
             attachGunScannerListener() {
                 if (this.gunScanHandler) return;
                 this.gunScanBuffer = '';
                 this.gunScanStartTime = 0;
                 this.gunLastCharTime = 0;

                 this.gunScanHandler = (e) => {
                     if (!this.actionModal || this.isScanVerified) return;
                     if (e.target && ['notes', 'defect_reason', 'defect_qty'].includes(e.target.name)) {
                         return;
                     }
                     const now = Date.now();
                     if (e.key === 'Enter') {
                         if (this.gunScanBuffer.length > 0) {
                             e.preventDefault();
                             const totalTime = now - this.gunScanStartTime;
                             const charCount = this.gunScanBuffer.length;
                             const avgCharSpeed = totalTime / charCount;

                             if (charCount >= 3 && avgCharSpeed <= 60) {
                                 this.verifyScannedCode(this.gunScanBuffer);
                             } else {
                                 this.scanErrorMessage = 'Pengetikan manual dilarang! Wajib menggunakan pemindai kamera atau alat scanner gun fisik.';
                             }
                             this.gunScanBuffer = '';
                             this.gunScanStartTime = 0;
                         }
                         return;
                     }
                     if (e.key && e.key.length === 1 && !e.ctrlKey && !e.altKey && !e.metaKey) {
                         if (!this.gunScanStartTime || (now - this.gunLastCharTime > 150)) {
                             this.gunScanBuffer = '';
                             this.gunScanStartTime = now;
                         }
                         this.gunLastCharTime = now;
                         this.gunScanBuffer += e.key;
                     }
                 };
                 window.addEventListener('keydown', this.gunScanHandler);
             },
             detachGunScannerListener() {
                 if (this.gunScanHandler) {
                     window.removeEventListener('keydown', this.gunScanHandler);
                     this.gunScanHandler = null;
                 }
                 this.gunScanBuffer = '';
                 this.gunScanStartTime = 0;
                 this.gunLastCharTime = 0;
             },
             async openProcessCameraModal() {
                 this.processCameraModalOpen = true;
                 this.$nextTick(() => {
                     this.startProcessCameraScanner();
                 });
             },
             async closeProcessCameraModal() {
                 await this.stopProcessCameraScanner();
                 this.processCameraModalOpen = false;
             },
             async startProcessCameraScanner() {
                 const el = document.getElementById('process-camera-reader');
                 if (!el || typeof Html5Qrcode === 'undefined') return;
                 if (this.html5ProcessQrCode) {
                     await this.stopProcessCameraScanner();
                 }
                 try {
                     this.html5ProcessQrCode = new Html5Qrcode('process-camera-reader');
                     const config = { fps: 10, qrbox: { width: 220, height: 220 } };
                     await this.html5ProcessQrCode.start(
                         { facingMode: 'environment' },
                         config,
                         (decodedText) => {
                             this.verifyScannedCode(decodedText);
                             if (this.isScanVerified) {
                                 this.closeProcessCameraModal();
                             }
                         },
                         () => {}
                     );
                 } catch (err) {
                     console.error('Camera error:', err);
                 }
             },
             async stopProcessCameraScanner() {
                 if (this.html5ProcessQrCode) {
                     const scanner = this.html5ProcessQrCode;
                     this.html5ProcessQrCode = null;
                     try {
                         const state = typeof scanner.getState === 'function' ? scanner.getState() : null;
                         if (state === 2 || state === 3) {
                             await scanner.stop();
                         }
                     } catch (e) {}
                 }
             },
             verifyScannedCode(rawCode) {
                 if (!rawCode || !rawCode.trim()) return;
                 const input = rawCode.trim();
                 const cleanScanned = input.replace(/HPK-PART\|/gi, '').replace(/[\s\-\/]/g, '').toLowerCase();
                 const cleanWri = this.targetWriNumber.replace(/[\s\-\/]/g, '').toLowerCase();
                 const cleanPart = this.targetPartNumber.replace(/[\s\-\/]/g, '').toLowerCase();

                 let isValid = false;
                 if (cleanScanned && cleanWri && (cleanScanned === cleanWri || cleanScanned.includes(cleanWri) || cleanWri.includes(cleanScanned))) {
                     isValid = true;
                 } else if (cleanScanned && cleanPart && (cleanScanned === cleanPart || cleanScanned.includes(cleanPart))) {
                     isValid = true;
                 }

                 if (isValid) {
                     this.scannedCode = input;
                     this.isScanVerified = true;
                     this.scanErrorMessage = '';
                     this.detachGunScannerListener();
                 } else {
                     this.scanErrorMessage = `Kode '${input}' tidak cocok dengan tiket ${this.targetWriNumber}!`;
                 }
             },
             resetScanVerification() {
                 this.isScanVerified = false;
                 this.scannedCode = '';
                 this.scanErrorMessage = '';
                 this.attachGunScannerListener();
             },
             getMax() { return Math.max(0, Number(this.availableQty) - (this.showDefectForm && this.defectQty > 0 ? Number(this.defectQty) : 0)); },
             sync() { if (Number(this.processQty) > this.getMax()) this.processQty = this.getMax(); },
             increment() { if (Number(this.processQty) < this.getMax()) this.processQty++; },
             decrement() { if (Number(this.processQty) > 0) this.processQty--; },
             setMax() { this.processQty = this.getMax(); },
             toggleDefect() {
                 this.showDefectForm = !this.showDefectForm;
                 if (!this.showDefectForm) {
                     this.defectQty = 0;
                     this.defectReason = '';
                 }
                 this.sync();
             }
         }">

        @if(session('success'))
            <div x-data="{ show: true }"
                 x-init="setTimeout(() => show = false, 3500)"
                 x-show="show"
                 x-transition:leave="transition ease-in duration-300 transform"
                 x-transition:leave-start="opacity-100 scale-100"
                 x-transition:leave-end="opacity-0 scale-95"
                 class="p-4 bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-bold rounded-2xl flex items-center justify-between shadow-xs transition-all">
                <div class="flex items-center space-x-2">
                    <i class="fa-solid fa-circle-check text-emerald-600 text-base"></i>
                    <span>{{ session('success') }}</span>
                </div>
                <button type="button" @click="show = false" class="text-emerald-700 hover:text-emerald-900 p-1 rounded-lg hover:bg-emerald-100 transition cursor-pointer">
                    <i class="fa-solid fa-xmark text-xs"></i>
                </button>
            </div>
        @endif

        @if(session('error'))
            <div x-data="{ show: true }"
                 x-init="setTimeout(() => show = false, 5000)"
                 x-show="show"
                 x-transition:leave="transition ease-in duration-300 transform"
                 x-transition:leave-start="opacity-100 scale-100"
                 x-transition:leave-end="opacity-0 scale-95"
                 class="p-4 bg-rose-50 border border-rose-200 text-rose-800 text-xs font-bold rounded-2xl flex items-center justify-between shadow-xs transition-all">
                <div class="flex items-center space-x-2">
                    <i class="fa-solid fa-circle-xmark text-rose-600 text-base"></i>
                    <span>{{ session('error') }}</span>
                </div>
                <button type="button" @click="show = false" class="text-rose-700 hover:text-rose-900 p-1 rounded-lg hover:bg-rose-100 transition cursor-pointer">
                    <i class="fa-solid fa-xmark text-xs"></i>
                </button>
            </div>
        @endif

        @if(session('warning'))
            <div x-data="{ show: true }"
                 x-init="setTimeout(() => show = false, 4000)"
                 x-show="show"
                 x-transition:leave="transition ease-in duration-300 transform"
                 x-transition:leave-start="opacity-100 scale-100"
                 x-transition:leave-end="opacity-0 scale-95"
                 class="p-4 bg-amber-50 border border-amber-300 text-amber-900 text-xs font-bold rounded-2xl flex items-center justify-between shadow-xs transition-all">
                <div class="flex items-center space-x-2">
                    <i class="fa-solid fa-triangle-exclamation text-amber-600 text-base"></i>
                    <span>{{ session('warning') }}</span>
                </div>
                <button type="button" @click="show = false" class="text-amber-800 hover:text-amber-950 p-1 rounded-lg hover:bg-amber-100 transition cursor-pointer">
                    <i class="fa-solid fa-xmark text-xs"></i>
                </button>
            </div>
        @endif

        <!-- KARTU OTORISASI & APPROVAL KEPALA BAGIAN (BR-06) -->
        <div class="bg-white rounded-2xl border border-slate-200 shadow-xs p-5 space-y-4">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 border-b border-slate-100 pb-3">
                <div class="flex items-center space-x-2.5">
                    <div class="w-9 h-9 rounded-xl bg-indigo-50 text-indigo-700 flex items-center justify-center font-bold text-sm">
                        <i class="fa-solid fa-stamp"></i>
                    </div>
                    <div>
                        <h4 class="font-extrabold text-sm text-slate-900">Otorisasi & Approval Kepala Bagian</h4>
                        <p class="text-[11px] text-slate-500">Verifikasi pesanan pengaju dan kesanggupan kapasitas mesin tujuan</p>
                    </div>
                </div>

                <div class="flex items-center space-x-2">
                    @if($workRequest->isApproved())
                        <span class="px-2.5 py-1 rounded-full text-[10px] font-black bg-emerald-100 text-emerald-800 border border-emerald-300">
                            <i class="fa-solid fa-check me-1"></i> Disetujui Penuh &bull; Masuk Jalur Mesin
                        </span>
                    @elseif($workRequest->approval_pengaju === 'Ditolak' || $workRequest->approval_penerima === 'Ditolak')
                        <span class="px-2.5 py-1 rounded-full text-[10px] font-black bg-rose-100 text-rose-800 border border-rose-300">
                            <i class="fa-solid fa-xmark me-1"></i> Tiket Dibatalkan
                        </span>
                    @else
                        <span class="px-2.5 py-1 rounded-full text-[10px] font-black bg-amber-100 text-amber-900 border border-amber-300 animate-pulse">
                            <i class="fa-solid fa-clock me-1"></i> Menunggu Otorisasi Ka. Bagian
                        </span>
                    @endif
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <!-- Status Approval Pengaju -->
                <div class="p-4 rounded-xl border {{ $workRequest->approval_pengaju === 'Diterima' ? 'bg-emerald-50/50 border-emerald-200' : ($workRequest->approval_pengaju === 'Ditolak' ? 'bg-rose-50/50 border-rose-200' : 'bg-amber-50/50 border-amber-200') }} flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <span class="text-[10px] font-bold uppercase tracking-wider text-slate-500 block">1. Verifikasi Ka. Bagian Pengaju</span>
                        <div class="font-bold text-xs text-slate-900 mt-0.5">
                            Departemen: <span class="text-indigo-900 font-extrabold">{{ $workRequest->dept_pengaju ?: 'Gudang' }}</span>
                        </div>
                        <div class="text-[11px] mt-1 font-semibold flex flex-wrap items-center gap-1.5">
                            <span>Status:</span>
                            @if($workRequest->approval_pengaju === 'Diterima')
                                <span class="text-emerald-700 font-extrabold"><i class="fa-solid fa-circle-check me-1"></i> Disetujui</span>
                            @elseif($workRequest->approval_pengaju === 'Ditolak')
                                <span class="text-rose-700 font-extrabold"><i class="fa-solid fa-circle-xmark me-1"></i> Ditolak</span>
                            @else
                                <span class="text-amber-800 font-extrabold"><i class="fa-solid fa-clock me-1"></i> Menunggu Approval</span>
                            @endif
                            @if($hasPenerimaVerified ?? false)
                                <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[10px] font-bold bg-slate-100 text-slate-600 border border-slate-200" title="Ka. Penerima telah memverifikasi tiket ini sehingga keputusan approval Ka. Pengaju dikunci">
                                    <i class="fa-solid fa-lock me-1 text-[9px] text-slate-500"></i> Terkunci
                                </span>
                            @endif
                        </div>
                    </div>

                    @if($workRequest->approval_pengaju === 'Menunggu' && $canApprovePengaju)
                    <div class="flex items-center space-x-2">
                        <form method="POST" action="{{ route('work-requests.approve-pengaju', $workRequest) }}">
                            @csrf
                            <button type="submit" class="px-3 py-1.5 bg-emerald-600 hover:bg-emerald-500 text-white rounded-lg text-xs font-bold transition shadow-xs flex items-center space-x-1 cursor-pointer">
                                <i class="fa-solid fa-check"></i>
                                <span>Setujui</span>
                            </button>
                        </form>
                        <form method="POST" action="{{ route('work-requests.update-approval-pengaju', $workRequest) }}">
                            @csrf
                            @method('PUT')
                            <input type="hidden" name="approval_pengaju" value="Ditolak">
                            <button type="submit"
                                    class="px-3 py-1.5 bg-rose-600 hover:bg-rose-500 text-white rounded-lg text-xs font-bold transition shadow-xs flex items-center space-x-1 cursor-pointer"
                                    title="Tolak tiket ini (masih dapat diubah sebelum diverifikasi Ka. Penerima)">
                                <i class="fa-solid fa-xmark"></i>
                                <span>Tolak</span>
                            </button>
                        </form>
                    </div>
                    @elseif($workRequest->approval_pengaju === 'Diterima' && ($canChangePengajuApproval ?? false))
                    <div class="flex items-center space-x-2">
                        <form method="POST" action="{{ route('work-requests.update-approval-pengaju', $workRequest) }}">
                            @csrf
                            @method('PUT')
                            <input type="hidden" name="approval_pengaju" value="Ditolak">
                            <button type="submit"
                                    class="px-3 py-1.5 bg-white hover:bg-rose-50 text-rose-700 border border-rose-200 rounded-lg text-xs font-bold transition shadow-2xs flex items-center space-x-1 cursor-pointer"
                                    title="Ubah keputusan menjadi Ditolak (tersedia selama Ka. Penerima belum memverifikasi)">
                                <i class="fa-solid fa-ban text-[11px]"></i>
                                <span>Ubah ke Tolak</span>
                            </button>
                        </form>
                    </div>
                    @elseif($workRequest->approval_pengaju === 'Ditolak' && ($canChangePengajuApproval ?? false))
                    <div class="flex items-center space-x-2">
                        <form method="POST" action="{{ route('work-requests.update-approval-pengaju', $workRequest) }}">
                            @csrf
                            @method('PUT')
                            <input type="hidden" name="approval_pengaju" value="Diterima">
                            <button type="submit"
                                    class="px-3 py-1.5 bg-emerald-600 hover:bg-emerald-500 text-white rounded-lg text-xs font-bold transition shadow-xs flex items-center space-x-1 cursor-pointer"
                                    title="Ubah keputusan menjadi Disetujui (tersedia selama Ka. Penerima belum memverifikasi)">
                                <i class="fa-solid fa-check text-[11px]"></i>
                                <span>Ubah ke Setujui</span>
                            </button>
                        </form>
                    </div>
                    @endif
                </div>

                <!-- Status Approval Penerima -->
                <div class="p-4 rounded-xl border {{ $workRequest->approval_pengaju === 'Ditolak' ? 'bg-slate-50/50 border-slate-200' : ($workRequest->approval_penerima === 'Diterima' ? 'bg-emerald-50/50 border-emerald-200' : ($workRequest->approval_penerima === 'Ditolak' ? 'bg-rose-50/50 border-rose-200' : ($workRequest->approval_pengaju === 'Diterima' ? 'bg-amber-50/50 border-amber-200' : 'bg-slate-50/50 border-slate-200'))) }} flex items-center justify-between">
                    <div>
                        <span class="text-[10px] font-bold uppercase tracking-wider text-slate-500 block">2. Verifikasi Ka. Bagian Penerima (Mesin)</span>
                        <div class="font-bold text-xs text-slate-900 mt-0.5">
                            Departemen: <span class="text-indigo-900 font-extrabold">{{ $workRequest->dept_penerima ?: 'Mesin Shop' }}</span>
                        </div>
                        <div class="text-[11px] mt-1 font-semibold flex items-center space-x-1.5">
                            <span>Status:</span>
                            @if($workRequest->approval_pengaju === 'Ditolak')
                                <span class="text-slate-500 font-extrabold"><i class="fa-solid fa-ban me-1 text-slate-400"></i> Dibatalkan (Pengaju Ditolak)</span>
                            @elseif($workRequest->approval_pengaju === 'Menunggu')
                                <span class="text-slate-500 font-semibold"><i class="fa-solid fa-clock me-1 text-slate-400"></i> Menunggu Otorisasi Pengaju</span>
                            @elseif($workRequest->approval_penerima === 'Diterima')
                                <span class="text-emerald-700 font-extrabold"><i class="fa-solid fa-circle-check me-1"></i> Disetujui</span>
                            @elseif($workRequest->approval_penerima === 'Ditolak')
                                <span class="text-rose-700 font-extrabold"><i class="fa-solid fa-circle-xmark me-1"></i> Ditolak</span>
                            @else
                                <span class="text-amber-800 font-extrabold"><i class="fa-solid fa-clock me-1"></i> Menunggu Verifikasi Mesin</span>
                            @endif
                        </div>
                    </div>

                    @if($workRequest->approval_penerima === 'Menunggu' && $canApprovePenerima && $workRequest->approval_pengaju === 'Diterima')
                    <div class="flex items-center space-x-2">
                        <form method="POST" action="{{ route('work-requests.approve-penerima', $workRequest) }}">
                            @csrf
                            <button type="submit" class="px-3 py-1.5 bg-emerald-600 hover:bg-emerald-500 text-white rounded-lg text-xs font-bold transition shadow-xs flex items-center space-x-1">
                                <i class="fa-solid fa-check"></i>
                                <span>Setujui Mesin</span>
                            </button>
                        </form>
                    </div>
                    @endif
                </div>
            </div>
        </div>

        @if($workRequest->isPendingApproval())
        <div class="p-4 bg-amber-50 border border-amber-300 rounded-2xl flex items-center space-x-3 text-amber-900">
            <i class="fa-solid fa-circle-exclamation text-amber-600 text-lg"></i>
            <div>
                <h4 class="font-bold text-xs">Pengerjaan Mesin Tertahan (Menunggu Otorisasi)</h4>
                <p class="text-xs text-amber-800 mt-0.5">Sesuai aturan operasional pabrik karoseri, proses mesin dan serah terima material handling baru dapat dimulai setelah tiket disetujui oleh Kepala Bagian.</p>
            </div>
        </div>
        @endif

        <!-- OPERATIONAL ACTION HERO BOX (Siklus Kerja Operasional) -->
        @if(!$workRequest->is_final)
        <div class="bg-gradient-to-r from-slate-900 via-indigo-950 to-slate-900 rounded-3xl p-6 text-white shadow-xl border border-indigo-900/50 space-y-5">
            <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
                <div>
                    <div class="inline-flex items-center px-3 py-1 rounded-full bg-white/10 text-teal-300 text-xs font-bold mb-2">
                        <i class="fa-solid fa-circle-play me-1.5 text-amber-400"></i> Kontrol Tahap Operasional & Logistik
                    </div>
                    <h3 class="text-xl sm:text-2xl font-black text-white">
                        Status Saat Ini: <span class="text-amber-400">{{ $workRequest->status }}</span>
                    </h3>
                    <p class="text-xs text-slate-300 mt-1 max-w-2xl leading-relaxed">
                        Langkah berikutnya yang disarankan: <span class="font-extrabold text-teal-300">{{ $nextStatus }}</span>.
                        Anda dapat mengeksekusi pengerjaan kuantitas penuh atau parsial (cicilan), serta mencatat reject/defect fisik.
                    </p>
                </div>

                <div class="bg-white/10 backdrop-blur-md rounded-2xl p-4 border border-white/20 text-center flex-shrink-0 min-w-[200px]">
                    <span class="text-[10px] font-bold uppercase tracking-wider text-slate-300 block">Sisa Kuota Tiket</span>
                    <span class="text-3xl font-black text-white block mt-0.5">
                        {{ number_format($workRequest->quantity_requested, 0) }} <span class="text-sm font-normal text-teal-200">{{ $workRequest->component->uom }}</span>
                    </span>
                    @if($workRequest->quantity_received > 0)
                    <span class="text-[11px] text-emerald-300 mt-0.5 block font-semibold">
                        Telah Diterima: {{ number_format($workRequest->quantity_received, 0) }} pcs
                    </span>
                    @endif
                </div>
            </div>

            <!-- ONE-CLICK ADAPTIVE ACTION BUTTON (TRIGGERS CONFIRMATION / QTY & DEFECT MODAL) -->
            <div class="p-4 bg-white/10 backdrop-blur-md rounded-2xl border border-white/15 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div class="space-y-1">
                    <span class="text-[11px] font-bold text-amber-300 uppercase tracking-wider block flex items-center space-x-1.5">
                        <i class="fa-solid fa-forward-step text-amber-400"></i>
                        <span>Aksi Langkah Selanjutnya (Rekomendasi Alur):</span>
                    </span>
                    <div class="text-sm font-black text-white flex items-center space-x-2">
                        <span>&rarr; {{ $nextStatus }}</span>
                    </div>
                </div>

                <div class="flex items-center space-x-2">
                    @php
                        $cleanShowStatus = strtolower(trim(preg_replace('/^Parsial\s*>\s*/i', '', $workRequest->status ?: '')));
                        $isShowWaitingMH = in_array($cleanShowStatus, ['siap diambil', 'ready_for_warehouse']) || str_starts_with($cleanShowStatus, 'mh pickup');
                        $isShowInTransitMH = str_contains($cleanShowStatus, 'menuju pengaju');
                        $canUserReceive = $workRequest->canUserProcessAction(auth()->user(), 'Sudah Diambil');
                    @endphp
                    @if($isShowWaitingMH)
                        @can('material-handling.view')
                        <a href="{{ route('work-station-supplies.index') }}" 
                           class="px-5 py-2.5 font-black text-xs rounded-xl shadow-lg transition flex items-center space-x-2 bg-amber-500 hover:bg-amber-400 text-slate-950">
                            <i class="fa-solid fa-truck-ramp-box text-base"></i>
                            <span>Buka Menu Material Handling (Ambil Barang) &rarr;</span>
                        </a>
                        @else
                        <span class="px-4 py-2.5 bg-white/10 text-amber-300 font-bold text-xs rounded-xl border border-amber-400/20 flex items-center space-x-2">
                            <i class="fa-solid fa-truck-ramp-box text-base"></i>
                            <span>Menunggu Diambil oleh Kurir MH</span>
                        </span>
                        @endcan
                    @elseif($isShowInTransitMH && !$canUserReceive)
                        @can('material-handling.view')
                        <a href="{{ route('work-station-supplies.index') }}" 
                           class="px-5 py-2.5 font-black text-xs rounded-xl shadow-lg transition flex items-center space-x-2 bg-purple-600 hover:bg-purple-500 text-white">
                            <i class="fa-solid fa-truck-fast text-base"></i>
                            <span>Pantau Pengantaran di Menu MH &rarr;</span>
                        </a>
                        @else
                        <span class="px-4 py-2.5 bg-white/10 text-purple-300 font-bold text-xs rounded-xl border border-purple-400/20 flex items-center space-x-2">
                            <i class="fa-solid fa-truck-fast text-base"></i>
                            <span>Sedang Diantar oleh Kurir MH ke Gudang</span>
                        </span>
                        @endcan
                    @else
                        <button type="button" 
                                @click="openActionModal()" 
                                class="px-5 py-2.5 font-black text-xs rounded-xl shadow-lg transition flex items-center space-x-2 {{ stripos($nextStatus, 'Sudah Diambil') !== false ? 'bg-emerald-500 hover:bg-emerald-400 text-slate-950' : (stripos($nextStatus, 'Pickup') !== false ? 'bg-amber-400 hover:bg-amber-300 text-slate-950' : (stripos($nextStatus, '(Out)') !== false ? 'bg-indigo-500 hover:bg-indigo-400 text-white' : 'bg-teal-500 hover:bg-teal-400 text-slate-950')) }}">
                            @if(stripos($nextStatus, 'Sudah Diambil') !== false)
                                <i class="fa-solid fa-box-open text-base"></i>
                                <span>Konfirmasi Serah Terima & Masuk Stok</span>
                            @elseif(stripos($nextStatus, '(Out)') !== false)
                                <i class="fa-solid fa-check text-base"></i>
                                <span>Selesaikan Mesin: {{ $nextStatus }}</span>
                            @else
                                <i class="fa-solid fa-play text-base"></i>
                                <span>Mulai: {{ $nextStatus }}</span>
                            @endif
                        </button>

                        <button type="button" 
                                @click="showAdvancedForm = !showAdvancedForm" 
                                class="px-3.5 py-2.5 bg-white/10 hover:bg-white/20 text-slate-200 text-xs font-bold rounded-xl transition border border-white/20 flex items-center space-x-1" 
                                title="Buka opsi parsial / defect / ubah status manual">
                            <i class="fa-solid fa-sliders"></i>
                            <span x-text="showAdvancedForm ? 'Tutup Opsi' : 'Opsi Lanjutan'"></span>
                        </button>
                    @endif
                </div>
            </div>

            <!-- MODAL POP-UP KONFIRMASI PENGERJAAN, QTY PARSIAL & DEFECT -->
            <div x-show="actionModal" 
                 x-cloak 
                 style="display: none;"
                 class="fixed inset-0 z-50 overflow-y-auto bg-slate-950/75 backdrop-blur-sm flex items-center justify-center p-4">
                <div @click.away="closeActionModal()" 
                     class="bg-white rounded-3xl shadow-2xl max-w-md w-full overflow-hidden border border-slate-200/80 transition-all text-slate-800">
                    
                    <form method="POST" action="{{ route('work-requests.process-action', $workRequest) }}">
                        @csrf
                        <input type="hidden" name="action_type" value="process">
                        <input type="hidden" name="target_status" value="{{ $nextStatus }}">
                        <input type="hidden" name="scanned_wri_code" :value="scannedCode">

                        <!-- Modal Header Bersih & Kompak -->
                        <div class="p-5 pb-3 border-b border-slate-100 relative">
                            <button type="button" @click="closeActionModal()" class="absolute top-4 right-4 w-8 h-8 rounded-full bg-slate-100 hover:bg-slate-200 text-slate-400 hover:text-slate-700 flex items-center justify-center transition">
                                <i class="fa-solid fa-xmark text-sm"></i>
                            </button>

                            <div class="flex items-center space-x-3 pr-8">
                                <div class="w-11 h-11 rounded-2xl flex items-center justify-center text-lg flex-shrink-0 shadow-2xs {{ stripos($nextStatus, 'Sudah Diambil') !== false ? 'bg-emerald-50 text-emerald-600 border border-emerald-200/70' : (stripos($nextStatus, 'Pickup') !== false || stripos($nextStatus, 'Menuju Pengaju') !== false ? 'bg-amber-50 text-amber-600 border border-amber-200/70' : (stripos($nextStatus, '(In)') !== false ? 'bg-teal-50 text-teal-600 border border-teal-200/70' : 'bg-indigo-50 text-indigo-600 border border-indigo-200/70')) }}">
                                    @if(stripos($nextStatus, 'Sudah Diambil') !== false)
                                        <i class="fa-solid fa-warehouse"></i>
                                    @elseif(stripos($nextStatus, 'Pickup') !== false || stripos($nextStatus, 'Menuju Pengaju') !== false)
                                        <i class="fa-solid fa-truck-ramp-box"></i>
                                    @elseif(stripos($nextStatus, '(In)') !== false)
                                        <i class="fa-solid fa-play"></i>
                                    @else
                                        <i class="fa-solid fa-calculator"></i>
                                    @endif
                                </div>
                                <div class="min-w-0">
                                    <h3 class="text-base font-extrabold text-slate-900 leading-tight truncate">
                                        @if(stripos($nextStatus, 'Sudah Diambil') !== false)
                                            Penerimaan di Rak Gudang
                                        @elseif(stripos($nextStatus, 'Pickup') !== false)
                                            Verifikasi Ambil MH
                                        @elseif(stripos($nextStatus, 'Menuju Pengaju') !== false)
                                            Pengantaran ke Pengaju
                                        @elseif(stripos($nextStatus, '(In)') !== false)
                                            Mulai Pengerjaan Mesin
                                        @else
                                            Input Kuantitas Pengerjaan
                                        @endif
                                    </h3>
                                    <p class="text-[11px] text-slate-500 font-medium truncate mt-0.5">Konfirmasi kuantitas pengerjaan & pergerakan alur</p>
                                </div>
                            </div>

                            <!-- Tiket & Info Komponen Ringkas + QR Code WR -->
                            <div class="mt-3 p-2.5 bg-slate-50 border border-slate-200/70 rounded-2xl flex items-center justify-between gap-2.5 text-xs">
                                @if($workRequest->qr_code_data_uri)
                                <button type="button"
                                        @click="openQrZoom('{{ $workRequest->qr_code_data_uri }}', '{{ $workRequest->wri_number }}', '{{ addslashes($workRequest->component->name) }}')"
                                        title="Klik untuk memperbesar QR Code WR"
                                        class="w-14 h-14 sm:w-16 sm:h-16 p-1 bg-white rounded-xl border border-slate-200 hover:border-amber-400 hover:shadow-sm transition flex items-center justify-center shrink-0 relative group cursor-pointer">
                                    <img src="{{ $workRequest->qr_code_data_uri }}" alt="QR Tiket WR" class="w-full h-full object-contain group-hover:scale-105 transition">
                                    <span class="absolute inset-0 bg-slate-900/10 opacity-0 group-hover:opacity-100 rounded-xl transition flex items-center justify-center">
                                        <i class="fa-solid fa-magnifying-glass-plus text-slate-800 text-[10px] bg-white/95 p-1 rounded-full shadow-2xs"></i>
                                    </span>
                                </button>
                                @endif
                                <div class="min-w-0 flex-1 pr-1">
                                    <div class="flex items-center space-x-1.5">
                                        <span class="text-[10px] font-mono font-black uppercase text-indigo-700 bg-indigo-50 px-2 py-0.5 rounded border border-indigo-200/60 truncate max-w-full">{{ $workRequest->wri_number }}</span>
                                    </div>
                                    <div class="font-bold text-slate-800 text-xs truncate mt-1">{{ $workRequest->component->name }}</div>
                                    <div class="text-[9.5px] text-slate-400 mt-0.5 flex items-center space-x-1">
                                        <i class="fa-solid fa-qrcode text-slate-400"></i>
                                        <span>Ketuk QR untuk perbesar</span>
                                    </div>
                                </div>
                                <div class="text-right flex-shrink-0">
                                    <span class="text-[10px] text-slate-400 font-mono block">{{ $workRequest->component->part_number ?? '-' }}</span>
                                    <span class="text-[10px] font-extrabold text-indigo-700">Target: {{ number_format($workRequest->quantity_requested, 0) }} {{ $workRequest->component->uom }}</span>
                                </div>
                            </div>

                            <!-- Workflow Transition Strip (Alur Pergerakan Tiket) -->
                            <div class="mt-2.5 p-2 bg-slate-50/90 border border-slate-200/70 rounded-xl flex items-center justify-between gap-1.5">
                                <!-- Sisi Asal (Status Saat Ini) -->
                                <div class="min-w-0 flex-1 flex items-center space-x-1.5 px-2.5 py-1 bg-white border border-slate-200/80 rounded-lg shadow-2xs">
                                    <span class="w-1.5 h-1.5 rounded-full bg-slate-400 flex-shrink-0"></span>
                                    <span class="text-[10px] text-slate-600 font-medium truncate">{{ $workRequest->status ?: 'Dalam antrian' }}</span>
                                </div>

                                <!-- Indikator Transisi -->
                                <div class="w-5 h-5 rounded-full bg-slate-200/70 text-slate-500 flex items-center justify-center flex-shrink-0 text-[9px]">
                                    <i class="fa-solid fa-arrow-right"></i>
                                </div>

                                <!-- Sisi Target (Langkah Berikutnya) -->
                                <div class="min-w-0 flex-1 flex items-center space-x-1.5 px-2.5 py-1 rounded-lg border shadow-2xs {{ stripos($nextStatus, 'Sudah Diambil') !== false ? 'bg-emerald-50/90 border-emerald-200 text-emerald-800' : (stripos($nextStatus, 'Pickup') !== false || stripos($nextStatus, 'Menuju Pengaju') !== false ? 'bg-amber-50/90 border-amber-200 text-amber-800' : (stripos($nextStatus, '(In)') !== false ? 'bg-teal-50/90 border-teal-200 text-teal-800' : 'bg-indigo-50/90 border-indigo-200 text-indigo-800')) }}">
                                    <i class="text-[10px] flex-shrink-0 {{ stripos($nextStatus, 'Sudah Diambil') !== false ? 'fa-solid fa-warehouse text-emerald-600' : (stripos($nextStatus, 'Pickup') !== false || stripos($nextStatus, 'Menuju Pengaju') !== false ? 'fa-solid fa-truck-ramp-box text-amber-600' : (stripos($nextStatus, '(In)') !== false ? 'fa-solid fa-play text-teal-600' : 'fa-solid fa-check text-indigo-600')) }}"></i>
                                    <span class="text-[10px] font-extrabold truncate">{{ $nextStatus }}</span>
                                </div>
                            </div>
                        </div>

                        <!-- Form Body Kompak & Fungsional -->
                        <div class="p-5 pt-4 space-y-3.5 text-xs">
                            <!-- DOK VERIFIKASI SCAN QR TIKET FISIK (OPERASIONAL MESIN & MH) -->
                            <template x-if="isWrScanRequired && isPhysicalStep">
                                <div class="rounded-2xl transition-all border p-3"
                                     :class="isScanVerified ? 'bg-emerald-50/80 border-emerald-300' : 'bg-amber-50/90 border-amber-300 shadow-xs'">
                                    
                                    <!-- Terverifikasi -->
                                    <div x-show="isScanVerified" class="flex items-center justify-between">
                                        <div class="flex items-center space-x-2.5 min-w-0">
                                            <div class="w-7 h-7 rounded-full bg-emerald-500 text-white flex items-center justify-center text-xs flex-shrink-0 shadow-xs">
                                                <i class="fa-solid fa-check"></i>
                                            </div>
                                            <div class="min-w-0">
                                                <div class="text-[11px] font-black text-emerald-950 flex items-center space-x-1.5">
                                                    <span>Tiket Fisik Terverifikasi</span>
                                                    <span class="px-1.5 py-0.5 rounded bg-emerald-200 text-emerald-900 text-[9px] font-mono" x-text="scannedCode"></span>
                                                </div>
                                                <p class="text-[10px] text-emerald-700 font-medium">QR lembar tiket WRI valid & cocok.</p>
                                            </div>
                                        </div>
                                        <button type="button" 
                                                @click="resetScanVerification()" 
                                                class="text-[10px] text-emerald-700 hover:text-emerald-900 font-bold underline px-2 py-1 rounded hover:bg-emerald-100 transition cursor-pointer flex-shrink-0">
                                            Pindai Ulang
                                        </button>
                                    </div>

                                    <!-- Belum Terverifikasi -->
                                    <div x-show="!isScanVerified" class="space-y-2.5">
                                        <div class="flex items-start justify-between">
                                            <div class="flex items-center space-x-2">
                                                <div class="w-6 h-6 rounded-lg bg-amber-500 text-slate-950 flex items-center justify-center text-xs flex-shrink-0 font-bold shadow-2xs">
                                                    <i class="fa-solid fa-qrcode"></i>
                                                </div>
                                                <div>
                                                    <h4 class="text-xs font-black text-amber-950 uppercase tracking-wide">Wajib Pindai QR Tiket Fisik</h4>
                                                    <p class="text-[10px] text-amber-800 font-medium leading-tight">Pindai QR lembar tiket WRI sebelum melanjutkan.</p>
                                                </div>
                                            </div>
                                            <span class="px-2 py-0.5 rounded-full bg-amber-200 text-amber-900 text-[9px] font-black uppercase tracking-wider flex-shrink-0">
                                                Terkunci
                                            </span>
                                        </div>

                                        <!-- Tombol Utama Pemindai Kamera QR -->
                                        <button type="button" 
                                                @click="openProcessCameraModal()" 
                                                class="w-full py-3 bg-[#0a2342] hover:bg-slate-800 active:scale-[0.99] text-white rounded-2xl text-xs font-black transition flex items-center justify-center space-x-2.5 shadow-md hover:shadow-lg cursor-pointer">
                                            <i class="fa-solid fa-camera text-amber-300 text-sm"></i>
                                            <span class="tracking-wide">Buka Kamera Pemindai QR</span>
                                            <span class="px-2 py-0.5 rounded-full bg-white/10 text-slate-200 text-[10px] font-normal font-sans">Kamera HP / Laptop</span>
                                        </button>

                                        <!-- Indikator Siaga Barcode Scanner Gun Hardware (Anti-Ketik Manual) -->
                                        <div class="p-2.5 bg-white/90 rounded-xl border border-amber-200/90 flex items-center justify-between text-xs shadow-2xs">
                                            <div class="flex items-center space-x-2 min-w-0">
                                                <span class="relative flex h-2.5 w-2.5 shrink-0">
                                                    <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-amber-400 opacity-75"></span>
                                                    <span class="relative inline-flex rounded-full h-2.5 w-2.5 bg-amber-500"></span>
                                                </span>
                                                <div class="min-w-0">
                                                    <div class="text-[10.5px] font-extrabold text-slate-800 leading-tight">Pemindai Gun Fisik Siaga</div>
                                                    <div class="text-[9.5px] text-slate-500 truncate">Arahkan barcode scanner gun & tembak QR lembar kerja</div>
                                                </div>
                                            </div>
                                            <span class="text-[9px] font-black text-amber-800 bg-amber-100/80 px-2 py-0.5 rounded-md uppercase tracking-wider shrink-0 border border-amber-300/60">
                                                <i class="fa-solid fa-barcode me-0.5"></i> Auto
                                            </span>
                                        </div>

                                        <template x-if="scanErrorMessage">
                                            <div class="p-2 bg-rose-100 border border-rose-300 text-rose-900 rounded-xl text-[10px] font-bold flex items-center space-x-1.5 animate-pulse">
                                                <i class="fa-solid fa-circle-exclamation text-rose-600"></i>
                                                <span x-text="scanErrorMessage"></span>
                                            </div>
                                        </template>
                                    </div>
                                </div>
                            </template>

                            <!-- Hero Numeric Stepper -->
                            <div>
                                <div class="flex items-center justify-between text-xs mb-1.5">
                                    <label class="font-extrabold text-slate-700 uppercase tracking-wider text-[11px]">
                                        Unit Diproses / Dikeluarkan <span class="text-rose-500">*</span>
                                    </label>
                                    
                                    <!-- Shortcut Button 'Semua' -->
                                    <button type="button" 
                                            @click="setMax()" 
                                            class="px-2 py-0.5 bg-indigo-50 hover:bg-indigo-100 text-indigo-700 font-bold rounded-lg text-[10px] border border-indigo-200/80 transition flex items-center space-x-1">
                                        <span>Semua:</span>
                                        <strong x-text="getMax()"></strong>
                                        <span>{{ $workRequest->component->uom }}</span>
                                    </button>
                                </div>

                                <!-- Stepper Container (Touch-Friendly) -->
                                <div class="flex items-center rounded-2xl border-2 border-slate-200 bg-slate-50/70 focus-within:border-indigo-500 focus-within:bg-white focus-within:ring-4 focus-within:ring-indigo-500/10 transition-all p-1">
                                    <button type="button" 
                                            @click="decrement()" 
                                            :disabled="Number(processQty) <= 0"
                                            class="w-11 h-11 rounded-xl bg-white hover:bg-slate-100 active:bg-slate-200 border border-slate-200 text-slate-700 disabled:opacity-40 disabled:cursor-not-allowed flex items-center justify-center text-sm font-bold shadow-2xs transition">
                                        <i class="fa-solid fa-minus"></i>
                                    </button>

                                    <div class="flex-1 relative flex items-center justify-center">
                                        <input type="number" 
                                               name="process_qty" 
                                               x-model.number="processQty" 
                                               required 
                                               min="0" 
                                               :max="getMax()"
                                               @input="if(Number(processQty) > getMax()) processQty = getMax()"
                                               step="any" 
                                               class="w-full text-center text-2xl sm:text-3xl font-black text-slate-900 border-0 bg-transparent focus:ring-0 focus:outline-none p-0 py-1 font-mono">
                                    </div>

                                    <span class="text-xs font-extrabold text-slate-400 font-mono pr-2 select-none">{{ $workRequest->component->uom }}</span>

                                    <button type="button" 
                                            @click="increment()" 
                                            :disabled="Number(processQty) >= getMax()"
                                            class="w-11 h-11 rounded-xl bg-white hover:bg-slate-100 active:bg-slate-200 border border-slate-200 text-slate-700 disabled:opacity-40 disabled:cursor-not-allowed flex items-center justify-center text-sm font-bold shadow-2xs transition">
                                        <i class="fa-solid fa-plus"></i>
                                    </button>
                                </div>

                                <!-- Micro Status & Calculation -->
                                <div class="mt-1.5 flex items-center justify-between px-1 text-[11px] text-slate-500">
                                    <span>Tersedia: <strong class="text-slate-800" x-text="availableQty + ' {{ $workRequest->component->uom }}'"></strong></span>
                                    <template x-if="showDefectForm && defectQty > 0">
                                        <span class="text-rose-600 font-bold">Defect: <strong x-text="defectQty"></strong></span>
                                    </template>
                                    <template x-if="Number(processQty) < getMax()">
                                        <span class="text-amber-600 font-semibold flex items-center gap-1">
                                            <i class="fa-solid fa-clock-rotate-left text-[10px]"></i> Parsial
                                        </span>
                                    </template>
                                    <template x-if="Number(processQty) >= getMax() && getMax() > 0">
                                        <span class="text-emerald-600 font-semibold flex items-center gap-1">
                                            <i class="fa-solid fa-check text-[10px]"></i> Penuh
                                        </span>
                                    </template>
                                </div>
                            </div>

                            <!-- Smart Defect Toggle -->
                            <div class="pt-1 border-t border-slate-100">
                                <div class="flex items-center justify-between">
                                    <button type="button" 
                                            @click="toggleDefect()" 
                                            class="inline-flex items-center space-x-1.5 text-[11px] font-bold transition px-2.5 py-1 rounded-xl"
                                            :class="showDefectForm ? 'bg-rose-100 text-rose-800 border border-rose-300' : 'text-slate-600 hover:text-rose-600 hover:bg-rose-50 border border-dashed border-slate-300'">
                                        <i :class="showDefectForm ? 'fa-solid fa-circle-xmark text-rose-600' : 'fa-solid fa-triangle-exclamation text-amber-500'"></i>
                                        <span x-text="showDefectForm ? 'Tutup Laporan Defect' : '+ Ada Defect / Rusak? (Opsional)'"></span>
                                    </button>
                                </div>

                                <div x-show="showDefectForm" 
                                     x-transition 
                                     class="mt-2 p-3 bg-rose-50/70 border border-rose-200 rounded-2xl space-y-2">
                                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                        <div>
                                            <label class="block font-bold text-rose-900 text-[10px] uppercase tracking-wider mb-1">
                                                Jumlah Defect ({{ $workRequest->component->uom }})
                                            </label>
                                            <input type="number" 
                                                   name="defect_qty" 
                                                   x-model.number="defectQty" 
                                                   @input="sync()" 
                                                   min="0.01" 
                                                   :max="availableQty" 
                                                   step="any" 
                                                   placeholder="0" 
                                                   class="w-full px-2.5 py-1.5 text-xs bg-white border border-rose-300 rounded-xl font-bold text-rose-950 focus:ring-2 focus:ring-rose-500 text-center font-mono">
                                        </div>
                                        <div>
                                            <label class="block font-bold text-rose-900 text-[10px] uppercase tracking-wider mb-1">
                                                Alasan Defect
                                            </label>
                                            <input type="text" 
                                                   name="defect_reason" 
                                                   x-model="defectReason" 
                                                   placeholder="Contoh: Salah potong / retak" 
                                                   class="w-full px-2.5 py-1.5 text-xs bg-white border border-rose-300 rounded-xl font-medium text-slate-800 focus:ring-2 focus:ring-rose-500">
                                        </div>
                                    </div>
                                    <p class="text-[10px] text-rose-700 leading-tight">
                                        <i class="fa-solid fa-info-circle me-1"></i> Defect akan otomatis memotong kuota tiket secara permanen.
                                    </p>
                                </div>
                            </div>

                            <!-- Petugas & Catatan -->
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                                <div>
                                    <label class="block font-bold text-slate-500 uppercase tracking-wider text-[10px] mb-1">
                                        Petugas / Operator:
                                    </label>
                                    <input type="text" 
                                           name="operator_name" 
                                           value="{{ auth()->user()->name }}" 
                                           class="w-full px-2.5 py-1.5 text-xs border border-slate-200 bg-slate-50 focus:bg-white rounded-xl focus:ring-2 focus:ring-indigo-500 font-semibold text-slate-800">
                                </div>
                                <div>
                                    <label class="block text-slate-500 text-xs font-normal mb-1">
                                        Catatan <span class="text-slate-400 text-[11px]">(opsional)</span>
                                    </label>
                                    <input type="text" 
                                           name="notes" 
                                           x-model="notes" 
                                           placeholder="Tambahkan catatan jika perlu..." 
                                           class="w-full px-2.5 py-1.5 text-xs border border-slate-200 bg-slate-50 focus:bg-white rounded-xl focus:ring-2 focus:ring-indigo-500 font-normal text-slate-800 placeholder:text-slate-400 transition">
                                </div>
                            </div>
                        </div>

                        <!-- Footer Tombol Aksi Simetris -->
                        <div class="p-4 bg-slate-50 border-t border-slate-100 flex items-center space-x-2">
                            <button type="button" 
                                    @click="closeActionModal()" 
                                    class="flex-1 py-2.5 rounded-xl border border-slate-200 hover:bg-slate-100 text-slate-700 font-bold text-xs transition">
                                Batal
                            </button>
                            <button type="submit" 
                                    :disabled="isWrScanRequired && isPhysicalStep && !isScanVerified"
                                    class="flex-1 py-2.5 rounded-xl font-extrabold text-xs shadow-md transition flex items-center justify-center space-x-1.5"
                                    :class="(isWrScanRequired && isPhysicalStep && !isScanVerified) ? 'bg-slate-400 text-white cursor-not-allowed opacity-60 shadow-none' : 'bg-indigo-600 hover:bg-indigo-700 text-white'">
                                <template x-if="isWrScanRequired && isPhysicalStep && !isScanVerified">
                                    <span class="flex items-center space-x-1.5">
                                        <i class="fa-solid fa-lock text-xs"></i>
                                        <span>Pindai QR Lembar WRI Dahulu</span>
                                    </span>
                                </template>
                                <template x-if="!(isWrScanRequired && isPhysicalStep && !isScanVerified)">
                                    <span class="flex items-center space-x-1.5">
                                        <i class="fa-solid fa-check"></i>
                                        <span>Simpan & Lanjutkan</span>
                                    </span>
                                </template>
                            </button>
                        </div>
                    </form>

                </div>
            </div>

            @include('work_requests.partials.process_camera_modal')
            @include('work_requests.partials.qr_zoom_modal')

            <!-- Form Eksekusi Lanjutan (Parsial, Defect, Manual Status) -->
            <div x-show="showAdvancedForm" x-transition class="bg-white text-slate-800 rounded-2xl p-5 shadow-lg space-y-4">
                <form method="POST" action="{{ route('work-requests.process-action', $workRequest) }}" class="space-y-4">
                    @csrf
                    <input type="hidden" name="action_type" value="process">

                    <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                        <div class="flex items-center space-x-2">
                            <i class="fa-solid fa-sliders text-indigo-600"></i>
                            <h4 class="font-extrabold text-sm text-slate-900">Form Pengerjaan Khusus (Parsial & Defect)</h4>
                        </div>
                        <div class="flex items-center space-x-2">
                            <label class="inline-flex items-center cursor-pointer text-xs font-bold text-rose-600 hover:text-rose-700">
                                <input type="checkbox" x-model="showDefectForm" class="rounded border-slate-300 text-rose-600 focus:ring-rose-500 me-1.5">
                                <span>Ada Barang Defect / Reject?</span>
                            </label>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 text-xs">
                        <!-- Target Status -->
                        <div>
                            <label class="block font-bold text-slate-700 uppercase tracking-wider mb-1 text-[11px]">
                                Langkah Status Tujuan <span class="text-rose-500">*</span>
                            </label>
                            <select name="target_status" class="w-full px-3 py-2 border border-slate-300 rounded-xl focus:ring-2 focus:ring-indigo-500 focus:outline-none font-bold text-slate-900">
                                <option value="{{ $nextStatus }}" selected>&rarr; Rekomendasi: {{ $nextStatus }}</option>
                                <option value="Proses: Dept Laser Cutting (In)">Proses: Dept Laser Cutting (In)</option>
                                <option value="Proses: Dept Laser Cutting (Out)">Proses: Dept Laser Cutting (Out)</option>
                                <option value="MH Pickup: Dept Laser Cutting">MH Pickup: Dept Laser Cutting</option>
                                <option value="Proses: Dept Bending (In)">Proses: Dept Bending (In)</option>
                                <option value="Proses: Dept Bending (Out)">Proses: Dept Bending (Out)</option>
                                <option value="MH Pickup: Dept Bending">MH Pickup: Dept Bending</option>
                                <option value="Siap Diambil">Siap Diambil</option>
                                <option value="Menuju Pengaju">Menuju Pengaju</option>
                                <option value="Sudah Diambil">Sudah Diambil (Selesai & Masuk Stok)</option>
                            </select>
                        </div>

                        <!-- Process Qty (Parsial / Full) -->
                        <div>
                            <label class="block font-bold text-slate-700 uppercase tracking-wider mb-1 text-[11px]">
                                Qty Pengerjaan / Kirim (Parsial / Penuh) <span class="text-rose-500">*</span>
                            </label>
                            <input type="number" 
                                   name="process_qty" 
                                   required 
                                   step="any" 
                                   min="0.01" 
                                   max="{{ $workRequest->quantity_requested }}"
                                   value="{{ $workRequest->quantity_requested }}" 
                                   class="w-full px-3 py-2 border border-slate-300 rounded-xl focus:ring-2 focus:ring-indigo-500 focus:outline-none font-black text-slate-900 text-sm">
                            <span class="text-[10px] text-slate-400 block mt-0.5">Jika input &lt; {{ $workRequest->quantity_requested }}, tiket otomatis tercatat <b>Parsial</b>.</span>
                        </div>

                        <!-- Operator Name -->
                        <div>
                            <label class="block font-bold text-slate-700 uppercase tracking-wider mb-1 text-[11px]">
                                Petugas / Operator
                            </label>
                            <input type="text" 
                                   name="operator_name" 
                                   value="{{ auth()->user()->name }}" 
                                   class="w-full px-3 py-2 border border-slate-300 rounded-xl focus:ring-2 focus:ring-indigo-500 focus:outline-none font-semibold">
                        </div>
                    </div>

                    <!-- Defect Sub-Form (Conditional AlpineJS) -->
                    <div x-show="showDefectForm" x-transition class="p-4 bg-rose-50 border border-rose-200 rounded-2xl space-y-3">
                        <div class="flex items-center space-x-2 text-rose-800 text-xs font-bold">
                            <i class="fa-solid fa-triangle-exclamation text-rose-600"></i>
                            <span>Pencatatan Barang Defect / Reject (Akan Memotong Kuantitas Tiket WRI)</span>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-xs">
                            <div>
                                <label class="block font-bold text-rose-900 uppercase tracking-wider mb-1 text-[10px]">
                                    Jumlah Defect (PCS) <span class="text-rose-600">*</span>
                                </label>
                                <input type="number" 
                                       name="defect_qty" 
                                       step="any" 
                                       min="0.01" 
                                       max="{{ $workRequest->quantity_requested }}"
                                       placeholder="Contoh: 12" 
                                       class="w-full px-3 py-2 border border-rose-300 rounded-xl focus:ring-2 focus:ring-rose-500 focus:outline-none font-bold text-rose-900 bg-white">
                            </div>
                            <div>
                                <label class="block font-bold text-rose-900 uppercase tracking-wider mb-1 text-[10px]">
                                    Alasan Defect / Reject <span class="text-rose-600">*</span>
                                </label>
                                <input type="text" 
                                       name="defect_reason" 
                                       placeholder="Contoh: Salah tekuk, material bengkok, plat kurang..." 
                                       class="w-full px-3 py-2 border border-rose-300 rounded-xl focus:ring-2 focus:ring-rose-500 focus:outline-none bg-white">
                            </div>
                        </div>
                    </div>

                    <!-- Notes & Submit -->
                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 pt-2">
                        <div class="flex-1">
                            <input type="text" 
                                   name="notes" 
                                   placeholder="Catatan tambahan operasional (opsional)..." 
                                   class="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs focus:ring-2 focus:ring-indigo-500 focus:outline-none">
                        </div>
                        <button type="submit" class="px-6 py-2.5 bg-indigo-600 hover:bg-indigo-700 text-white font-black text-xs rounded-xl shadow-md transition flex items-center justify-center space-x-2">
                            <i class="fa-solid fa-check text-sm"></i>
                            <span>Simpan & Eksekusi Status Khusus</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
        @else
        <!-- ALREADY FINAL BANNER -->
        <div class="bg-emerald-50 border border-emerald-200 rounded-3xl p-6 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 shadow-xs">
            <div class="flex items-start space-x-3.5">
                <div class="w-12 h-12 rounded-2xl bg-emerald-500 text-white flex items-center justify-center flex-shrink-0 text-xl font-bold shadow-xs">
                    <i class="fa-solid fa-check-double"></i>
                </div>
                <div>
                    <h4 class="font-extrabold text-base text-emerald-950">Tiket WRI Selesai Sepenuhnya &bull; Sudah Diambil (Final)</h4>
                    <p class="text-xs text-emerald-700 mt-0.5 leading-relaxed">
                        Seluruh komponen telah diserahterimakan dan saldo stok fisik gudang telah otomatis diperbarui. 
                        Diterima oleh <span class="font-bold">{{ $workRequest->receivedBy?->name ?? 'Gudang' }}</span> pada 
                        {{ $workRequest->received_at?->format('d M Y, H:i') ?? '-' }}.
                    </p>
                    <div class="mt-2 flex items-center space-x-2 text-xs">
                        <span class="px-2.5 py-0.5 bg-white border border-emerald-300 rounded font-mono font-bold text-emerald-900">
                            Slot Rak: {{ $workRequest->target_specific_location_code }}
                        </span>
                        <span class="font-bold text-emerald-800">
                            Total Masuk: {{ number_format($workRequest->quantity_received, 0) }} {{ $workRequest->component->uom }}
                        </span>
                    </div>
                </div>
            </div>
        </div>
        @endif

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

            <!-- COL 1 & 2: ROUTING TIMELINE & AUDIT LOGS -->
            <div class="lg:col-span-2 space-y-6">

                <!-- Stepper Card -->
                <div class="bg-white rounded-2xl border border-slate-200 shadow-xs p-6 space-y-6">
                    <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                        <div class="flex items-center space-x-2">
                            <i class="fa-solid fa-timeline text-slate-800"></i>
                            <h3 class="font-extrabold text-base text-slate-900">Alur Routing Proses Mesin & Material Handling</h3>
                        </div>
                        <span class="text-xs font-bold text-indigo-700 bg-indigo-50 px-2.5 py-0.5 rounded-full">
                            Progres: {{ $workRequest->progress_percentage }}%
                        </span>
                    </div>

                    <!-- Steps Timeline -->
                    <div class="space-y-6 relative before:absolute before:inset-0 before:left-4 before:w-0.5 before:bg-slate-200">
                        @foreach($workRequest->steps as $step)
                        <div class="relative flex items-start space-x-4">
                            <!-- Bullet Icon -->
                            <div class="w-8 h-8 rounded-full flex items-center justify-center font-bold text-xs flex-shrink-0 z-10 shadow-xs {{ $step->status === 'completed' ? 'bg-emerald-600 text-white' : ($step->status === 'in_progress' ? 'bg-blue-600 text-white ring-4 ring-blue-100' : 'bg-white border-2 border-slate-300 text-slate-500') }}">
                                @if($step->status === 'completed')
                                    <i class="fa-solid fa-check"></i>
                                @else
                                    {{ $step->step_number }}
                                @endif
                            </div>

                            <!-- Step Content Card -->
                            <div class="flex-1 bg-slate-50 rounded-2xl p-4 border {{ $step->status === 'in_progress' ? 'border-blue-300 bg-blue-50/40 ring-1 ring-blue-300' : 'border-slate-200' }} space-y-3">
                                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-1">
                                    <div>
                                        <div class="flex items-center space-x-2">
                                            <span class="font-mono text-[10px] font-bold text-blue-900 bg-blue-100/70 px-2 py-0.5 rounded">
                                                TAHAP {{ $step->step_number }}
                                            </span>
                                            <span class="text-xs text-slate-500 font-semibold">Stasiun Departemen</span>
                                        </div>
                                        <h4 class="font-extrabold text-sm text-slate-900 mt-1">
                                            {{ $step->process_name }}
                                        </h4>
                                    </div>

                                    <div>
                                        <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-bold border {{ $step->status_badge['class'] }}">
                                            @if($step->status === 'in_progress')
                                                <span class="w-1.5 h-1.5 rounded-full bg-blue-600 animate-ping me-1.5"></span>
                                            @endif
                                            {{ $step->status_badge['label'] }}
                                        </span>
                                    </div>
                                </div>

                                <div class="grid grid-cols-2 sm:grid-cols-3 gap-2 text-[11px] text-slate-500 pt-2 border-t border-slate-200/60">
                                    <div>
                                        <span class="text-slate-400 block">Operator:</span>
                                        <span class="font-semibold text-slate-700">{{ $step->operator_name ?: ($workRequest->assigned_operator_name ?: '-') }}</span>
                                    </div>
                                    <div>
                                        <span class="text-slate-400 block">Waktu Mulai:</span>
                                        <span class="font-mono text-slate-700">{{ $step->started_at ? $step->started_at->format('d M, H:i') : '-' }}</span>
                                    </div>
                                    <div>
                                        <span class="text-slate-400 block">Waktu Selesai:</span>
                                        <span class="font-mono text-slate-700">{{ $step->completed_at ? $step->completed_at->format('d M, H:i') : '-' }}</span>
                                    </div>
                                </div>

                                @if($step->notes)
                                <p class="text-[11px] text-slate-600 italic bg-white p-2 rounded-lg border border-slate-200">
                                    Catatan: {{ $step->notes }}
                                </p>
                                @endif
                            </div>
                        </div>
                        @endforeach

                        <!-- Final Step: Serah Terima / Gudang -->
                        <div class="relative flex items-start space-x-4">
                            <div class="w-8 h-8 rounded-full flex items-center justify-center font-bold text-xs flex-shrink-0 z-10 shadow-xs {{ $workRequest->is_final || stripos($workRequest->status, 'Sudah Diambil') !== false ? 'bg-emerald-600 text-white' : 'bg-white border-2 border-slate-300 text-slate-500' }}">
                                <i class="fa-solid fa-warehouse"></i>
                            </div>
                            <div class="flex-1 bg-slate-50 rounded-2xl p-4 border border-slate-200">
                                <div class="flex items-center justify-between">
                                    <h4 class="font-extrabold text-sm text-slate-900">
                                        Penerimaan Pengaju / Gudang & Auto Update Saldo Stok Fisik
                                    </h4>
                                    <span class="text-xs font-bold {{ $workRequest->is_final ? 'text-emerald-700' : 'text-slate-400' }}">
                                        {{ $workRequest->is_final ? 'Sudah Diambil (Final)' : 'Tahap Akhir' }}
                                    </span>
                                </div>
                                <p class="text-xs text-slate-500 mt-1">
                                    Begitu status diset menjadi <b>Sudah Diambil</b>, sistem otomatis menambahkan kuantitas ke rak <span class="font-mono font-bold text-blue-900">{{ $workRequest->target_specific_location_code }}</span>.
                                </p>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- AUDIT TRAIL LOG REAL-TIME (Dual Mode: Mobile Timeline Cards & Desktop Table) -->
                <div class="bg-white rounded-2xl border border-slate-200 shadow-xs p-4 sm:p-6 space-y-4">
                    <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                        <div class="flex items-center space-x-2">
                            <i class="fa-solid fa-clock-rotate-left text-slate-800"></i>
                            <h3 class="font-extrabold text-sm sm:text-base text-slate-900">Riwayat Log Transaksi & Defect (Audit Trail)</h3>
                        </div>
                        <span class="text-xs text-slate-400 font-semibold">{{ $workRequest->logs->count() }} Entri Log</span>
                    </div>

                    <!-- 1. Mobile Timeline List (< md screens) -->
                    <div class="block md:hidden space-y-3">
                        @forelse($workRequest->logs as $log)
                        <div class="p-3.5 rounded-xl border {{ $log->action_type === 'defect' ? 'bg-rose-50/60 border-rose-200' : 'bg-slate-50/80 border-slate-200' }} space-y-2">
                            <div class="flex items-center justify-between">
                                <span class="font-mono text-[11px] text-slate-500 font-semibold">
                                    <i class="fa-regular fa-clock me-1 text-slate-400"></i>{{ $log->created_at->format('d/m/Y H:i') }}
                                </span>
                                <span class="font-black text-xs {{ $log->action_type === 'defect' ? 'text-rose-600' : 'text-slate-900' }}">
                                    {{ number_format($log->quantity, 0) }} pcs
                                </span>
                            </div>
                            <div class="flex items-center space-x-2">
                                @if($log->action_type === 'defect')
                                    <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold bg-rose-100 text-rose-800 border border-rose-300">
                                        <i class="fa-solid fa-triangle-exclamation me-1"></i> {{ $log->status_label }}
                                    </span>
                                @else
                                    <span class="font-bold text-slate-800 text-xs">{{ $log->status_label }}</span>
                                @endif
                            </div>
                            <div class="pt-1.5 border-t border-slate-200/60 flex items-center justify-between text-[11px] text-slate-600">
                                <span><span class="text-slate-400">Operator:</span> <strong class="text-slate-700">{{ $log->operator_name ?: '-' }}</strong></span>
                                @if($log->notes)
                                    <span class="italic text-slate-500 truncate max-w-[160px]">{{ $log->notes }}</span>
                                @endif
                            </div>
                        </div>
                        @empty
                        <div class="py-6 text-center text-slate-400 italic text-xs">
                            Belum ada riwayat aktivitas pada tiket ini.
                        </div>
                        @endforelse
                    </div>

                    <!-- 2. Desktop Table View (>= md screens) -->
                    <div class="hidden md:block overflow-x-auto">
                        <table class="w-full text-left text-xs text-slate-600">
                            <thead class="bg-slate-50 text-[10px] uppercase font-bold text-slate-500 border-b border-slate-200">
                                <tr>
                                    <th class="py-2.5 px-3">Waktu</th>
                                    <th class="py-2.5 px-3">Status / Pergerakan</th>
                                    <th class="py-2.5 px-3 text-center">Jumlah (Qty)</th>
                                    <th class="py-2.5 px-3">Operator</th>
                                    <th class="py-2.5 px-3">Keterangan / Alasan</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @forelse($workRequest->logs as $log)
                                <tr class="hover:bg-slate-50/70 transition {{ $log->action_type === 'defect' ? 'bg-rose-50/50' : '' }}">
                                    <td class="py-2.5 px-3 font-mono text-[11px] text-slate-500">
                                        {{ $log->created_at->format('d/m/Y H:i') }}
                                    </td>
                                    <td class="py-2.5 px-3">
                                        @if($log->action_type === 'defect')
                                            <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold bg-rose-100 text-rose-800 border border-rose-300">
                                                <i class="fa-solid fa-triangle-exclamation me-1"></i> {{ $log->status_label }}
                                            </span>
                                        @else
                                            <span class="font-semibold text-slate-800">{{ $log->status_label }}</span>
                                        @endif
                                    </td>
                                    <td class="py-2.5 px-3 text-center font-extrabold {{ $log->action_type === 'defect' ? 'text-rose-600' : 'text-slate-900' }}">
                                        {{ number_format($log->quantity, 0) }} pcs
                                    </td>
                                    <td class="py-2.5 px-3 font-medium text-slate-700">
                                        {{ $log->operator_name ?: '-' }}
                                    </td>
                                    <td class="py-2.5 px-3 text-slate-600 text-[11px]">
                                        {{ $log->notes ?: '-' }}
                                    </td>
                                </tr>
                                @empty
                                <tr>
                                    <td colspan="5" class="py-6 text-center text-slate-400 italic">
                                        Belum ada riwayat aktivitas pada tiket ini.
                                    </td>
                                </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>

            </div>

            <!-- COL 3: COMPONENT INFO & ORDER DETAILS CARD -->
            <div class="space-y-6">

                <!-- Component Card with Interactive Drawing & PDF Modal -->
                <div x-data="{ zoomModalOpen: false, zoomLevel: 1.0 }" class="bg-white rounded-2xl border border-slate-200 shadow-xs p-5 space-y-4">
                    <div class="flex items-center justify-between border-b border-slate-100 pb-2">
                        <h3 class="text-xs font-bold uppercase tracking-wider text-slate-400">
                            Rincian Komponen
                        </h3>
                        @if($workRequest->component->is_pdf_drawing)
                            <span class="px-2 py-0.5 bg-rose-100 text-rose-700 text-[10px] font-bold rounded-md flex items-center">
                                <i class="fa-solid fa-file-pdf me-1"></i> CAD PDF
                            </span>
                        @else
                            <span class="text-[10px] text-slate-400 flex items-center">
                                <i class="fa-solid fa-magnifying-glass me-1"></i> Klik untuk zoom
                            </span>
                        @endif
                    </div>

                    @if($workRequest->component->is_pdf_drawing)
                        <!-- PDF Drawing Trigger Card -->
                        <div class="w-full p-4 rounded-xl bg-slate-900 border border-slate-800 flex flex-col items-center justify-center text-center space-y-2 cursor-pointer hover:bg-slate-850 transition group"
                             @click="zoomModalOpen = true">
                            <div class="w-12 h-12 rounded-xl bg-rose-500/10 border border-rose-500/20 flex items-center justify-center text-rose-500 text-2xl group-hover:scale-110 transition">
                                <i class="fa-solid fa-file-pdf"></i>
                            </div>
                            <div>
                                <span class="text-xs font-bold text-white block">Gambar Teknik CAD (PDF)</span>
                                <span class="text-[10px] text-slate-400">Klik untuk membuka lembar kerja CAD interaktif</span>
                            </div>
                            <button type="button" class="mt-1 px-3 py-1 bg-rose-600 hover:bg-rose-500 text-white font-bold text-[11px] rounded-lg shadow transition flex items-center space-x-1 cursor-pointer">
                                <i class="fa-solid fa-expand text-[10px]"></i>
                                <span>Buka Drawing PDF</span>
                            </button>
                        </div>
                    @else
                        <!-- Image Drawing Trigger Container (Object Contain) -->
                        <div class="relative w-full aspect-video rounded-xl overflow-hidden bg-slate-50 border border-slate-200 flex items-center justify-center group cursor-pointer"
                             @click="zoomModalOpen = true"
                             title="Klik untuk memperbesar gambar teknik">
                            <img src="{{ $workRequest->component->image_url }}" alt="{{ $workRequest->component->name }}" class="w-full h-full object-contain p-2 group-hover:scale-105 transition-transform duration-200">
                            <div class="absolute inset-0 bg-slate-900/30 opacity-0 group-hover:opacity-100 transition flex items-center justify-center">
                                <span class="px-3 py-1.5 bg-slate-900/80 text-white rounded-lg text-xs font-bold flex items-center space-x-1.5 backdrop-blur-xs">
                                    <i class="fa-solid fa-magnifying-glass-plus text-xs"></i>
                                    <span>Perbesar Dimensi</span>
                                </span>
                            </div>
                        </div>
                    @endif

                    <!-- Modal Lightbox / PDF Viewer -->
                    <div x-show="zoomModalOpen" 
                         x-cloak
                         style="display: none;"
                         class="fixed inset-0 z-50 overflow-y-auto"
                         role="dialog" aria-modal="true">
                        <div class="flex items-center justify-center min-h-screen px-4 text-center sm:block sm:p-0">
                            <div class="fixed inset-0 bg-slate-900/70 backdrop-blur-xs transition-opacity" 
                                 @click="zoomModalOpen = false; zoomLevel = 1.0"></div>

                            <span class="hidden sm:inline-block sm:align-middle sm:h-screen">&#8203;</span>

                            <div class="inline-block align-bottom bg-white rounded-2xl text-left overflow-hidden shadow-2xl transform transition-all sm:my-8 sm:align-middle sm:w-full border border-slate-200 @if($workRequest->component->is_pdf_drawing) sm:max-w-4xl @else sm:max-w-2xl @endif">
                                <!-- Modal Header -->
                                <div class="bg-slate-50 px-5 py-3.5 border-b border-slate-200 flex items-center justify-between">
                                    <div class="flex items-center space-x-2">
                                        @if($workRequest->component->is_pdf_drawing)
                                            <span class="px-2 py-0.5 bg-rose-100 text-rose-700 text-[10px] font-bold rounded-md uppercase">
                                                <i class="fa-solid fa-file-pdf me-1"></i> CAD PDF
                                            </span>
                                        @else
                                            <span class="px-2 py-0.5 bg-blue-100 text-blue-700 text-[10px] font-bold rounded-md uppercase">
                                                <i class="fa-solid fa-image me-1"></i> Gambar Teknik
                                            </span>
                                        @endif
                                        <div>
                                            <h3 class="text-sm font-bold text-slate-900">{{ $workRequest->component->name }}</h3>
                                            <p class="font-mono text-xs text-slate-500 font-semibold">{{ $workRequest->component->part_number }}</p>
                                        </div>
                                    </div>
                                    <div class="flex items-center space-x-1.5">
                                        <a href="{{ $workRequest->component->image_url }}" target="_blank" class="px-2.5 py-1.5 bg-white hover:bg-slate-100 text-slate-600 border border-slate-200 rounded-lg text-xs font-semibold transition flex items-center space-x-1 shadow-2xs" title="Buka di Tab Baru">
                                            <i class="fa-solid fa-arrow-up-right-from-square text-[10px]"></i>
                                            <span class="hidden sm:inline">Tab Baru</span>
                                        </a>
                                        <button type="button" @click="zoomModalOpen = false; zoomLevel = 1.0" class="text-slate-400 hover:text-slate-600 rounded-lg p-1.5 transition cursor-pointer">
                                            <i class="fa-solid fa-xmark text-lg"></i>
                                        </button>
                                    </div>
                                </div>

                                <!-- Modal Content -->
                                <div class="p-4 sm:p-6 text-center bg-slate-50/50">
                                    @if($workRequest->component->is_pdf_drawing)
                                        <div class="w-full h-[65vh] rounded-xl border border-slate-300 bg-white shadow-inner overflow-hidden">
                                            <iframe src="{{ $workRequest->component->image_url }}" class="w-full h-full border-0 rounded-xl" title="Drawing PDF Viewer"></iframe>
                                        </div>
                                    @else
                                        <div class="flex items-center justify-between mb-3 px-1">
                                            <span class="text-[11px] font-medium text-slate-500">
                                                Kontrol pembesaran gambar teknik:
                                            </span>
                                            <div class="inline-flex items-center bg-white border border-slate-200 rounded-xl p-1 shadow-2xs space-x-1">
                                                <button type="button" 
                                                        @click="if(zoomLevel > 0.6) zoomLevel -= 0.2"
                                                        class="px-2.5 py-1 text-slate-700 hover:bg-slate-100 rounded-lg text-xs font-bold transition cursor-pointer"
                                                        title="Perkecil (-)">
                                                    <i class="fa-solid fa-magnifying-glass-minus"></i>
                                                </button>
                                                <span class="px-2 text-xs font-mono font-bold text-slate-600" x-text="Math.round(zoomLevel * 100) + '%'"></span>
                                                <button type="button" 
                                                        @click="if(zoomLevel < 3.0) zoomLevel += 0.2"
                                                        class="px-2.5 py-1 text-slate-700 hover:bg-slate-100 rounded-lg text-xs font-bold transition cursor-pointer"
                                                        title="Perbesar (+)">
                                                    <i class="fa-solid fa-magnifying-glass-plus"></i>
                                                </button>
                                                <button type="button" 
                                                        @click="zoomLevel = 1.0"
                                                        class="px-2 py-1 text-[11px] text-slate-500 hover:text-slate-800 hover:bg-slate-100 rounded-lg font-semibold transition cursor-pointer"
                                                        title="Reset Ukuran">
                                                    Reset
                                                </button>
                                            </div>
                                        </div>

                                        <div class="max-h-[60vh] overflow-auto rounded-xl border border-slate-200 bg-white flex items-center justify-center p-3 shadow-inner">
                                            <img src="{{ $workRequest->component->image_url }}" 
                                                 alt="{{ $workRequest->component->name }}" 
                                                 :style="'transform: scale(' + zoomLevel + '); transform-origin: center center; transition: transform 0.15s ease-out;'"
                                                 class="max-h-[55vh] max-w-full object-contain mx-auto rounded-lg select-none">
                                        </div>
                                    @endif

                                    <div class="mt-3.5 flex flex-wrap items-center justify-center gap-2 text-xs text-slate-600">
                                        <span class="px-3 py-1 bg-white border border-slate-200 rounded-lg font-mono font-medium shadow-2xs">
                                            Dimensi: {{ $workRequest->component->dimension_formatted ?: '-' }}
                                        </span>
                                    </div>
                                </div>

                                <!-- Modal Footer -->
                                <div class="bg-slate-50 px-5 py-3 border-t border-slate-200 flex items-center justify-between">
                                    <span class="text-[11px] text-slate-400 italic">Pratinjau gambar teknik luring ({{ config('services.components.photo_dir') }})</span>
                                    <button type="button" @click="zoomModalOpen = false; zoomLevel = 1.0" class="px-4 py-2 bg-slate-200 hover:bg-slate-300 text-slate-700 font-bold text-xs rounded-xl transition cursor-pointer">
                                        Tutup
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div>
                        <span class="font-mono text-xs font-bold text-amber-900 bg-amber-100/80 px-2 py-0.5 rounded">
                            {{ $workRequest->component->part_number }}
                        </span>
                        <h4 class="font-extrabold text-base text-slate-900 mt-1">
                            {{ $workRequest->component->name }}
                        </h4>
                        <p class="text-xs text-slate-500 mt-1 leading-relaxed">
                            {{ $workRequest->component->specification ?: 'Spesifikasi standar karoseri HPK.' }}
                        </p>
                    </div>

                    <div class="pt-3 border-t border-slate-100 grid grid-cols-2 gap-2 text-xs">
                        <div>
                            <span class="text-slate-400 text-[10px] uppercase font-bold block">Satuan UoM:</span>
                            <span class="font-bold text-slate-900">{{ $workRequest->component->uom }}</span>
                        </div>
                        <div>
                            <span class="text-slate-400 text-[10px] uppercase font-bold block">Saldo Fisik Gudang:</span>
                            <span class="font-bold text-emerald-700">{{ number_format($workRequest->component->total_stock, 0) }} {{ $workRequest->component->uom }}</span>
                        </div>
                    </div>

                    <div class="pt-2">
                        <a href="{{ route('components.show', $workRequest->component) }}" class="w-full py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 font-semibold text-xs rounded-xl transition block text-center">
                            Buka Master Komponen &rarr;
                        </a>
                    </div>
                </div>

                <!-- Order Meta Card -->
                <div class="bg-white rounded-2xl border border-slate-200 shadow-xs p-5 space-y-3 text-xs">
                    <h3 class="font-bold uppercase tracking-wider text-slate-400 border-b border-slate-100 pb-2 text-[10px]">
                        Informasi Dokumen Order
                    </h3>

                    <div class="space-y-2">
                        <div class="flex items-center justify-between">
                            <span class="text-slate-500">Nomor WRI:</span>
                            <span class="font-mono font-bold text-slate-900">{{ $workRequest->wri_number }}</span>
                        </div>
                        <div class="flex items-center justify-between">
                            <span class="text-slate-500">Departemen Asal:</span>
                            <span class="font-semibold text-slate-800">{{ $workRequest->dept_pengaju ?: 'Gudang' }}</span>
                        </div>
                        <div class="flex items-center justify-between">
                            <span class="text-slate-500">Departemen Tujuan:</span>
                            <span class="font-semibold text-slate-800">{{ $workRequest->dept_penerima ?: 'Mesin' }}</span>
                        </div>
                        @if($workRequest->spk_reference)
                        <div class="flex items-center justify-between">
                            <span class="text-slate-500">Referensi SPK:</span>
                            <span class="font-mono font-bold text-blue-700">{{ $workRequest->spk_reference }}</span>
                        </div>
                        @endif
                        <div class="flex items-center justify-between">
                            <span class="text-slate-500">Jumlah Diminta:</span>
                            <span class="font-extrabold text-slate-900">{{ number_format($workRequest->quantity_requested, 0) }} {{ $workRequest->component->uom }}</span>
                        </div>
                        @if($workRequest->quantity_defect > 0)
                        <div class="flex items-center justify-between text-rose-600">
                            <span>Akumulasi Defect:</span>
                            <span class="font-bold">{{ number_format($workRequest->quantity_defect, 0) }} {{ $workRequest->component->uom }}</span>
                        </div>
                        @endif
                        <div class="flex items-center justify-between">
                            <span class="text-slate-500">Target Slot:</span>
                            <span class="font-mono font-bold text-blue-900">{{ $workRequest->target_specific_location_code }}</span>
                        </div>
                        <div class="flex items-center justify-between">
                            <span class="text-slate-500">Prioritas:</span>
                            <span class="px-2 py-0.5 rounded text-[10px] {{ $workRequest->priority_badge['class'] }}">
                                {{ $workRequest->priority_badge['label'] }}
                            </span>
                        </div>
                    </div>

                    @if($workRequest->notes)
                    <div class="pt-2 border-t border-slate-100">
                        <span class="text-slate-400 text-[10px] uppercase font-bold block mb-1">Catatan Khusus:</span>
                        <p class="text-slate-700 bg-slate-50 p-2.5 rounded-xl border border-slate-200 text-[11px] leading-relaxed">
                            {{ $workRequest->notes }}
                        </p>
                    </div>
                    @endif
                </div>

            </div>

        </div>

    </div>
</x-app-layout>

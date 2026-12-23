# Standar Operasional Prosedur (SOP) & Alur Proses Terpadu
**Sistem:** HPK Gudang Inhouse (WMS, Work Request Inhouse & Material Handling)  
**Perusahaan:** PT Hydraxle Perkasa  
**Versi Sistem:** Laravel 10 (MySQL & Spatie RBAC)

---

## 1. Pendahuluan & Ruang Lingkup

Dokumen ini adalah acuan operasional resmi untuk seluruh proses pergerakan barang, permintaan komponen antar departemen (*Work Request Inhouse* - WRI), proses manufaktur pada stasiun mesin (*Machine Centers*), dan perpindahan logistik internal (*Material Handling* - MH) di PT Hydraxle Perkasa.

---

## 2. Diagram Alur Kerja End-to-End (Mermaid Workflow)

```mermaid
flowchart TD
    subgraph FASE_1["1. INISIASI & APPROVAL PENGAJU"]
        A([Pemohon / Operator Asal]) -->|Cari Komponen / Scan QR| B[Isi Form Buat WRI (Minimalis & Ringkas)]
        B --> C{Pangkat Pemohon?}
        C -->|Operator Biasa (Normal / Urgent)| D[Status Pengaju: Menunggu]
        C -->|Supervisor / Admin| E[Status Pengaju: Diterima]
        D -->|Ka. Bagian Pengaju Review (Dropdown Aksi)| F{Keputusan Ka. Bagian}
        F -->|Tolak (Alasan Wajib)| G([Tiket Dibatalkan / Selesai])
        F -->|Terima| E
    end

    subgraph FASE_2["2. PENERIMAAN DEPARTEMEN TUJUAN (BR-06)"]
        E -->|Tiket Muncul di Penerima| H[Antrian Departemen / Mesin Center]
        H --> I{Kepala / OP Penerima Verifikasi}
        I -->|Tolak| G
        I -->|Terima| J[Status Operasional: Dalam Antrian]
    end

    subgraph FASE_3["3. PROSES OPERASIONAL MESIN CENTER"]
        J -->|Mulai Pengerjaan Mesin| K[Status Operasional: Proses In]
        K -->|Selesai Pengerjaan Mesin| L{Pengerjaan Parsial?}
        L -->|Ya: Sebagian Selesai| M[Status: Parsial > Proses Out]
        L -->|Tidak: Selesai Penuh| N[Status: Proses Out]
    end

    subgraph FASE_4["4. LOGISTIK MATERIAL HANDLING (MH COMMAND CENTER)"]
        M & N -->|Masuk Tab tasksPickup| O[Kurir MH Scan QR Tiket / Barang]
        O -->|Verifikasi Penjemputan Fisik| P[Status: MH Pickup / tasksTransit]
        P --> Q{Ada Rute Mesin Lanjutan?}
        Q -->|Ya: Multi-Routing| R[Antar ke Mesin Berikutnya] --> J
        Q -->|Tidak: Menuju Pengaju| S[Status: Siap Diambil / Menuju Pengaju]
    end

    subgraph FASE_5["5. SERAH TERIMA & AUTO-UPDATE STOK (BR-08)"]
        S -->|Serah Terima Fisik ke Pemohon| T[Status: Sudah Diambil]
        T --> U[(Otomatis Tambah Saldo Fisik Rak: stock_balances)]
        T --> V[(Otomatis Terbitkan Transaksi Inbound Resmi)]
        V --> X{Seluruh Qty Terpenuhi 100%?}
        X -->|Ya: Final| W([Tiket Selesai / Closed: is_final = true])
        X -->|Tidak: Parsial| Y[Tiket Tetap Aktif: is_final = false] -->|Kembali ke Mesin untuk Sisa Qty| J
    end
```

---

## 3. Matriks Aturan Bisnis Resmi (BR-01 s/d BR-14)

Seluruh logika bisnis dari sistem lama telah diimplementasikan secara terstruktur ke dalam framework Laravel:

| ID Aturan | Nama Aturan Bisnis | Implementasi Nyata di Kode Sumber Laravel | Keterangan & Dampak Operasional |
|:---|:---|:---|:---|
| **BR-01** | **Otorisasi & Password Security** | `Hash::make()` (Bcrypt) & Spatie Permission pada `app/Models/User.php`. | Kata sandi diamankan secara kriptografis standar industri (menghapus risiko kebocoran password teks biasa di spreadsheet lama). |
| **BR-02** | **Penomoran WRI Otomatis** | `WorkRequest::generateWriNumber()` di `app/Models/WorkRequest.php`. | Format: `WRI/YYYYMMDD/[Urutan]`. Urutan otomatis dihitung berdasarkan kuota harian. |
| **BR-03** | **Pembangkitan Kode QR Lokal** | Pustaka `SimpleSoftwareIO\QrCode` & `qrcode/html5-qrcode`. | QR Code digenerate secara lokal tanpa dependensi API eksternal pihak ketiga (`api.qrserver.com`), sehingga dapat berjalan aman di jaringan intranet pabrik. |
| **BR-04** | **Penyimpanan Komponen Baru** | Laravel Storage disk `public` (`storage/app/public/...`). | Foto komponen baru dan bukti lampiran tersimpan aman di server lokal perusahaan dengan tautan simbolik publik. |
| **BR-05** | **Auto-Routing Stasiun Mesin** | Kolom `components.process_route`, tabel `work_request_steps`, dan `machines`. | Sistem membaca rute urutan mesin (misal: *Laser -> Bending -> Gudang*) dan secara cerdas mengarahkan antrian ke stasiun yang aktif. |
| **BR-06** | **Prasyarat Tampil di Penerima & Isolasi Murni Departemen** | `scopeForUser` & filter `approval_pengaju === 'Diterima'` pada `WorkRequest.php`. | Departemen penerima / stasiun tujuan **TIDAK BISA** melihat atau memproses tiket sebelum atasan peminta menyetujui pengajuan. Pembatasan dan isolasi antrean antar-departemen dievaluasi murni berdasarkan identitas **15 Departemen Resmi** (`dept_penerima`, `routing_text`, dan `steps.process_name`) tanpa ketergantungan pada tabel mesin dummy (`machines` telah dihapus). |
| **BR-07** | **Pengerjaan Parsial, Defect Reaktif & Multi-Batch** | Handler `processAction` di `WorkRequestController.php`, `WorkRequest.php`, modal Blade, dan pedoman mutlak [docs/ATURAN_STATUS_DAN_ALUR_PARSIAL_WR.md](ATURAN_STATUS_DAN_ALUR_PARSIAL_WR.md). | Jika pemohon memesan 20 pcs dan mesin menyelesaikan 15 pcs unit bagus serta melaporkan 5 pcs defect mesin, sistem secara reaktif membatasi batas unit bagus maksimal 15 pcs (`20 - 5`). Karena 15 bagus + 5 defect = 20 (seluruh bahan tuntas), tahapan mesin **SEKETIKA BERHENTI TUNTAS** (`saldo_out = 0`) dan beralih ke MH (15 pcs). Tiket **TETAP TERBUKA AKTIF** (`is_final = false`) sampai seluruh kuantitas terpenuhi (100%), dan tombol pengerjaan sisa hanya muncul jika memang masih ada saldo fisik yang belum diproses. Selama sisa barang masih dikerjakan di stasiun mesin dan belum ada fisik yang menunggu kurir MH, status di sisi pengaju tetap menampilkan `Proses Line Dept {Mesin}`. |
| **BR-08** | **Auto-Update Saldo Fisik Gudang** | Logika event `Sudah Diambil` di `WorkRequestController.php` (baris 709-760). | Begitu tiket berstatus `Sudah Diambil`, saldo kuantitas pada rak tujuan di `stock_balances` **OTOMATIS BERTAMBAH** dan transaksi masuk resmi terbit di tabel `transactions`. |
| **BR-09** | **Sanitasi String Status** | Scope pembersihan status dan normalisasi nama status di Model `WorkRequest.php`. | String `Parsial >` dipisahkan secara otomatis saat evaluasi fase logika status dilakukan oleh sistem backend. |
| **BR-10** | **Peringatan Keterlambatan (> 3 Hari) & Filter Interaktif** | `scopeOverdueSla`, `isOverdue()` di `WorkRequest.php` + query `overdue_sla=1` & `oldest('created_at')` di `WorkRequestController.php`. | Tiket yang belum berstatus `Sudah Diambil` setelah melewati batas toleransi 72 jam (3 hari) otomatis memicu **Banner Peringatan Merah Prominen** di atas antrean tiket (*"Peringatan! Terdapat X Work Request yang tertunda lebih dari 3 hari"*). Banner ini dilengkapi tombol aksi interaktif `[ 🔻 Lihat yang Terlambat ]` dan `[ ✕ Tampilkan Semua ]`. Setiap tiket terlambat juga ditandai lencana peringatan merah `⚠️ Terlambat > 3 Hari` pada tabel dan kartu mobile, serta kotak info peringatan pada pop-up detail tiket. Seluruh kosakata asing "SLA" dihilangkan dari antarmuka lapangan demi kemudahan operator. |
| **BR-11** | **Unified 4-Status Control Bar & Bebas Redundansi** | Mapping status di `WorkRequestController.php` & tab navigasi `index.blade.php`. | Mengeliminasi baris ganda bertumpuk dan kontrol dobel. Antrean WRI disederhanakan menjadi 4 kategori operasional fungsional (+ Semua): **Perlu Verifikasi**, **Sedang Proses**, **Siap Ambil**, dan **Selesai**, dengan 5 kartu KPI interaktif di header. |
| **BR-12** | **Otorisasi Cetak Lembar WRI Resmi 3 Rangkap & Antrean Print** | `WorkRequest::isPrintable()`, `WorkRequestController::printSheet()`, `printQueue()`, dan `print_sheet.blade.php`. | Tiket hanya boleh dicetak jika: Approval Pengaju `Diterima`, Approval Penerima `Diterima`, dan Operator Pengerjaan telah dipilih (`assigned_operator_name`). Dicetak dalam format triplicate 3 rangkap (Pemohon, Mesin, Gudang) dalam 1 lembar HVS A4 dengan QR lokal SVG dan 4 kolom otorisasi tanda tangan resmi. Didukung fitur cetak ulang dengan log tracking dan cetak massal (*Bulk Print*). |
| **BR-13** | **Format QR Komposit 2-in-1 (`Nama;Kode` — Bebas Rak) & Parser Multi-Token** | `Component::getQrCompositePayloadAttribute()`, `ComponentController::searchApi()`, `WorkStationSupplyController::scanLookup()`, dan seluruh view cetak label QR (`print_sheet`, `print_thermal`, `master_components/qr-label`). | Seluruh kode QR komponen memuat format komposit murni **2-in-1** `Nama Komponen;Kode Komponen` **tanpa kode rak** agar label komponen terpisah penuh dari stiker alamat fisik rak (*Master Rak → Cetak Kode Rak*), anti-usang saat komponen pindah rak (*Transfer Rak*), dan lebih cepat dipindai kamera. Seluruh template cetak komponen (Lembar A4 Label QR Rak/Kartu & Thermal 70×45mm) juga bebas dari baris `Kode Rak` / badge `RAK:`. Parser scanner otomatis mengekstrak `part_number` via delimiter `;` dan **100% *backward-compatible*** dengan stiker 3-in-1 lama (`Nama;Kode;Rak`) maupun `HPK-PART|...`, sementara lokasi rak aktual selalu dibaca *real-time* dari database. |
| **BR-14** | **Penyimpanan Gambar Teknik & CAD PDF Lokal, Server NAS Windows & Produksi Linux (Pure Local Mode)** | `COMPONENT_EXTERNAL_PHOTO_DIR` & `COMPONENT_ENABLE_GDRIVE_FALLBACK` (.env / .env.production), `ComponentPhotoStorageService`, `Component::getLocalPhotoFilePathAttribute()`, `Component::getImageUrlAttribute()`, `ComponentController::photoStream()`, `CheckNasPhotosCommand`, `CleanDummyComponentsCommand`, dan `image_preview_modal.blade.php`. | Seluruh foto komponen dan gambar teknik CAD tersimpan terpusat di server jaringan bersama on-premise: pada server pengembangan Windows (`Z:\08.Project\04. HPK Digitalisasi Program\04. Gudang-Komponen\Komonpen Gudang In House\[part_number].[ext]` dengan auto-bridge UNC `\\192.168.1.150\...` dan redundansi cadangan lokal di `D:\Ali Magang\KOMPONEN`) atau pada server produksi Linux melalui mount NAS (`/mnt/nas-gudang/Gudang Komponen In House/[part_number].[ext]`) dengan Pure Local Mode (`COMPONENT_ENABLE_GDRIVE_FALLBACK=false`) yang mematikan ketergantungan koneksi Google Drive. Seluruh penambahan/pembaruan via Form Input, Edit, Quick Store WR, dan Impor Excel otomatis disimpan ke master folder NAS dengan nama bersih `[part_number].[ext]`. **Fitur Auto-Detection Cerdas:** Untuk komponen yang belum ada gambarnya, pengguna cukup menyalin file ke folder master NAS dan menamainya sesuai kode item (`[part_number].[ext]`), sistem langsung mengenalinya tanpa perlu update database. Dilengkapi normalisasi leading slash otomatis (`mnt/...` -> `/mnt/...`), resiliensi *case-sensitivity* Linux untuk ekstensi huruf kapital (`.JPG`, `.PNG`, `.PDF`), serta pencarian nama part fleksibel (raw spasi, tersanitasi, maupun tanpa simbol). Mendukung dokumen CAD format `.pdf` serta gambar hingga 15MB, dilengkapi **Interactive Drawing Zoom Modal** dan **Native PDF Modal Viewer Fullscreen** (zoom 500%, multi-halaman, cetak langsung) di stasiun mesin (*work center*). Dilengkapi streaming berkecepatan tinggi `StreamedResponse`, perintah audit konektivitas `php artisan components:check-nas`, perintah pembersihan dummy aman `php artisan components:clean-dummies`, dan arsip data sumber resmi di `Data Acuan Resmi\Form Work Request - Data komponen.csv`. |
| **BR-15** | **Manajemen Antrean Cetak Label QR (Default Menunggu Dicetak, Indikator KPI, Centered Control Dock + Filter Rak & Jenis Label, Opsi `Semua Data`, Seleksi Massal 6 Mode Termasuk "Semua Komponen", Keranjang Berpaginasi Max 2.000 Tiket, & Split PDF Otomatis per 10 Halaman / 200 Stiker Terpisah Rak vs Kartu)** | `QrRequestController`, `resources/views/qr_requests/`, `resources/js/utils/qr-label-sheet-pdf.js`, `QrRequestQueueTest.php`, dan `QrRequestBulkSelectionTest.php`. | Akses awal menu `/qr-requests` tanpa parameter langsung menyaring antrean berstatus `pending` (*Menunggu Dicetak*) agar operator fokus pada label yang perlu diproses. Dilengkapi 3 kartu indikator KPI interaktif (*Menunggu Dicetak*, *Selesai Dicetak*, *Total Permintaan*), **Papan Kendali Terpusat (Centered Control Dock bergaya Taskbar Windows 11)** yang menyatukan 3 tab antrean, dropdown **Filter Lokasi Rak / Belum Punya Rak**, dropdown **Filter Jenis Label** (*Semua Jenis / Label QR Rak / Label QR Kartu*), dan kolom pencarian cepat dalam 1 kapsul floating live-filter. Dropdown paginasi `<x-pagination-bar>` pada `/qr-requests` mendukung opsi *opt-in* **`Semua Data`** (batas aman `2.000` baris, mode baris kompak anti *image storm* saat `> 100` baris), dan Floating Action Bar mengirim pilihan via `ids_json` (kebal `max_input_vars = 1000`) disertai pilihan **Urutan Cetak** (*Kode Part A–Z*, *Nama Komponen A–Z*, atau *Alamat Rak Fisik*). Pada formulir `/qr-requests/create`, seluruh komponen disaring ketat khusus **Master Komponen (`masterCatalog()`, 100% terisolasi dari `wr_adhoc`)** dengan 6 mode seleksi: **Satuan** (lengkap *Sliding Preview Panel*), **Semua Komponen** *(bebas rak, + filter Kategori & Status Rak)*, **Berdasarkan Rak / Floor** (+ sub-filter **Lantai `L1`–`L4`**), **Belum Punya Rak** (`NULL` + `HOLDING`), **Tempel Daftar Kode Part (Bulk Paste)**, dan **Baru / Pindah Rak (`7/14/30` hari)**, lengkap dengan **Panel Preview + Checklist** berpaginasi client-side dengan checkbox header 1-klik lintas halaman (*indeterminate*), **Filter Kombinasi Cepat** (`Belum Pernah QR`, `Hanya Stok > 0`, `Belum di Keranjang`), lookup keranjang **$O(1)$**, estimasi tiket & lembar A4, 2 opsi format label mandiri (*Label QR Rak* `@10` stiker/set & *Label QR Kartu* fleksibel per part), serta **Keranjang Anti-Duplikat Berpaginasi dengan Edit Qty Inline** hingga **2.000 tiket/pengajuan** (*chunked bulk insert* 200 baris/query). Halaman **Pusat Cetak & Download PDF (`print_sheet`)** secara otomatis **memisahkan mutlak file `QR_Rak_...pdf` (3-blok) vs `QR_Kartu_...pdf` (2-blok)** dan **memecah file per `200` stiker (`10` halaman A4)**, dilengkapi tombol **`Download Semua (.ZIP)`**, **`Download PDF`**, dan **`Lihat & Print`** *on-demand* per bagian (100% offline via `jsPDF` + `qrcode` dengan cache QR per komponen). |
| **BR-16** | **Pusat Log Aktivitas Pengguna & Audit Trail Terpadu** | `ActivityLogger`, `AuditLogController`, `LogSuccessfulLogin`, `LogSuccessfulLogout`, dan `tests/Unit/ActivityLoggerTest.php`. | Seluruh peristiwa operasional penting (Login/Logout, Pembuatan & Approval WRI, Penugasan Operator, Pengerjaan Mesin, Pelaporan Defect/Reject, Material Handling, Mutasi Stok Gudang, Master Komponen/CAD, dan Cetak Label QR) wajib direkam secara otomatis dengan deskripsi naratif berbahasa Indonesia yang jelas, nama pelaku, departemen, dan IP address. Dapat diakses via `/activities` dan `/admin/audit-logs` dengan 4 kartu KPI interaktif, filter multi-kriteria, dan modal detail JSON diff. |
| **BR-17** | **Studio Pembuatan Work Request Terintegrasi (2-Column Studio Layout, Sistem Keranjang, Multi-Routing, Pendaftaran Part Non-Master & Modal Interaktif)** | `WorkRequestController::create()`, `WorkRequestController::bulkStore()`, `resources/views/work_requests/create.blade.php`, `WorkRequestBulkStoreTest.php`, dan `WorkRequestCreateCartTest.php`. | Modul pembuatan pesanan fabrikasi (`/work-requests/create`) mengadopsi tata letak **2-Column Studio Layout**: Sisi kiri (60%) memuat Form Builder (metadata strip, dock pencarian terpadu ber-scanner QR kamera & tombol part baru, drawer pendaftaran komponen non-master, kuantitas dengan lencana satuan docked, rute mesin fleksibel, dan tombol `Tambah ke List`), sementara sisi kanan (40% sticky) memuat `Daftar Item Siap Kirim` (*Live Cart*) dengan kartu ringkasan part, tombol hapus halus, total pesanan, dan tombol hijau `Kirim Work Request`. Seluruh dialog konfirmasi dan pesan peringatan menggunakan modal interaktif kustom berbasis Alpine.js dengan zero native browser dialog. Mendukung multi-routing berurutan (misal `Dept Laser Cutting -> Dept M1`) dan transaksi atomik database aman. |
| **BR-18** | **Prinsip Satu Pintu Master Komponen & Isolasi Mutlak Part Ad-Hoc WR** | Kolom `components.source` (`'master'` vs `'wr_adhoc'`), scope `masterCatalog()`, `ComponentController::index()`, `ComponentController::quickStore()`, `DashboardController`. | **Katalog Master Komponen murni satu pintu:** Seluruh penambahan data ke katalog Master Komponen mutlak harus melalui menu Master Komponen resmi oleh Engineering/Admin Gudang. Komponen yang didaftarkan melalui form Work Request (`quickStore`) secara otomatis berstatus `wr_adhoc` ("buat lewat aja untuk kebutuhan pengerjaan saat itu") dan **100% terisolasi/disembunyikan dari modul Master Komponen, Safety Stock Alert, dan KPI Dashboard**, sehingga katalog master resmi HPK selalu steril dan bebas dari part coba-coba atau part non-standar. |

---

## 4. Siklus Hidup Status Tiket (*Ticket Status Lifecycle*)

### A. Status Persetujuan (Approval)
1. **Menunggu:** Status awal saat operator mengajukan tiket. Verifikator Ka. Pengaju disajikan 2 tombol aksi langsung (`[✓ Setujui]` dan `[⊘ Tolak]`).
2. **Diterima:** 
   - **Pada Sts Pengaju:** Pengajuan disahkan dan otomatis diteruskan ke antrian departemen penerima. **Selama Ka. Penerima belum melakukan verifikasi**, tombol `[⊘]` (Ubah ke Tolak) tetap tersedia di samping badge `Diterima` (maupun tombol `Ubah ke Tolak` di halaman detail) agar Ka. Pengaju bebas mengubah pilihannya dalam 1 klik tanpa form alasan.
   - **Pada Sts Penerima:** Memilih opsi *Tugaskan* langsung membuka modal penugasan operator mesin pelaksana (`assign_operator_modal`) secara instan. Begitu Ka. Penerima menyetujui dan menugaskan operator, akses ubah approval Ka. Pengaju **otomatis ditutup permanen**.
3. **Ditolak:**
   - **Oleh Ka. Pengaju:** Pengajuan dibatalkan (`status = 'cancelled'`, `is_final = true`, langkah `skipped`, otomatis hilang dari antrean penerima). **Selama Ka. Penerima belum pernah memverifikasi tiket ini**, tombol `[✓]` (Ubah ke Setujui) tetap tersedia di samping badge `Ditolak` sehingga Ka. Pengaju dapat mengaktifkan kembali tiket tersebut kapan saja dalam 1 klik (seluruh transisi otomatis tercatat di `WorkRequestLog` & `ActivityLogger`).
   - **Oleh Ka. Penerima:** Verifikator penerima diarahkan ke modal konfirmasi penolakan tiket dengan isian alasan wajib. Penolakan Ka. Penerima bersifat **permanen (`is_final = true`)** dan **langsung mengunci permanen** akses ubah approval Ka. Pengaju.
4. **Visualisasi Tracking Modal:** Log otorisasi verifikator diletakkan transparan pada kartu *Dual Verifikator* di bagian atas modal detail. Timeline tahapan fisik stasiun mesin dimulai murni dari status **MASUK (In)** dengan urutan kronologis alami (atas ke bawah).
5. **Pemisahan Logistik MH vs Gudang:** Log transit kurir Material Handling (*Menuju Pengaju*) ditandai dengan balok warna Biru dan ikon kurir (`fa-truck-ramp-box`), sedangkan penerimaan fisik di rak gudang (*Sudah Diambil*) ditandai dengan balok warna Hijau dan ikon gudang (`fa-warehouse`).
6. **QR Code Interaktif:** Gambar QR Code tiket pada modal detail dapat diklik untuk membuka modal zoom resolusi tinggi guna mempermudah pemindaian via smartphone atau barcode gun. Strip kuota pesanan menggunakan teks hitam bersih dengan hanya kuota cacat (*Defect*) yang berwarna merah mencolok.

### B. Status Operasional Mesin Center
1. **Dalam antrian:** Tiket telah tiba di stasiun mesin tujuan dan siap dieksekusi.
2. **Proses (In):** Operator mesin telah mengambil tiket dan material sedang diproses di mesin.
3. **Proses (Out):** Pengerjaan mesin telah selesai. Barang diletakkan di *staging out* stasiun kerja menunggu kurir Material Handling.
4. **Parsial > Proses (Out):** Sebagian kuantitas selesai diproses di mesin dan siap dijemput sebagian oleh kurir MH.

### C. Status Logistik Material Handling & Serah Terima
1. **MH Pickup (Antar-Mesin):** Kurir logistik Material Handling telah memindai QR code tiket dan menjemput fisik barang dari stasiun mesin sebelumnya untuk diantar ke stasiun mesin berikutnya (`Diantar MH ke {Dept Tujuan}` sampai departemen tujuan memproses `(In)`). Otorisasi eksekusi tahapan ke-2 dst secara ketat dikunci hanya untuk departemen tahapan aktif tersebut.
2. **Siap Diambil:** Barang telah tiba di area serah terima / gudang tujuan.
3. **Menuju Pengaju:** Kurir sedang dalam perjalanan mengantarkan barang ke departemen pemohon.
4. **Sudah Diambil (Parsial):** Serah terima batch cicilan divalidasi oleh gudang. Kuantitas fisik batch masuk stok gudang, sementara tiket tetap terbuka aktif (`is_final = false`). Sistem antrean WRI secara presisi memeriksa ketersediaan saldo fisik riil di lantai pabrik: jika sisa barang masih dikerjakan di stasiun mesin (`hasPhysicalWaitingPickup() = false` dan `inTransitQty = 0`), status tiket pengaju menampilkan **`Proses Line Dept {Mesin}`** (gear berputar). Lencana **`Menunggu Diambil MH`** dan tombol **`[Buka Menu MH]`** HANYA tampil jika stasiun mesin telah menyelesaikan pengerjaan dan barang fisik telah berada di palet tunggu penjemputan MH (`hasPhysicalWaitingPickup() = true`). Pedoman rinci mengacu pada [docs/ATURAN_STATUS_DAN_ALUR_PARSIAL_WR.md](ATURAN_STATUS_DAN_ALUR_PARSIAL_WR.md).
5. **Sudah Diambil (Final):** Serah terima fisik telah tuntas 100% divalidasi oleh pemohon/gudang. Memicu eksekusi penambahan stok otomatis (BR-08) dan tiket resmi ditutup (*Closed*, `is_final = true`).

### D. Pengelompokan 5 Tab Antrean Operasional WRI (Unified Control Bar Mutually Exclusive)
Untuk mempercepat navigasi operator dan supervisor di lapangan tanpa redundansi, antrean WRI dikelompokkan secara terpartisi ketat (*mutually exclusive*) menjadi 5 kategori status operasional (+ Semua):
1. **Semua:** Menampilkan seluruh tiket pada lingkup departemen user tanpa filter status.
2. **Perlu Verifikasi:** Tiket aktif yang sah membutuhkan persetujuan (`approval_pengaju = 'Menunggu'` atau `approval_pengaju = 'Diterima'` dengan `approval_penerima = 'Menunggu'`). Tiket yang ditolak mutlak tidak masuk ke tab ini.
3. **Sedang Proses:** Tiket yang telah disetujui penuh oleh kedua belah pihak dan berada dalam siklus pengerjaan pabrik: antrian mesin (`Dalam antrian`, `submitted`), pengerjaan aktif mesin (`Proses: ... (In/Out)`), penjemputan logistik kurir antar-mesin (`MH Pickup: ...`), atau pengerjaan cicilan bertahap (`Parsial`).
4. **Siap Diambil:** Tiket yang pengerjaan mesinnya tuntas dan menunggu penjemputan kurir MH (`Siap Diambil`) atau sedang dalam perjalanan kurir menuju pengaju/gudang (`Menuju Pengaju`).
5. **Selesai:** Tiket yang kuotanya telah tuntas 100% diterima fisik di rak tujuan gudang/pengaju (`Sudah Diambil`, `is_final = true`).
6. **Ditolak / Batal:** Tiket yang ditolak oleh Kepala Bagian Pengaju, ditolak oleh Kepala Bagian Penerima, atau dibatalkan sistem (`approval_pengaju = 'Ditolak'`, `approval_penerima = 'Ditolak'`, atau `status = 'cancelled'`).

> [!IMPORTANT]
> **Aturan Baku Hierarki Approval & Penolakan Tiket (WRI Governance):**
> 1. **Fleksibilitas 2 Tombol Bolak-Balik Ka. Pengaju (Pra-Verifikasi Penerima):** Selama Kepala Bagian Penerima belum melakukan verifikasi (`approval_penerima === 'Menunggu'` pada tiket aktif, atau penolakan berasal dari sisi Pengaju tanpa verifikasi/operator/produksi), Ka. Pengaju dapat mengubah pilihannya bolak-balik (`Setujui` ↔ `Tolak`) secara langsung via endpoint `PUT /work-requests/{workRequest}/approval-pengaju` dengan *pessimistic lock* (`lockForUpdate()`) dan pencatatan audit otomatis.
> 2. **Penguncian Mutlak Pasca-Verifikasi Penerima (`hasPenerimaVerified()`):** Begitu Kepala Bagian Penerima memverifikasi tiket — baik menyetujui & menugaskan operator maupun menolak (`Ditolak Ka. Penerima`) — tombol ubah approval Ka. Pengaju otomatis dihilangkan dari UI dan diblokir secara ketat oleh backend.
> 3. **Dampak Penolakan Ka. Pengaju:** Saat `approval_pengaju = 'Ditolak'`, tiket berstatus `cancelled`, `is_final = true`, langkah diset `skipped`, tidak diteruskan ke stasiun mesin penerima (BR-06), dan kolom status penerima menampilkan `Batal`. Apabila dibuka kembali menjadi `Diterima` oleh Ka. Pengaju sebelum verifikasi penerima, status dipulihkan ke `Dalam antrian`, `is_final = false`, langkah `skipped` dikembalikan ke `pending`, dan tiket tampil kembali di antrean penerima.

---

## 5. Matriks Hak Akses & Pembagian Peran (RBAC)

Berdasarkan Spatie Permission dan konfigurasi antarmuka dinamis:

| Peran Pengguna | Akses Menu Beranda | Hak Otoritas Operasional | Presets Default Akun |
|:---|:---|:---|:---|
| **Admin Gudang** | Seluruh Modul (Gudang & Lokasi Rak, Master Komponen, Transaksi, ECR, Disposal, Cycle Count, WRI, MH, User Management) | Akses global penuh untuk memantau, mencetak massal, dan mengelola seluruh tiket antar departemen. | Hak Akses Lengkap |
| **Operator Mesin Center** (Laser, M1, UNP, CNC, dll) | **Khusus Modul Work Request** (Modul lain disembunyikan otomatis) | Mengajukan WR, memproses status mesin (`Dalam antrian`, `Proses (In)`, `Proses (Out)`), cetak form WR stasiunnya. | `work-request.view`, `work-request.process`, `work-request.print` |
| **Petugas Material Handling (MH)** | **Khusus Modul Material Handling** (Modul lain disembunyikan otomatis) | Membuka MH Command Center, scan QR kamera, update status penjemputan (`MH Pickup`), transit, dan serah terima (`Sudah Diambil`). | `material-handling.view`, `material-handling.manage`, `material-handling.process` |
| **Kepala Departemen / Supervisor** | Work Request, Peringatan Keterlambatan, Laporan, ECR (Pengajuan & Approval), Disposal Approval | Otorisasi persetujuan pengajuan bawahan (*Approval Pengaju/Penerima*), pengajuan & persetujuan ECR, pengawasan keterlambatan pengerjaan > 3 hari. | `work-request.approve`, `ecr.view`, `ecr.create`, `ecr.approve`, dll |
| **Staff & Operator Gudang** | Master Komponen, Transaksi, Lokasi Rak, Label QR, Cycle Count, ECR, Work Request | Operasional gudang harian. Pengajuan ECR default untuk Staff & Operator Gudang; Persetujuan ECR (`ecr.approve`) default untuk Staff Gudang, Supervisor, & Admin (dan fleksibel diatur per akun di Manajemen User). Tidak ada tahap QC pada alur ECR. | Staff Gudang: `ecr.view`, `ecr.create`, `ecr.approve`; Operator Gudang: `ecr.view`, `ecr.create` |
| **Engineering (Staff & Kepala)** | Master Komponen (View), ECR, Generator Komponen (Demo) | **Staff Engineering** bertugas cross-check ERP, edit kode/nama final, upload Foto/CAD, & eliminasi duplikat melalui Pop-up Verifikasi saat giliran tahap `submitted`; **Kepala Engineering** bertugas approval / penolakan batch Generator Komponen (Pop-up Approval saat tahap `pending_head_approval`) & ECR. Di luar gilirannya, pengguna hanya melihat status progres & Pop-up Detail pemantauan. | Staff Engineering: `generator-komponen.view`, `generator-komponen.verify`, `ecr.view`, `ecr.create`; Kepala Engineering: `generator-komponen.view`, `generator-komponen.approve`, `ecr.view`, `ecr.create`, `ecr.approve` |

---

## 6. Prosedur Verifikasi Kuantitas Fisik & Penanganan Defect di 3 Titik Serah Terima

Untuk memastikan transparansi dan integritas fisik komponen yang berpindah antar divisi, sistem menerapkan **Verifikasi Kuantitas Tiga Titik (*Three-Point Handover Verification*)** dan pemotongan kuota defect matematis:

```
+--------------------------------------------------------------------------------------------------------------------------+
|                                        TITIK 1: OUTPUT STASIUN MESIN                                                     |
|  - Operator mesin menginput unit bagus yang selesai dikerjakan (`process_qty`).                                          |
|  - Jika ada komponen cacat pengerjaan, operator mencatat `defect_qty` & alasannya.                                       |
|  - Dampak Kuota: Kuota order tiket dipotong sebesar defect (`quantity_requested = initial - defect`).                    |
|  - Saldo Mesin: `saldoOut = max(0, totalIn - totalOut - stepDefects)`. Tidak ada sisa kuota hantu.                       |
+--------------------------------------------------------------------------------------------------------------------------+
                                                             |
                                                             v
+--------------------------------------------------------------------------------------------------------------------------+
|                                   TITIK 2: PENJEMPUTAN MATERIAL HANDLING (MH PICKUP)                                     |
|  - Kurir MH wajib menghitung fisik barang yang ada di staging mesin dan menginput kuantitas yang diambil.               |
|  - Jika ditemukan selisih (misal mesin lapor 20 tapi MH hanya mendapati 19), 1 unit dicatat sebagai Defect/Hilang.       |
|  - Dampak Kuota: Kuota order langsung dikurangi 1 pcs, tercatat di audit log dengan identitas kurir MH, tanggal, & jam.  |
|  - Batch Transit: Kuantitas yang dibawa oleh MH (`current_batch_qty`) terkunci tepat sebesar 19 pcs.                     |
+--------------------------------------------------------------------------------------------------------------------------+
                                                             |
                                                             v
+--------------------------------------------------------------------------------------------------------------------------+
|                                    TITIK 3: PENERIMAAN FISIK DI GUDANG (SUDAH DIAMBIL)                                   |
|  - Staf gudang menghitung fisik barang yang tiba dari kurir MH sebelum dimasukkan ke rak tujuan.                        |
|  - Jika ada barang rusak akibat pengangkutan/transit, staf gudang mencatat `defect_qty` & alasan kerusakannya.          |
|  - Dampak Stok Fisik: HANYA kuantitas unit bagus yang ditambahkan ke saldo rak gudang (`stock_balances`).               |
|  - Transaksi Inbound: Diterbitkan resmi pada tabel `transactions` sebesar unit bagus yang diterima fisik.                |
|  - Penutupan Tiket: Jika `quantity_received >= quantity_requested`, status tiket resmi ditutup (`is_final = true`).     |
+--------------------------------------------------------------------------------------------------------------------------+
```

### Formula Perhitungan Kuota Matematis:
1. **Kuantitas Permintaan Awal:**  
   $$\text{Order Awal} = \text{Target Aktif} + \text{Akumulasi Defect}$$
2. **Koreksi Kuota Aktif:**  
   $$\text{Target Aktif} = \text{Order Awal} - \text{Akumulasi Defect}$$
3. **Pencegahan Over-Processing (Batas Atas):**  
   $$\text{Unit Bagus Diproses} + \text{Defect Dilaporkan} \le \text{Saldo Tersedia dari Tahap Sebelumnya}$$
4. **Audit Trail Defect:**  
   Setiap pencatatan defect mencatat secara permanen: **Nama Operator & Departemen**, **Tanggal dan Jam (DD/MM/YYYY HH:mm)**, **Titik Terjadinya Masalah**, dan **Alasan Defect**.

---

## 5. Tata Letak Tabel Antrean WRI Desktop (9 Kolom Standar Industri)

Tabel antrean WRI pada desktop dirancang dengan struktur 9 kolom presisi untuk visibilitas maksimal:
1. **No WR / Status:** Tautan nomor tiket WRI (klik membuka detail lengkap) + tombol aksi eksekusi status (aktif jika user berwenang) atau lencana status informatif.
2. **Tanggal:** Tanggal dan jam tiket WRI diajukan (`DD MMM YYYY, HH:mm WIB`).
3. **Komponen:** Nama komponen tebal beserta nomor kode part number.
4. **Sts Pengaju:** Status persetujuan pengaju (`Diterima`, `Menunggu`, `Ditolak`) dengan tombol cepat persetujuan untuk Ka. Pengaju/SPV.
5. **Sts Penerima:** Status persetujuan penerima (`Belum Verifikasi`, `Diterima`) dengan tombol penugasan operator bagi Ka. Penerima.
6. **Foto:** Tombol kapsul `[Lihat]` yang memicu modal pop-up foto part beresolusi penuh.
7. **Routing / Dimensi / Qty:** Menampilkan departemen tujuan penerima, dimensi spesifikasi part, serta kuantitas order (beserta kuota defect jika ada).
8. **Deskripsi:** Catatan order pengajuan (`notes`) dan referensi SPK.
9. **Pengaju / Penerima:** Menampilkan departemen pemohon, departemen pelaksana, dan nama operator yang ditugaskan.
*(Catatan: Kolom lama Target Slot Gudang dan Lokasi Gambar ditiadakan dari tabel utama demi kerapian alur kerja).*

---

## 6. Antarmuka Pop-Up Detail Tracking Tiket WRI (Dual Verification & Defect Box)

Pop-up modal detail tiket (`detail_modal.blade.php`) menyajikan visualisasi hierarkis proses pengerjaan:
1. **Hero Status Header:** Ikon melingkar besar (Kuning Jam: `Belum Verifikasi`, Hijau Centang: `Siap Diambil`, Emerald Centang Ganda: `Sudah Diambil`, Biru Gear: `Sedang Diproses`).
2. **Kartu QR & Identitas Tiket:** Menampilkan kode QR pemindai fisik, nomor WRI tebal, nama komponen, dan part number.
3. **Dual Verification Card:** Menampilkan identitas otorisasi ganda secara transparan:
   - **Verifikator Pengaju:** Ka. Pengaju / SPV, waktu otorisasi, status persetujuan.
   - **Verifikator Penerima:** Ka. Penerima, waktu verifikasi, dan nama operator pelaksana yang ditugaskan.
4. **Strip Kuota Order & Defect Transparan:** Menampilkan Order Awal, Potongan Defect, Target Aktif, dan Total Diterima Gudang.
5. **Tracking Proses (Station Event Boxes):**
   - **Biru (MASUK):** Kuantitas masuk stasiun pengerjaan & waktu.
   - **Kuning (PARSIAL):** Kuantitas selesai bertahap/cicilan.
   - **Merah (DEFECT):** Kuantitas rusak/hilang, nama operator, dan alasan kerusakan (kuota otomatis berkurang).
   - **Hijau (SELESAI FINAL):** Kuantitas tuntas pengerjaan stasiun.
   - **Node Pengiriman Gudang:** Konfirmasi fisik barang diterima di rak gudang.
6. **Penyelarasan Alur Pembuatan Tiket:** Pembuatan tiket WRI baru tidak lagi me-redirect ke halaman penuh terpisah, melainkan langsung kembali ke antrean utama dengan modal detail otomatis terbuka.

---

## 7. Antarmuka Pop-Up Quantity (Input Qty & Defect Minimalis)

Pop-up modal input kuantitas pengerjaan dan serah terima (`process_modal.blade.php` dan `show.blade.php`) mengadopsi prinsip desain bersih (*clean industrial*), ergonomis, dan tidak bising (*non-cluttered*):
1. **Dimensi Kompak & Bebas Scroll (`max-w-md` ~420px):** Seluruh elemen aksi esensial muat dalam 1 layar tanpa mengharuskan operator/kurir menggulir layar (*scrolling*).
2. **Ikon Melingkar Berwarna Lembut (Soft Pastel Badge):** Mengindikasikan konteks proses (Teal untuk Mesin Masuk, Indigo untuk Mesin Keluar, Amber untuk MH Pickup/Antar, Emerald untuk Rak Gudang).
3. **Kartu Header Tiket Bersih:** Nomor tiket WRI dan Part Number disajikan secara leluasa tanpa penumpukan teks operator terpotong (`Op:...`), sehingga tampilan lebih rapi dan keterbacaan data maksimal.
4. **Workflow Transition Strip (Alur Pergerakan Tiket Visual):** Menggantikan breadcrumb teks datar dengan kontainer alur dinamis yang menampilkan status saat ini (pill netral kiri), indikator panah transisi sirkular, dan target langkah berikutnya dengan aksen warna tematik (pill kanan) agar arah pengerjaan langsung dipahami seketika tanpa distraksi warna berlebih.
5. **Hero Stepper Touch-Friendly:** Dilengkapi tombol minus `[-]`, input angka besar font mono tebal di tengah, tombol plus `[+]`, serta tombol cepat `[Semua / Max: X pcs]` untuk mengisi kuantitas penuh secara instan tanpa mengetik manual.
6. **Smart Defect Drawer (Opsional & Dapat Dilipat):** Tombol toggle `[+ Ada Defect / Rusak? (Opsional)]` menyembunyikan form defect jika tidak ada reject (90%+ kondisi normal). Jika dibuka, menyediakan input kuantitas defect dan alasan secara kompak dengan kalkulasi otomatis pemotongan kuota.
7. **Penguncian Tahap Mesin Masuk `(In)` & Popover Tooltip `(i)`:** Kuantitas otomatis terkunci penuh dengan lencana gembok. Paragraf penjelasan panjang dialihkan ke dalam tombol ikon info interaktif `(i)` dengan tooltip melayang (*hover & click popover*) di samping teks *Terkunci Penuh*, menjaga tinggi modal tetap ramping.
8. **Catatan Proses Minimalis:** Label catatan proses menggunakan tipografi tipis normal `Catatan (opsional)` dengan placeholder ringkas `Tambahkan catatan jika perlu...`.
9. **Logistics Route Strip pada Modal Verifikasi Ambil MH (`work_station_supplies/index.blade.php`):** Rute penjemputan komponen logistik (`Asal → Tujuan`) dipisahkan ke dalam kontainer alur tersendiri dengan penanda titik asal (`📍 Asal`), bulatan transisi kurir, dan target pengantaran (`🎯 Tujuan`) secara simetris, mengeliminasi masalah tumpang tindih teks rute dengan nomor tiket WRI.
10. **Pemisahan Peran Modal Detail & Aksi Cepat Terintegrasi (`detail_modal.blade.php`):** Modal Detail difokuskan murni sebagai pusat informasi & audit (*Read-Only & Tracking*). Form eksekusi langkah pengerjaan yang panjang dihapus dan digantikan oleh **Action Banner Kompak** (`Langkah Siap Dikerjakan`). Tombol pemicu pada banner tersebut (`openProcessFromDetail()`) secara otomatis menutup modal detail dan seketika membuka modal proses khusus (`process_modal`) dengan alur pengerjaan yang lengkap dan ergonomis.
11. **Integritas Fungsi & Zero Regression:** Seluruh parameter form (`action_type`, `target_status`, `work_request_id`, `process_qty`, `defect_qty`, `defect_reason`, `notes`), route aksi, dan validasi database tetap berjalan 100% identik tanpa perubahan logika backend.

---

## 8. Alur Pemilihan & Pendaftaran Komponen Baru pada Formulir Membuat WR

Formulir pengajuan pesanan pembuatan part (`/work-requests/create`) menerapkan alur pemilihan dan pendaftaran on-the-fly yang mulus:
1. **Searchable Combobox (Pencarian Cepat 627+ Komponen):**
   - Pengaju mengetik nama part atau kode part pada kolom input interaktif.
   - Panel hasil pencarian secara instan menyaring daftar katalog komponen karoseri, menampilkan foto thumbnail, kode part, nama, kategori, dimensi (P x L x T), dan saldo stok fisik gudang.
   - Memilih part langsung menampilkan kartu identitas visual dan mengisi rekomendasi stasiun mesin fabrikasi (*Smart Suggest Routing*) secara otomatis.
2. **Fallback Pendaftaran Part Non-Master On-The-Fly (Tombol Terintegrasi Amber):**
   - Apabila komponen yang ingin dibuatkan pesanan belum tercatat di katalog master, pengguna dapat langsung menekan tombol `[+ Part Belum Ada di Master]` yang terintegrasi di sisi kanan kolom input pencarian komponen (addon suffix button bernuansa amber).
   - Redaksi disesuaikan dari sebelumnya *"Daftarkan Part Baru"* menjadi *"Part Belum Ada di Master"* untuk menegaskan konteks bahwa fitur ini ditujukan untuk menerbitkan Work Request atas part yang belum terdaftar di master, bukan sekadar CRUD master komponen.
   - Apabila kata kunci yang diketik tidak ditemukan (*Zero Results*), sistem secara otomatis menampilkan kartu informasi ramah dengan tombol fallback `[+ Part Belum Ada di Master]`.
   - Nama part yang diketik otomatis diisikan (*pre-filled*) ke dalam form modal registrasi tanpa mengharuskan pengguna mengetik ulang.
   - Form modal menerapkan tipografi bersih dan santai (Sentence Case, `font-medium`, tanpa penumpukan bold kapital), input dimensi terpadu dengan micro-suffix satuan (`P (mm)`, `L (mm)`, `T (mm)`), kartu unggah foto part yang rapi, serta pilihan **Kategori Part (Opsional)** dengan default aman (*Subframe / Karoseri*).
   - **Isolasi Mutlak Non-Master (`source = 'wr_adhoc'`):** Penyimpanan via AJAX `/api/components/quick-store` mencatat komponen dengan penanda `source = 'wr_adhoc'` dan memilihnya pada formulir WR untuk keperluan pesanan saat itu saja ("buat lewat aja sesuai kebutuhan"). Part ini **100% TIDAK dimasukkan ke dalam katalog Master Komponen** guna menjaga integritas dan kebersihan master katalog resmi pabrik. Penambahan ke katalog master tetap mutlak satu pintu melalui menu Master Komponen.
3. **Standarisasi Zero-FOUC (Bebas Kedipan Modal):**
   - Seluruh modal dilindungi oleh deklarasi CSS global `[x-cloak] { display: none !important; }` dan inline style `style="display: none;"` untuk menjamin tidak ada modal yang muncul sekilas saat halaman pertama kali dibuka.
4. **Desain Formulir Kompak & Sejajar (Side-by-Side Kuantitas & Prioritas):**
   - Formulir pengajuan WR beralih ke struktur kartu tunggal putih yang bersih (*Single Unified Card*) dengan border halus `border-slate-200/80` dan tipografi Sentence Case yang proporsional.
   - **Pemangkasan Ketinggian Form (Zero Clutter):** Menghilangkan tombol terpisah di header Bagian 1, menghemat ruang vertikal secara drastis.
   - **Tombol Addon Terintegrasi:** Tombol `[+ Part Belum Ada di Master]` disatukan langsung ke dalam kolom pencarian komponen (`flex items-stretch`) berkonsep mirip addon satuan `PCS`, memberikan estetika rapi dan hemat ruang.
   - **Side-by-Side Kuantitas & Prioritas:** Kolom `Jumlah Permintaan` (`col-span-5`) dan `Tingkat Prioritas` (`col-span-7`) disusun sejajar berdampingan dalam satu baris (grid 12 kolom) baik di mode desktop maupun mobile, mengoptimalkan tata letak tanpa memakan ruang vertikal bertumpuk.
   - Sub-header identitas pemohon (*Applicant Bar*) berformat bar horizontal ringkas abu-abu lembut (`bg-slate-50/70 border border-slate-100 rounded-xl`), menampilkan nama pemohon, shift kerja, dan waktu sistem secara rapi tanpa memakan ruang vertikal berlebih.
   - **Pita Alur Horizontal Profesional (Clean Stepper Ribbon):** Menyajikan visual alur pengerjaan stasiun fabrikasi dan logistik Material Handling dalam bentuk pita horizontal yang ringkas (~38px), rapi, dan formal tanpa emoji (`[ 1 Laser Cutting ] ➔ [ MH Transfer ] ➔ [ 2 Bending ] ➔ [ MH Antar ] ➔ [ Gudang (Selesai) ]`).
   - **Baris Tahapan Ultra-Compact Simetris (Zero Overlap):** Setiap tahapan disusun dalam kontainer putih bersih berborder halus dengan penomoran badge formal `[1] Tahap 1`, tombol aksi `[ ✕ Hapus ]`, serta grid 12 kolom simetris (5 kolom dropdown stasiun mesin dan 7 kolom catatan pengerjaan) tanpa tumpang tindih margin negatif.
   - **Tombol Tambah Proses Standar:** Tombol `[ + Tambah Proses ]` diletakkan di header seksi kanan atas dengan estetika minimalis, memudahkan operator menambahkan tahapan baru secara tertib.
5. **Optimasi Performa Loading Formulir (Zero Latency, Anti-Timeout & Payload 60% Ramping):**
   - **On-Demand Photo Streaming (Zero SSR Disk/SMB I/O):** Pemanggilan URL foto komponen `$c->image_url` pada seluruh daftar master part menghasilkan rute streaming asinkron `route('components.photo-stream', ['component' => $c->id, 'v' => updated_at])` tanpa menyentuh sistem berkas/NAS saat halaman dirender, dipadukan dengan `withSum` stok pada query `WorkRequestController::create()` serta *circuit breaker* SMB pada `ComponentPhotoStorageService`. Ini mengeliminasi risiko timeout SMB 60 detik secara permanen saat membuka form WR.
   - **In-Memory Eager Loading Stock:** Pengecekan saldo stok pada `Component::getTotalStockAttribute()` dioptimalkan dengan memeriksa apakah relasi `stockBalances` telah di-eager-load. Jika sudah, kalkulasi dilakukan langsung pada memori koleksi (`$this->stockBalances->sum('quantity')`), menghilangkan 627+ query SQL redundan (N+1 query problem).
   - **Eliminasi 627 Tag Option Tersembunyi:** Mengganti elemen `<select class="hidden">` yang memuat 627 `<option>` dengan 13 atribut `data-*` panjang menjadi satu tag input tersembunyi murni `<input type="hidden" name="component_id">`, memangkas ukuran payload HTML mentah dari **1.074 KB menjadi 437 KB** (pemangkasan > 60%) dan memangkas waktu render hingga 50%, sehingga formulir terbuka secara instan.
6. **Sistem Keranjang Pemesanan WRI Massal Safety Stock (*Multi-Select Cart Workflow & Kartu Order*):**
   - Pada halaman **Safety Stock Alert** (`/work-requests/safety-stock`), sistem hanya menampilkan komponen katalog master aktif (`source = 'master'`) yang memiliki ambang batas minimum (`minimum_stock > 0`) dan stok fisiknya **strictly di bawah batas minimum** (`total_stock < minimum_stock`, selaras 100% dengan rumus `Saldo < Saldo Minimum` sistem lama sehingga stok yang pas sama dengan minimum dianggap masih aman).
   - Staf gudang dapat memilih lebih dari satu komponen defisit sekaligus melalui checkbox baris tabel desktop, master checkbox (*Pilih Semua*), maupun kartu mobile, atau dengan mengklik tombol `[+ Pesan WRI]`.
   - **Floating Action Bar Melayang:** Saat ada komponen yang dipilih, muncul bar aksi melayang di bagian bawah layar yang merangkum jumlah part terpilih serta tombol `[ Atur Kartu Order ]`.
   - **Modal Kartu Order Komprehensif:**
     - Menampilkan kartu order tersendiri untuk setiap part defisit.
     - **Jumlah Permintaan (Qty):** Nilai awal otomatis diisi sebesar **nilai defisit riil** (misal defisit -7.936, langsung otomatis terisi `7936 PCS`, fleksibel untuk diedit).
     - **Stasiun Mesin Tujuan:** Dropdown pilihan stasiun mesin fabrikasi dengan default cerdas (*Smart Suggest Routing* berdasarkan nama part).
     - **Tingkat Prioritas:** Pilihan *Normal (Produksi)*, *Tinggi (High Priority)*, atau *URGENT (Line Stop)*.
     - **Keterangan:** Kolom catatan pengerjaan khusus per part (opsional).
     - **Tanggal Otomatis:** Kolom tanggal disembunyikan dari antarmuka karena penanggalan tiket diisi otomatis oleh waktu sistem.
   - **Penerbitan Sekaligus (`/work-requests/bulk-store`):** Menerbitkan tiket Work Request untuk seluruh item keranjang dalam satu `DB::transaction` atomik dengan nomor urut WRI yang sekuensial dan pencatatan log audit otomatis.

---

## 9. Standar Navigasi Kembali (Universal Back Navigation) & Tombol Refresh Antrean

Untuk menjamin kelancaran navigasi operator dan mencegah kebingungan pengguna di lantai produksi:
1. **Tombol Kembali Prominen pada Seluruh Menu Utama (Index Views) Menuju Beranda:**
   - Seluruh halaman menu utama (*Index Views*: Work Request, Material Handling Center, Master Komponen, Transaksi Gudang, Gudang & Lokasi Rak, ECR, Disposal, Stok Opname, dan Cetak Label QR) dilengkapi tombol navigasi `[ < Kembali ]` di sisi kiri judul menu yang langsung mengarahkan pengguna kembali ke **Beranda Utama (`/dashboard`)** dalam 1-klik, mengeliminasi kebutuhan mencari tombol logo atau menu sidebar samping.
2. **Navigasi Hierarkis Dua Tingkat Panel Admin (Pusat Kendali Administrator):**
   - Seluruh submenu di dalam area Administrator (`admin/users`, `admin/roles`, `admin/component-categories`, `admin/uoms`, `admin/locations-master`, `admin/departments`, `admin/generator-komponen`, `admin/settings`, `admin/operational-settings`, dan `admin/audit-logs`) mengarahkan tombol `[ < Kembali ]` secara hierarkis ke **Pusat Kendali Administrator (`/admin/dashboard`)**, bukan langsung melompat keluar ke beranda gudang.
   - Halaman **Pusat Kendali Administrator (`/admin/dashboard`)** menyematkan tombol khusus `[ < Kembali ke WMS ]` menuju `route('dashboard')` untuk kembali ke sistem logistik pergudangan utama.
   - Halaman Audit Log (`audit_logs/index.blade.php`) beroperasi secara adaptif: mengarahkan kembali ke `route('admin.dashboard')` bila diakses dari admin panel, atau ke `route('dashboard')` bila diakses dari navbar atas `/activities`.
3. **Tombol Kembali Prominen pada Seluruh Sub-View Jendela:**
   - Seluruh halaman input dan detail (*create, edit, show*) di modul Work Request, Master Komponen, Transaksi, ECR, Disposal, dan Cycle Count dilengkapi tombol navigasi `[ < Kembali ]` berbasis border fisik (`border-slate-300`), latar belakang putih kontras, ikon panah `fa-arrow-left`, dan teks tebal yang mengarahkan kembali ke indeks modul induk masing-masing.
4. **Standarisasi Tombol Batal & Tutup pada Seluruh Pop-up Modal Dialog:**
   - Bagian header modal detail WRI dilengkapi tombol navigasi `[ < Kembali ]` di samping tombol silang `(X)`.
   - Tombol penutup pada sticky footer modal detail diperjelas menjadi `[ < Kembali / Tutup ]`.
   - Modal proses kuantitas, penugasan operator, pembatalan/penolakan tiket, pembesar QR, dan pratinjau foto part distandarisasi dengan tombol pembatalan eksplisit `[ < Kembali / Batal ]` atau `[ < Kembali / Tutup ]`.
5. **Tombol Refresh 1-Klik Antrean WRI & Stasiun Mesin:**
   - Header antrean [work_requests/index.blade.php](file:///C:/xampp/htdocs/hpk-gudang-inhouse/resources/views/work_requests/index.blade.php) dan antrean Material Handling / Mesin [work_station_supplies/index.blade.php](file:///C:/xampp/htdocs/hpk-gudang-inhouse/resources/views/work_station_supplies/index.blade.php) menyediakan tombol **Refresh** 1-klik (`fa-solid fa-arrows-rotate`).
   - Tombol ini menjalankan penyegaran instan (`window.location.reload()`) yang mempertahankan filter status tab dan pencarian aktif secara aman tanpa mengharuskan pengguna menekan F5 browser.

---

## 10. Optimasi Responsivitas Antarmuka (Instant Click & Zero-Ghost-Click Protection)

Untuk menjamin setiap klik tombol, dropdown, atau tautan langsung merespon seketika tanpa fenomena *double-click* atau *unresponsive refresh*:
1. **Pembersihan File Hot Module Replacement (`public/hot`):**
   - File `public/hot` dinonaktifkan sehingga peramban berjalan 100% pada aset statis terkompilasi (`public/build/`).
   - Mencegah server dev WebSocket port 5173 memicu `window.location.reload()` otomatis secara tiba-tiba di tengah aktivitas klik pengguna.
2. **Pencegahan Race-Condition Navigasi Dropdown:**
   - Komponen dropdown navigasi atas dioptimasi agar event klik tautan (`<a>`) dieksekusi tuntas oleh peramban tanpa terbatalkan di tengah jalan oleh Alpine.js *DOM unmounting*.
3. **Penonaktifan Seketika Pointer Events pada Backdrop Transisi Modal:**
   - Seluruh modal dialog dan drawer menu samping dipasangi kelas dinamis `:class="{ 'pointer-events-none': !isOpen }"`.
   - Menjamin bahwa saat modal sedang dalam animasi memudar (fade-out 200–300 ms), lapisan transparan tidak menelan klik pengguna berikutnya.
4. **Indikator Visual & Proteksi Double Submission pada Dropdown WRI:**
   - Aksi pemilihan persetujuan pada tiket WRI langsung menampilkan status visual loading (`Memproses...` disertai animasi spinner) dan mengunci input untuk mencegah double klik selama proses pengiriman form ke server.

---

## 11. Prosedur & Tata Kelola Impor Massal Master Komponen Karoseri (Bulk Excel Import)

Untuk mengakomodasi kebutuhan penginputan data master komponen karoseri dalam jumlah banyak dan mendesak (*urgent batch input*):

1. **Format Resmi Template Excel 2-Sheet:**
   - Pengguna mengunduh berkas template resmi melalui tombol `[ Download Template Excel ]` pada modal impor di halaman `/components`.
   - **Sheet 1 (`INPUT DATA KOMPONEN`):** Formulir pengisian data komponen berheader Dark Navy HPK (`#0A2342`) dengan 3 baris sampel pengisian riil.
   - **Sheet 2 (`PEDOMAN & REFERENSI DROPDOWN`):** Kamus referensi master data terkini:
     - Tabel Kategori Resmi (subframe, assy, accessories, pto, potong_chassis, spo).
     - Tabel Satuan Resmi (PCS, SET, BATANG, LEMBAR, KG, LITER, BOX, METER).
     - Tabel Kode Rak Fisik Aktif Gudang (sinkron langsung dari database `locations`).
     - Panduan Kolom Wajib (*Mandatory*) vs Kolom Opsional (*Optional*).

2. **Fleksibilitas Kolom & Nilai Bawaan (Default Values):**
   - **Kolom Wajib:** Hanya **Kode Komponen** (`part_number`) dan **Nama Komponen** (`name`).
   - **Kolom Opsional (Boleh Kosong):**
     - Kategori: jika kosong, tersimpan sebagai belum dikategorikan (`null`) dan otomatis masuk antrean filter *Perlu Kategori*.
     - Satuan (UoM): jika kosong, otomatis menggunakan default `PCS`.
     - Dimensi (P, L, T) & Spek: boleh dikosongkan.
     - Stok Minimum: jika kosong, default `0`.
     - Saldo Stok Awal: jika kosong, default `0`. Jika diisi > 0, otomatis mencatat mutasi stok awal.
     - Kode Rak: jika kosong, default ditempatkan pada area penampungan sementara (`Area Penampungan Awal / Belum Dialokasikan ke Rak`).

3. **Tata Kelola Foto & Gambar Teknik CAD Komponen (Pure Local On-Premise Storage):**
   Sistem menerapkan penyimpanan luring (*offline pure local mode*) terpusat pada direktori master server jaringan `Z:\08.Project\04. HPK Digitalisasi Program\04. Gudang-Komponen\Komonpen Gudang In House` (dengan fallback redundansi cadangan lokal di `D:\Ali Magang\KOMPONEN`) melalui layanan terpadu `ComponentPhotoStorageService` dengan variabel lingkungan `COMPONENT_EXTERNAL_PHOTO_DIR='Z:\08.Project\04. HPK Digitalisasi Program\04. Gudang-Komponen\Komonpen Gudang In House'` dan `COMPONENT_ENABLE_GDRIVE_FALLBACK=false`.

   Berikut adalah rincian perilaku sistem pada 3 skenario operasional:
   - **Skenario A: Tambah Baru / Edit Manual via Formulir Master Komponen atau Kamera Web:**
     - Operator/Engineering mengunggah berkas foto (`.jpg`, `.jpeg`, `.png`, `.webp`, `.svg`) atau dokumen cetak biru CAD (`.pdf`) hingga ukuran maksimal 15MB, atau mengambil snapshot kamera web.
     - Sistem membersihkan kode komponen via `sanitizePartNumber()` agar aman di tingkat filesystem OS Windows.
     - Berkas **otomatis dinamai ulang (*auto-rename*)** menjadi format standar: `[part_number].[ext]`.
     - Berkas **langsung disimpan ke folder fisik master `Z:\...\[part_number].[ext]`** dan dicerminkan (*mirrored*) ke `public/uploads/components/`.
     - Sistem melakukan *clean overwrite* (otomatis menghapus berkas lama jika terjadi pergantian format ekstensi pada part yang sama).
   - **Skenario B: Impor Massal Excel dengan Kolom Foto Diisi Tautan (Google Drive / URL Web):**
     - Pada baris Excel yang memiliki tautan di kolom L ("Foto Komponen"), sistem backend mengunduh berkas gambar/PDF asli melalui HTTP Client (otomatis mengonversi ID sharing Google Drive menjadi stream beresolusi tinggi `lh3.googleusercontent.com/d/{fileId}`).
     - Sistem **otomatis me-rename** berkas hasil unduhan menjadi format standar `[part_number].[ext]`.
     - Berkas **otomatis disimpan langsung ke folder master `Z:\...`** dan folder mirror webroot.
     - Kolom `image_path` di database diisi alamat relatif `uploads/components/[part_number].[ext]`.
   - **Skenario C: Impor Massal Excel dengan Kolom Foto Dikosongkan (Offline Drop-in / Auto-Detection):**
     - Kolom foto pada Excel sangat dianjurkan dikosongkan jika tim gudang/engineering sudah mengumpulkan foto/PDF komponen secara massal langsung di komputer server/lokal.
     - Sistem **tidak melakukan unduhan jaringan**, sehingga proses impor ratusan part selesai dalam hitungan detik.
     - **Deteksi Otomatis Fisik:** Sistem melalui accessor `Component::getLocalPhotoFilePathAttribute()` dan `ComponentPhotoStorageService::findLocalPhoto()` **secara otomatis mencocokkan kode part fisik di folder master drive Z:** (dengan fallback lokal `D:` jika Z: tidak terhubung). Selama file bernama `[part_number].[ext]` (misal `CBMP110004800602T.jpg`) ada di folder tersebut, sistem langsung menampilkan foto/PDF tersebut di web tanpa memerlukan link URL sama sekali di database!
     - Jika file fisik belum ditaruh di folder master, sistem menyajikan *Placeholder SVG Karoseri HPK* tanpa error dan tanpa menghubungi internet luar.

   ```mermaid
   flowchart TD
       Start([Aksi Penambahan / Pembaruan Komponen]) --> Choice{Metode Penginputan?}
       
       Choice -->|Formulir Input / Edit / Kamera| ManualUpload[Unggah File Gambar / Dokumen CAD PDF / Snap Kamera]
       ManualUpload --> CleanManual[Sanitize Kode Part: [part_number].[ext]]
       CleanManual --> SavePhysical[Tulis Berkas Fisik ke Drive Z: Master]
       SavePhysical --> MirrorPublic[Salin Mirror ke public/uploads/components/]
       
       Choice -->|Impor Massal Excel| CheckCol{Kolom L Tautan Foto Diisi?}
       CheckCol -->|Ya: Berisi Link GDrive / Web| DownloadHTTP[Backend Unduh Berkas via HTTP Stream]
       DownloadHTTP --> CleanExcel[Auto Rename: [part_number].[ext]]
       CleanExcel --> SavePhysical
       
       CheckCol -->|Tidak: Kolom L Dikosongkan| SkipDownload[Lewati Download Jaringan / Cepat]
       SkipDownload --> ScanDisk{Apakah Berkas [part_number].* Ada di Z: atau D:?}
       ScanDisk -->|Ada di Disk Master/Backup| LocalFound[Sistem Otomatis Deteksi & Tampilkan Berkas Fisik]
       ScanDisk -->|Belum Ada di Disk| FallbackSVG[Sistem Tampilkan Placeholder SVG Karoseri HPK]

       SavePhysical --> StreamingGW[Streaming Gateway HTTP /components/id/photo-stream via StreamedResponse]
       MirrorPublic --> StreamingGW
       LocalFound --> StreamingGW
       StreamingGW --> BrowserDisplay[Antarmuka Stasiun Mesin & Gudang: Interactive Lightbox / Native PDF Viewer 500%]
   ```

   - **Gateway Aliran Berkas HTTP Terisolasi (`/components/{component}/photo-stream`):**
     Karena standar keamanan browser melarang akses protokol file lokal (`file:///...`), controller menyajikan rute streaming terisolasi `ComponentController::photoStream()`. Sistem membaca file master fisik di server NAS `Z:\` (didukung fallback direct UNC `\\192.168.1.150\...` saat Drive primer tidak terjangkau, fallback lokal `D:\Ali Magang\KOMPONEN`, dan mount Linux `/mnt/nas-gudang/...` dengan *directory index cache* & *circuit breaker*) secara on-the-fly via `StreamedResponse`, menginjeksi header MIME dan cache revalidasi ringan (`public, max-age=300, must-revalidate` + `ETag` `304 Not Modified`), serta menyajikan dokumen PDF secara inline untuk penampil CAD modal interaktif di stasiun kerja mesin (*work center*). Berkas sumber data acuan resmi tersinkronisasi di folder `Z:\08.Project\04. HPK Digitalisasi Program\04. Gudang-Komponen\Komonpen Gudang In House\Data Acuan Resmi\Form Work Request - Data komponen.csv`.

4. **Alur Validasi 2 Tahap (Pre-Import Live Preview & Audit):**
   - **Langkah 1 (Upload, Batas Aman, & Opsi Duplikat):** Pengguna mengunggah file `.xlsx` atau `.csv` (maksimal **200 baris total** dan maksimal **30 tautan foto/GDrive** per sekali impor untuk mencegah *timeout*; baris tanpa link tetap dikenali oleh *Auto-Detection* NAS). Pengguna memilih kebijakan duplikat:
     - *Lewati Duplikat (Skip):* Mempertahankan data lama 100% jika kode part sudah terdaftar di database.
     - *Perbarui Duplikat (Update Custom):* Memperbarui kelompok data master yang dicentang (**Identitas & Spesifikasi**, **Rak & Batas Minimum**, serta **Foto Komponen** dengan mode *isi jika kosong* [default] atau *timpa foto lama*). **Jumlah stok fisik gudang (`StockBalance`) tidak pernah diubah** pada mode ini.
   - **Langkah 2 (Pratinjau Live):** Sistem menampilkan kartu ringkasan KPI (Total Baris, Komponen Baru, Duplikat Dilewati/Diupdate, Error) dan tabel baris lengkap dengan badge warna status. Baris error dapat ditinjau tanpa merusak baris valid lainnya.
   - **Langkah 3 (Eksekusi Atomik & Strict NAS Check):** Pengguna menekan tombol `[ Konfirmasi & Simpan ke Database ]`. Jika batch mengandung tautan foto yang perlu diunduh, sistem menjalankan **Pre-flight Check** koneksi & izin tulis NAS terlebih dahulu; bila NAS offline/gagal tulis di tengah batch, proses langsung dihentikan (*fail-fast*), transaksi DB di-`rollBack()`, file foto batch dihapus kembali, dan **Pop-up Peringatan Gagal** ditampilkan di UI agar data tidak tersimpan setengah-setengah.

---

## 12. Standar Operasional & Ergonomi Antarmuka Ponsel (Mobile Smartphone UX)

Untuk memastikan kelancaran operasional para operator mesin, kurir Material Handling, dan petugas gudang saat mengakses sistem menggunakan smartphone/tablet lapangan:

1. **Prinsip Bebas Tabrakan (Zero-Collision Layout):**
   - Seluruh baris judul dan tombol aksi header menggunakan pembungkus fleksibel (`flex-wrap gap-2 w-full sm:w-auto`), mencegah teks dan tombol saling mendesak atau meluap dari tepi layar.
   - Pada judul navbar atas, teks brand perusahaan dibatasi secara proporsional (`truncate max-w-[125px] sm:max-w-none`) agar tombol pintas scanner kamera dan avatar profil akun tetap memiliki ruang sentuh yang lega.

2. **Tata Letak Kartu Data & Tombol Aksi Simetris:**
   - Kartu katalog komponen pada tampilan ponsel menyematkan baris aksi 4-kolom berjarak seragam (`QR`, `Edit`, `Detail`, `Transaksi`), memberikan kemudahan pemilihan aksi tanpa risiko salah tekan (*misclick*).
   - Seluruh elemen sentuh memenuhi batas ergonomis minimal 42px – 44px (`touch-target`) yang nyaman untuk jempol tangan.

3. **Kemudahan Input Formulir Kompak & Tombol Aksi Penuh (Full-Width Submit):**
   - Formulir pembuatan pesanan produksi (`/work-requests/create`) menyatukan tombol penambahan part non-master langsung ke dalam kolom pencarian komponen (`[+ Part Belum Ada di Master]`) dan menyejajarkan input `Jumlah Permintaan` (`col-span-5`) serta `Tingkat Prioritas` (`col-span-7`) dalam satu baris berdampingan (side-by-side grid), menghemat ruang vertikal secara drastis pada layar ponsel dan tablet.
   - Tombol pengiriman formulir (*Kirim & Terbitkan WR*) diubah menjadi tombol berukuran penuh (*full-width*) di bagian bawah layar ponsel untuk memudahkan pengiriman pesanan dalam satu kali sentuhan.

4. **Navigasi & Tabel Lebar Geser Samping (Horizontal Swipe):**
   - Tabel pratinjau impor komponen (10 kolom) dan tabel data padat lainnya dilindungi batas lebar minimum (`min-w-[720px]`) disertai petunjuk gestur sentuh *"Geser tabel ke samping"*, menjamin tidak ada kolom atau badge status yang remuk atau terpotong pada layar ponsel.
   - Tombol konfirmasi pada modal dialog dialihkan ke susunan vertikal terbalik (`flex-col-reverse sm:flex-row`), memprioritaskan tombol aksi utama di bagian atas jangkauan jari.

5. **Executive User Profile Dock pada Sidebar Drawer:**
   - Menyatukan kartu identitas akun di bagian bawah bilah samping (*Sticky Bottom Profile Dock*), menghadirkan avatar inisial berindikator aktif online hijau menyala, rincian peran & departemen riil, tombol pintas pengaturan profil berikon gear, tombol keluar (*Keluar*) berukuran penuh yang mudah dijangkau satu tangan, dan watermark resmi *PT. Hydraxle Perkasa*.
5. **Anti-Overflow Global Navbar & Vaksin Kanvas (`overflow-x-clip`):**
   - Mengeliminasi kebocoran warna latar belakang dan pemotongan tampilan pada mode HP dengan menyembunyikan teks brand panjang secara adaptif pada navbar ponsel (`hidden sm:flex`) saat judul submenu aktif ditampilkan, menjaga total lebar navbar < 280px sehingga avatar profil akun `PA` tetap berada di dalam batas navbar biru navy.
   - Menerapkan `overflow-x-clip` dan `max-w-full` pada `html, body` serta `<nav>` untuk menjamin tidak ada elemen anak yang dapat merentangkan kanvas secara liar ke samping.
   - Sub-navigasi WRI mengadopsi susunan bertumpuk fleksibel (`flex-col sm:flex-row`), mencegah tab navigasi dan pill status peringatan saling mendesak pada layar ponsel.
6. **Standarisasi Badge Defisit Anti-Nekuk & Dual View Safety Stock:**
   - Badge angka defisit dilindungi atribut `whitespace-nowrap inline-flex items-center gap-1` dengan tipografi monospaced dan micro-suffix satuan (`-7,936 PCS`), mencegah teks tertekuk (*wrapped*) menjadi dua baris vertikal yang merusak bentuk pill.
   - Halaman Safety Stock menerapkan arsitektur **Dual View**:
     - *Desktop & Tablet (`hidden md:block`):* Tabel komprehensif dengan `min-w-[720px]` dan pembagian kolom yang proporsional.
     - *Mode Ponsel (`block md:hidden`):* Kartu komponen vertikal ramah sentuh jempol (foto thumbnail streaming bebas latensi, info part & rak, grid metrik 3 kolom: Stok Fisik, Safety Stock, Defisit, serta tombol aksi penuh *Pesan WRI Sekarang*), menghadirkan fleksibilitas maksimal tanpa keharusan menggeser tabel secara canggung.
7. **Bypass Turbo Cache pada Sub-Navigasi (`data-turbo="false"`):**
   - Baris sub-navigasi WRI (*Antrean WRI*, *Safety Stock*, *Cetak WR*) dilindungi atribut `data-turbo="false"`. Navigasi antar sub-menu dilakukan secara bersih (*clean page navigation*), mengeliminasi fenomena kedipan (*flicker*) akibat snapshot cache Turbo dan mencegah konflik *zombie listener* (`popstate`) yang sebelumnya menyebabkan halaman mental kembali ke sub-menu sebelumnya.
8. **Optimalisasi In-Memory Accessor WorkRequest (Zero N+1 Query Render):**
   - Seluruh accessor operasional pada model `WorkRequest` (`getRoutingStepsList`, `getTotalProcessedForStatus`, `getStepBalance`, `getPrintCountAttribute`) dioptimalkan untuk memprioritaskan relasi yang sudah di-eager load (`$this->relationLoaded('steps')` dan `$this->relationLoaded('logs')`).
   - Mengeliminasi 53+ query SQL redundan pada setiap perenderan baris tiket antrean, memangkas total query render dari 55 query menjadi hanya 2 query serta mempercepat respon perpindahan tab hingga 13x lebih cepat.
9. **Standar Akses Pengujian Multi-Device LAN (Tablet & Smartphone via Port 8000):**
   - Untuk pengujian di perangkat seluler/tablet pada jaringan lokal (`192.168.x.x`), pengembang/staf menjalankan `npm run build` sekali di terminal. Seluruh file JavaScript (Alpine.js, modal, scanner) dan CSS disajikan langsung melalui **Port 8000** mandiri.
   - Menghindari ketergantungan pada port 5173 (*Vite dev server*) yang sering terblokir oleh Windows Defender Firewall pada koneksi masuk perangkat luar.

---

## 13. Standar Operasional Cetak Dokumen Fisik Work Request (Triplicate Slip SOP)

Untuk memfasilitasi kebutuhan tanda tangan fisik, instruksi kerja stasiun mesin, dan penelusuran perpindahan material secara resmi di lantai pabrik:

1. **3 Syarat Mutlak Pemicu Cetak (Print Validation Gatekeeper):**
   Dokumen Work Request Inhouse (WRI) **HANYA BISA DICETAK** jika telah memenuhi 3 syarat kumulatif:
   - Status Pengajuan telah disetujui oleh Ka. Bagian Pengaju (`approval_pengaju === 'Diterima'`).
   - Status Penerima telah disetujui oleh Ka. Bagian Penerima (`approval_penerima === 'Diterima'`).
   - Operator pelaksana pengerjaan telah dipilih / ditugaskan (`assigned_operator_name` terisi).
   *Jika salah satu syarat belum terpenuhi, tombol cetak di modal detail dan antrean akan dinonaktifkan (disabled) disertai keterangan validasi yang transparan.*

2. **Format Standar Triplicate Slip (3 Rangkap dalam 1 Lembar HVS A4 Portrait):**
   Setiap pencetakan tiket menghasilkan 3 salinan slip identik yang dipisahkan oleh garis putus-putus (`✂ Potong di sini`):
   - **Lembar 1 (Pemohon / Putih):** Dipegang oleh departemen pengaju sebagai bukti pesanan resmi.
   - **Lembar 2 (Mesin / Pelaksana / Kuning):** Diserahkan ke operator stasiun mesin dan ditempelkan pada wadah fisik material kerja.
   - **Lembar 3 (Gudang / MH / Merah):** Digunakan oleh kurir Material Handling dan diserahkan ke gudang sebagai tanda terima barang jadi.

3. **Komponen Resmi Formulir Cetak:**
   - **Header Perusahaan & Nomor Tiket:** Logo resmi PT Hydraxle Perkasa, judul *WORK REQUEST PERMINTAAN PEKERJAAN*, dan nomor unik `WRI/...`.
   - **Kotak "Scan Here" & QR Code Vektor Lokal (SVG):** Menghasilkan kode QR tajam berbasis SVG Data URI tanpa ketergantungan API eksternal dan tanpa PHP GD extension, mempermudah pemindaian via barcode gun.
   - **Tabel Data Komponen:** Memuat Kode Komponen, Tanggal Order, Nama Komponen, Qty & Satuan, Dimensi, Dept Pengaju, dan Alur Routing/Dept Penerima.
   - **4 Kotak Otorisasi Tanda Tangan & Nama Jelas:**
     - `Pemohon`: Nama pembuat tiket pengajuan.
     - `Ka. Bagian Pemohon`: Nama kepala bagian / supervisor yang menyetujui pengajuan.
     - `Penerima`: Nama operator mesin yang ditugaskan mengerjakan komponen.
     - `Ka. Bagian Penerima`: Nama kepala bagian / supervisor mesin yang memverifikasi order.

4. **Kebijakan Cetak Ulang & Audit Trail:**
   - Dokumen **DIPERBOLEHKAN** untuk dicetak ulang jika lembar fisik rusak atau hilang di lantai pabrik.
   - Setiap cetak ulang diberi penanda khusus `[Cetak Ulang]` pada header slip dan frekuensi cetak (`print_count`) dilacak otomatis di log audit (`action_type: 'printed'`).

5. **Antrean Cetak & Fitur Cetak Massal (Bulk Printing):**
   - Akses cepat antrean cetak melalui menu tab `[ 🖨️ Cetak Dokumen WR ]` di samping *Safety Stock Alert*.
   - Menyediakan filter cepat: *Semua Siap Cetak*, *Belum Dicetak*, dan *Sudah Dicetak*.
   - Fitur *Bulk Print*: Petugas dapat mencentang beberapa tiket sekaligus dan mencetaknya dalam satu perintah cetak multi-halaman (`/work-requests/bulk-print`).

6. **Hak Akses Otoritas Cetak (`work-request.print`):**
   - Diberikan secara bawaan kepada Staf Gudang (`work_area: 'gudang'`), Administrator Gudang (`admin_gudang`), Supervisor (`supervisor`), dan Operator Mesin (`operator_mesin`).

---

## 16. Standar Pengaturan Akun & Keamanan Profil Pengguna (`/profile`)

1. **Tata Kelola Identitas Pengguna:**
   - Setiap pengguna berhak memperbarui nama lengkap operasional dan username akun (`alpha_dash`, 3–30 karakter, unik) masing-masing melalui halaman `/profile` (sistem 100% otentikasi murni username tanpa ketergantungan email).
   - Peran sistem (*Role*) dan penempatan stasiun kerja (*Department / Work Area*) dikunci (*readonly*) dan hanya dapat dikonfigurasi melalui Administrator pada Pusat Kendali Manajemen Pengguna demi kepatuhan integritas audit.

2. **Protokol Keamanan Kata Sandi:**
   - Pengguna disarankan menggunakan kata sandi minimal 8 karakter dengan kombinasi huruf, angka, dan simbol.
   - Antarmuka menyediakan toggle visibilitas kata sandi interaktif (*Eye Toggle*) via Alpine.js untuk mempermudah pengecekan pengetikan tanpa menyimpan karakter pada papan klip (*clipboard*) perangkat bersama. Tombol aksi dirancang dengan warna Royal Blue kontras tinggi yang dilengkapi fallback gaya inline agar tidak terpengaruh siklus dev server.
   - Pembaruan kata sandi mewajibkan verifikasi kata sandi saat ini (*current password confirmation*).

3. **Prosedur Penghapusan Akun (Zona Bahaya):**
   - Penghapusan akun bersifat permanen dan mewajibkan verifikasi kata sandi aktif melalui modal dialog konfirmasi.
   - Seluruh log aktivitas historis, tanda tangan elektronik pada dokumen WRI, dan riwayat mutasi stok gudang tetap dipertahankan (*preserved audit log trail*) dan tidak dihapus secara berantai, menjamin kesinambungan data fisik pabrik.

---

## 17. Prosedur Migrasi & Sinkronisasi Data Work Request Historis (Spreadsheet ke MySQL)

1. **Jaminan Nol Perubahan Stok (Zero Stock Disturbance):** Seluruh data tiket WR dan riwayat proses dari spreadsheet lama (`System WR lama/Spreadsheet/Form Work Request - Log WR.csv`) diimpor murni sebagai data pencatatan alur pengerjaan dan TIDAK BOLEH memicu penambahan atau pengurangan stok inventori gudang (`components.total_stock` dan tabel `transactions`).
2. **Kelanjutan Tiket In-Progress (159 Tiket):** Tiket berstatus `Belum Verifikasi`, `Dalam antrian`, `Proses In`, `Siap diambil`, dan `Menuju Pengaju` langsung aktif di stasiun mesin dan modul Material Handling dengan routing mesin (`work_request_steps`) terpasang otomatis.
3. **Penyimpanan Foto di Server NAS On-Premise:** 491 berkas foto fisik dari Google Drive lama diunduh dan disimpan langsung ke Drive Master NAS `Z:\...` dan `public/uploads/components/` dengan format penamaan standar (`[part_number].jpg` untuk part resmi, dan `NEW-YYYYMMDD-SEQ.jpg` untuk part baru).
4. **Dokumentasi & Prosedur Teknis Lengkap:** Rincian teknis, pemetaan skema, dan panduan perintah CLI tercatat di [docs/MIGRASI_LOG_WR_SPREADSHEET.md](docs/MIGRASI_LOG_WR_SPREADSHEET.md).
5. **Penyelarasan Aksi Scan Diterima & Implied Approval (Update 18 Nov 2026):**
   - Tiket yang telah menyelesaikan siklus fabrikasi mesin hingga tahap akhir wajib dijemput oleh Material Handling (`Menuju Pengaju`), lalu otomatis menampilkan tombol aksi hijau **`Scan Diterima (X pcs)`** bagi petugas Gudang (Pengaju) sesuai Alur Wajib Logistik MH (Guardrail 4). Barikade sistem secara ketat menolak penerimaan gudang langsung dari mesin jika barang belum dijemput kurir MH.
   - Tiket dengan aktivitas pengerjaan fisik aktif (`quantity_produced > 0`) atau telah selesai dikerjakan tidak terkunci oleh badge "Menunggu Penerima" (penerapan *implied operational approval* dari alur lama).
   - Otorisasi dan pembagian peran tetap terisolasi: stasiun mesin tidak dapat mengambil aksi terima barang, dan penjemputan Material Handling antar-stasiun mesin tetap terintegrasi secara runtut.
6. **SOP Pemutakhiran Data CSV Berkala & Production Cutover (Runbook Bab 12 & SOP Cutover):**
   - Apabila berkas CSV dimutakhirkan secara inkremental, ikuti panduan pada [Bab 12 MIGRASI_LOG_WR_SPREADSHEET.md](docs/MIGRASI_LOG_WR_SPREADSHEET.md#12-panduan-operasional-resmi-pemutakhiran-csv--migrasi-ulang-di-masa-depan-production-cutover--sync-runbook).
   - Apabila melakukan **rombak total (*Clean Cutover*) Master Komponen + Saldo + Log WR** sebelum Go-Live lapangan, wajib mengikuti prosedur lengkap pada [docs/SOP_CUTOVER_DATABASE_KOMPONEN_DAN_WR.md](docs/SOP_CUTOVER_DATABASE_KOMPONEN_DAN_WR.md): Backup penuh `.sql` (`system:cutover-reset --backup-only`) $\rightarrow$ Simulasi `--dry-run` $\rightarrow$ Reset aman FK (`system:cutover-reset`) $\rightarrow$ `import:csv-komponen` $\rightarrow$ `wr:migrate-legacy-spreadsheet` $\rightarrow$ `wr:download-legacy-photos` $\rightarrow$ `components:check-nas` & Unit Test.

---

## 18. Standar Interaksi Pengguna & Protokol Notifikasi Pabrik (3 Pola Interaksi)

Guna menjamin kelancaran kerja operator di lantai pabrik dan menghindari kelelahan mental akibat pop-up berlebih (*modal fatigue*), sistem membagi interaksi pengguna ke dalam 3 pola ergonomis:

1. **Pola 1 — Pop-Up Konfirmasi Sebelum Aksi (*Confirmation Modal*):**
   - **Karakter:** Mengunci layar (*blocking overlay*) dengan tombol `[Batal]` vs `[Ya, Lanjutkan]`.
   - **Titik Penggunaan:** Khusus untuk aksi berisiko, destruktif, atau tidak dapat dibatalkan (*irreversible*):
     - Keluar Sistem (*Logout*).
     - Pengosongan keranjang permintaan label QR & keranjang pesanan Safety Stock WRI.
     - Penolakan tiket WRI (*Reject Approval*).
     - Persetujuan rekonsiliasi hasil stok opname fisik (*Cycle Count Reconcile*).
     - Eksekusi pemusnahan barang rusak (*Complete Disposal*).
     - Penghapusan akun pengguna atau data master (kategori/satuan).
     - Pengembalian tata letak denah rak & pallet ke standar (*Reset Warehouse Layout*).
   - **Tujuan:** Mencegah salah klik (*accidental click*) operator di perangkat sentuh/ponsel.

2. **Pola 2 — Floating Glass Toast Notification (*Reactive Process Feedback*):**
   - **Karakter:** Notifikasi melayang di kanan atas layar desktop / pill melayang di ponsel dengan latar kaca semi-transparan (*5. Elegant Glass*).
   - **Fitur:** Otomatis menghilang dalam 3.5–5.5 detik (*countdown timer*), dapat dijeda saat kursor diarahkan (*pause on hover*), memiliki tombol tutup cepat `[X]`, dan **tidak memblokir layar**.
   - **Titik Penggunaan:** Untuk 90% proses rutin operasional:
     - Update progress tahapan mesin (`In` / `Out` / Qty / Defect).
     - Penugasan operator mesin dan approval bertahap.
     - Penjemputan material oleh kurir Material Handling (*MH Pickup*).
     - Pembaruan informasi profil akun & kata sandi.
     - Transaksi keluar/masuk inventori standar.
   - **Tujuan:** Memberikan kepastian data tersimpan tanpa menghambat ritme kerja operator.

3. **Pola 3 — Milestone Success Pop-Up (*Ringkasan Bukti & Tombol Lanjutan*):**
   - **Karakter:** Pop-up dialog tengah layar yang memuat kartu ringkasan bukti hasil dan tombol aksi cepat lanjutan.
   - **Titik Penggunaan (3 Pencapaian Besar):**
     - **Penerimaan Akhir di Rak Gudang (WRI Final Receive):** Menampilkan nama part, jumlah diterima, slot rak tujuan, serta tombol pintas `[ 🗺️ Lihat di Peta Rak ]`.
     - **Penerbitan Tiket WRI Baru:** Menampilkan nomor tiket, part, kuota, serta tombol pintas `[ Buka Detail Tiket ]` atau cetak.
     - **Persetujuan Rekonsiliasi Stok Opname:** Menampilkan nomor lembar opname, zona, total item disesuaikan, dan status sinkronisasi stok.

---

## 19. Standar Autentikasi: Fitur "Ingat Saya" & Prosedur Pemulihan Kata Sandi Akun Pabrik

Guna menjaga keamanan akun operasional dan kenyamanan pengguna di perangkat kerja pabrik bersama (*shared workstations*), sistem menerapkan tata kelola autentikasi berikut:

1. **Fitur "Ingat Saya" (Remember Me & Remember Username):**
   - **Mekanisme Simpan Username:** Ketika checkbox *"Ingat saya"* dicentang saat submit login, sistem menyimpan identitas pengguna (Username) pada media penyimpanan peramban lokal (`localStorage.setItem('hpk_remembered_username', ...)`).
   - **Auto-Fill & Auto-Focus:** Saat pengguna membuka kembali halaman login (baik setelah sesi kedaluwarsa maupun setelah klik *Logout*), kolom username otomatis terisi dan kursor otomatis difokuskan ke kolom kata sandi.
   - **Penghapusan Simpanan:** Jika pengguna melakukan login tanpa mencentang *"Ingat saya"*, riwayat username tersimpan di peramban otomatis dibersihkan demi privasi.
   - **Persistensi Sesi Backend:** Didukung oleh cookie sesi jangka panjang (`remember_token` di tabel `users`) sehingga sesi tetap aktif apabila peramban/tab ditutup tanpa menekan tombol *Logout*.

2. **Prosedur Pemulihan Kata Sandi Akun Pabrik (Lupa Password via Admin / Opsi 2):**
   - **Alasan Kebijakan Keamanan:** Di area lantai bengkel manufaktur dan pergudangan, komputer sering digunakan bersama oleh banyak operator. Formulir penggantian kata sandi mandiri (*self-service*) tanpa otentikasi dua faktor (2FA) berisiko tinggi disalahgunakan oleh pihak lain untuk mengubah atau mengunci akun rekan kerjanya.
   - **Layar Bantuan Resmi Ramah Intranet Offline (`/forgot-password`):** Halaman lupa password dirancang khusus untuk lingkungan jaringan lokal intranet/offline pabrik HPK WMS. Mengeliminasi ketergantungan WhatsApp eksternal (`wa.me`) dan memusatkan alur pada tombol **1-Klik Salin Nomor Telepon (Offline Copy)** dengan animasi interaktif, tombol panggilan langsung (`tel:`), serta informasi pos bantuan fisik di Ruang Admin Gudang (Lantai 1).
   - **Fitur 1-Klik Reset Password Administrator:** Pada menu Manajemen Pengguna (`/admin/users`), Administrator Gudang atau Supervisor memiliki tombol aksi cepat **"Reset Password"** (ikon kunci warna amber) untuk mengembalikan kata sandi akun pemohon ke standar default pabrik (`Adr12345`).
   - **Pencatatan Audit Trail Resmi:** Seluruh eksekusi reset kata sandi oleh Administrator otomatis dicatat secara permanen di log aktivitas sistem (`audit_logs`) dengan label event `password_reset`, mencatat identitas Administrator pelaksana, akun sasaran, dan cap waktu presisi untuk transparansi kepatuhan audit.

---

## 19. Standar Otentikasi Murni Username & Manajemen Otorisasi Satu Pintu

1. **Otentikasi Murni Username (Eliminasi Total Email Pengguna):**
   - Mengingat seluruh operator dan staf lantai pabrik beroperasi di jaringan lokal intranet tanpa kewajiban memiliki akun email perusahaan, sistem beroperasi 100% menggunakan identitas akun tunggal: **Username** dan **Password**.
   - Kolom `email` dan `email_verified_at` telah dilepas sepenuhnya dari tabel `users` database operasional melalui migrasi aman tanpa regresi data.
   - Seluruh alur login, pembuatan akun baru, pengeditan pengguna, dan pengaturan profil berfokus murni pada username dan kata sandi.

2. **Manajemen Pengguna & Otorisasi Satu Pintu (Eliminasi Kartu Ganda):**
   - Menghapus redundansi kartu "Otorisasi & Izin" dari Dashboard Administrator yang sebelumnya mengarah ke destinasi yang sama dengan "Manajemen User".
   - Mengintegrasikan seluruh pengaturan hak akses 64 izin modul (Spatie Permission) ke dalam menu terpusat **"Manajemen Pengguna & Otorisasi"** (`/admin/users`).
   - Setiap pengguna dapat diberikan hak akses presisi melalui matriks checklist hierarki modul yang didukung oleh preset instan per peran (*Supervisor, Admin Gudang, Staff, Operator*) dan bagian kerja operasional (*Gudang, Mesin Center, Material Handling*).

---

## 20. Fitur Fleksibilitas Alur / Edit Routing Tiket Work Request Komponen Baru Sebelum Diproses

Guna mengakomodasi kebutuhan pengerjaan pesanan pabrik (*Work Request Inhouse*) yang menggunakan **komponen baru** (belum terdaftar pada katalog master data resmi), sistem menyediakan fitur pengubahan alur/routing yang fleksibel:

1. **Latar Belakang & Tantangan Komponen Baru:**
   - Komponen baru / non-master yang dibuat melalui form WR (*Part Belum Ada di Master*) sering kali belum memiliki kepastian urutan stasiun mesin yang baku.
   - Tanpa fitur ini, kesalahan penentuan stasiun awal memaksa pengguna membatalkan (*reject*) tiket dan menginput ulang nomor tiket dari awal.

2. **Tombol Aksi Cepat Ikon Pensil pada Tabel WR:**
   - Pada kolom antrean **"Routing / Dimensi / Qty"**, tepat di samping teks stasiun routing (misal: `Routing : Dept M1`), tersedia tombol pensil interaktif warna amber.
   - Tombol ini membuka pop-up modal **"Ubah Alur / Routing Mesin"** yang menampilkan identitas part, status badge *"Part Baru (Non-Master)"*, dan formulir penyusun alur multi-tahap berantai.

3. **Guardrail Keamanan Mutlak (*Zero Risk Gatekeeper*):**
   - Tombol pensil dan akses ubah routing **HANYA AKTIF** jika tiket memenuhi syarat kumulatif:
     - Belum final (`is_final == false`),
     - Pengerjaan fisik belum dimulai sama sekali (`quantity_produced == 0` dan `quantity_received == 0`),
     - Belum masuk ke status pengerjaan mesin aktif (*in_progress*, *out*, atau *handover MH*),
     - Belum ada log produksi aktif.
   - Begitu operator mesin memulai pengerjaan fisik (`quantity_produced > 0`), alur terkunci permanen demi integritas pelacakan batch dan mutasi stok.

4. **Reset Otomatis Otorisasi Stasiun Penerima Baru (*Smart Approval Reset*):**
   - Jika stasiun penerima pertama dialihkan (misalnya dari `Dept M1` ke `Dept Laser Cutting`), sistem **secara otomatis me-reset status `approval_penerima` ke 'Menunggu'** serta mengosongkan penugasan operator (`assigned_operator_name = null`).
   - Langkah ini menjamin Kepala Mesin di stasiun yang baru memiliki wewenang penuh untuk memverifikasi kapasitas stasiunnya dan menugaskan operatornya sendiri.

5. **Pencatatan Audit Trail Resmi:**
   - Setiap kali terjadi pengubahan alur routing, sistem mencatat riwayat secara permanen pada `work_request_logs` (event `routing_update`) dan `activity_log`, mencatat alur lama, alur baru, nama operator pelaksana, dan alasan penyesuaian untuk kepatuhan audit pabrik.

---

## 21. Standardisasi Desain Visual Kolom Status Antrean Work Request (STS Penerima)

Guna memastikan konsistensi antarmuka pengguna (*design system & visual hierarchy*), format badge status pada kolom antrean Work Request diseragamkan:
1. **Penyeragaman Bentuk Horizontal Pill:**
   - Seluruh status persetujuan pada kolom **STS PENERIMA** (`Menunggu Pengaju`, `Belum Verifikasi`, dan `Batal`) menggunakan ukuran, padding (`px-2 py-1`), sudut kelengkungan (`rounded-lg`), ukuran font (`text-[11px] font-bold`), dan sifat baris tunggal (`whitespace-nowrap`) yang seragam 100%.
2. **Pencegahan Teks Terlipat (*Anti-Wrap*):**
   - Menghilangkan tampilan kotak bertumpuk 2 baris pada status *"Menunggu Pengaju"* sehingga seluruh badge dalam tabel tampil sejajar, bersih, dan profesional.

---

## 22. Sistem Keranjang (Cart / List) & Pendaftaran Komponen Baru pada Pembuatan Work Request

Guna mempercepat efisiensi operator dan staf gudang saat menerbitkan pesanan fabrikasi multi-item ke stasiun mesin center:
1. **Mekanisme Keranjang Pemesanan (*Cart / List System*):**
   - Pengguna dapat menambahkan beberapa komponen sekaligus ke dalam daftar **Daftar Item Siap Kirim (X)** sebelum menekan tombol utama **`Kirim Work Request`**.
   - Menghilangkan kebutuhan bolak-balik mengisi dan submit tiket satu per satu.
2. **Kombinasi Pemindai Barcode/QR & Input Komponen Baru (Non-Master):**
   - **Tombol Scan Suffix Navy (`[ :: Scan ]`):** Terhubung ke kamera perangkat menggunakan pustaka `html5-qrcode` untuk pencarian instan part katalog melalui kode QR/Barcode etiket.
   - **Inline Card "INPUT KOMPONEN BARU":** Memungkinkan pendaftaran part non-master secara langsung tanpa berpindah layar (*on-the-fly*), mencakup Nama, Tipe Material (Plat Hitam, Stainless, ST52, Hardox, SM490, dll), Dimensi (P cm, L cm, T mm), dan Foto Komponen via AJAX `/api/components/quick-store`. Part yang didaftarkan berstatus `source = 'wr_adhoc'` yang terisolasi total dari katalog Master Komponen. Penambahan komponen katalog master resmi HPK mutlak harus melalui modul Master Komponen.
3. **Penerbitan Massal Multi-Routing Transaksional:**
   - Melalui `WorkRequestController::bulkStore`, seluruh item di keranjang diproses dalam satu transaksi basis data aman (`DB::transaction`).
   - Setiap item otomatis dibuatkan nomor tiket resmi 6-segmen berurutan, baris tahapan mesin (`WorkRequestStep`) untuk alur multi-stasiun, serta log audit penerbitan tiket.

---

## 23. Validasi Scan QR Operasional Fisik & Modul Pengaturan Operasional Dinamis (BR-19)

Guna memastikan disiplin operasional di lantai pabrik dan mencegah kesalahan eksekusi fisik mesin maupun penjemputan material handling:
1. **Diferensiasi Alur Approval Administratif vs Operasional Fisik:**
   - **Tahap Persetujuan (Approval):** Persetujuan Ka. Pengaju dan penugasan operator oleh Ka. Penerima tetap menggunakan mekanisme tombol klik manual tanpa kewajiban pemindaian.
   - **Tahap Operasional Fisik:** Mulai dari pengerjaan mesin (`Proses ... (In)`), penyelesaian pengerjaan (`Proses ... (Out)`), serah terima material handling (`MH Pickup ...` & `Menuju Pengaju`), hingga penerimaan akhir di gudang (`Sudah Diambil`) terintegrasi dengan validasi scan lembar fisik WRI.
2. **Modul Pengaturan Operasional Administrator (`/admin/operational-settings`):**
   - Panel Administrator memiliki sub-menu dedicated **"Pengaturan Operasional"** yang dapat diakses melalui Sidebar Navigasi Admin (`admin.operational-settings.index`).
   - Menyediakan sakelar toggle fleksibel (berbasis iOS toggle switch) untuk mengatur parameter sistem `wr_scan_required` (default saat pertama rilis: **NONAKTIF / OFF**).
   - Menggunakan mekanisme cache performa tinggi (`Cache::remember` 60 detik) dengan pembersihan instan (`clearSettingCache`) setiap kali administrator menyimpan perubahan.
3. **Mekanisme Kerja Antarmuka saat Fitur Aktif (ON) - Pure Physical Scanning Only:**
   - **Eliminasi Total Pengetikan Manual (Anti-Bypass):** Antarmuka verifikasi tidak menyediakan kolom input teks atau tombol "Cek". Operator mutlak dilarang mengetik nomor WRI secara manual di keyboard guna menjamin integritas kehadiran fisik barang/lembar kerja di stasiun terkait.
   - **Dua Saluran Pemindaian Resmi:**
     1. **Kamera Live Perangkat (`html5-qrcode`):** Tombol utama besar *"Buka Kamera Pemindai QR"* untuk membaca QR code lembar kerja secara instan via kamera HP, tablet, atau laptop.
     2. **Alat Pemindai Barcode Gun Fisik (*Hardware Burst Listener*):** Listener otomatis mendeteksi semburan data berkecepatan tinggi khas alat scanner hardware (< 60ms/karakter). Jika dicoba diketik lambat menggunakan keyboard biasa, sistem secara otomatis menolak dan memblokir input tersebut (*"Pengetikan manual dilarang!"*).
   - **Proteksi Penguncian Tombol (*Action Button Lock*):** Tombol aksi proses terkunci (`disabled`) berstatus *"Pindai QR Lembar WRI Dahulu"* hingga kode QR lembar kerja tiket terverifikasi valid dan cocok dengan nomor WRI tiket atau part number terkait.
   - **Verifikasi Ganda Sisi Server (Backend Validation):** `WorkRequestController::processAction` memvalidasi input `scanned_wri_code` sebelum transaksi basis data dieksekusi, menolak mutasi status secara ketat jika kode QR fisik tidak dipindai saat konfigurasi berstatus aktif.
4. **Mekanisme Kerja saat Fitur Nonaktif (OFF):**
   - Seluruh proses berjalan seperti sedia kala (mode manual responsif), tombol aksi dapat langsung diklik tanpa jeda pemindaian QR.
5. **Integrasi Pemindai QR di Material Handling (`Verifikasi Ambil MH`) & Pratinjau QR di Pop-up Next Proses:**
   - Pada menu **Material Handling (`/work-station-supplies`)**, modal **"Verifikasi Ambil MH"** mengikuti pengaturan `wr_scan_required` secara ketat (seragam dengan `process_modal.blade.php`):
     - Saat `wr_scan_required` **ON (AKTIF)**: panel **Wajib Pindai QR Tiket Fisik** muncul (**Kamera HP/Laptop via `html5-qrcode`**, **Hardware Gun Scanner**, serta fallback **Foto / Pilih Gambar QR** via `scanFile`), tombol *Konfirmasi Ambil Material* terkunci hingga QR valid terverifikasi, dan field `scanned_wri_code` dikirim ke backend `quickAction`.
     - Saat `wr_scan_required` **OFF (NONAKTIF)**: panel pemindai QR **disembunyikan penuh** sehingga modal kembali ringkas dalam mode klik tombol bebas.
   - Pop-up **"Next Proses"** pada daftar WRI (`process_modal.blade.php`) maupun halaman detail (`work_requests/show.blade.php`) menyertakan thumbnail **QR Code WRI** yang dapat diklik untuk membuka tampilan perbesar (`qr_zoom_modal.blade.php`).

---

## 24. Standar Interaksi & Animasi Enterprise Modern (GSAP, ScrollTrigger, Lenis & Motion)

Guna menghadirkan pengalaman visual kelas dunia (*visual delight*) tanpa mengurangi keandalan dan kecepatan operasional pabrik:
1. **Arsitektur "Enterprise-Safe Hybrid Mode":**
   - **Lenis Smooth Scroll:** Memberikan efek pergerakan gulir halus (*momentum scroll*) yang nyaman di desktop kantor (`lerp: 0.08`, `wheelMultiplier: 0.95`).
   - **Isolasi Penuh Modal & Tabel Data (`data-lenis-prevent`):**
     - Seluruh tabel transaksi antrean tiket (`#wri-table-container`, `.table-responsive`) dan modal dialog pop-up (`process_modal`, `process_camera_modal`, `role="dialog"`) secara otomatis diproteksi menggunakan atribut `data-lenis-prevent="true"`.
     - Operator gudang dan mesin tetap mendapatkan scrolling instan presisi 100% tanpa efek "licin/tergelincir" (*scroll fatigue*).
   - **Nonaktif Otomatis pada Layar Sentuh Lapangan (Touchscreen):**
     - Perangkat mobile (smartphone/tablet HPK) otomatis dibebaskan dari Lenis untuk menghemat baterai dan menggunakan native touch physics OS.
2. **GSAP + ScrollTrigger (Reveal & Stagger):**
   - **Title Word Reveal:** Judul utama halaman (`.gsap-reveal-title`) muncul meluncur halus per kata dengan durasi cepat (< 0.45 detik) dan bersifat sekali jalan (`once: true`) agar informasi judul tiket dan halaman langsung terbaca jelas tanpa menghambat pembacaan.
   - **Staggered Cards Entrance:** Kartu modul dan KPI (`.gsap-stagger-cards`) muncul mengalir rapi secara berurutan (*staggered fade-up*).
   - **Animated Metric Counters:** Angka metrik ringkasan (`.counter-value`) berputar dinamis dari 0 hingga nilai riil saat masuk viewport.
3. **Motion (Spring Micro-Interactions) & Akselerasi Hardware GPU:**
   - Mikro-interaksi hover pada kartu menggunakan kurva pegas organik (`.hover-spring` cubic-bezier GPU-accelerated) dengan performa stabil 60 FPS tanpa membebani thread utama CPU.
4. **Siklus Hidup Aman Hotwire Turbo:**
   - Inisialisasi dijalankan pada event `DOMContentLoaded` dan `turbo:load`.
   - Seluruh listener, RAF ticker, dan ScrollTrigger instance dibersihkan secara instan pada `turbo:before-render` dan `turbo:before-visit` guna menjamin tidak adanya kebocoran memori (*zero memory leak*).

---

## 25. Standardisasi Hierarki Status Otorisasi Work Request (Antara Pengaju & Penerima)

Guna memastikan kejelasan informasi dan menghindari kesalahpahaman operasional di antarmuka tabel antrean:
1. **Tahap Verifikasi Penerima Sebelum Pengerjaan Mesin:**
   - Saat tiket telah disetujui oleh Kepala Bagian Pengaju (`approval_pengaju = 'Diterima'`), namun belum diverifikasi oleh Kepala Bagian Penerima (`approval_penerima = 'Menunggu'`), lencana pada kolom **NO WR / STATUS** menampilkan status:
     **`Menunggu Approval Penerima`** (dengan ikon jam tunggu `fa-regular fa-clock` bertema amber).
   - Tiket **DILARANG KERAS** menampilkan lencana `Proses Line ...` dengan ikon gear berputar sebelum Kepala Departemen Penerima menyetujui kesanggupan mesin dan menetapkan operator pelaksana.
2. **Otorisasi Penugasan Operator:**
   - Kepala Bagian Penerima (Ka. Mesin) memiliki tombol aksi cepat `[ 👤 Tugaskan ]` pada kolom STS Penerima atau dapat mengklik langsung lencana tunggu status untuk membuka pop-up penugasan operator.
3. **Peralihan Resmi ke Status Mesin:**
   - Begitu operator pelaksana ditugaskan (`approval_penerima = 'Diterima'`), barulah lencana status secara resmi beralih ke tahapan pengerjaan mesin aktif (`Mulai: Dept ... (In)` atau `Proses: Dept ...`).

---

## 26. Filter Rentang Waktu & Pembagian Halaman (Pagination) Riwayat Material Handling

Guna memastikan riwayat serah terima Material Handling tetap lengkap, mudah ditelusuri, dan ringan dimuat:
1. **Daftar Tugas Aktif Tetap Utuh 100%:** Tugas `Menunggu Ambil` dan `Dalam Perjalanan` tidak dibatasi oleh filter tanggal maupun pembatasan baris agar tidak ada pekerjaan kurir yang terlewat.
2. **Riwayat Berbasis Waktu Aktual Serah Terima:** Tab **Riwayat** (`Antar Mesin` maupun `Siap Diambil`) menyaring data berdasarkan waktu aktual kejadian serah terima/pickup pada log Material Handling (bukan waktu pembaruan umum tiket), dengan pilihan periode **Hari Ini**, **3 Hari Terakhir**, **7 Hari Terakhir** (*bawaan awal*), **30 Hari Terakhir**, dan **Semua Tgl**.
3. **Pagination Server-Side & Pilihan Baris:** Pengguna dapat mengatur jumlah tampilan per halaman sebesar **30** (*bawaan*), **50**, atau **100** baris serta berpindah antar halaman tanpa batas pemotongan 30 data terbaru.
4. **Panduan Pemeliharaan Data & Migrasi CSV:** Seluruh pembaruan data dari CSV diwajibkan mematuhi [docs/PANDUAN_MIGRASI_DAN_KLASIFIKASI_DATA.md](docs/PANDUAN_MIGRASI_DAN_KLASIFIKASI_DATA.md) agar data non-CSV (`transactions`, `qr_requests`, `activity_log`) tetap aman.

---

## 27. SOP Pengaturan Satu Pintu "Gudang & Lokasi Rak" & Penempatan Komponen

Menggantikan Peta Gudang 2D (`/warehouse-map` yang telah dihapus permanen), pengelolaan rak fisik dan penempatan komponen kini menerapkan sistem satu pintu:
1. **Master Rak Terpusat (`/locations-master` & `/admin/locations-master`):**
   - Dapat diakses oleh Admin, Supervisor, dan Staf Gudang yang memiliki hak akses **`lokasi-rak.*`** (`view`, `create`, `edit`, `delete`).
   - Menampilkan **3 kartu KPI interaktif** di bagian atas (Total Lokasi, Okupansi Slot Rak unik, dan Alert Area `HOLDING`), **dropdown filter status & jenis lokasi** (lengkap dengan ikon, badge total lokasi per kategori, serta pencarian kode lokasi dalam satu baris ringkas), serta **tampilan tabel terpadu** dengan progress bar kepenuhan slot (mode kartu telah dihilangkan agar tampilan lebih ringkas).
   - Menyediakan aksi **Tambah Rak / Floor** (jenis **Rak** menggunakan *stepper* angka `R1`, `R2`, dst.; jenis **Floor** menggunakan **input ketik manual custom** seperti `Floor R7`, `Floor 1A`, atau `Area Welding` dilengkapi *shortcut* bantuan `Floor Mandiri`, `Sejajar Rak Floor R...`, dan `Sekat +A/+B/+C`), **Edit Rak/Floor** (mendukung jumlah slot seragam maupun pengaturan **"Atur Slot Berbeda per Lantai"** untuk setiap lantai `L1`, `L2`, dst.), **Hapus Rak** (dilindungi agar `HOLDING` dan rak yang masih menyimpan stok/komponen tidak terhapus), serta tombol **`[Lihat Isi]`** (`locations-master.show`) untuk meninjau daftar barang, memperbesar foto komponen (*lightbox*), mengakses tombol **Atur Rak** & **Transaksi**, dan kembali langsung ke Detail Isi Rak dari halaman Identitas/Edit Komponen.
   - **Cetak & Download PDF Label Kode Rak (Detail Isi Rak & Massal di Daftar Master Rak):**
     - **Di halaman Detail Isi Rak (1 Rak):** Pengguna dapat mencentang satu, beberapa, atau seluruh kode rak (baik dari tabel isi rak maupun dari panel **Semua Slot Rak** termasuk slot kosong), lalu mengklik **Preview & Cetak Kode Rak**.
     - **Di halaman Daftar Master Rak & Floor Penyimpanan (Cetak Massal Multi-Rak):** Pengguna dapat mencentang satu, beberapa, atau seluruh rak/floor via checkbox tabel (baris sistem `HOLDING` otomatis dilewati karena bukan rak fisik; bila data > 1 halaman tersedia opsi 1-klik pilih semua lokasi sesuai filter lintas halaman). Pada *floating bottom bar* yang muncul, pengguna dapat memilih cakupan cetak **Semua + Kosong** (*default*) atau **Hanya Terisi** (hanya slot bersaldo `quantity > 0`) lengkap dengan estimasi jumlah label dan halaman A4 secara *real-time*.
     - **Modal "Cetak Slot Pilihan / Pengganti Label Rusak" Lintas Rak:** Melalui tombol **`Cetak Slot Pilihan`** di header Daftar Master Rak, petugas dapat menggabungkan beberapa slot spesifik dari rak berbeda (contoh: `R15-L4-01`, `R1-L1-09`, `R7-L2-06`) lewat input ketik/paste cepat (tervalidasi otomatis ke Master Rak) maupun pemilih dropdown `Rak / Floor → Lantai → Slot` + jumlah copy (`×1`, `×2`, dst.), lengkap dengan simpan otomatis di `localStorage` dan info sisa kotak A4 agar tercetak hemat kertas dalam 1 lembar.
     - Seluruh jalur menggunakan pratinjau kertas A4 yang sama berformat kotak border hitam polos (`R1 - L1 - 01`) dalam tata letak **4 kolom × 17 baris** (maksimal 68 label per halaman, terisi berurutan tanpa pemborosan kertas) sebelum mengklik **Download PDF** (`jsPDF`) atau **Cetak Langsung**.
2. **Penempatan Komponen via Stepper Rak/Lantai/Slot (`_rack_slot_picker.blade.php`):**
   - Pada form **Tambah / Edit Master Komponen**, petugas memilih Rak dengan kontrol naik/turun atau mengetik pada kolom pencarian *dropdown autocomplete* (hanya muncul saat mengetik), kemudian menentukan **Lantai** (**Indigo**) dan **Slot** (**Hijau**) yang otomatis membaca kapasitas rak terpilih (atau otomatis tersembunyi jika jenisnya **Floor**).
   - Sistem membentuk kode alamat lengkap standar 3 variabel tanpa zona (`[Kode Rak]-L[Lantai]-[Slot]`, misal `R5-L4-07`) untuk jenis **Rak**, atau `Floor 1`, `Floor 2`, dst. untuk jenis **Floor**, guna keperluan Label QR, Detail Komponen, dan saldo `stock_balances`.
   - Jika komponen sebelumnya tertahan di `HOLDING-TRANSIT` lalu ditetapkan ke rak baru, baris saldo tersebut otomatis dipindahkan ke rak/lantai/slot baru dan label `HOLDING-TRANSIT` dibersihkan.
3. **Stok Opname (Cycle Count) Dinamis:**
   - Form jadwal Cycle Count memuat zona secara dinamis berdasarkan data lokasi aktif (Area 1 / Gedung 1 & Area 2 / Gedung 2) tanpa hardcode zona A–F lama.

---

## 28. Opsi Prioritas Normal/Urgent Informatif, Kategori Komponen di Data WR & `@can` UI Gating

1. **Prioritas `Normal` vs `Urgent` di `/work-requests/create`:**
   - Hanya menyediakan 2 opsi (`Normal` dan `Urgent`) yang berfungsi **murni sebagai informasi tambahan** pada tiket dan modal detail tanpa mengubah alur approval ataupun routing mesin.
2. **Kategori Komponen pada Data WR (`_table_content.blade.php` & `detail_modal.blade.php`):**
   - Ditampilkan tepat di bawah kode komponen murni sebagai informasi (*read-only*, tanpa tautan/alur edit).
   - Komponen master yang belum memiliki kategori dan komponen *non-master* (`wr_adhoc`) ditampilkan sebagai `-`.
3. **Penyembunyian Tombol Tanpa Hak Akses (`@can`):**
   - Seluruh tombol lintas modul dan aksi tulis/approval/cetak (termasuk tombol `Material Handling` pada Work Request serta `Import Excel`, `+ Komponen Baru`, dan `Edit` pada Master Komponen) wajib dibungkus direktif `@can(...)` sehingga hanya tampil bagi pengguna berwenang.
4. **Stabilitas Tombol Aksi & Modal Tugaskan (`wriQueueManager`):**
   - Listener paginasi terikat langsung pada `#wri-table-container` dan seluruh payload tombol aksi di tabel memakai `Js::from(...)` agar tidak rusak oleh tanda petik tunggal (`'`), serta form modal **Tugaskan** dilengkapi proteksi *anti double-submit* (`isSubmittingAssign`) dan `data-turbo="false"` agar tombol selalu responsif pasca navigasi tanpa perlu *refresh* manual.
5. **Master Stasiun Mesin Fabrikasi & Departemen (`/admin/departments`):**
   - Administrator dapat menambah, mengubah, atau menonaktifkan stasiun mesin pabrik. `code` dikunci saat edit (`Dept Gudang` kode `11` dilindungi penuh); perubahan `name` otomatis menyinkronkan `users.department` dan tiket WR yang masih berjalan (`is_final = false`), sedangkan tiket selesai (`is_final = true`) tetap mempertahankan histori aslinya.
6. **Identitas & Filter User Pengaju WR (Khusus Bagian Gudang):**
   - Kolom **Pengaju / Penerima** menampilkan nama user pemohon tepat di bawah `Dept Gudang`, dan kontrol bar bagi Bagian Gudang/Admin/Supervisor menyediakan dropdown **Filter Pengaju** (*Semua Pengaju*, *Pengajuan Saya*, maupun per staf Gudang) agar masing-masing pemohon dapat memantau tiket tanggung jawabnya dengan cepat.
7. **SOP Disposal Material & Komponen (`/disposals`):**
   - Staf Gudang (`disposal.create`) mengajukan disposal berdasarkan rak/slot yang memiliki saldo stok (`> 0`).
   - Bagian Gudang berwenang, Supervisor, atau Admin (`disposal.approve`) dapat menyetujui (**Approve**) atau menolak (**Tolak** dengan alasan wajib).
   - Eksekusi pemusnahan memotong saldo stok per slot secara presisi, mencatat mutasi keluar otomatis di **Riwayat Transaksi**, dan menonaktifkan komponen (`is_active = false`) apabila kategori `obsolete` dipilih dan sisa stok menjadi `0` (histori transaksi/WR lama tetap utuh).

---

## 29. Pewarnaan Tab Transaksi Komponen, Pop-up Konfirmasi & Badge Pengeluaran Merah

1. **Form Transaksi Komponen (`/transactions/create`):**
   - Tab **Barang Masuk** ditandai warna **Hijau**, **Barang Keluar** warna **Merah**, dan **Transfer Rak** warna **Biru**.
   - Saat menekan tombol **Konfirmasi Transaksi**, sistem menampilkan **pop-up keyakinan** berisi ringkasan jenis transaksi dan rincian daftar item (termasuk pratinjau seluruh komponen & rute slot saat menggunakan mode **Multi-Item**) serta tombol `Ya, Yakin & Proses` berpelindung anti-*double-tap* sebelum transaksi benar-benar diproses ke saldo stok.
   - **Proyeksi Okupansi Slot Multi-Item, Relokasi Berantai & Pemulihan Error Validasi:** Pada tab **Transfer Rak** mode **Tambah ke Daftar Multi-Item**, dropdown `Simpan ke Rak` secara *real-time* mendeteksi slot yang sudah dituju oleh komponen sebelumnya di dalam antrean (menampilkan label **`Antrean Multi-Item`** + checkbox **`Gabungkan ke slot yang sama`**) serta mengosongkan proyeksi slot yang ditinggalkan penuh oleh item lain dalam antrean yang sama. Di sisi server, validasi okupansi slot berjalan secara atomik di Fase-2 pasca-mutasi sehingga relokasi berantai antar-slot lulus tanpa bergantung urutan input. Apabila validasi server gagal, sistem menampilkan **toast merah** sekaligus **banner error permanen** dan **memulihkan otomatis seluruh daftar item (`old('items')`)** agar operator tidak kehilangan inputan.
   - **Batas Maksimal Qty, Tombol `Max`, & Opsi `Pindah Rak Sepenuhnya`:** Pada **Barang Keluar** dan **Transfer Rak**, jumlah Qty dibatasi maksimal sesuai stok tersedia di rak asal (tersedia tombol **`Max`** 1-klik untuk mengisi penuh tanpa harus mengecek ke Master Komponen). Pada **Barang Keluar** hingga saldo 0, riwayat & alamat rak tetap dipertahankan. Khusus pada **Transfer Rak**, tersedia checkbox **"Pindah Rak Sepenuhnya"** untuk memindahkan seluruh stok (Max Qty), membersihkan komponen dari rak lama, dan memperbarui alamat utama komponen ke rak tujuan (riwayat transaksi tetap tersimpan permanen).
2. **Badge `Pengeluaran (Outbound)`:**
   - Pada tabel riwayat transaksi (`/transactions`) dan detail transaksi, label **Pengeluaran (Outbound)** ditampilkan dengan badge warna **Merah**.

---

## 30. SOP Perbaikan Kamera, Area TTD & Validasi Modal Komponen Titipan

1. **Kamera Langsung (`Buka Kamera`), Drag & Drop & Lampiran PDF:**
   - Sistem memprioritaskan kamera WebRTC (`environment` lalu fallback ke webcam default). Jika browser/koneksi tidak mendukung kamera langsung (misalnya akses HTTP non-localhost), modal menampilkan pemberitahuan agar menggunakan tombol **Pilih File** atau *Drag & Drop* tanpa membuka dialog folder secara paksa.
   - Area lampiran mendukung **Drag & Drop** maupun pilih file berformat gambar (`JPG/PNG/WEBP/GIF`) dan dokumen **PDF** (maks. 10 MB), lengkap dengan pratinjau PDF di daftar & detail titipan.
2. **Area TTD Digital (`h-44`) & Validasi Tahan Pop-up:**
   - Kanvas **TTD Digital Penitip** dan **TTD Digital Pengambil** diperbesar (`480x180` px) dan langsung menyinkronkan data tanda tangan saat goresan selesai.
   - Jika ada isian wajib atau TTD yang terlewat, pop-up **tidak menutup**, menampilkan pesan kesalahan spesifik, dan otomatis mengarahkan (*scroll* + fokus) ke bagian yang belum diisi.

---

## 31. SOP Rincian Transaksi & History Perpindahan Rak pada Identitas Komponen

1. **Rincian Transaksi Keluar / Masuk (`components.show`):**
   - Menampilkan riwayat transaksi masuk, keluar, dan transfer komponen beserta sumber asalnya (dari **Work Request / WRI** atau **Transaksi Komponen** reguler), jumlah, dan petugas pencatat, dilengkapi filter jumlah baris (`10/25/50/Semua`), area *scroll* di tempat, dan tautan **Riwayat Lengkap** ke menu Transaksi Komponen.
2. **History Perpindahan Rak:**
   - Setiap perpindahan rak (baik melalui **Transaksi Transfer Rak** maupun **Edit Komponen**) tercatat otomatis lengkap dengan **Tanggal & Waktu**, **Lokasi Asal → Lokasi Tujuan**, **Sumber Aksi**, dan **Nama User Pelaku**. Jika perpindahan via Edit Komponen disertai stok fisik (`> 0`) antar rak berbeda, sistem juga mencatatnya sebagai transaksi `Transfer Lokasi` (`EDIT-KOMPONEN`).

---

## 32. SOP Penyempurnaan Generator Komponen, Pengaturan 3-Tab Admin Panel, Kolom "Untuk Unit", & Live Radar Kemiripan (`Nama`, `Dimensi`, `Bahan`)

1. **Penghapusan Seksi Manual, Auto-Title Batch, & Pembersihan Tombol Ganda:**
   - Form pop-up pengajuan Tahap 1 (`/generator-komponen`) langsung menampilkan **Daftar Komponen yang Diajukan** tanpa keharusan mengisi judul batch ataupun catatan umum secara manual; backend otomatis membangkitkan judul batch dari nama komponen yang diajukan.
   - Tombol tambah baris duplikat di header atas telah dihapus sehingga hanya tersisa **1 tombol `+ Tambah Komponen`** di **Sticky Footer kiri bawah** dengan *auto-scroll* halus ke kartu komponen baru.
2. **Aturan Kelengkapan Wajib Tahap 1 (Semua Wajib Kecuali Catatan Pengaju):**
   - Setiap baris komponen pada Tahap 1 wajib mengisi: **Nama Komponen**, **Jenis Bahan** (22 material resmi Tabel G dari `bom_code_masters` + bahan non-baja pelengkap), **Kategori Komponen** (dinamis dari `component_categories` aktif), **Tipe Sub Assembly** (dinamis *Single Source of Truth* dari `bom_code_masters` grup `sub_assembly` menampilkan `[KODE] Nama`), **Untuk Unit** (`unit_type`, dinamis *Single Source of Truth* dari `bom_code_masters` grup `karoseri` yaitu `[DT] Dump Truck`, `[TK] Tanki`, `[SP] SPO` + `Umum / Universal`), **Panjang (mm)**, **Diameter / Lebar (mm)**, **Tebal / Tinggi (mm)**, serta melampirkan **Foto / Sketsa / PDF Awal**.
   - Hanya kolom **Catatan Pengaju** yang bersifat opsional.
   - Data `Kategori Komponen`, `Tipe Sub Assembly`, dan `Untuk Unit` otomatis diteruskan lintas Tahap 2 (Verifikasi Engineering), Tahap 3 (Approval Kepala Engineering), otomatis ter-prefill di Tahap 4 (Finalisasi Gudang), dan tersimpan ke tabel `components` (`category`, `component_category_id`, `sub_assembly_type`, `unit_type`) hingga tampil di halaman detail **Master Komponen**.
3. **Pengaturan Generator Komponen 3-Tab Bersih (*Single Source of Truth*) di Admin Panel (`/admin/generator-komponen`):**
   - Administrator dan Supervisor (`role:admin_gudang|supervisor`) mengelola seluruh konfigurasi Generator Komponen & kode BoM resmi PT Hydraxle Perkasa dalam **1 halaman 3-Tab terpadu** (duplikasi tab & rute lama `sub_assembly` & `unit` telah dihapus sesuai Guardrail #8 tanpa menghapus tabel DB lama, dengan *smart redirect* untuk bookmark lama):
     - **Tab 1 — Kategori Komponen** (langsung ke tabel resmi `component_categories` sebagai *Single Source of Truth* dengan penjagaan stabilitas `code`)
     - **Tab 2 — Master Kode BoM (9 Grup Resmi `EPC-FO-018` Rev 0.3 — 98 Kode)** — grup bertanda **`Dipakai Tahap 1`** (*Sub Assembly, Karoseri, Material*) otomatis mengisi dropdown & saran bahan Tahap 1 Gudang, dilengkapi sinkronisasi rename pada pengajuan aktif serta proteksi hapus aman bila sudah terpakai
     - **Tab 3 — Struktur Kode BoM (15 Karakter) + Simulator Live** (`bom_code_structures`, 13 struktur resmi Tabel A & Tabel H)
4. **Live Radar Kemiripan Real-Time (`Nama`, `Dimensi Sama/Mirip`, & `Bahan`) — Split-View 2 Kolom (*Soft Warning*):**
   - Antarmuka pop-up Tahap 1 menggunakan **Split-View 2 Kolom di Desktop** (Form 58% di kiri yang stabil tanpa loncat-loncat + Panel **Radar Cek Database Gudang** 42% sticky di kanan yang mengikuti baris aktif, serta panel *collapsible* di layar mobile).
   - Saat petugas mengetik **Nama Komponen**, memilih/mengetik **Jenis Bahan**, atau mengisi **minimal 2 dimensi (`P`/`L`/`T`)**, sistem memanggil `GET /generator-komponen/check-similar` (debounce 350ms + `AbortController`) serta melakukan deteksi **duplikat antar-baris form** secara instan (0ms client-side):
     - **Master Komponen Resmi (`Component::masterCatalog()`):** 100% mengisolasi komponen non-master `wr_adhoc` (Guardrail #7), menormalkan format dimensi (`600` = `600.0` = `600mm`, `⌀ 32` = `32`, pertukaran `P↔L`), dan mendeteksi secara bertingkat: **Dimensi 3/3 Sama Persis**, **Dimensi Mendekati (toleransi ±10%)**, **Dimensi 2/3 Sama**, **Nama Sama/Mirip/Typo**, serta **Bahan Cocok** (pencocokan grade/profil bahan dengan *anti-noise guard* sehingga pilihan bahan saja tanpa nama/dimensi tidak menimbulkan spam).
     - **Pengajuan Aktif di Batch Generator Lain:** Mencegah pengajuan ganda lintas staf gudang sebelum Engineering selesai memverifikasi.
   - Panel Radar menampilkan status dinamis (*Aman / Mirip Sebagian / Potensi Duplikat Tinggi*), filter cepat (*Semua / Dimensi / Nama*), chip alasan kecocokan, Kode Part, Nama, Dimensi `P×L×T`, Spesifikasi/Bahan, Kategori, Unit, Lokasi Rak, Stok Fisik, dan thumbnail foto klik-zoom (*lightbox*) tanpa memblokir pengiriman apabila komponen secara fisik memang berbeda.

---

## 33. Standar Antarmuka Global Smart Searchable Dropdown (`smart-select.js`)

1. **Penyeragaman Seluruh Dropdown Lintas Modul (74 Elemen `<select>`):**
   - Melalui *Global Progressive Enhancer* (`resources/js/components/smart-select.js` + `resources/css/app.css` yang terhubung otomatis pada siklus Turbo `turbo:load` / `turbo:render` serta `MutationObserver`), seluruh dropdown pada form maupun filter (Generator Komponen, Master Komponen, Work Request, Material Handling, Disposal, ECR, Cycle Count, Label QR, Transaksi, hingga Admin Panel) otomatis tampil seragam bergaya modern (*rounded-xl* putih, ikon panah animasi, sorotan indigo + centang).
2. **Pencarian Mengerucut Multi-Kata & Navigasi Keyboard:**
   - Saat dropdown diklik, **seluruh opsi langsung ditampilkan** bersama kotak pencarian *auto-focus* (`Ketik untuk mencari...`). Mengetik 1 atau beberapa kata langsung mengerucutkan daftar secara *real-time* lengkap dengan sorotan teks cocok (`<mark>`), navigasi keyboard (`↑` / `↓` / `Enter` / `Esc`), serta tampilan *empty state* (`Tidak ditemukan hasil untuk "..."` + tombol `Reset Pencarian`) bila tidak ada opsi cocok.
   - Panel dropdown di-*portal* ke `document.body` (`position: fixed`, `z-index: 90`, *auto-flip* atas/bawah) sehingga kebal terpotong oleh `overflow-hidden` modal/tabel dan membatasi render DOM maksimal `80` baris sekaligus demi kecepatan instan pada daftar > 1.000 part.
3. **Aturan Dropdown Mikro & Sinkronisasi Penuh:**
   - Dropdown mikro paginasi & batas baris (`data-per-page-select`, `name="per_page"`, serta filter jumlah baris pada detail komponen) memakai atribut `data-smart-search="false"` agar tetap tampil modern seragam tanpa kotak cari.
   - Elemen `<select>` asli dipertahankan tersembunyi (`.hpk-ss-native`) dengan proxy sinkronisasi 2 arah penuh terhadap Alpine `x-model` / `@change` / `x-show` / `:disabled`, `live-filter.js` (termasuk tombol Reset), `FormData`, dan validasi HTML5 `required`.

---

## 34. SOP Pemindaian Global QR Scanner (Viewport Anti-Distorsi, Lokasi Slot Spesifik, & Kamera Auto-Collapse)

1. **Lokasi Rak Spesifik & Pencarian Exact-Match Prioritas (`ComponentController::searchApi()`):**
   - Endpoint `/api/components/search` memprioritaskan pencocokan persis (*exact match*) pada kolom `part_number` via indeks terlebih dahulu (mendukung format QR 2-in-1 terbaru `Nama;KodePart` sekaligus *backward-compatible* terhadap stiker 3-in-1 lama `Nama;KodePart;KodeRak`) sebelum melakukan *fallback* pencarian parsial berdasarkan nama, sehingga hasil pemindaian instan dan terhindar dari salah cocok pada part bernama mirip.
   - Hasil pemindaian Global QR Scanner menampilkan **kode slot penyimpanan spesifik** (mis. **`R6-L2-05`**, **`Floor 1A`**, atau **`HOLDING`**) dalam bentuk badge monospace tebal, bukan lagi teks rentang lantai umum (`Rak 6 - Lantai 1-4`).
   - Apabila saldo fisik komponen tersebar di lebih dari 1 slot rak, seluruh kode slot beserta kuantitas masing-masing ditampilkan sekaligus (slot utama disorot biru, slot cadangan berwarna slate) agar operator lapangan langsung mengetahui posisi barang tanpa menebak-nebak.
2. **Kamera Kompak Proporsional (Anti-Distorsi), Fokus Cepat, & Auto-Collapse Pasca-Scan (`layouts/app.blade.php`, `layouts/admin.blade.php`, & `resources/js/utils/qr-scanner.js`):**
   - Pembatasan kompak tinggi viewport (`220–280px` mobile, `240–300px` desktop) diterapkan pada wadah luar (`#global-scanner-viewport` dengan `overflow-hidden` terpusat) **tanpa** memaksa `height` ataupun `object-fit: cover` pada elemen `<video>` (`height: auto`), sehingga rasio aspek video internal `html5-qrcode` tetap 1:1 natural (bebas QR gepeng / melenceng koordinat crop) sementara kolom input manual/Barcode Gun di bawahnya tetap terlihat nyaman.
   - Utilitas terpusat `window.HpkQrScanner` (`resources/js/utils/qr-scanner.js`) mengaktifkan *hardware* `BarcodeDetector` bila didukung browser, memfokuskan format baca (QR Code + barcode industri standar), menggunakan `fps: 15`, `disableFlip: true`, `qrbox` dinamis proporsional (`80%` sisi terkecil hingga `220–240px`), kamera HD ideal (`1280×720`) + *continuous autofocus* dengan *fallback* otomatis aman, serta pengunci sesi (`scannerSessionId` + `await stopCameraScanner()`) anti *race condition* saat menekan **`Scan Lagi`**.
   - Begitu QR/Barcode terbaca, muncul indikator singkat (*"Kode terbaca, mencari komponen..."*) disertai umpan balik getar ringan (bila didukung perangkat), lalu kamera **otomatis berhenti dan terlipat** sehingga kartu hasil komponen langsung tampil di bagian teratas modal tanpa perlu scroll, menghemat baterai tablet, dan mencegah spam pemanggilan API.
   - Operator dapat menekan 1 tombol **`Scan Lagi`** untuk menyalakan kembali kamera guna memindai part berikutnya, atau langsung menembak Barcode Gun / mengetik kode pada kolom input manual di bawah kartu hasil.

---

## 35. SOP Generator ID Number BoM 15 Karakter Resmi PT Hydraxle Perkasa (`EPC-FO-018` Rev 0.3 — Configuration-Driven & Pratinjau *Side-by-Side*)

1. **Arsitektur Configuration-Driven & Kamus Resmi `EPC-FO-018` Rev 0.3 (25-03-2025):**
   - Seluruh **98 kamus kode resmi** (Tabel C–P, termasuk 3 catatan tulisan tangan resmi Engineering: `WB` Wing Box, `LR` Loading Ramp, & `RE` Renault) dan **13 aturan struktur 15 karakter** (Tabel A & Tabel H) disimpan dalam 2 tabel database (`bom_code_masters` & `bom_code_structures`) dan dieksekusi oleh 1 engine terpusat (`BomCodeGeneratorService` + `resources/js/components/bom-code-builder.js`).
   - Penambahan kode baru maupun penambahan struktur **Level 2 Sub Assembly** baru dilakukan 100% melalui antarmuka Admin Panel tanpa perlu mengubah source code.
2. **Standar Pembentukan Kode Tepat 15 Karakter (3 Level BoM):**
   - **Level 1 — Assembly (`A`, Statis):** `A`(1) + Karoseri(2: `DT/TK/SP`) + Body(2, terikat Karoseri) + Panjang cm(3) + Lebar cm(3) + Tinggi cm(3) + Running(1). Contoh: `ADTUT4852300850`.
   - **Level 2 — Sub Assembly (`S`, Dinamis per 11 Sub Assembly Resmi Tabel H):** `S`(1) + Karoseri(2) + Sub Assembly(2: `SF`, `MF`, `SP`, `FP`, `RD`, `LO`, `SA`, `LH`, `ST`, `SR`, `SB`) + Spesifikasi Dinamis Posisi 6–14 (9 karakter sesuai tipe SA, termasuk pengisian otomatis nol tetap `0000` s/d `0000000`) + Running(1). Contoh: `SDTSFD3KY000FI0`.
   - **Level 3 — Component (`C`, Statis):** `C`(1) + Sub Assembly(2) + Material(2: 22 kode resmi Tabel G `P1..KC`) + Panjang cm(3) + Lebar cm(3) + Tinggi/Tebal mm(3) + Running(1). Contoh: `CSFP10307001000`.
3. **Aturan Validasi Ketat Engine Generator:**
   - Hasil generate wajib **tepat 15 karakter** huruf kapital/angka (`A–Z`, `0–9`).
   - Field dimensi 3 digit otomatis menggunakan *leading zero* (`5` → `005`, `85` → `085`, `0` → `000`); field bernilai tetap `0` (`fixed_zero`) diisi otomatis oleh sistem.
   - Validasi relasi induk-anak ditegakkan di frontend & backend: **Tipe Body** wajib sesuai **Tipe Karoseri** terpilih; **Karakter Spesial** wajib sesuai **Tipe Sub Assembly** terpilih (Tabel L–P, atau kode `Universal` dengan induk kosong).
   - Field yang tidak relevan terhadap struktur terpilih tidak ditampilkan pada form.
4. **Pengaturan Admin Panel 3-Tab Bersih (`/admin/generator-komponen`):**
   - **Tab 1 — Kategori Komponen:** Sinkron langsung ke `component_categories`.
   - **Tab 2 — Master Kode BoM (9 Grup Resmi — 98 Kode):** Mengelola 9 grup kamus kode (*Karoseri, Body [induk Karoseri], Sub Assembly, Material, Hidrolik, Material Tambahan, Chassis, Varian, Karakter Spesial [induk Sub Assembly]*) lengkap badge **`Dipakai Tahap 1`** pada grup yang terhubung ke form Gudang, sinkronisasi rename item aktif, toggle aktif/nonaktif, dan proteksi hapus aman terhadap rujukan BoM maupun data operasional.
   - **Tab 3 — Struktur Kode 15 Karakter + Simulator Live:** Menampilkan **Simulator Live Generator 15 Karakter**, daftar 13+ struktur dengan *Visual 15-Slot Color Bar*, tombol **`+ Tambah Struktur Level 2 Baru`** (lengkap preset cepat), dan **Visual Editor Segmen** yang mengunci penyimpanan apabila total panjang segmen ≠ 15 karakter.
5. **Integrasi Operasional Tahap 2 Verifikasi Engineering — 1 Form Tunggal *Side-by-Side* Bersih, Penyatuan Konfirmasi Level BoM, & Auto-Generate Real-Time (`_modal_verify.blade.php` & `_batch_modal_shell.blade.php`):**
   - Tahap 1 Gudang tetap ringkas dengan nomor antrean sementara `GEN-YYYYMM-001` serta dropdown Sub Assembly, Untuk Unit, dan saran Bahan yang otomatis sinkron dari `bom_code_masters`.
   - Modal mode `verify` diperluas (`lg:max-w-6xl`) dengan header item 1 baris tenang (thumbnail & metadata ringkas hanya tampil saat item terlipat) dan **langsung terbuka dalam tata letak *Side-by-Side* 2 Kolom** tanpa tombol penghalang maupun form duplikat:
     - **Kolom Kiri (`lg:col-span-4`):** Kartu putih bersih berisi **Lampiran Langkah 1** (pratinjau Foto klik zoom Lightbox `z-[60]` atau `<iframe>` PDF inline + tombol `Buka PDF Penuh`/`Tab Baru`), daftar minimalis **Data Langkah 1 (Gudang)**, serta drawer terlipat opsional **`Koreksi Data Langkah 1`** (default tertutup; hanya dibuka jika Engineering perlu merevisi kesalahan ketik Gudang).
     - **Kolom Kanan (`lg:col-span-8`) — 1 Kartu Putih Terpadu:**
       1. **`1. Konfirmasi & Lengkapi Data Engineering`:** Menyatukan pemilih **Level BoM (`A` / `S` / `C`)** langsung di urutan paling atas (agar tidak terlewat sebagai blok info pasif), selector Sub Assembly Level 2 (saat `S`), atribut tambahan yang belum ada di Langkah 1, serta 1 baris ringkas **`Dari Langkah 1:`** + toggle **`Sesuaikan`**.
       2. **`Struktur Kode (15 Karakter)`:** Strip tipografi monokrom berlatar terang terbagi garis halus dengan label singkat utuh per segmen (tanpa warna pelangi ramai dan tanpa teks terpotong; hanya memberi sorotan lembut amber pada segmen yang masih kosong), status `15/15 Valid`, selector inline `Running (0–9)`, dan tombol `Copy`.
       3. **`2. Identitas Final & Simpan`:** Berisi `Kode Komponen Final`, `Nama Standar Final`, upload Gambar CAD/Foto resmi opsional, Catatan Verifikasi, dan tombol `Simpan Verifikasi Item`.
   - **Auto-Generate & Auto-Sync Otomatis:** Sejak modal dibuka (`pending_engineering`), apabila data Langkah 1 sudah mencukupi struktur default (mis. Level 3 `C`), backend langsung menjalankan `validateAndAssemble(..., autoRunning: true)` sehingga **Running Number (`0–9`) langsung dicek ke Master DB & antrean aktif** dan **`Kode Komponen Final` langsung terisi kode 15 karakter** (tidak tertahan di `GEN-...`). Setiap perubahan Level atau pelengkapan segmen yang kurang langsung memperbarui `Kode Komponen Final` secara real-time, sambil tetap menjaga proteksi jika Engineering mengedit manual `Kode Final` (mis. akhiran kanan/kiri `R`/`L`) dilengkapi tombol 1-klik `Ikuti Hasil BoM`.
   - Konversi dimensi `mm → cm`/`mm` disertai keterangan asal (mis. `002 cm (22 mm)`) tanpa pernah mengubah ukuran fisik asli (`mm`) di database Master Komponen.








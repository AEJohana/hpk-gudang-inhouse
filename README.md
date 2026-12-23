# HPK Gudang Inhouse (Warehouse Management & Work Request System)

Aplikasi terpadu manajemen pergudangan (*Warehouse Management System* - WMS) dan sistem permintaan kerja antar stasiun mesin (*Work Request Inhouse* - WRI) serta logistik internal (*Material Handling* - MH) milik **PT Hydraxle Perkasa**.

---

## 🚀 Gambaran Umum

Sistem ini dirancang untuk mendigitalisasi dan menyatukan seluruh siklus logistik manufaktur secara terpusat:
1. **Penyimpanan & Stok Gudang (WMS):** Pelacakan posisi fisik barang pada rak-rak gudang (Gedung 1 / Area 1 & Gedung 2 / Area 2 beserta Lantai & Slot), saldo *real-time*, transaksi keluar-masuk (*inbound*, *outbound*, *transfer*, *return*), dan *Cycle Counting* (Stok Opname).
2. **Work Request Inhouse (WRI):** Permintaan komponen/material antar 15 departemen stasiun mesin secara digital, verifikasi berjenjang (*Smart Approval*), perutean mesin otomatis (*Auto-Routing*), pengerjaan parsial (cicilan), dan peringatan keterlambatan pengerjaan (> 3 hari).
3. **Material Handling (MH) Command Center:** Pengaturan penjemputan (*pickup*), transit, dan distribusi fisik material antar stasiun mesin dengan bantuan pemindai kamera QR Code *real-time*.
4. **Engineering & Quality Assurance:** Pengelolaan perubahan komponen (*Engineering Change Request* - ECR) dan afkir material (*Disposal & Scrap*).
5. **Keamanan & Otoritas Hak Akses (RBAC):** Pembatasan menu dan aksi operasional berbasis peran (*Role-Based Access Control*) dan departemen menggunakan Spatie Permission.

---

## 🛠️ Tech Stack

- **Backend:** Laravel 10 (PHP 8.1+)
- **Frontend:** Laravel Blade, Alpine.js, Tailwind CSS (100% Offline Pure On-Premise Asset, Bebas CDN Luar)
- **Database:** MySQL (Database: `hpk_gudang`)
- **Build Tool:** Vite (Kompilasi Lokal `public/build/`)
- **Pustaka Utama:**
  - `spatie/laravel-permission` (Manajemen Peran & Izin Pengguna)
  - `html5-qrcode` (Pemindaian Barcode & QR Code via Kamera Browser Lokal di `public/js/`)
  - `chillerlan/php-qrcode` (Pembangkit Kode QR Backend SVG / Base64 Offline)
  - `FontAwesome Free` & `Poppins Font` (Lokal Offline di `public/vendor/` & `public/fonts/`)
- **Autentikasi:** Laravel Breeze dengan Bcrypt Password Hashing

---

## 🏢 15 Departemen Resmi

Sistem mengadopsi 15 departemen standar pabrik yang termigrasi dari basis data acuan perusahaan:
1. `Laser`
2. `M1` (Mesin Center 1)
3. `UNP`
4. `Sharing`
5. `Band Saw`
6. `Aksesoris`
7. `Press`
8. `Hydraulic`
9. `CNC`
10. `Sharing & Bending`
11. `Gudang`
12. `SPO`
13. `Robot`
14. `Uji 1`
15. `Uji 2`

---

## 📦 Modul Utama Aplikasi

1. **Dashboard (Beranda Dinamis):** Menampilkan modul-modul kartu yang hanya diizinkan untuk peran yang sedang login.
2. **Gudang & Lokasi Rak (Master Rak Satu Pintu):** Pengaturan terpusat Gedung, Area/Zona, Kode Rak/Floor, serta jumlah Lantai & Slot tanpa batas (termasuk slot berbeda per lantai) lengkap dengan tampilan **Detail Isi Rak** (`/locations-master`), fitur **Cetak & Download PDF Label Kode Rak (Grid A4 4×17)** mencakup cetak per rak, **cetak massal multi-rak/floor langsung dari Daftar Master Rak** (checkbox per baris + Pilih Semua lintas halaman, area `HOLDING` otomatis dilewati, pilihan mode *Semua Slot + Kosong* maupun *Hanya Terisi*), serta **Modal Cetak Slot Pilihan / Pengganti Label Rusak lintas rak** (gabung beberapa slot dari rak berbeda dalam 1 lembar A4 hemat kertas via ketik/paste cepat atau dropdown `Rak → Lantai → Slot` + jumlah copy), terintegrasi langsung dengan pemilih posisi Rak/Lantai/Slot (*stepper*) di Master Komponen.
3. **Master Data Komponen:** Database material dengan tipe spesifikasi, min/max stok, payload QR code, rute pengerjaan mesin (`process_route`), ekspor Excel saldo komponen (`Kode Komponen`, `Nama Komponen`, `Kategori`, `Lokasi Rak`, `Saldo Komponen`), dan penyimpanan foto/gambar teknik luring (*pure local offline on-premise* terpusat di server jaringan `Z:\08.Project\04. HPK Digitalisasi Program\04. Gudang-Komponen\Komonpen Gudang In House` dan Direct UNC `\\192.168.1.150\...` pada mode pengembangan Windows, dengan redundansi cadangan lokal di `D:\Ali Magang\KOMPONEN` saat offline, atau mount NAS Linux `/mnt/nas-gudang/Gudang Komponen In House` pada mode produksi via `ComponentPhotoStorageService`) dengan konfigurasi `COMPONENT_EXTERNAL_PHOTO_DIR` dan toggle lingkungan `COMPONENT_ENABLE_GDRIVE_FALLBACK=false`. Sistem menerapkan otomatisasi komprehensif: simpan langsung & auto-rename kode part fisik untuk upload form/kamera, auto-download & simpan lokal untuk impor Excel bertautan GDrive/web (dengan batas aman maks 200 baris & 30 link foto per batch, *pre-flight check* & *strict NAS write* dengan rollback penuh bila NAS terputus, serta opsi *custom update* duplikat tanpa mengubah stok fisik), auto-detection cerdas tanpa tautan untuk berkas fisik yang sudah ada di folder master NAS (cukup simpan berkas dengan nama `[kode_item].[ext]`), resiliensi terhadap *case-sensitivity* sistem operasi Linux (ekstensi huruf kapital `.JPG`, `.PNG`, `.PDF` dan nama part berspasi/raw), serta normalisasi path Linux otomatis. Dilengkapi dukungan dokumen cetak biru CAD (`.pdf`) hingga 15MB, interactive zoom lightbox & PDF modal viewer di stasiun kerja (*work center*), artisan command audit & sinkronisasi `components:check-nas`, ekspor gdrive `components:export-to-local`, perintah pembersihan dummy aman `components:clean-dummies`, serta streaming gateway HTTP terisolasi (`/components/{component}/photo-stream`) berbasis `StreamedResponse` berkecepatan tinggi. Berkas sumber acuan resmi tersinkronisasi di `Data Acuan Resmi\Form Work Request - Data komponen.csv`.
4. **Transaksi Komponen:** Pencatatan arus barang (*Inbound*, *Outbound*, *Transfer*) dengan alur yang disederhanakan: 1 tombol tunggal `[ + Transaksi ]` di header `/transactions`, 3 tab jenis transaksi terarah, **Searchable Combobox kode slot murni (`R1-L1-04`, `Floor 1B`, `HOLDING`) dengan ketik *live filter* real-time** tanpa label *"Rak 1"* maupun teks area dummy (`Area Fabrikasi & Staging Trailer`), prioritas otomatis slot berstok pada *Ambil dari Rak*, **default centang otomatis *Pindah Rak Sepenuhnya* khusus tab Transfer Rak** (tetap bisa di-uncheck untuk pindah sebagian), **dukungan relokasi alamat komponen berstok `0` (Opsi A — khusus Transfer Penuh, tanpa membuat baris stok `0` sampah)**, **proteksi slot tujuan sudah terisi (tanpa barter)** dengan penanda `Terisi (N Part)` di dropdown + kotak peringatan penghuni + checkbox konfirmasi *Gabungkan ke slot yang sama* (area transit `HOLDING` selalu bebas dituju), **penyembunyian & pemblokiran komponen ad-hoc WR (`NEW-...` / `source = 'wr_adhoc'`) khusus pada tab Barang Masuk & Transfer Rak** (dropdown, scan QR `?master_only=1`, deteksi penghuni slot, & validasi backend — sementara tab Barang Keluar tetap menampilkannya), **transaksi multi-rak/multi-slot dalam 1 kode transaksi (`1 Komponen (N Slot)`)** meliputi **Barang Keluar otomatis kuras rak cadangan stok paling sedikit dulu → alamat utama terakhir** (plus edit manual per slot) dan **Barang Masuk default 1 rak utama + tombol opsional *Bagi ke Beberapa Rak* (*Bagi Rata* / manual)** serta pencocokan *slot-safe* pada barang masuk WR, dukungan pindah antar-slot di dalam rak yang sama (`R1-L1-01 → R1-L2-04`), pembaruan alamat Master Komponen hingga Lantai & Slot, pencatatan riwayat `from_specific_code` & `to_specific_code` pada `transaction_items` (tampil di Detail, Cetak Slip, & Export Excel), eliminasi kolom SPK/PO, pengisian tanggal real-time terkunci (*readonly*), tata letak metadata anti-collision, **Cetak Massal Hemat Kertas (Bulk Print @2 Slip per 1 Lembar A4)** via multi-select checkbox, pemecahan otomatis **1 komponen = 1 kode transaksi**, serta **Export Excel Transaksi Komponen** (`/transactions/export`) 5 kolom ringkas.
5. **Komponen Titipan (`/komponen-titipan`):** Modul pencatatan barang titipan sementara di gudang (terisolasi 100% dari tabel `components` Master Komponen dan `stock_balances`) dilengkapi foto barang, tanggal titip, nama PIC penitip, **Canvas Tanda Tangan Digital** langsung di layar (penitip & pengambil), sistem **pengambilan parsial**, serta **Detail Riwayat Timeline** (siapa yang menitipkan dan siapa yang mengambil beserta TTD digitalnya).
6. **Work Request Inhouse (WRI):**
   - Penomoran otomatis `WRI/YYYYMMDD/...`.
   - *Hybrid Smart Approval* & **Approval Bolak-Balik Ka. Pengaju Pra-Verifikasi Penerima** (Operator membutuhkan verifikasi Ka. Bagian; SPV/Admin otomatis lolos; pilihan prioritas **Normal** / **Urgent** murni informasi tambahan; selama Ka. Penerima belum memverifikasi, Ka. Pengaju bebas mengubah keputusan 2-tombol `Setujui` ↔ `Tolak` langsung tanpa form alasan dengan audit otomatis & `lockForUpdate()`, dan akses langsung terkunci permanen setelah Ka. Penerima memverifikasi).
   - Kolom Komponen Antrean WR menampilkan informasi **Kategori Komponen** di bawah kode part (`-` bila kategori kosong atau komponen *non-master*).
   - Seluruh tombol aksi lintas modul (*Material Handling*, Tambah/Import/Edit Komponen, Transaksi, ECR, Disposal, Label QR, Cycle Count) disembunyikan otomatis (`@can`) bila pengguna tidak memiliki hak aksesnya.
   - Prasyarat Penerima (Departemen tujuan tidak dapat melihat/memproses tiket sebelum disetujui Pengaju).
   - Pengerjaan Parsial (*Cicilan*) dengan pelacakan kuota bertahap (`Parsial > ...`).
   - Pop-up Kuantitas Minimalis: Input kuantitas cepat dengan *hero stepper* touch-friendly (`[-]` / `[+]`), shortcut instan `[Semua / Max]`, dan *collapsible defect drawer* tanpa membuat layar bising (*non-cluttered*).
   - Auto-Update Saldo Fisik: Saat tiket berstatus `Sudah Diambil`, stok di rak tujuan otomatis bertambah dan transaksi `inbound` resmi tercatat.
   - Peringatan Keterlambatan (> 3 Hari) & Quick Filter Interaktif: Banner peringatan merah prominen (*"Peringatan! Terdapat X Work Request yang tertunda lebih dari 3 hari"*) sesuai desain operasional pabrik, lengkap dengan tombol `[ 🔻 Lihat yang Terlambat ]` dan reset toggle `[ ✕ Tampilkan Semua ]`, badge lencana merah pada tabel & kartu, peringatan pada modal detail, serta eliminasi seluruh istilah asing "SLA".
   - Unified 4-Status Control Bar & Streamlined Search: Perampingan antrean tiket menjadi 4 kategori operasional (*Perlu Verifikasi, Sedang Proses, Siap Ambil, Selesai*) dengan eliminasi kontrol dobel, penghapusan tombol toggle semu scope dept, sinkronisasi 5 kartu KPI interaktif, dan perluasan kotak pencarian cepat.
   - Cetak Dokumen WR Resmi 3 Rangkap: Pemicu cetak mutlak (Approval Pengaju & Penerima Diterima + Operator pengerjaan ditugaskan) dengan format triplicate slip (Pemohon, Mesin, Gudang) dalam 1 lembar kertas A4, QR Code lokal vektor SVG, 4 kolom tanda tangan resmi, dan antrean cetak massal (*Bulk Print*) di `/work-requests/print-queue`.
6. **Material Handling (Command Center):** 4 Tab operasional (*Tasks Pickup*, *Tasks Transit*, *Tasks Distribution*, *Tasks History*) dilengkapi pemindai kamera QR Code langsung, filter periode riwayat (*Hari Ini*, *3 Hari Terakhir*, *7 Hari Terakhir* bawaan, *30 Hari Terakhir*, *Semua Tgl*), serta pagination (*30 / 50 / 100* baris per halaman).
7. **Engineering Change Request (ECR):** Workflow revisi part **1-tahap tanpa QC** (Revisi Nama/Dimensi/Gambar CAD, Pergantian Part Alternatif, & Discontinue) dengan pemisahan kewenangan Opsi 1A terhadap *Edit Data Komponen* (Keterangan/Catatan & data gudang bebas edit; Nama/Dimensi/CAD terkontrol ECR dengan mode koreksi typo khusus Admin), analisis dampak real-time (stok rak & WR aktif), update otomatis Master Komponen (`Rev.1`, `Rev.2`), preset RBAC default (Admin, Supervisor, Staff & Operator Gudang), cetak dokumen A4 formal (2 blok TTD), serta 4 kartu KPI interaktif + *Centered Floating Control Dock* `data-live-filter`.
7B. **Generator Komponen (`/generator-komponen` — Mode Demo, Pop-up Turn-Based ala WR) & Pengaturan Admin 3-Tab *Single Source of Truth* (`/admin/generator-komponen` — Standar Resmi BoM 15 Karakter `EPC-FO-018` Rev 0.3):** Alur 4 tahap pengajuan komponen baru multi-item dalam 1 batch (`CG-YYYYMM-001`, *auto-title* dari item, 1 tombol tunggal `+ Tambah Komponen` di Sticky Footer + *auto-scroll*) yang seluruh prosesnya berjalan lewat **Pop-up Modal On-Demand (AJAX)** & **Tabel Command Berbasis Giliran (*Turn-Based*)** dengan progres mini 4 tahap (`Ajukan → Cek Eng → Acc → Finalisasi`), tombol aksi aktif khusus pemilik giliran + Pop-up Detail Timeline pemantauan, sinkronisasi KPI/tabel otomatis tanpa reload, serta auto-kompresi foto > 1 MB & deteksi dini error upload PHP. Pop-up Pengajuan Tahap 1 mengusung **Split-View 2 Kolom (*Live Radar Cek Database Gudang* sticky di kanan desktop & *collapsible* di mobile)** dengan seluruh kolom wajib kecuali Catatan Pengaju: Nama, Jenis Bahan (22 material resmi Tabel G + pelengkap), **Kategori Komponen**, **Tipe Sub Assembly** (`[SF] Subframe` s/d `[SB] Safety Block`), **Untuk Unit** (`[DT] Dump Truck`, `[TK] Tanki`, `[SP] SPO`, & `Umum / Universal`), 3 Dimensi `P`/`L`/`T`, & Foto/PDF. Pada **Pengaturan Generator Komponen 3-Tab Bersih di Admin Panel (`/admin/generator-komponen`)**, Admin & Supervisor mengelola **Tab 1 Kategori Komponen** (sinkron `component_categories`), **Tab 2 Master Kode BoM** (`bom_code_masters` — 9 grup resmi `EPC-FO-018` Rev 0.3 berisi 98 kode termasuk `WB`/`LR`/`RE` sekaligus sumber tunggal dropdown Sub Assembly, Untuk Unit, & saran Bahan Tahap 1), serta **Tab 3 Struktur Kode 15 Karakter + Simulator Live** (`bom_code_structures` — 13 struktur resmi Level 1 `A`, Level 2 `S` dinamis `SF/MF/SP/FP/RD/LO/SA/LH/ST/SR/SB`, & Level 3 `C` dengan Visual Editor segmen wajib 15 karakter). Pada **Tahap 2 Verifikasi Engineering (`lg:max-w-6xl`)**, tampilan **1 Form Tunggal *Side-by-Side* bersih & tenang langsung terbuka** (tanpa 2 pengisian duplikat dan bebas warna pelangi ramai): sisi kiri (`36%`) menampilkan kartu putih **Lampiran Langkah 1 (klik zoom Lightbox / PDF inline), Data Langkah 1 (Gudang), & drawer terlipat opsional `Koreksi Data Langkah 1`**, berdampingan dengan **1 kartu putih terpadu** di sisi kanan (`64%`) berisi **`1. Konfirmasi & Lengkapi Data Engineering`** (menyatukan pemilih **Level BoM `A`/`S`/`C`** bersama atribut yang belum lengkap + 1 baris ringkas `Dari Langkah 1:` & toggle `Sesuaikan`), **strip tipografi monokrom `Struktur Kode (15 Karakter)`** dengan label singkat utuh + inline Running `0–9`, serta **`2. Identitas Final & Simpan`** yang **otomatis meng-generate kode 15 karakter + cek Running Number sejak modal dibuka dan auto-sync real-time ke `Kode Komponen Final`** (tetap bebas edit manual mis. akhiran `R`/`L`) → Approval Kepala Engineering → Finalisasi Staff Gudang ke `components` (`source = 'master'`) dengan promosi foto staging ke NAS/Mirror pasca-commit. Dilengkapi 5 izin granular (`generator-komponen.*`).
8. **Disposal & Scrap:** Pengajuan afkir material dengan pelacakan estimasi berat (kg), nilai sisa (*salvage value*), dan bukti foto; kini diseragamkan dengan 4 kartu KPI interaktif, *Centered Floating Control Dock* (tab status termasuk *Ditolak*, filter kategori scrap, live search `data-live-filter`), dan tabel putih bersih `<x-empty-state>`.
9. **Cetak Label QR:** Pembangkit dan pencetak label barcode/QR untuk komponen (mendukung printer Thermal 70×45mm & Sheet A4). Memuat payload komposit **2-in-1 bebas rak (`Nama Komponen;Kode Komponen`)** yang terpisah total dari stiker alamat fisik rak (*Master Rak → Cetak Kode Rak*) sehingga stiker komponen tidak pernah usang saat pindah rak, lebih cepat dipindai kamera, dan 100% *backward-compatible* dengan stiker 3-in-1 lama di Global QR Scanner (lokasi rak multi-slot terkini selalu dibaca *real-time* dari database). Seluruh template cetak komponen — baik **Lembar A4** (*Label QR Rak* 3-blok Grid 20/HVS & *Label QR Kartu* 2-kolom) maupun **Thermal 70×45mm** (`print_thermal` & `master_components/qr-label`) — tampil bersih tanpa baris `Kode Rak` / badge `RAK:` dengan tipografi yang lebih lega. 100% terisolasi khusus **Master Komponen (`masterCatalog()`, bebas `wr_adhoc`)**, antrean kerja otomatis fokus ke tab **Menunggu Dicetak** (*default* `status=pending`), 3 kartu indikator KPI interaktif (*Menunggu Dicetak*, *Selesai Dicetak*, *Total Permintaan*), **Centered Control Dock** dengan **Filter Lokasi Rak / Belum Punya Rak**, **Filter Jenis Label** (*Semua / Label QR Rak / Label QR Kartu*), pencarian live-filter, dan opsi **`Semua Data`** (maks. 2.000 baris, *opt-in* khusus `/qr-requests`, mode baris kompak anti *image storm*). Dari Floating Action Bar (kirim `ids_json` kebal `max_input_vars` + pilih **Urutan Cetak**: *Kode Part A–Z*, *Nama A–Z*, atau *Alamat Rak*), halaman **Pusat Paket Cetak & Download PDF (`print_sheet`)** otomatis **memisahkan mutlak file `QR_Rak_...pdf` vs `QR_Kartu_...pdf`** serta **memecah per 200 stiker (= 10 halaman A4)** lengkap tombol **`Download Semua (.ZIP)`**, **`Download PDF`**, dan **`Lihat & Print`** per bagian (100% offline via `jsPDF` + `qrcode`). Formulir `/qr-requests/create` mendukung **6 Mode Pemilihan** (*Satuan* lengkap *Sliding Preview*, **Semua Komponen** bebas rak + filter Kategori & Status Rak, *Berdasarkan Rak/Floor + Sub-filter Lantai*, *Belum Punya Rak/HOLDING*, *Tempel Kode Part / Bulk Paste*, & *Part Baru / Baru Pindah Rak*), **Panel Preview + Checklist** dengan checkbox header 1-klik lintas halaman, filter cepat (`Belum Pernah QR`, `Hanya Stok > 0`), **Keranjang Anti-Duplikat, Edit Qty Inline, & Paginasi Keranjang $O(1)$** hingga **2.000 tiket/pengajuan** (*chunked bulk insert*) untuk 2 format label (*Label QR Rak* `@10` stiker/set & *Label QR Kartu* 1:1).
10. **Cycle Counting (Stok Opname):** Rekonsiliasi fisik vs sistem dengan pencatatan deviasi kuantitas dan persetujuan penyesuaian; kini diseragamkan dengan 4 kartu KPI interaktif (*Sedang Dihitung*, *Review Supervisor*, *Selesai Rekonsiliasi*, *Total Opname*), *Centered Floating Control Dock* (tab status, filter zona dinamis, live search `data-live-filter`), dan tabel putih bersih `<x-empty-state>`.
11. **Manajemen Pengguna & Otoritas (RBAC):** Pengaturan akun, penetapan tingkatan role (`Supervisor`, `Admin`, `Kepala`, `Staff`, `Operator`) dan area operasional (`Gudang`, `Mesin Center`, `Material Handling`, `Engineering`), matriks terkurasi **37 hak akses granular murni** (termasuk `lokasi-rak.*`, 5 izin `generator-komponen.*` Demo Mode, serta preset default **Staff Engineering** untuk cross-check/eliminasi & **Kepala Engineering** untuk approval), dan reset cache izin otomatis.
12. **Log Aktivitas & Audit Trail Sistem (`/activities` & `/admin/audit-logs`):** Pusat pemantauan jejak operasional pengguna terpadu dengan perekam otomatis `ActivityLogger` (mencatat login/logout, penerbitan & approval WRI, pengerjaan mesin, defect/reject, material handling, transaksi stok, upload master komponen/CAD, dan cetak QR), dilengkapi 4 kartu indikator KPI interaktif, filter multi-kriteria (rentang waktu, modul, user, event), pencarian teks bebas, dan modal viewer payload JSON diff.
13. **Hierarki Navigasi Panel Admin & Pusat Kendali Administrator (`/admin/dashboard`):** Tata kelola navigasi intuitif dua tingkat; seluruh tombol `Kembali` pada submenu admin (`users`, `roles`, `categories`, `uoms`, `locations`, `departments`, `generator-komponen`, `settings`, `operational-settings`, `audit-logs`) konsisten mengarahkan pengguna kembali ke Pusat Kendali Administrator (`route('admin.dashboard')`), serta tombol pintas `[ < Kembali ke WMS ]` pada dashboard admin untuk kembali ke beranda logistik utama (`route('dashboard')`).
14. **Sidebar Drawer Menawan ("5. Elegant Glass"):** Desain navigasi samping modern berbasis kaca semi-transparan (*Frosted Glass*), logo resmi PT. Hydraxle Perkasa (`logo_hpk.webp`), subjudul identitas "WMS In-House Karoseri", kapsul navigasi Royal Blue kontras (`#1a56db`), serta kartu profil eksekutif di bagian bawah dengan indikator online dan konfirmasi logout.
15. **Sistem Pengaturan Profil & Ubah Username (`/profile`):** Tata letak kartu tunggal bertingkat (*single-column stacked layout*) yang dilengkapi pembaruan nama lengkap, alamat email, dan **Username Akun Unik** dengan leading icon `@`, validasi format `alpha_dash`, avatar squircle HPK Blue, dan tombol aksi kata sandi anti-hilang.
16. **Sistem Pop-Up Konfirmasi & Notifikasi Feedback Global (3 Pola Interaksi Ergonomis):**
    - **Pola 1 (Modal Konfirmasi):** Menggantikan 100% dialog `confirm()` bawaan browser pada aksi berisiko (*Logout, Kosongkan Keranjang QR/WRI, Tolak Tiket, Setujui Opname, Hapus User/Master Data, Reset Denah*).
    - **Pola 2 (Floating Glass Toast HUD):** Notifikasi melayang di kanan atas layar dengan countdown timer 3.5 detik, non-intrusive tanpa memblokir ritme kerja operator.
    - **Pola 3 (Milestone Success Modal):** Dialog tengah layar pencapaian besar untuk Serah-Terima Gudang WRI (+ auto stok masuk), Pembuatan Tiket WRI baru, dan Persetujuan Rekonsiliasi Opname.
17. **Unified Smart Searchable Dropdown Global (`smart-select.js`):** Menyeragamkan seluruh dropdown `<select>` di seluruh modul aplikasi menjadi komponen dropdown modern (*100% offline, zero dependency*) dengan panel floating anti-clipping, pencarian mengerucut multi-kata *auto-focus* + highlight teks + pesan *empty state*, navigasi keyboard penuh (`↑`/`↓`/`Enter`/`Esc`), sinkronisasi 2 arah Alpine/Turbo/Live-Filter, serta tampilan ringkas tanpa kotak cari khusus dropdown mikro paginasi (`per_page` / jumlah baris).

---

## 🔒 Aturan Pengembangan & Keamanan (Guardrails)

Dalam menjaga integritas kode dan basis data operasional, setiap developer dan AI Agent wajib mematuhi panduan pada [.gemini/rules/guardrails.md](.gemini/rules/guardrails.md):
- **NO BLIND OVERWRITE:** Jangan pernah menimpa file Blade, Controller, atau JS secara utuh. Gunakan modifikasi baris presisi agar fitur eksisting tidak hilang.
- **ZERO DATABASE REGRESSION:** Dilarang keras menjalankan `migrate:fresh` atau `db:wipe` pada database operasional `hpk_gudang`.
- **ISOLATED AUTOMATED TESTING:** Seluruh pengujian otomatis dijalankan pada database memori SQLite (`:memory:`) terisolasi:
  ```powershell
  php artisan test --filter=WorkRequestAuthorizationTest
  ```
- **SINKRONISASI DOKUMENTASI WAJIB:** Setiap kali ada pembaruan fitur atau logika, file dokumentasi Markdown (`.md`) wajib diperbarui secara simultan.

---

## 📚 Tautan Dokumentasi Terkait

- [about.md](about.md) - Analisis Arsitektur dan Rincian Seluruh Modul WMS & WRI
- [docs/PANDUAN_STRUKTUR_FOLDER_DAN_FRAMEWORK.md](docs/PANDUAN_STRUKTUR_FOLDER_DAN_FRAMEWORK.md) - Buku Panduan Resmi Struktur Folder, Arsitektur Framework Laravel, Node.js & Esensi Berkas Sistem
- [docs/MIGRASI_LOG_WR_SPREADSHEET.md](docs/MIGRASI_LOG_WR_SPREADSHEET.md) - Buku Panduan Migrasi Data Historis & SOP Pemutakhiran CSV (Runbook Bab 12)
- [docs/PANDUAN_MIGRASI_DAN_KLASIFIKASI_DATA.md](docs/PANDUAN_MIGRASI_DAN_KLASIFIKASI_DATA.md) - Panduan Aturan Migrasi Ulang CSV & Daftar Klasifikasi Data Riil vs Dummy/Uji Coba
- [docs/SOP_DAN_ALUR_PROSES.md](docs/SOP_DAN_ALUR_PROSES.md) - SOP Operasional, Diagram Alur Proses, dan Aturan Bisnis (BR-01 s/d BR-14)
- [SESSION_RESUME_AKSES_AKUN.md](SESSION_RESUME_AKSES_AKUN.md) - Log Checkpoint Proyek, Pemetaan Hak Akses & Riwayat Implementasi
- [GEMINI.md](GEMINI.md) - Panduan Kerja AI Agent
- [System WR lama/README.md](System%20WR%20lama/README.md) - Arsip Historis Sistem Google Apps Script & Sheets (Legacy)

---

## ⚡ Perintah Cepat Pemutakhiran Data WR (Spreadsheet Sync Cheat Sheet)

Jika berkas `System WR lama/Spreadsheet/Form Work Request - Log WR.csv` diperbarui dengan data pabrik terbaru:
```powershell
# 1. Simulasi uji coba aman (Dry-Run, tanpa ubah database)
php artisan wr:migrate-legacy-spreadsheet --sync --dry-run

# 2. Eksekusi pemutakhiran riil (Smart UPSERT, Zero Stock, Presisi 100%)
php artisan wr:migrate-legacy-spreadsheet --sync

# 3. Unduh foto fisik baru jika ada (Opsional)
php artisan wr:download-legacy-photos

# 4. Validasi integritas data otomatis
php artisan test --filter=LegacyWrMigrationTest
```
Rincian prosedur lengkap dan pencegahan kegagalan tercatat di [docs/MIGRASI_LOG_WR_SPREADSHEET.md](docs/MIGRASI_LOG_WR_SPREADSHEET.md#12-panduan-operasional-resmi-pemutakhiran-csv--migrasi-ulang-di-masa-depan-production-cutover--sync-runbook).

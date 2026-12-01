# Panduan Migrasi Ulang Data & Klasifikasi Data Riil vs Dummy (HPK Gudang Inhouse)

Dokumen ini disusun khusus agar **Pemilik Sistem / User, Tim IT, maupun AI Agent** memiliki acuan yang sangat jelas saat suatu hari ingin **melakukan migrasi ulang dari file CSV/Excel sistem lama** (*Data Komponen* maupun *Log WR / Proses*).

> [!CAUTION]
> **RINGKASAN ATURAN EMAS (WAJIB DIBACA SEBELUM MIGRASI ULANG):**
> 1. File CSV dari program lama (`Data komponen.csv` dan `Log WR.csv`) **HANYA** berisi data **Komponen, Saldo Awal Rak, Work Request, dan Log Proses / Material Handling**.
> 2. Data **Transaksi Komponen, Label QR, Log Aktivitas (Audit Trail), ECR, Disposal, Cycle Count, dan Akun User** **TIDAK ADA** di dalam file CSV tersebut.
> 3. Oleh karena itu, saat diminta migrasi ulang *Komponen* dan/atau *Proses WR*, sistem/AI Agent **DILARANG KERAS** menjalankan reset penuh (`full wipe`) yang ikut menghapus Transaksi, Label QR, Audit Log, maupun data modul lain yang tidak ada di CSV!

---

## 1. Catatan Pembelajaran dari Cutover 27 November 2026

Pada tanggal **27 November 2026 (08:47 WIB / 01:47 UTC)** sempat dijalankan reset penuh pra-Go-Live (`system:cutover-reset`) menggunakan 2 file CSV baru. Hal tersebut memunculkan beberapa dampak yang menjadi pelajaran permanen:

1. **Mengapa Total Tabel `components` Terlihat 1.008 (Padahal Master Resmi 799)?**
   - **799 item** berstatus `source = 'master'` berasal dari `Form Work Request - Data komponen.csv` dan **tampil di menu Master Komponen**.
   - **209 item** berstatus `source = 'wr_adhoc'` (kode `NEW-YYYYMMDD-...`) adalah komponen sementara ("buat lewat aja") yang berasal dari pengajuan WR lama bertanda `"Baru"` pada `Log WR.csv`. Item ini **bukan dummy**, melainkan dibutuhkan agar 200+ tiket WR historis tidak kehilangan nama barangnya, dan **100% disembunyikan dari menu Master Komponen & Safety Stock**.
2. **Mengapa Transaksi Komponen, Label QR, dan Audit Log Sempat Kosong?**
   - Reset lama (`RESET_TABLES_ORDERED`) mengosongkan 14 tabel sekaligus, termasuk `transactions`, `qr_requests`, dan `activity_log`. Karena file CSV hanya mengisi ulang `components`, `stock_balances`, dan `work_requests`, maka modul yang tidak ada di CSV ikut kosong sampai akhirnya dipulihkan kembali dari backup `storage/app/backups/hpk_gudang_pre_cutover_20261127_014706.sql` melalui perintah `php artisan history:restore-pre-cutover`.
3. **Pengaman Permanen di Kode Sistem:**
   - Perintah `php artisan system:cutover-reset` kini sudah dilengkapi pengaman **`--scope=wr-only`** dan kunci otomatis penolakan (`--force-wipe-operational`) agar tidak pernah lagi menghapus `transactions`, `qr_requests`, `ecrs`, `disposals`, `cycle_counts`, maupun `activity_log` secara tidak sengaja saat melakukan migrasi ulang CSV.

---

## 2. Matriks Aturan: Data yang BOLEH Disinkronkan vs DILARANG Dihapus saat Migrasi CSV Ulang

Jika suatu hari Anda meminta: *"Tolong migrasi ulang Komponen dan Proses WR dari file CSV terbaru"*, ikuti tabel aturan mutlak di bawah ini:

| Nama Data / Modul | Ada di CSV Lama? | Boleh Dihapus saat Migrasi Komponen & Proses? | Tindakan yang Benar Saat Migrasi Ulang |
| :--- | :---: | :---: | :--- |
| **Riwayat Proses WR & Material Handling** (`work_requests`, `work_request_steps`, `work_request_logs`) | **Ya** (`Log WR.csv`) | **Jangan langsung hapus semua** (kecuali diminta ganti total antrean WR) | Gunakan `php artisan wr:migrate-legacy-spreadsheet --sync` agar tiket lama ter-update aman tanpa merusak tiket baru dari web. Jika terpaksa reset WR saja, pakai `--scope=wr-only` setelah backup `.sql`. |
| **Master Komponen Resmi** (`components` `source='master'`) | **Ya** (`Data komponen.csv`) | **Tidak perlu dihapus total** (risiko putus relasi ke Transaksi & Label QR) | Gunakan sinkronisasi/impor aman (`import:csv-komponen`) agar kode komponen yang sudah terpakai di Transaksi & QR tetap terhubung. |
| **Komponen Sementara WR** (`components` `source='wr_adhoc'`) | **Ya** (dari baris `"Baru"` di `Log WR.csv`) | **Jangan dihapus** selama tiket WR-nya masih dipakai | Otomatis di-reuse berdasarkan nama & dimensi saat migrasi WR, dan tetap tersembunyi dari Master Komponen. |
| **Saldo Stok Rak** (`stock_balances`) | **Sebagian** (hanya saat cutover awal) | **DILARANG DIHAPUS / DIUBAH** saat migrasi WR biasa | **Zero Stock Disturbance**: Migrasi WR/proses tidak boleh mengubah 1 pcs pun saldo stok gudang kecuali user secara eksplisit meminta import ulang saldo awal rak. |
| **Transaksi Komponen** (`transactions`, `transaction_items`) | **TIDAK ADA** | **DILARANG KERAS DIHAPUS** | Wajib **DIPERTAHANKAN UTUH**. |
| **Pengajuan & Riwayat Cetak Label QR** (`qr_requests`) | **TIDAK ADA** | **DILARANG KERAS DIHAPUS** | Wajib **DIPERTAHANKAN UTUH**. |
| **Log Aktivitas & Audit Sistem** (`activity_log`) | **TIDAK ADA** | **DILARANG KERAS DIHAPUS** | Wajib **DIPERTAHANKAN UTUH**. |
| **ECR, Disposal, Cycle Count (Opname)** (`ecrs`, `disposals`, `cycle_counts`) | **TIDAK ADA** | **DILARANG KERAS DIHAPUS** | Wajib **DIPERTAHANKAN UTUH**. |
| **Akun Pengguna, Hak Akses, Departemen, Lokasi Rak & Pengaturan** (`users`, `roles`, `permissions`, `departments`, `locations`, `settings`) | **TIDAK ADA** | **DILARANG KERAS DIHAPUS** | Wajib **DIPERTAHANKAN UTUH**. |

---

## 3. Klasifikasi Lengkap: Mana Data DUMMY / TES dan Mana DATA RIIL OPERASIONAL

Daftar ini menjadi pegangan mutlak agar saat pembersihan data tidak pernah salah membedakan data uji coba dengan data kerja pabrik yang asli.

### A. Data DUMMY & UJI COBA (BOLEH Dihapus / Diabaikan Bila Ditemukan)

#### 1. Daftar 15 Kode Part Dummy Seeder & Tes Manual (`CleanDummyComponentsCommand`)
14 part dummy bawaan seeder awal pengembang:
- `CSFP10300250082` — Bracket Mounting Depan Hino (Seeder Rak 3)
- `ACC-UBT-M20` — Baut U-Bolt Chassis M20 x 350mm + Double Nut
- `ACC-TRN-HIN` — Trunnion Bushing Set Hino FM Rear Suspension
- `HYD-CYL-160` — Silinder Hidrolik Telescopic 5-Stage 160mm
- `HYD-PMP-082` — Hydraulic Gear Pump 82L Bi-Rotational
- `HYD-PTO-HIN` — Power Take-Off (PTO) Transmission Hino FM260
- `HYD-VLV-001` — Pneumatic Tipping Control Valve Karoseri
- `RAW-PLT-006` — Pelat Baja Hardox 450 Tebal 6mm (Floor Plate)
- `RAW-UNP-150` — Baja Profil Kanal UNP 150 x 75 x 6.5mm (6m)
- `FST-BLT-M16` — Baut High Tensile Hex Grade 8.8 M16 x 50mm + Nut
- `CHM-CAT-PUE` — Topcoat Polyurethane HPK Dark Grey (20 Liter)
- `HYD-CYL-200` — Silinder Hidrolik Telescopic Heavy 200mm Karoseri
- `ACC-MNT-DUT` — Mounting Dudukan Kabin Dutro Heavy Karoseri
- `RAW-PLT-HAR` — Pelat Hardox 450 Tahan Aus 10mm x 1.5m x 6m

Part tes manual yang sudah ditandai sebagai uji coba:
- `NEW-20261026-LAGL` — Part Tes Manual Pengguna (*"cek cek"*)
- `NEW-20261120-FJNL` — Part Tes WR cepat (*"Uji coba"*, sempat muncul di audit log pra-cutover, tidak masuk master)

#### 2. Nomor Dokumen Dummy Seeder Awal (`TransactionSeeder` / Seeder)
- Work Request Dummy: `WRI-202610-0001`, `WRI-202610-0002`
- Transaksi Dummy: `TRX-IN-202610-001`, `TRX-OUT-202610-001`
- Batch Stok Dummy: `LOT-2026-HIN`
- ECR / Disposal / Label QR / Cycle Count Dummy: `ECR-2026-10-001`, `DSP-2026-10-001`, `QR-REQ-202610-001`, `CC-202610-001`

#### 3. Catatan Uji Coba / Data Lama Yang Sudah Dikonfirmasi Dihapus / Tidak Dipulihkan (30 Nov 2026)
- **2 Transaksi Manual Uji Coba (11 Nov 2026):** `TRX-IN-202611-2E60` (catatan *"uji coba"*) dan `TRX-OUT-202611-3YMG` (catatan *"uji coba keluar"*).
- **2 Transaksi Berkode Komponen Lama Tidak Terdaftar:** `TRX/IN-WRI/20261110/HKST8` dan `TRX/IN-WRI/20261110/K6VLX` yang memakai kode lama `SD3RD0240060550-1` (sudah dilewati sesuai konfirmasi user).
- **1 Pengajuan Label QR Berkode Tidak Terdaftar:** `QR-REQ-202610-688` dengan kode `CSBP10190151430` (sudah dilewati sesuai konfirmasi user).

#### 4. Akun Bawaan Seeder Sistem (`users` ID `#423`–`#427`)
Kelima akun di bawah ini adalah akun bawaan seeder awal aplikasi (dipakai sebagai akun standar/pengujian peran, pertahankan kecuali administrator memutuskan menonaktifkannya):
- `admin` — Budi Santoso (`admin_gudang`)
- `spv_gudang` — Agus Wijaya (`supervisor`)
- `operator` — Rahmat Hidayat (`operator`)
- `engineer` — Dedi Pratama (`staff` / mesin center)
- `qc` — Hendra Kusuma (`staff` / gudang)

---

### B. DATA RIIL OPERASIONAL PABRIK (DILARANG KERAS DIHAPUS)

Seluruh data berikut adalah **aset operasional asli PT Hydraxle Perkasa**:
1. **799 Komponen Master Resmi** (`components` dengan `source = 'master'`) beserta foto & PDF gambar tekniknya.
2. **209 Komponen Sementara WR** (`components` dengan `source = 'wr_adhoc'`) yang menopang histori pengajuan `"Baru"` di spreadsheet (*bukan dummy*, walau tidak ditampilkan di katalog Master Komponen).
3. **648 Catatan Saldo Stok Rak** (`stock_balances`) dan seluruh titik **Lokasi Rak** (`locations`, Zona A s/d F).
4. **900 Tiket Work Request & 3.340 Log Proses/Material Handling** (termasuk 761 riwayat serah terima Material Handling yang sah).
5. **21 Transaksi Komponen Asli (`TRX/IN-WRI/...`)** yang telah dipulihkan dari hasil terima barang WR, ditambah seluruh transaksi baru setelah Go-Live.
6. **12 Pengajuan Label QR Valid (`qr_requests`)** yang telah dipulihkan, ditambah seluruh pengajuan label baru setelah Go-Live.
7. **333+ Catatan Audit / Log Aktivitas Sistem (`activity_log`)** (mencatat rekam jejak kerja pengguna secara kronologis).
8. **9 Akun Karyawan Pabrik Aktif (`users` ID `#428`–`#642`):**
   - `eka.johana` (Eka Arya Johana)
   - `rchmnalha` (Ali Rachman Hakim)
   - `Panji` (Pak Panji)
   - `Denis` (Denis)
   - `Nurdin` (Pak Nurdin)
   - `Fajar_M1` (Pak Fajar)
   - `MH Denis` (Denis Rifai)
   - `JONI` (JONI KUSWANTO)
   - `Nasrul` (Pak Nasrul)
   - serta seluruh akun karyawan baru yang didaftarkan kemudian.

---

## 4. Prosedur Aman Jika Ingin Migrasi Ulang CSV di Masa Depan

Setiap kali ada pembaruan file `Data komponen.csv` atau `Log WR.csv`:

1. **Langkah 1 — Wajib Backup Database Terlebih Dahulu (Zero Risk):**
   ```powershell
   php artisan system:cutover-reset --backup-only
   ```
   Pastikan file `.sql` terbaru terbentuk di `storage/app/backups/`.

2. **Langkah 2 — Pilih Jalur Sesuai Kebutuhan (Jangan Reset Penuh):**
   - **Kasus A (Hanya Tambah/Update Proses WR terbaru dari `Log WR.csv`):**
     Jalankan sinkronisasi aman tanpa menghapus data apapun:
     ```powershell
     php artisan wr:migrate-legacy-spreadsheet --sync --dry-run
     php artisan wr:migrate-legacy-spreadsheet --sync
     ```
   - **Kasus B (Hanya Update Qty Stok dari `Data komponen.csv` tanpa menimpa rak/kategori web + opsional part baru):**
     Gunakan mode aman `--stock-only` (dapat ditambah `--add-new-masters` bila ingin sekalian mendaftarkan master baru):
     ```powershell
     php artisan import:csv-komponen --stock-only --add-new-masters --dry-run
     php artisan import:csv-komponen --stock-only --add-new-masters
     ```
   - **Kasus B2 (Hanya Tambah/Update Komponen Penuh dari `Data komponen.csv`):**
     Jalankan simulasi terlebih dahulu lalu impor tanpa menyentuh transaksi/QR/audit log (kategori eksisting tetap dipertahankan):
     ```powershell
     php artisan import:csv-komponen --dry-run
     php artisan import:csv-komponen
     ```
   - **Kasus C (Benar-benar ingin mengganti total data WR & log prosesnya saja dari CSV):**
     Gunakan mode terbatas `--scope=wr-only` (mengamankan Komponen, Saldo Stok, Transaksi, Label QR, dan Audit Log):
     ```powershell
     php artisan system:cutover-reset --scope=wr-only --confirm
     php artisan wr:migrate-legacy-spreadsheet
     ```
     *Catatan:* Periksa setelahnya apakah ada baris `transactions` dengan `reference_document` `WR/...` yang `work_request_id`-nya perlu disambungkan ulang (contoh: `TRX/IN-WRI/20261123/EDRJJ`).

3. **Langkah 3 — Larangan Keras:**
   - **JANGAN** pernah menjalankan `php artisan migrate:fresh`, `php artisan db:wipe`, ataupun `php artisan system:cutover-reset` (mode `full`) pada database operasional `hpk_gudang`.
   - Sistem kini memblokir otomatis `system:cutover-reset` mode `full` apabila masih ada isi di tabel `transactions`, `qr_requests`, `cycle_counts`, `disposals`, `ecrs`, atau `activity_log`, kecuali secara sadar diberikan izin ganda `--force-wipe-operational`.

4. **Langkah 4 — Catatan Pemulihan Darurat (Jika Terjadi Kesalahan Migrasi Non-CSV):**
   - Jika suatu saat modul riwayat non-CSV perlu dipulihkan selektif dari file backup `.sql` tertentu tanpa mengubah saldo stok, gunakan:
     ```powershell
     php artisan history:restore-pre-cutover --file=storage/app/backups/NAMA_FILE_BACKUP.sql --dry-run
     php artisan history:restore-pre-cutover --file=storage/app/backups/NAMA_FILE_BACKUP.sql
     ```

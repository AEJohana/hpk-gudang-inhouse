<?php

namespace Database\Seeders;

use App\Models\Department;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class AdminSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Reset cached roles and permissions
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        // 1. The 32 Tailored Permissions (Presisi & Terhubung ke Fitur Riil)
        $tailoredPermissions = [
            // Work Request Inhouse (6)
            'work-request.view',        // Akses Utama Menu & Lihat Daftar WRI
            'work-request.create',      // Sub-Akses: Buat Tiket WRI Baru
            'work-request.process',     // Sub-Akses: Eksekusi Pengerjaan Mesin, Advance Step & Lapor Defect
            'work-request.approve',     // Sub-Akses: Otorisasi Approval Ka. Bagian Pengaju & Penerima
            'work-request.print',       // Sub-Akses: Cetak Lembar WRI, Kanban & Label Barcode
            'work-request.safety-stock',// Sub-Akses: Tab Pemantauan Part Kritis & Order Cepat

            // Material Handling (3)
            'material-handling.view',   // Lihat Dashboard & Logistik MH
            'material-handling.manage', // Eksekusi MH Pickup, Transit, Drop & Scan
            'material-handling.process', // Sub-Akses: Eksekusi Serah-Terima MH

            // Gudang & Lokasi Rak (4)
            'lokasi-rak.view',          // Lihat Daftar Gudang, Lokasi Rak & Detail Isi Rak
            'lokasi-rak.create',        // Tambah Titik Rak / Pallet Baru
            'lokasi-rak.edit',          // Edit Konfigurasi Rak (Gedung, Zona, Lantai & Slot)
            'lokasi-rak.delete',        // Hapus Titik Rak (Hanya jika kosong / tanpa riwayat)

            // Master Komponen (5)
            'master-komponen.view',     // Lihat Katalog & Detail Komponen
            'master-komponen.create',   // Tambah Komponen & Import Data Excel/CSV
            'master-komponen.edit',     // Edit Spesifikasi, Foto, & Safety Stock
            'master-komponen.delete',   // Hapus Data Master Komponen
            'master-komponen.export',   // Export Excel Data Saldo Komponen

            // Transaksi Komponen (2)
            'transaksi-komponen.view',   // Lihat Riwayat Kartu Stok & Mutasi Barang
            'transaksi-komponen.create', // Catat Mutasi Masuk, Keluar, Transfer, & Retur

            // Label QR (3)
            'label-qr.view',            // Lihat Antrean & Riwayat Pengajuan Label QR
            'label-qr.create',          // Ajukan Permintaan Cetak Label QR Baru
            'label-qr.print',           // Eksekusi Cetak Label (Thermal, A4 Rak/Kartu, & Bulk)

            // ECR (3)
            'ecr.view',                 // Lihat Daftar & Detail Pengajuan ECR
            'ecr.create',               // Ajukan Form Revisi Desain Komponen (ECR)
            'ecr.approve',              // Otorisasi Persetujuan / Penolakan ECR

            // Disposal (3)
            'disposal.view',            // Lihat Daftar Pengajuan Afkir / Scrap
            'disposal.create',          // Ajukan Afkir Material Rusak
            'disposal.approve',         // Otorisasi Verifikasi QC & Penyelesaian Pemusnahan

            // Cycle Count (3)
            'cycle-count.view',         // Lihat Sesi & Riwayat Stock Opname
            'cycle-count.create',       // Buka Sesi Opname & Input Hasil Hitung Fisik
            'cycle-count.approve',      // Otorisasi Rekonsiliasi & Penyesuaian Saldo Stok

            // Generator Komponen - Demo Mode (5)
            'generator-komponen.view',     // Akses Menu & Lihat Daftar Generator Komponen
            'generator-komponen.create',   // Ajukan Pembuatan Komponen Baru (Tahap Gudang)
            'generator-komponen.verify',   // Verifikasi Kode, Copy ERP, Upload CAD & Eliminasi (Tahap Engineering)
            'generator-komponen.approve',  // Approval / Penolakan Batch (Tahap Kepala Engineering)
            'generator-komponen.finalize', // Lengkapi Rak/Safety Stock/UoM & Sahkan ke Master (Tahap Staff Gudang)

            // Log Aktivitas & Audit (1)
            'audit-log.view',           // Akses Menu & Lihat Rekam Jejak Audit Sistem
        ];

        foreach ($tailoredPermissions as $perm) {
            Permission::firstOrCreate(['name' => $perm, 'guard_name' => 'web']);
        }

        // Hapus izin lama yang tidak ada di daftar 34 permissions presisi
        Permission::whereNotIn('name', $tailoredPermissions)->delete();

        // 2. Setup Roles & Sync Permissions
        // Role: Admin Gudang (Super User)
        $roleAdmin = Role::firstOrCreate(['name' => 'admin_gudang', 'guard_name' => 'web']);
        $roleAdmin->syncPermissions(Permission::all());

        // Role: Supervisor / Ka. Bagian (Pengaju & Manajerial)
        $roleSupervisor = Role::firstOrCreate(['name' => 'supervisor', 'guard_name' => 'web']);
        $roleSupervisor->syncPermissions([
            'lokasi-rak.view', 'lokasi-rak.create', 'lokasi-rak.edit', 'lokasi-rak.delete',
            'master-komponen.view',
            'transaksi-komponen.view',
            'ecr.view', 'ecr.create', 'ecr.approve',
            'disposal.view', 'disposal.approve',
            'label-qr.view', 'label-qr.print',
            'cycle-count.view', 'cycle-count.approve',
            'audit-log.view',
            // WRI & MH
            'work-request.view',
            'work-request.create',
            'work-request.process',
            'work-request.approve',
            'work-request.print',
            'work-request.safety-stock',
            'material-handling.view',
            'material-handling.manage',
            'material-handling.process',
        ]);

        // Role: Operator (Hak akses spesifik diberikan per-user via checklist matrix berdasarkan area kerja)
        $roleOperator = Role::firstOrCreate(['name' => 'operator', 'guard_name' => 'web']);
        $roleOperator->syncPermissions([]);

        // Role Baru: Operator Mesin Fabrikasi (Penerima: Laser, SB, M1, UNP, Robot)
        $roleOperatorMesin = Role::firstOrCreate(['name' => 'operator_mesin', 'guard_name' => 'web']);
        $roleOperatorMesin->syncPermissions([
            'master-komponen.view',
            'label-qr.view',
            // WRI (Hanya melihat tiket mesinnya, proses pengerjaan, dan cetak lembar kerja)
            'work-request.view',
            'work-request.process',
            'work-request.print',
        ]);

        // Role Baru: Operator Material Handling (MH Lapangan)
        $roleOperatorMH = Role::firstOrCreate(['name' => 'operator_mh', 'guard_name' => 'web']);
        $roleOperatorMH->syncPermissions([
            'label-qr.view',
            'label-qr.print',
            'work-request.view',
            'material-handling.view',
            'material-handling.manage',
            'material-handling.process',
        ]);

        // Role: Quality Control (QC)
        $roleQC = Role::firstOrCreate(['name' => 'qc', 'guard_name' => 'web']);
        $roleQC->syncPermissions([
            'master-komponen.view',
            'ecr.view', 'ecr.create', 'ecr.approve',
            'disposal.view', 'disposal.approve',
            'work-request.view',
        ]);

        // Role: Engineering Karoseri
        $roleEngineering = Role::firstOrCreate(['name' => 'engineering', 'guard_name' => 'web']);
        $roleEngineering->syncPermissions([
            'master-komponen.view', 'master-komponen.create', 'master-komponen.edit',
            'ecr.view', 'ecr.create',
            'work-request.view',
        ]);

        // Role: Kepala (Hak akses spesifik diberikan per-user via checklist matrix berdasarkan area kerja)
        $roleKepala = Role::firstOrCreate(['name' => 'kepala', 'guard_name' => 'web']);
        $roleKepala->syncPermissions([]);

        // Role: Staff (Hak akses spesifik diberikan per-user via checklist matrix berdasarkan area kerja)
        $roleStaff = Role::firstOrCreate(['name' => 'staff', 'guard_name' => 'web']);
        $roleStaff->syncPermissions([]);

        // 5. Hubungkan Pengguna Awal ke Master Departemen & Sync Role
        $deptGudang = Department::where('code', '11')->first();
        $deptM1 = Department::where('code', '2')->first();
        $deptLaser = Department::where('code', '1')->first();
        $deptUji1 = Department::where('code', '14')->first();

        $users = User::all();
        foreach ($users as $user) {
            // Assign department_id and work_area
            if (!$user->work_area) {
                if ($user->hasRole('operator_mesin') || $user->hasRole('engineering')) {
                    $user->work_area = 'mesin_center';
                } elseif ($user->hasRole('operator_mh')) {
                    $user->work_area = 'material_handling';
                } else {
                    $user->work_area = 'gudang';
                }
            }

            if (!$user->department_id) {
                if ($user->hasRole('admin_gudang') || $user->username === 'admin') {
                    $user->department_id = $deptGudang?->id;
                    $user->can_access_all_departments = true; // Admin has global access (*)
                } elseif ($user->hasRole('supervisor') || $user->username === 'spv_gudang') {
                    $user->department_id = $deptGudang?->id;
                } elseif ($user->hasRole('operator') || $user->username === 'operator') {
                    $user->department_id = $deptGudang?->id;
                } elseif ($user->hasRole('engineering')) {
                    $user->department_id = $deptM1?->id ?? $deptGudang?->id;
                } elseif ($user->hasRole('qc')) {
                    $user->department_id = $deptUji1?->id ?? $deptGudang?->id;
                }
            }
            $user->save();

            if ($user->role && Role::where('name', $user->role)->where('guard_name', 'web')->exists()) {
                $user->syncRoles([$user->role]);
            }
        }
    }
}

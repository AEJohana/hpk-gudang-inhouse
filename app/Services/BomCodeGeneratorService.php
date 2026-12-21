<?php

namespace App\Services;

use App\Models\BomCodeMaster;
use App\Models\BomCodeStructure;
use App\Models\Component;
use App\Models\ComponentGeneratorItem;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class BomCodeGeneratorService
{
    public const REQUIRED_TOTAL_LENGTH = 15;

    /**
     * Daftar 98 kode kamus resmi PT Hydraxle Perkasa (Dokumen EPC-FO-018 Ver 1.0, Revisi 0.3, 25-03-2025 — Tabel C s/d P).
     * Menjadi sumber tunggal bagi migrasi awal & migrasi sinkronisasi agar fresh test dan produksi 100% identik.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function officialMasterSeedRows(): array
    {
        return [
            // 1. Tipe Karoseri (Tabel C — 2 karakter)
            ['group_key' => 'karoseri', 'code' => 'DT', 'name' => 'Dump Truck', 'description' => 'Karoseri Dump Truck (Tabel C)', 'parent_group_key' => null, 'parent_code' => null, 'sort_order' => 10],
            ['group_key' => 'karoseri', 'code' => 'TK', 'name' => 'Tanki', 'description' => 'Karoseri Tanki air, fuel, CPO, chemical, lubeservice (Tabel C)', 'parent_group_key' => null, 'parent_code' => null, 'sort_order' => 20],
            ['group_key' => 'karoseri', 'code' => 'SP', 'name' => 'SPO', 'description' => 'Karoseri SPO: Trailer, Wing Box, Self Loader, Cargo, Flat Deck, Compactor, dll. (Tabel C)', 'parent_group_key' => null, 'parent_code' => null, 'sort_order' => 30],

            // 2. Tipe Body (Tabel E — 2 karakter, induk Tipe Karoseri)
            // Induk DT (Dump Truck)
            ['group_key' => 'body', 'code' => 'UT', 'name' => 'UType', 'description' => 'Body Dump Truck model UType (Tabel E)', 'parent_group_key' => 'karoseri', 'parent_code' => 'DT', 'sort_order' => 10],
            ['group_key' => 'body', 'code' => 'KO', 'name' => 'Kotak', 'description' => 'Body Dump Truck model Kotak (Tabel E)', 'parent_group_key' => 'karoseri', 'parent_code' => 'DT', 'sort_order' => 20],
            ['group_key' => 'body', 'code' => 'SE', 'name' => 'Scow End', 'description' => 'Body Dump Truck model Scow End (Tabel E)', 'parent_group_key' => 'karoseri', 'parent_code' => 'DT', 'sort_order' => 30],
            ['group_key' => 'body', 'code' => 'CB', 'name' => 'Coal Body', 'description' => 'Body Dump Truck model Coal Body (Tabel E)', 'parent_group_key' => 'karoseri', 'parent_code' => 'DT', 'sort_order' => 40],
            ['group_key' => 'body', 'code' => 'MO', 'name' => 'Monoque', 'description' => 'Body Dump Truck model Monoque (Tabel E)', 'parent_group_key' => 'karoseri', 'parent_code' => 'DT', 'sort_order' => 50],
            // Induk TK (Tanki)
            ['group_key' => 'body', 'code' => 'TW', 'name' => 'Tank water', 'description' => 'Body Tanki air / Tank water (Tabel E)', 'parent_group_key' => 'karoseri', 'parent_code' => 'TK', 'sort_order' => 60],
            ['group_key' => 'body', 'code' => 'TF', 'name' => 'Tank Fuel', 'description' => 'Body Tanki BBM / Tank Fuel (Tabel E)', 'parent_group_key' => 'karoseri', 'parent_code' => 'TK', 'sort_order' => 70],
            ['group_key' => 'body', 'code' => 'TO', 'name' => 'Tank CPO', 'description' => 'Body Tanki CPO (Tabel E)', 'parent_group_key' => 'karoseri', 'parent_code' => 'TK', 'sort_order' => 80],
            ['group_key' => 'body', 'code' => 'TC', 'name' => 'Tank Chemical', 'description' => 'Body Tanki Chemical (Tabel E)', 'parent_group_key' => 'karoseri', 'parent_code' => 'TK', 'sort_order' => 90],
            ['group_key' => 'body', 'code' => 'TL', 'name' => 'Tank Lubeservice', 'description' => 'Body Tanki Lubeservice (Tabel E)', 'parent_group_key' => 'karoseri', 'parent_code' => 'TK', 'sort_order' => 100],
            // Induk SP (SPO)
            ['group_key' => 'body', 'code' => 'HC', 'name' => 'Human Carrier', 'description' => 'Body SPO Human Carrier (Tabel E)', 'parent_group_key' => 'karoseri', 'parent_code' => 'SP', 'sort_order' => 110],
            ['group_key' => 'body', 'code' => 'FD', 'name' => 'Flat Deck', 'description' => 'Body SPO Flat Deck (Tabel E)', 'parent_group_key' => 'karoseri', 'parent_code' => 'SP', 'sort_order' => 120],
            ['group_key' => 'body', 'code' => 'C1', 'name' => 'Cargo 1 Way', 'description' => 'Body SPO Cargo 1 Way (Tabel E)', 'parent_group_key' => 'karoseri', 'parent_code' => 'SP', 'sort_order' => 130],
            ['group_key' => 'body', 'code' => 'C3', 'name' => 'Cargo 3 Way', 'description' => 'Body SPO Cargo 3 Way (Tabel E)', 'parent_group_key' => 'karoseri', 'parent_code' => 'SP', 'sort_order' => 140],
            ['group_key' => 'body', 'code' => 'C5', 'name' => 'Cargo 5 Way', 'description' => 'Body SPO Cargo 5 Way (Tabel E)', 'parent_group_key' => 'karoseri', 'parent_code' => 'SP', 'sort_order' => 150],
            ['group_key' => 'body', 'code' => 'C7', 'name' => 'Cargo 7 Way', 'description' => 'Body SPO Cargo 7 Way (Tabel E)', 'parent_group_key' => 'karoseri', 'parent_code' => 'SP', 'sort_order' => 160],
            ['group_key' => 'body', 'code' => 'C9', 'name' => 'Cargo 9 Way', 'description' => 'Body SPO Cargo 9 Way (Tabel E)', 'parent_group_key' => 'karoseri', 'parent_code' => 'SP', 'sort_order' => 170],
            ['group_key' => 'body', 'code' => 'CA', 'name' => 'Cargo bakbesi', 'description' => 'Body SPO Cargo bakbesi (Tabel E)', 'parent_group_key' => 'karoseri', 'parent_code' => 'SP', 'sort_order' => 180],
            ['group_key' => 'body', 'code' => 'CC', 'name' => 'Cargo Crane', 'description' => 'Body SPO Cargo Crane (Tabel E)', 'parent_group_key' => 'karoseri', 'parent_code' => 'SP', 'sort_order' => 190],
            ['group_key' => 'body', 'code' => 'TR', 'name' => 'Trailer', 'description' => 'Body SPO Trailer (Tabel E)', 'parent_group_key' => 'karoseri', 'parent_code' => 'SP', 'sort_order' => 200],
            ['group_key' => 'body', 'code' => 'CO', 'name' => 'Compactor', 'description' => 'Body SPO Compactor (Tabel E)', 'parent_group_key' => 'karoseri', 'parent_code' => 'SP', 'sort_order' => 210],
            ['group_key' => 'body', 'code' => 'SL', 'name' => 'Self Loader', 'description' => 'Body SPO Self Loader (Tabel E)', 'parent_group_key' => 'karoseri', 'parent_code' => 'SP', 'sort_order' => 220],
            ['group_key' => 'body', 'code' => 'HB', 'name' => 'Hi Blow', 'description' => 'Body SPO Hi Blow (Tabel E)', 'parent_group_key' => 'karoseri', 'parent_code' => 'SP', 'sort_order' => 230],
            ['group_key' => 'body', 'code' => 'WB', 'name' => 'Wing Box', 'description' => 'Body SPO Wing Box (catatan resmi Engineering pada Tabel E)', 'parent_group_key' => 'karoseri', 'parent_code' => 'SP', 'sort_order' => 240],
            ['group_key' => 'body', 'code' => 'LR', 'name' => 'Loading Ramp', 'description' => 'Body SPO Loading Ramp (catatan resmi Engineering pada Tabel E)', 'parent_group_key' => 'karoseri', 'parent_code' => 'SP', 'sort_order' => 250],

            // 3. Tipe Sub Assembly (Tabel D & F — 2 karakter, 11 resmi HPK)
            ['group_key' => 'sub_assembly', 'code' => 'SF', 'name' => 'Subframe', 'description' => 'Rangka bawah / Subframe dudukan body dan hidrolik (Tabel D & F)', 'parent_group_key' => null, 'parent_code' => null, 'sort_order' => 10],
            ['group_key' => 'sub_assembly', 'code' => 'MF', 'name' => 'Main Frame', 'description' => 'Rangka utama / lantai bak (Tabel D & F)', 'parent_group_key' => null, 'parent_code' => null, 'sort_order' => 20],
            ['group_key' => 'sub_assembly', 'code' => 'SP', 'name' => 'Side Panel', 'description' => 'Dinding samping kanan/kiri (Tabel D & F)', 'parent_group_key' => null, 'parent_code' => null, 'sort_order' => 30],
            ['group_key' => 'sub_assembly', 'code' => 'FP', 'name' => 'Front Protector', 'description' => 'Dinding depan / Front Protector (Tabel D & F)', 'parent_group_key' => null, 'parent_code' => null, 'sort_order' => 40],
            ['group_key' => 'sub_assembly', 'code' => 'RD', 'name' => 'Rear Door', 'description' => 'Pintu belakang & mekanisme pengunci (Tabel D & F)', 'parent_group_key' => null, 'parent_code' => null, 'sort_order' => 50],
            ['group_key' => 'sub_assembly', 'code' => 'LO', 'name' => 'Lodge', 'description' => 'Lodge / dudukan penyangga (Tabel D & F)', 'parent_group_key' => null, 'parent_code' => null, 'sort_order' => 60],
            ['group_key' => 'sub_assembly', 'code' => 'SA', 'name' => 'Spatbor', 'description' => 'Spatbor / fender roda (Tabel D & F)', 'parent_group_key' => null, 'parent_code' => null, 'sort_order' => 70],
            ['group_key' => 'sub_assembly', 'code' => 'LH', 'name' => 'Lamp Holder', 'description' => 'Rumah lampu & bracket kelistrikan belakang (Tabel D & F)', 'parent_group_key' => null, 'parent_code' => null, 'sort_order' => 80],
            ['group_key' => 'sub_assembly', 'code' => 'ST', 'name' => 'Stabilizer', 'description' => 'Unit stabilizer hidrolik / mekanik (Tabel D & F)', 'parent_group_key' => null, 'parent_code' => null, 'sort_order' => 90],
            ['group_key' => 'sub_assembly', 'code' => 'SR', 'name' => 'Side Protector', 'description' => 'Pengaman samping / Side Protector (Tabel D & F)', 'parent_group_key' => null, 'parent_code' => null, 'sort_order' => 100],
            ['group_key' => 'sub_assembly', 'code' => 'SB', 'name' => 'Safety Block', 'description' => 'Penyangga pengaman bak saat servis (Tabel D & F)', 'parent_group_key' => null, 'parent_code' => null, 'sort_order' => 110],

            // 4. Tipe Material (Tabel G — 2 karakter, 22 material resmi)
            ['group_key' => 'material', 'code' => 'P1', 'name' => 'Plat Hitam', 'description' => 'Material Plat Hitam / SPHC / SS400 (Tabel G)', 'parent_group_key' => null, 'parent_code' => null, 'sort_order' => 10],
            ['group_key' => 'material', 'code' => 'P2', 'name' => 'Plat Stainless', 'description' => 'Material Plat Stainless Steel (Tabel G)', 'parent_group_key' => null, 'parent_code' => null, 'sort_order' => 20],
            ['group_key' => 'material', 'code' => 'P3', 'name' => 'Plat Steel Plate ST52', 'description' => 'Material Plat Steel Plate ST52 (Tabel G)', 'parent_group_key' => null, 'parent_code' => null, 'sort_order' => 30],
            ['group_key' => 'material', 'code' => 'P4', 'name' => 'Plat Hardox', 'description' => 'Material Plat Hardox wear plate (Tabel G)', 'parent_group_key' => null, 'parent_code' => null, 'sort_order' => 40],
            ['group_key' => 'material', 'code' => 'P5', 'name' => 'Plat SM490', 'description' => 'Material Plat SM490 high tensile (Tabel G)', 'parent_group_key' => null, 'parent_code' => null, 'sort_order' => 50],
            ['group_key' => 'material', 'code' => 'PS', 'name' => 'Plat Strip', 'description' => 'Material Plat Strip / Flat Bar (Tabel G)', 'parent_group_key' => null, 'parent_code' => null, 'sort_order' => 60],
            ['group_key' => 'material', 'code' => 'T1', 'name' => 'Tube Seamless Sch 40', 'description' => 'Pipa Tube Seamless Schedule 40 (Tabel G)', 'parent_group_key' => null, 'parent_code' => null, 'sort_order' => 70],
            ['group_key' => 'material', 'code' => 'T2', 'name' => 'Tube Seamless Sch 80', 'description' => 'Pipa Tube Seamless Schedule 80 (Tabel G)', 'parent_group_key' => null, 'parent_code' => null, 'sort_order' => 80],
            ['group_key' => 'material', 'code' => 'T3', 'name' => 'Tube hitam', 'description' => 'Pipa Tube hitam (Tabel G)', 'parent_group_key' => null, 'parent_code' => null, 'sort_order' => 90],
            ['group_key' => 'material', 'code' => 'A1', 'name' => 'As ST-41', 'description' => 'Besi As ST-41 (Tabel G)', 'parent_group_key' => null, 'parent_code' => null, 'sort_order' => 100],
            ['group_key' => 'material', 'code' => 'A2', 'name' => 'As ST-60', 'description' => 'Besi As ST-60 / S45C (Tabel G)', 'parent_group_key' => null, 'parent_code' => null, 'sort_order' => 110],
            ['group_key' => 'material', 'code' => 'A3', 'name' => 'As Beton polos', 'description' => 'Besi As Beton polos (Tabel G)', 'parent_group_key' => null, 'parent_code' => null, 'sort_order' => 120],
            ['group_key' => 'material', 'code' => 'A4', 'name' => 'As Beton ulir', 'description' => 'Besi As Beton ulir (Tabel G)', 'parent_group_key' => null, 'parent_code' => null, 'sort_order' => 130],
            ['group_key' => 'material', 'code' => 'HA', 'name' => 'Hollow bar', 'description' => 'Material Hollow bar (Tabel G)', 'parent_group_key' => null, 'parent_code' => null, 'sort_order' => 140],
            ['group_key' => 'material', 'code' => 'HS', 'name' => 'Hollow Square', 'description' => 'Material Pipa Hollow Square (Tabel G)', 'parent_group_key' => null, 'parent_code' => null, 'sort_order' => 150],
            ['group_key' => 'material', 'code' => 'HR', 'name' => 'Hollow Rectangular', 'description' => 'Material Pipa Hollow Rectangular (Tabel G)', 'parent_group_key' => null, 'parent_code' => null, 'sort_order' => 160],
            ['group_key' => 'material', 'code' => 'UN', 'name' => 'UNP', 'description' => 'Material Profil Kanal U / UNP (Tabel G)', 'parent_group_key' => null, 'parent_code' => null, 'sort_order' => 170],
            ['group_key' => 'material', 'code' => 'IW', 'name' => 'IWF', 'description' => 'Material Profil Baja IWF (Tabel G)', 'parent_group_key' => null, 'parent_code' => null, 'sort_order' => 180],
            ['group_key' => 'material', 'code' => 'HE', 'name' => 'H-Beam', 'description' => 'Material Profil Baja H-Beam (Tabel G)', 'parent_group_key' => null, 'parent_code' => null, 'sort_order' => 190],
            ['group_key' => 'material', 'code' => 'HX', 'name' => 'Hexagonal', 'description' => 'Material Besi Hexagonal (Tabel G)', 'parent_group_key' => null, 'parent_code' => null, 'sort_order' => 200],
            ['group_key' => 'material', 'code' => 'SI', 'name' => 'Siku', 'description' => 'Material Besi Siku / Angle Bar (Tabel G)', 'parent_group_key' => null, 'parent_code' => null, 'sort_order' => 210],
            ['group_key' => 'material', 'code' => 'KC', 'name' => 'Kayu Campur', 'description' => 'Material Kayu Campur (Tabel G)', 'parent_group_key' => null, 'parent_code' => null, 'sort_order' => 220],

            // 5. Tipe Hidrolik (Tabel I — 2 karakter)
            ['group_key' => 'hydraulic', 'code' => 'D1', 'name' => 'ADR 7', 'description' => 'Tipe Hidrolik ADR 7 (Tabel I)', 'parent_group_key' => null, 'parent_code' => null, 'sort_order' => 10],
            ['group_key' => 'hydraulic', 'code' => 'D2', 'name' => 'ADR 15', 'description' => 'Tipe Hidrolik ADR 15 (Tabel I)', 'parent_group_key' => null, 'parent_code' => null, 'sort_order' => 20],
            ['group_key' => 'hydraulic', 'code' => 'D3', 'name' => 'ADR 25 C', 'description' => 'Tipe Hidrolik ADR 25 C (Tabel I)', 'parent_group_key' => null, 'parent_code' => null, 'sort_order' => 30],

            // 6. Tipe Penggunaan Material Tambahan (Tabel J — 2 karakter)
            ['group_key' => 'extra_material', 'code' => 'KY', 'name' => 'Menggunakan Kayu', 'description' => 'Menggunakan Kayu (Tabel J)', 'parent_group_key' => null, 'parent_code' => null, 'sort_order' => 10],
            ['group_key' => 'extra_material', 'code' => 'NA', 'name' => 'Tanpa Kayu atau material tambahan lainnya', 'description' => 'Tanpa Kayu atau material tambahan lainnya (Tabel J)', 'parent_group_key' => null, 'parent_code' => null, 'sort_order' => 20],
            ['group_key' => 'extra_material', 'code' => 'CY', 'name' => 'Menggunakan Karet', 'description' => 'Menggunakan Karet (Tabel J)', 'parent_group_key' => null, 'parent_code' => null, 'sort_order' => 30],

            // 7. Tipe Chassis (Tabel K — 2 karakter)
            ['group_key' => 'chassis', 'code' => 'FI', 'name' => 'Fighter', 'description' => 'Chassis Fighter (Tabel K)', 'parent_group_key' => null, 'parent_code' => null, 'sort_order' => 10],
            ['group_key' => 'chassis', 'code' => 'HI', 'name' => 'Hino', 'description' => 'Chassis Hino (Tabel K)', 'parent_group_key' => null, 'parent_code' => null, 'sort_order' => 20],
            ['group_key' => 'chassis', 'code' => 'QU', 'name' => 'Queser', 'description' => 'Chassis Queser (Tabel K)', 'parent_group_key' => null, 'parent_code' => null, 'sort_order' => 30],
            ['group_key' => 'chassis', 'code' => 'MA', 'name' => 'MAN', 'description' => 'Chassis MAN (Tabel K)', 'parent_group_key' => null, 'parent_code' => null, 'sort_order' => 40],
            ['group_key' => 'chassis', 'code' => 'IS', 'name' => 'ISUZU', 'description' => 'Chassis ISUZU (Tabel K)', 'parent_group_key' => null, 'parent_code' => null, 'sort_order' => 50],
            ['group_key' => 'chassis', 'code' => 'MB', 'name' => 'Mercedez Benz', 'description' => 'Chassis Mercedez Benz (Tabel K)', 'parent_group_key' => null, 'parent_code' => null, 'sort_order' => 60],
            ['group_key' => 'chassis', 'code' => 'FA', 'name' => 'FAW', 'description' => 'Chassis FAW (Tabel K)', 'parent_group_key' => null, 'parent_code' => null, 'sort_order' => 70],
            ['group_key' => 'chassis', 'code' => 'HY', 'name' => 'Hyundai', 'description' => 'Chassis Hyundai (Tabel K)', 'parent_group_key' => null, 'parent_code' => null, 'sort_order' => 80],
            ['group_key' => 'chassis', 'code' => 'TA', 'name' => 'TA', 'description' => 'Chassis TA (Tabel K)', 'parent_group_key' => null, 'parent_code' => null, 'sort_order' => 90],
            ['group_key' => 'chassis', 'code' => 'KM', 'name' => 'Kamaz', 'description' => 'Chassis Kamaz (Tabel K)', 'parent_group_key' => null, 'parent_code' => null, 'sort_order' => 100],
            ['group_key' => 'chassis', 'code' => 'RE', 'name' => 'Renault', 'description' => 'Chassis Renault (catatan resmi Engineering pada Tabel K)', 'parent_group_key' => null, 'parent_code' => null, 'sort_order' => 110],

            // 8. Varian Sub Assembly / Tipe Lodge (Pasal 4.2.3.3 — 1 karakter)
            ['group_key' => 'variant', 'code' => '0', 'name' => 'Standar', 'description' => 'Varian Tipe Lodge standar (0); varian tambahan mengikuti lampiran (4.2.3.3)', 'parent_group_key' => null, 'parent_code' => null, 'sort_order' => 10],

            // 9. Karakter Spesial (Tabel L, M, N, O, P — 1 karakter, induk Tipe Sub Assembly)
            // Tabel L: Main Frame (MF)
            ['group_key' => 'special_char', 'code' => '0', 'name' => 'Standar', 'description' => 'Karakter Spesial Main Frame: Standar (Tabel L)', 'parent_group_key' => 'sub_assembly', 'parent_code' => 'MF', 'sort_order' => 10],
            ['group_key' => 'special_char', 'code' => '1', 'name' => 'Partisi', 'description' => 'Karakter Spesial Main Frame: Partisi (Tabel L)', 'parent_group_key' => 'sub_assembly', 'parent_code' => 'MF', 'sort_order' => 20],
            // Tabel M: Side Panel (SP), Front Protector (FP), Rear Door (RD)
            ['group_key' => 'special_char', 'code' => '0', 'name' => 'Standar', 'description' => 'Karakter Spesial Side Panel: Standar (Tabel M)', 'parent_group_key' => 'sub_assembly', 'parent_code' => 'SP', 'sort_order' => 30],
            ['group_key' => 'special_char', 'code' => '1', 'name' => 'Full UNP', 'description' => 'Karakter Spesial Side Panel: Full UNP (Tabel M)', 'parent_group_key' => 'sub_assembly', 'parent_code' => 'SP', 'sort_order' => 40],
            ['group_key' => 'special_char', 'code' => '2', 'name' => 'Partisi', 'description' => 'Karakter Spesial Side Panel: Partisi (Tabel M)', 'parent_group_key' => 'sub_assembly', 'parent_code' => 'SP', 'sort_order' => 50],
            ['group_key' => 'special_char', 'code' => '0', 'name' => 'Standar', 'description' => 'Karakter Spesial Front Protector: Standar (Tabel M)', 'parent_group_key' => 'sub_assembly', 'parent_code' => 'FP', 'sort_order' => 60],
            ['group_key' => 'special_char', 'code' => '1', 'name' => 'Full UNP', 'description' => 'Karakter Spesial Front Protector: Full UNP (Tabel M)', 'parent_group_key' => 'sub_assembly', 'parent_code' => 'FP', 'sort_order' => 70],
            ['group_key' => 'special_char', 'code' => '2', 'name' => 'Partisi', 'description' => 'Karakter Spesial Front Protector: Partisi (Tabel M)', 'parent_group_key' => 'sub_assembly', 'parent_code' => 'FP', 'sort_order' => 80],
            ['group_key' => 'special_char', 'code' => '0', 'name' => 'Standar', 'description' => 'Karakter Spesial Rear Door: Standar (Tabel M)', 'parent_group_key' => 'sub_assembly', 'parent_code' => 'RD', 'sort_order' => 90],
            ['group_key' => 'special_char', 'code' => '1', 'name' => 'Full UNP', 'description' => 'Karakter Spesial Rear Door: Full UNP (Tabel M)', 'parent_group_key' => 'sub_assembly', 'parent_code' => 'RD', 'sort_order' => 100],
            ['group_key' => 'special_char', 'code' => '2', 'name' => 'Partisi', 'description' => 'Karakter Spesial Rear Door: Partisi (Tabel M)', 'parent_group_key' => 'sub_assembly', 'parent_code' => 'RD', 'sort_order' => 110],
            // Tabel N: Lodge (LO)
            ['group_key' => 'special_char', 'code' => '0', 'name' => '2 Titik', 'description' => 'Karakter Spesial Lodge: 2 Titik (Tabel N)', 'parent_group_key' => 'sub_assembly', 'parent_code' => 'LO', 'sort_order' => 120],
            ['group_key' => 'special_char', 'code' => '1', 'name' => '4 Titik', 'description' => 'Karakter Spesial Lodge: 4 Titik (Tabel N)', 'parent_group_key' => 'sub_assembly', 'parent_code' => 'LO', 'sort_order' => 130],
            ['group_key' => 'special_char', 'code' => '2', 'name' => '2 Titik Dalam', 'description' => 'Karakter Spesial Lodge: 2 Titik Dalam (Tabel N)', 'parent_group_key' => 'sub_assembly', 'parent_code' => 'LO', 'sort_order' => 140],
            // Tabel O: Spatbor (SA)
            ['group_key' => 'special_char', 'code' => '0', 'name' => 'Standar', 'description' => 'Karakter Spesial Spatbor: Standar (Tabel O; kode 1 & 2 TBA)', 'parent_group_key' => 'sub_assembly', 'parent_code' => 'SA', 'sort_order' => 150],
            // Tabel P: Side Protector (SR)
            ['group_key' => 'special_char', 'code' => '0', 'name' => 'Bending', 'description' => 'Karakter Spesial Side Protector: Bending (Tabel P)', 'parent_group_key' => 'sub_assembly', 'parent_code' => 'SR', 'sort_order' => 160],
            ['group_key' => 'special_char', 'code' => '1', 'name' => 'UNP', 'description' => 'Karakter Spesial Side Protector: UNP (Tabel P)', 'parent_group_key' => 'sub_assembly', 'parent_code' => 'SR', 'sort_order' => 170],
            ['group_key' => 'special_char', 'code' => '2', 'name' => 'UNP + Engsel', 'description' => 'Karakter Spesial Side Protector: UNP + Engsel (Tabel P)', 'parent_group_key' => 'sub_assembly', 'parent_code' => 'SR', 'sort_order' => 180],
            ['group_key' => 'special_char', 'code' => '3', 'name' => 'Pipa', 'description' => 'Karakter Spesial Side Protector: Pipa (Tabel P)', 'parent_group_key' => 'sub_assembly', 'parent_code' => 'SR', 'sort_order' => 190],
        ];
    }

    /**
     * Daftar 13 struktur resmi ID Number BoM tepat 15 karakter (Tabel A & Tabel H — EPC-FO-018 Rev 0.3).
     *
     * @return array<int, array<string, mixed>>
     */
    public static function officialStructureSeedRows(): array
    {
        $withPositions = static function (array $segments): array {
            $cursor = 1;
            $out = [];
            foreach ($segments as $seg) {
                $len = (int) $seg['length'];
                $seg['start'] = $cursor;
                $seg['end'] = $cursor + $len - 1;
                $cursor += $len;
                $out[] = $seg;
            }

            return $out;
        };

        $l2Prefix = static function (string $saCode): array {
            return [
                ['key' => 'level', 'label' => 'Kode Level', 'type' => 'fixed', 'length' => 1, 'master_group' => null, 'depends_on' => null, 'unit' => null, 'default' => 'S'],
                ['key' => 'karoseri', 'label' => 'Tipe Karoseri', 'type' => 'master', 'length' => 2, 'master_group' => 'karoseri', 'depends_on' => null, 'unit' => null, 'default' => null],
                ['key' => 'sub_assembly', 'label' => 'Tipe Sub Assembly', 'type' => 'fixed', 'length' => 2, 'master_group' => 'sub_assembly', 'depends_on' => null, 'unit' => null, 'default' => $saCode],
            ];
        };

        $runningSeg = ['key' => 'running', 'label' => 'Running Number', 'type' => 'running', 'length' => 1, 'master_group' => null, 'depends_on' => null, 'unit' => null, 'default' => '0'];

        $panelMiddle = [
            ['key' => 'body', 'label' => 'Tipe Body', 'type' => 'master', 'length' => 2, 'master_group' => 'body', 'depends_on' => 'karoseri', 'unit' => null, 'default' => null],
            ['key' => 'length', 'label' => 'Panjang', 'type' => 'number_padded', 'length' => 3, 'master_group' => null, 'depends_on' => null, 'unit' => 'cm', 'default' => null],
            ['key' => 'width', 'label' => 'Lebar', 'type' => 'number_padded', 'length' => 3, 'master_group' => null, 'depends_on' => null, 'unit' => 'cm', 'default' => null],
            ['key' => 'special_char', 'label' => 'Karakter Spesial', 'type' => 'master', 'length' => 1, 'master_group' => 'special_char', 'depends_on' => 'sub_assembly', 'unit' => null, 'default' => null],
        ];

        return [
            // Level 1 — Assembly (Tabel A)
            [
                'level_code' => 'A',
                'sub_assembly_code' => null,
                'name' => 'Level 1 — Assembly (Statis)',
                'description' => 'Struktur statis Assembly unit karoseri (Tabel A): A + Karoseri(2) + Body(2) + P(3cm) + L(3cm) + T(3cm) + Run(1)',
                'sort_order' => 10,
                'segments' => $withPositions([
                    ['key' => 'level', 'label' => 'Kode Level', 'type' => 'fixed', 'length' => 1, 'master_group' => null, 'depends_on' => null, 'unit' => null, 'default' => 'A'],
                    ['key' => 'karoseri', 'label' => 'Tipe Karoseri', 'type' => 'master', 'length' => 2, 'master_group' => 'karoseri', 'depends_on' => null, 'unit' => null, 'default' => null],
                    ['key' => 'body', 'label' => 'Tipe Body', 'type' => 'master', 'length' => 2, 'master_group' => 'body', 'depends_on' => 'karoseri', 'unit' => null, 'default' => null],
                    ['key' => 'length', 'label' => 'Panjang', 'type' => 'number_padded', 'length' => 3, 'master_group' => null, 'depends_on' => null, 'unit' => 'cm', 'default' => null],
                    ['key' => 'width', 'label' => 'Lebar', 'type' => 'number_padded', 'length' => 3, 'master_group' => null, 'depends_on' => null, 'unit' => 'cm', 'default' => null],
                    ['key' => 'thickness', 'label' => 'Tinggi', 'type' => 'number_padded', 'length' => 3, 'master_group' => null, 'depends_on' => null, 'unit' => 'cm', 'default' => null],
                    $runningSeg,
                ]),
            ],

            // Level 2 — 11 Sub Assembly Dinamis (Tabel H)
            [
                'level_code' => 'S',
                'sub_assembly_code' => 'SF',
                'name' => 'Level 2 — Subframe (SF)',
                'description' => 'Tabel H #1: Hidrolik(2) + Material Tambahan(2) + Panjang(3cm) + Chassis(2)',
                'sort_order' => 20,
                'segments' => $withPositions(array_merge($l2Prefix('SF'), [
                    ['key' => 'hydraulic', 'label' => 'Tipe Hidrolik', 'type' => 'master', 'length' => 2, 'master_group' => 'hydraulic', 'depends_on' => null, 'unit' => null, 'default' => null],
                    ['key' => 'extra_material', 'label' => 'Material Tambahan', 'type' => 'master', 'length' => 2, 'master_group' => 'extra_material', 'depends_on' => null, 'unit' => null, 'default' => null],
                    ['key' => 'length', 'label' => 'Panjang', 'type' => 'number_padded', 'length' => 3, 'master_group' => null, 'depends_on' => null, 'unit' => 'cm', 'default' => null],
                    ['key' => 'chassis', 'label' => 'Tipe Chassis', 'type' => 'master', 'length' => 2, 'master_group' => 'chassis', 'depends_on' => null, 'unit' => null, 'default' => null],
                    $runningSeg,
                ])),
            ],
            [
                'level_code' => 'S',
                'sub_assembly_code' => 'MF',
                'name' => 'Level 2 — Main Frame (MF)',
                'description' => 'Tabel H #2: Body(2) + Panjang(3cm) + Lebar(3cm) + Karakter Spesial(1)',
                'sort_order' => 21,
                'segments' => $withPositions(array_merge($l2Prefix('MF'), $panelMiddle, [$runningSeg])),
            ],
            [
                'level_code' => 'S',
                'sub_assembly_code' => 'SP',
                'name' => 'Level 2 — Side Panel (SP)',
                'description' => 'Tabel H #3: Body(2) + Panjang(3cm) + Lebar(3cm) + Karakter Spesial(1)',
                'sort_order' => 22,
                'segments' => $withPositions(array_merge($l2Prefix('SP'), $panelMiddle, [$runningSeg])),
            ],
            [
                'level_code' => 'S',
                'sub_assembly_code' => 'FP',
                'name' => 'Level 2 — Front Protector (FP)',
                'description' => 'Tabel H #4: Body(2) + Panjang(3cm) + Lebar(3cm) + Karakter Spesial(1)',
                'sort_order' => 23,
                'segments' => $withPositions(array_merge($l2Prefix('FP'), $panelMiddle, [$runningSeg])),
            ],
            [
                'level_code' => 'S',
                'sub_assembly_code' => 'RD',
                'name' => 'Level 2 — Rear Door (RD)',
                'description' => 'Tabel H #5: Body(2) + Panjang(3cm) + Lebar(3cm) + Karakter Spesial(1)',
                'sort_order' => 24,
                'segments' => $withPositions(array_merge($l2Prefix('RD'), $panelMiddle, [$runningSeg])),
            ],
            [
                'level_code' => 'S',
                'sub_assembly_code' => 'LO',
                'name' => 'Level 2 — Lodge (LO)',
                'description' => 'Tabel H #6: Hidrolik(2) + Material Tambahan(2) + Panjang(3cm) + Varian Tipe Lodge(1) + Karakter Spesial(1)',
                'sort_order' => 25,
                'segments' => $withPositions(array_merge($l2Prefix('LO'), [
                    ['key' => 'hydraulic', 'label' => 'Tipe Hidrolik', 'type' => 'master', 'length' => 2, 'master_group' => 'hydraulic', 'depends_on' => null, 'unit' => null, 'default' => null],
                    ['key' => 'extra_material', 'label' => 'Material Tambahan', 'type' => 'master', 'length' => 2, 'master_group' => 'extra_material', 'depends_on' => null, 'unit' => null, 'default' => null],
                    ['key' => 'length', 'label' => 'Panjang', 'type' => 'number_padded', 'length' => 3, 'master_group' => null, 'depends_on' => null, 'unit' => 'cm', 'default' => null],
                    ['key' => 'variant', 'label' => 'Varian Tipe Lodge', 'type' => 'master', 'length' => 1, 'master_group' => 'variant', 'depends_on' => null, 'unit' => null, 'default' => null],
                    ['key' => 'special_char', 'label' => 'Karakter Spesial', 'type' => 'master', 'length' => 1, 'master_group' => 'special_char', 'depends_on' => 'sub_assembly', 'unit' => null, 'default' => null],
                    $runningSeg,
                ])),
            ],
            [
                'level_code' => 'S',
                'sub_assembly_code' => 'SA',
                'name' => 'Level 2 — Spatbor (SA)',
                'description' => 'Tabel H #7: Hidrolik(2) + Body(2) + 0000(4) + Karakter Spesial(1)',
                'sort_order' => 26,
                'segments' => $withPositions(array_merge($l2Prefix('SA'), [
                    ['key' => 'hydraulic', 'label' => 'Tipe Hidrolik', 'type' => 'master', 'length' => 2, 'master_group' => 'hydraulic', 'depends_on' => null, 'unit' => null, 'default' => null],
                    ['key' => 'body', 'label' => 'Tipe Body', 'type' => 'master', 'length' => 2, 'master_group' => 'body', 'depends_on' => 'karoseri', 'unit' => null, 'default' => null],
                    ['key' => 'fixed_zeros', 'label' => 'Nilai Tetap (0000)', 'type' => 'fixed_zero', 'length' => 4, 'master_group' => null, 'depends_on' => null, 'unit' => null, 'default' => '0000'],
                    ['key' => 'special_char', 'label' => 'Karakter Spesial', 'type' => 'master', 'length' => 1, 'master_group' => 'special_char', 'depends_on' => 'sub_assembly', 'unit' => null, 'default' => null],
                    $runningSeg,
                ])),
            ],
            [
                'level_code' => 'S',
                'sub_assembly_code' => 'LH',
                'name' => 'Level 2 — Lamp Holder (LH)',
                'description' => 'Tabel H #8: Hidrolik(2) + 00000(5) + Chassis(2)',
                'sort_order' => 27,
                'segments' => $withPositions(array_merge($l2Prefix('LH'), [
                    ['key' => 'hydraulic', 'label' => 'Tipe Hidrolik', 'type' => 'master', 'length' => 2, 'master_group' => 'hydraulic', 'depends_on' => null, 'unit' => null, 'default' => null],
                    ['key' => 'fixed_zeros', 'label' => 'Nilai Tetap (00000)', 'type' => 'fixed_zero', 'length' => 5, 'master_group' => null, 'depends_on' => null, 'unit' => null, 'default' => '00000'],
                    ['key' => 'chassis', 'label' => 'Tipe Chassis', 'type' => 'master', 'length' => 2, 'master_group' => 'chassis', 'depends_on' => null, 'unit' => null, 'default' => null],
                    $runningSeg,
                ])),
            ],
            [
                'level_code' => 'S',
                'sub_assembly_code' => 'ST',
                'name' => 'Level 2 — Stabilizer (ST)',
                'description' => 'Tabel H #9: Hidrolik(2) + 0000000(7)',
                'sort_order' => 28,
                'segments' => $withPositions(array_merge($l2Prefix('ST'), [
                    ['key' => 'hydraulic', 'label' => 'Tipe Hidrolik', 'type' => 'master', 'length' => 2, 'master_group' => 'hydraulic', 'depends_on' => null, 'unit' => null, 'default' => null],
                    ['key' => 'fixed_zeros', 'label' => 'Nilai Tetap (0000000)', 'type' => 'fixed_zero', 'length' => 7, 'master_group' => null, 'depends_on' => null, 'unit' => null, 'default' => '0000000'],
                    $runningSeg,
                ])),
            ],
            [
                'level_code' => 'S',
                'sub_assembly_code' => 'SR',
                'name' => 'Level 2 — Side Protector (SR)',
                'description' => 'Tabel H #10: Hidrolik(2) + 000000(6) + Karakter Spesial(1)',
                'sort_order' => 29,
                'segments' => $withPositions(array_merge($l2Prefix('SR'), [
                    ['key' => 'hydraulic', 'label' => 'Tipe Hidrolik', 'type' => 'master', 'length' => 2, 'master_group' => 'hydraulic', 'depends_on' => null, 'unit' => null, 'default' => null],
                    ['key' => 'fixed_zeros', 'label' => 'Nilai Tetap (000000)', 'type' => 'fixed_zero', 'length' => 6, 'master_group' => null, 'depends_on' => null, 'unit' => null, 'default' => '000000'],
                    ['key' => 'special_char', 'label' => 'Karakter Spesial', 'type' => 'master', 'length' => 1, 'master_group' => 'special_char', 'depends_on' => 'sub_assembly', 'unit' => null, 'default' => null],
                    $runningSeg,
                ])),
            ],
            [
                'level_code' => 'S',
                'sub_assembly_code' => 'SB',
                'name' => 'Level 2 — Safety Block (SB)',
                'description' => 'Tabel H #11: Hidrolik(2) + 0000000(7)',
                'sort_order' => 30,
                'segments' => $withPositions(array_merge($l2Prefix('SB'), [
                    ['key' => 'hydraulic', 'label' => 'Tipe Hidrolik', 'type' => 'master', 'length' => 2, 'master_group' => 'hydraulic', 'depends_on' => null, 'unit' => null, 'default' => null],
                    ['key' => 'fixed_zeros', 'label' => 'Nilai Tetap (0000000)', 'type' => 'fixed_zero', 'length' => 7, 'master_group' => null, 'depends_on' => null, 'unit' => null, 'default' => '0000000'],
                    $runningSeg,
                ])),
            ],

            // Level 3 — Component (Tabel A)
            [
                'level_code' => 'C',
                'sub_assembly_code' => null,
                'name' => 'Level 3 — Component (Statis)',
                'description' => 'Struktur statis Component (Tabel A): C + SubAssembly(2) + Material(2) + P(3cm) + L(3cm) + T(3mm) + Run(1)',
                'sort_order' => 40,
                'segments' => $withPositions([
                    ['key' => 'level', 'label' => 'Kode Level', 'type' => 'fixed', 'length' => 1, 'master_group' => null, 'depends_on' => null, 'unit' => null, 'default' => 'C'],
                    ['key' => 'sub_assembly', 'label' => 'Tipe Sub Assembly', 'type' => 'master', 'length' => 2, 'master_group' => 'sub_assembly', 'depends_on' => null, 'unit' => null, 'default' => null],
                    ['key' => 'material', 'label' => 'Tipe Material', 'type' => 'master', 'length' => 2, 'master_group' => 'material', 'depends_on' => null, 'unit' => null, 'default' => null],
                    ['key' => 'length', 'label' => 'Panjang', 'type' => 'number_padded', 'length' => 3, 'master_group' => null, 'depends_on' => null, 'unit' => 'cm', 'default' => null],
                    ['key' => 'width', 'label' => 'Lebar', 'type' => 'number_padded', 'length' => 3, 'master_group' => null, 'depends_on' => null, 'unit' => 'cm', 'default' => null],
                    ['key' => 'thickness', 'label' => 'Tinggi / Tebal', 'type' => 'number_padded', 'length' => 3, 'master_group' => null, 'depends_on' => null, 'unit' => 'mm', 'default' => null],
                    $runningSeg,
                ]),
            ],
        ];
    }

    /**
     * Daftar 9 grup kamus master kode BoM standar PT Hydraxle Perkasa.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function groupDefinitions(): array
    {
        return BomCodeMaster::groupDefinitions();
    }

    /**
     * Daftar tipe segmen yang didukung oleh engine configuration-driven.
     *
     * @return array<string, array<string, string>>
     */
    public static function segmentTypes(): array
    {
        return [
            'fixed' => [
                'label' => 'Kode Tetap (Fixed)',
                'description' => 'Karakter huruf/angka tetap, misalnya kode Level (A/S/C) atau kode Sub Assembly Level 2.',
            ],
            'master' => [
                'label' => 'Pilihan Master Data',
                'description' => 'Dropdown dinamis dari salah satu dari 9 grup Master Kode BoM (mendukung filter induk).',
            ],
            'number_padded' => [
                'label' => 'Angka Dimensi (Leading Zero)',
                'description' => 'Input angka yang dipadding nol di depan (mis. 5 → 005, 85 → 085) dengan satuan cm/mm.',
            ],
            'fixed_zero' => [
                'label' => 'Nol Tetap Otomatis (000...)',
                'description' => 'Diisi otomatis angka 0 oleh sistem tanpa perlu input pengguna (mis. 0000, 00000, 0000000).',
            ],
            'running' => [
                'label' => 'Running Number',
                'description' => 'Digit urut 0–9 di akhir kode (posisi 15) dengan pengecekan ketersediaan otomatis.',
            ],
        ];
    }

    /**
     * Payload konfigurasi lengkap untuk Alpine.js hpkBomCodeBuilder (Admin Simulator & Tahap 2 Engineering).
     *
     * @return array<string, mixed>
     */
    public function getBuilderConfigPayload(): array
    {
        $structures = [];
        $mastersByGroup = [];

        foreach (array_keys(self::groupDefinitions()) as $gk) {
            $mastersByGroup[$gk] = [];
        }

        if (Schema::hasTable('bom_code_masters')) {
            $masters = BomCodeMaster::active()->get();
            foreach ($masters as $m) {
                $mastersByGroup[$m->group_key][] = [
                    'id' => $m->id,
                    'code' => strtoupper((string) $m->code),
                    'name' => (string) $m->name,
                    'description' => (string) ($m->description ?? ''),
                    'parent_group_key' => $m->parent_group_key,
                    'parent_code' => $m->parent_code !== null ? strtoupper((string) $m->parent_code) : null,
                ];
            }
        }

        if (Schema::hasTable('bom_code_structures')) {
            $rows = BomCodeStructure::active()->get();
            foreach ($rows as $row) {
                $structures[] = [
                    'id' => $row->id,
                    'level_code' => strtoupper((string) $row->level_code),
                    'sub_assembly_code' => $row->sub_assembly_code !== null ? strtoupper((string) $row->sub_assembly_code) : null,
                    'name' => (string) $row->name,
                    'description' => (string) ($row->description ?? ''),
                    'total_length' => (int) ($row->total_length ?: self::REQUIRED_TOTAL_LENGTH),
                    'segments' => is_array($row->segments) ? array_values($row->segments) : [],
                ];
            }
        }

        return [
            'total_length' => self::REQUIRED_TOTAL_LENGTH,
            'levels' => [
                ['code' => 'A', 'label' => 'Level 1 — Assembly (A)', 'short' => 'Assembly (A)', 'dynamic_sa' => false],
                ['code' => 'S', 'label' => 'Level 2 — Sub Assembly (S)', 'short' => 'Sub Assembly (S)', 'dynamic_sa' => true],
                ['code' => 'C', 'label' => 'Level 3 — Component (C)', 'short' => 'Component (C)', 'dynamic_sa' => false],
            ],
            'groups' => self::groupDefinitions(),
            'segment_types' => self::segmentTypes(),
            'masters' => $mastersByGroup,
            'structures' => $structures,
        ];
    }

    /**
     * Temukan konfigurasi struktur aktif berdasarkan level & sub_assembly_code.
     */
    public function resolveStructure(string $levelCode, ?string $subAssemblyCode = null): ?BomCodeStructure
    {
        if (!Schema::hasTable('bom_code_structures')) {
            return null;
        }

        $level = strtoupper(trim($levelCode));
        $sa = $subAssemblyCode !== null && trim($subAssemblyCode) !== ''
            ? strtoupper(trim($subAssemblyCode))
            : null;

        if ($level === 'S') {
            if ($sa === null) {
                return null;
            }

            return BomCodeStructure::active()
                ->where('level_code', 'S')
                ->where('sub_assembly_code', $sa)
                ->first();
        }

        return BomCodeStructure::active()
            ->where('level_code', $level)
            ->whereNull('sub_assembly_code')
            ->first();
    }

    /**
     * Validasi & normalisasi definisi array segmen dari Admin Editor.
     * Menjamin posisi kontigu 1..15, total panjang tepat 15 karakter, serta aturan tiap tipe segmen.
     *
     * @param  array<int, array<string, mixed>>  $rawSegments
     * @return array<int, array<string, mixed>>
     *
     * @throws ValidationException
     */
    public function validateSegmentsDefinition(
        array $rawSegments,
        int $expectedTotal = self::REQUIRED_TOTAL_LENGTH,
        ?string $levelCode = null,
        ?string $subAssemblyCode = null
    ): array {
        if (empty($rawSegments)) {
            throw ValidationException::withMessages([
                'segments' => 'Struktur kode wajib memiliki minimal 1 segmen dengan total tepat ' . $expectedTotal . ' karakter.',
            ]);
        }

        $validGroups = self::groupDefinitions();
        $validTypes = array_keys(self::segmentTypes());

        $normalized = [];
        $seenKeys = [];
        $cursor = 1;
        $hasRunning = false;

        foreach (array_values($rawSegments) as $idx => $raw) {
            $rowNum = $idx + 1;
            if (!is_array($raw)) {
                throw ValidationException::withMessages([
                    'segments' => "Segmen baris #{$rowNum} tidak valid.",
                ]);
            }

            $key = strtolower(trim((string) ($raw['key'] ?? '')));
            if ($key === '' || !preg_match('/^[a-z0-9_]{1,40}$/', $key)) {
                throw ValidationException::withMessages([
                    'segments' => "Segmen baris #{$rowNum}: key wajib diisi huruf kecil/angka/underscore (maks. 40 karakter).",
                ]);
            }
            if (isset($seenKeys[$key])) {
                throw ValidationException::withMessages([
                    'segments' => "Segmen baris #{$rowNum}: key \"{$key}\" duplikat di dalam struktur yang sama.",
                ]);
            }
            $seenKeys[$key] = true;

            $label = trim((string) ($raw['label'] ?? ''));
            if ($label === '') {
                throw ValidationException::withMessages([
                    'segments' => "Segmen baris #{$rowNum} ({$key}): label wajib diisi.",
                ]);
            }

            $type = trim((string) ($raw['type'] ?? ''));
            if (!in_array($type, $validTypes, true)) {
                throw ValidationException::withMessages([
                    'segments' => "Segmen baris #{$rowNum} ({$label}): tipe segmen \"{$type}\" tidak dikenali.",
                ]);
            }

            $length = (int) ($raw['length'] ?? 0);
            if ($length < 1 || $length > $expectedTotal) {
                throw ValidationException::withMessages([
                    'segments' => "Segmen baris #{$rowNum} ({$label}): panjang karakter harus antara 1 sampai {$expectedTotal}.",
                ]);
            }

            $masterGroup = !empty($raw['master_group']) ? trim((string) $raw['master_group']) : null;
            $dependsOn = !empty($raw['depends_on']) ? strtolower(trim((string) $raw['depends_on'])) : null;
            $unit = !empty($raw['unit']) ? strtolower(trim((string) $raw['unit'])) : null;
            $default = isset($raw['default']) && $raw['default'] !== null && $raw['default'] !== ''
                ? strtoupper(trim((string) $raw['default']))
                : null;

            if ($type === 'fixed') {
                if ($default === null || !preg_match('/^[A-Z0-9]+$/', $default) || strlen($default) !== $length) {
                    throw ValidationException::withMessages([
                        'segments' => "Segmen baris #{$rowNum} ({$label}): nilai tetap (default) wajib berupa huruf kapital/angka sepanjang tepat {$length} karakter.",
                    ]);
                }
                $unit = null;
                $dependsOn = null;
            } elseif ($type === 'fixed_zero') {
                $default = str_repeat('0', $length);
                $masterGroup = null;
                $dependsOn = null;
                $unit = null;
            } elseif ($type === 'master') {
                if ($masterGroup === null || !isset($validGroups[$masterGroup])) {
                    throw ValidationException::withMessages([
                        'segments' => "Segmen baris #{$rowNum} ({$label}): sumber Master Data wajib dipilih dari 9 grup yang tersedia.",
                    ]);
                }
                $expectedGroupLen = (int) ($validGroups[$masterGroup]['code_length'] ?? $length);
                if ($length !== $expectedGroupLen) {
                    throw ValidationException::withMessages([
                        'segments' => "Segmen baris #{$rowNum} ({$label}): panjang karakter ({$length}) harus sesuai standar grup {$validGroups[$masterGroup]['label']} ({$expectedGroupLen} karakter).",
                    ]);
                }
                if ($dependsOn !== null && !isset($seenKeys[$dependsOn])) {
                    throw ValidationException::withMessages([
                        'segments' => "Segmen baris #{$rowNum} ({$label}): relasi induk \"{$dependsOn}\" harus didefinisikan pada segmen sebelumnya.",
                    ]);
                }
                $unit = null;
                $default = null;
            } elseif ($type === 'number_padded') {
                if ($unit !== null && !in_array($unit, ['cm', 'mm'], true)) {
                    throw ValidationException::withMessages([
                        'segments' => "Segmen baris #{$rowNum} ({$label}): satuan angka dimensi hanya boleh cm atau mm.",
                    ]);
                }
                $masterGroup = null;
                $dependsOn = null;
                if ($default !== null && !preg_match('/^\d+$/', $default)) {
                    throw ValidationException::withMessages([
                        'segments' => "Segmen baris #{$rowNum} ({$label}): nilai default angka harus berupa digit numerik.",
                    ]);
                }
            } elseif ($type === 'running') {
                if ($length !== 1) {
                    throw ValidationException::withMessages([
                        'segments' => "Segmen baris #{$rowNum} ({$label}): panjang Running Number standar wajib 1 karakter.",
                    ]);
                }
                $hasRunning = true;
                $masterGroup = null;
                $dependsOn = null;
                $unit = null;
                $default = ($default !== null && preg_match('/^[0-9]$/', $default)) ? $default : '0';
            }

            $start = $cursor;
            $end = $cursor + $length - 1;
            $cursor += $length;

            $normalized[] = [
                'key' => $key,
                'label' => $label,
                'type' => $type,
                'length' => $length,
                'start' => $start,
                'end' => $end,
                'master_group' => $masterGroup,
                'depends_on' => $dependsOn,
                'unit' => $unit,
                'default' => $default,
            ];
        }

        $totalLength = $cursor - 1;
        if ($totalLength !== $expectedTotal) {
            throw ValidationException::withMessages([
                'segments' => "Total panjang seluruh segmen saat ini {$totalLength} karakter. Standar PT Hydraxle Perkasa mewajibkan tepat {$expectedTotal} karakter!",
            ]);
        }

        if ($levelCode !== null) {
            $expectedLevel = strtoupper(trim($levelCode));
            $first = $normalized[0] ?? null;
            if (!$first || $first['type'] !== 'fixed' || (int) $first['length'] !== 1 || ($first['default'] ?? '') !== $expectedLevel) {
                throw ValidationException::withMessages([
                    'segments' => "Segmen posisi 1 wajib bertipe Kode Tetap (Fixed) sepanjang 1 karakter dengan nilai \"{$expectedLevel}\".",
                ]);
            }
        }

        if ($levelCode !== null && strtoupper(trim($levelCode)) === 'S' && $subAssemblyCode !== null && trim($subAssemblyCode) !== '') {
            $expectedSa = strtoupper(trim($subAssemblyCode));
            $saSeg = null;
            foreach ($normalized as $seg) {
                if ($seg['key'] === 'sub_assembly') {
                    $saSeg = $seg;
                    break;
                }
            }
            if (!$saSeg || (int) $saSeg['start'] !== 4 || (int) $saSeg['length'] !== 2 || ($saSeg['default'] ?? '') !== $expectedSa) {
                throw ValidationException::withMessages([
                    'segments' => "Pada Level 2 ({$expectedSa}), posisi 4–5 wajib berisi segmen key \"sub_assembly\" (Fixed 2 karakter) dengan nilai \"{$expectedSa}\".",
                ]);
            }
        }

        if (!$hasRunning) {
            $last = end($normalized);
            if (!$last || $last['type'] !== 'running') {
                throw ValidationException::withMessages([
                    'segments' => 'Struktur kode wajib memiliki segmen Running Number (posisi 15).',
                ]);
            }
        }

        return $normalized;
    }

    /**
     * Mesin utama Configuration-Driven: validasi setiap segmen & gabungkan menjadi tepat 15 karakter.
     *
     * @param  array<string, mixed>  $inputs
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function validateAndAssemble(
        string $levelCode,
        ?string $subAssemblyCode,
        array $inputs,
        bool $autoRunning = false,
        ?int $excludeItemId = null
    ): array {
        $level = strtoupper(trim($levelCode));
        $saCode = $subAssemblyCode !== null && trim($subAssemblyCode) !== ''
            ? strtoupper(trim($subAssemblyCode))
            : null;

        if (!in_array($level, ['A', 'S', 'C'], true)) {
            throw ValidationException::withMessages([
                'level_code' => 'Level BoM wajib dipilih: A (Assembly), S (Sub Assembly), atau C (Component).',
            ]);
        }

        if ($level === 'S' && $saCode === null) {
            throw ValidationException::withMessages([
                'sub_assembly_code' => 'Untuk Level 2 (Sub Assembly), Tipe Sub Assembly wajib dipilih terlebih dahulu.',
            ]);
        }

        $structure = $this->resolveStructure($level, $saCode);
        if (!$structure) {
            $target = $level === 'S' ? "Level 2 Sub Assembly \"{$saCode}\"" : "Level {$level}";
            throw ValidationException::withMessages([
                'structure' => "Konfigurasi struktur kode aktif untuk {$target} belum tersedia. Silakan atur di Admin Panel → Pengaturan Generator Komponen.",
            ]);
        }

        $segments = is_array($structure->segments) ? $structure->segments : [];
        $expectedTotal = (int) ($structure->total_length ?: self::REQUIRED_TOTAL_LENGTH);

        $errors = [];
        $resolvedValues = [];
        $assembledSegments = [];
        $runningSegmentIndex = null;

        // Preload master rows yang dibutuhkan struktur ini (1 query efisien, bebas N+1)
        $neededGroups = [];
        foreach ($segments as $seg) {
            if (($seg['type'] ?? '') === 'master' && !empty($seg['master_group'])) {
                $neededGroups[] = (string) $seg['master_group'];
            }
        }
        $mastersGrouped = [];
        if (!empty($neededGroups) && Schema::hasTable('bom_code_masters')) {
            $rows = BomCodeMaster::active()
                ->whereIn('group_key', array_unique($neededGroups))
                ->get();
            foreach ($rows as $row) {
                $mastersGrouped[$row->group_key][] = $row;
            }
        }

        $groupDefs = self::groupDefinitions();

        foreach ($segments as $index => $seg) {
            $key = (string) ($seg['key'] ?? "seg_{$index}");
            $label = (string) ($seg['label'] ?? $key);
            $type = (string) ($seg['type'] ?? 'fixed');
            $length = (int) ($seg['length'] ?? 1);
            $start = (int) ($seg['start'] ?? 1);
            $end = (int) ($seg['end'] ?? ($start + $length - 1));
            $unit = $seg['unit'] ?? null;

            if ($type === 'fixed') {
                $val = strtoupper(trim((string) ($seg['default'] ?? '')));
                if (strlen($val) !== $length || !preg_match('/^[A-Z0-9]+$/', $val)) {
                    $errors["segments.{$key}"] = "Konfigurasi nilai tetap {$label} tidak valid (panjang harus {$length} karakter).";
                }
                $resolvedValues[$key] = $val;
                $assembledSegments[] = [
                    'key' => $key,
                    'label' => $label,
                    'type' => $type,
                    'start' => $start,
                    'end' => $end,
                    'length' => $length,
                    'value' => $val,
                    'display_name' => $val,
                    'unit' => null,
                ];
                continue;
            }

            if ($type === 'fixed_zero') {
                $val = str_repeat('0', $length);
                $resolvedValues[$key] = $val;
                $assembledSegments[] = [
                    'key' => $key,
                    'label' => $label,
                    'type' => $type,
                    'start' => $start,
                    'end' => $end,
                    'length' => $length,
                    'value' => $val,
                    'display_name' => 'Otomatis (' . $val . ')',
                    'unit' => null,
                ];
                continue;
            }

            if ($type === 'master') {
                $groupKey = (string) ($seg['master_group'] ?? '');
                $dependsOn = !empty($seg['depends_on']) ? (string) $seg['depends_on'] : null;
                $rawInput = strtoupper(trim((string) ($inputs[$key] ?? '')));

                if ($rawInput === '') {
                    $errors["segments.{$key}"] = "{$label} wajib dipilih.";
                    $resolvedValues[$key] = '';
                    continue;
                }

                if (strlen($rawInput) !== $length || !preg_match('/^[A-Z0-9]+$/', $rawInput)) {
                    $errors["segments.{$key}"] = "{$label} harus terdiri dari tepat {$length} karakter huruf kapital/angka.";
                    $resolvedValues[$key] = $rawInput;
                    continue;
                }

                $candidates = $mastersGrouped[$groupKey] ?? [];
                $matched = null;
                $parentValue = $dependsOn !== null ? ($resolvedValues[$dependsOn] ?? null) : null;

                foreach ($candidates as $cand) {
                    if (strtoupper((string) $cand->code) !== $rawInput) {
                        continue;
                    }
                    if ($dependsOn !== null && $parentValue !== null && $parentValue !== '') {
                        $candParent = $cand->parent_code !== null ? strtoupper((string) $cand->parent_code) : null;
                        if ($candParent === null || $candParent === strtoupper((string) $parentValue)) {
                            $matched = $cand;
                            break;
                        }
                    } else {
                        $matched = $cand;
                        break;
                    }
                }

                if (!$matched) {
                    if ($dependsOn !== null && $parentValue !== null && $parentValue !== '') {
                        $parentGroupLabel = $groupDefs[$groupKey]['parent_label'] ?? $dependsOn;
                        $errors["segments.{$key}"] = "{$label} \"{$rawInput}\" tidak valid atau tidak sesuai dengan {$parentGroupLabel} \"{$parentValue}\".";
                    } else {
                        $errors["segments.{$key}"] = "{$label} \"{$rawInput}\" tidak terdaftar pada Master Kode BoM aktif.";
                    }
                    $resolvedValues[$key] = $rawInput;
                    continue;
                }

                $resolvedValues[$key] = $rawInput;
                $assembledSegments[] = [
                    'key' => $key,
                    'label' => $label,
                    'type' => $type,
                    'start' => $start,
                    'end' => $end,
                    'length' => $length,
                    'value' => $rawInput,
                    'display_name' => $matched->name,
                    'unit' => null,
                ];
                continue;
            }

            if ($type === 'number_padded') {
                $rawVal = $inputs[$key] ?? null;
                $strVal = is_scalar($rawVal) ? trim((string) $rawVal) : '';

                if ($strVal === '') {
                    $errors["segments.{$key}"] = "{$label}" . ($unit ? " ({$unit})" : '') . ' wajib diisi angka.';
                    $resolvedValues[$key] = '';
                    continue;
                }

                if (!preg_match('/^\d+$/', $strVal)) {
                    $errors["segments.{$key}"] = "{$label} harus berupa bilangan bulat non-negatif (0–" . str_repeat('9', $length) . ').';
                    $resolvedValues[$key] = $strVal;
                    continue;
                }

                $intVal = (int) $strVal;
                $maxVal = (int) str_repeat('9', $length);
                if ($intVal < 0 || $intVal > $maxVal) {
                    $errors["segments.{$key}"] = "{$label} melebihi batas maksimal {$length} digit ({$maxVal}).";
                    $resolvedValues[$key] = $strVal;
                    continue;
                }

                $padded = str_pad((string) $intVal, $length, '0', STR_PAD_LEFT);
                $resolvedValues[$key] = $padded;
                $assembledSegments[] = [
                    'key' => $key,
                    'label' => $label,
                    'type' => $type,
                    'start' => $start,
                    'end' => $end,
                    'length' => $length,
                    'value' => $padded,
                    'display_name' => $intVal . ($unit ? ' ' . $unit : ''),
                    'unit' => $unit,
                ];
                continue;
            }

            if ($type === 'running') {
                $runningSegmentIndex = count($assembledSegments);
                $rawRun = isset($inputs[$key]) && $inputs[$key] !== null ? trim((string) $inputs[$key]) : '';
                $resolvedValues[$key] = $rawRun;
                $assembledSegments[] = [
                    'key' => $key,
                    'label' => $label,
                    'type' => $type,
                    'start' => $start,
                    'end' => $end,
                    'length' => $length,
                    'value' => $rawRun,
                    'display_name' => 'Running Number',
                    'unit' => null,
                ];
            }
        }

        if (!empty($errors)) {
            throw ValidationException::withMessages($errors);
        }

        // Susun prefix 14 karakter (tanpa running) untuk evaluasi auto running number
        $prefixParts = [];
        foreach ($assembledSegments as $idx => $aSeg) {
            if ($idx === $runningSegmentIndex) {
                continue;
            }
            $prefixParts[] = $aSeg['value'];
        }
        $prefix14 = implode('', $prefixParts);
        $runningInfo = $this->suggestNextRunningNumber($prefix14, $excludeItemId);

        if ($runningSegmentIndex !== null) {
            $runKey = $assembledSegments[$runningSegmentIndex]['key'];
            $runLen = (int) $assembledSegments[$runningSegmentIndex]['length'];
            $rawRun = $resolvedValues[$runKey] ?? '';

            if ($autoRunning || $rawRun === '') {
                $chosenRun = $runningInfo['suggested'] !== null ? (string) $runningInfo['suggested'] : '0';
            } else {
                if (!preg_match('/^\d{' . $runLen . '}$/', $rawRun)) {
                    throw ValidationException::withMessages([
                        "segments.{$runKey}" => 'Running Number wajib berupa 1 digit angka (0–9).',
                    ]);
                }
                $chosenRun = $rawRun;
            }

            $resolvedValues[$runKey] = $chosenRun;
            $assembledSegments[$runningSegmentIndex]['value'] = $chosenRun;
            $assembledSegments[$runningSegmentIndex]['display_name'] = 'Urutan #' . $chosenRun;
        }

        $finalCode = strtoupper(implode('', array_column($assembledSegments, 'value')));

        if (strlen($finalCode) !== $expectedTotal || !preg_match('/^[A-Z0-9]{' . $expectedTotal . '}$/', $finalCode)) {
            throw ValidationException::withMessages([
                'code' => "ID Number BoM hasil generate (\"{$finalCode}\") harus tepat {$expectedTotal} karakter huruf kapital/angka.",
            ]);
        }

        $isExactUsed = in_array(substr($finalCode, -1), $runningInfo['used_digits'], true);

        return [
            'code' => $finalCode,
            'prefix14' => substr($finalCode, 0, $expectedTotal - 1),
            'length' => strlen($finalCode),
            'level_code' => $structure->level_code,
            'sub_assembly_code' => $structure->sub_assembly_code,
            'structure_id' => $structure->id,
            'structure_name' => $structure->name,
            'segments' => $assembledSegments,
            'values' => $resolvedValues,
            'running_info' => array_merge($runningInfo, [
                'selected_digit' => substr($finalCode, -1),
                'selected_digit_already_used' => $isExactUsed,
            ]),
        ];
    }

    /**
     * Cek ketersediaan Running Number (0–9) berdasarkan prefix 14 karakter
     * terhadap tabel Master Komponen (`components`) & antrean aktif Generator Komponen.
     *
     * @return array<string, mixed>
     */
    public function suggestNextRunningNumber(string $prefix14, ?int $excludeItemId = null): array
    {
        $prefix = strtoupper(trim($prefix14));
        if (strlen($prefix) !== 14) {
            return [
                'prefix14' => $prefix,
                'suggested' => '0',
                'used_digits' => [],
                'available_digits' => ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'],
                'exhausted' => false,
                'warning' => null,
                'exact_matches' => [],
            ];
        }

        $usedMap = [];
        $matches = [];

        if (Schema::hasTable('components')) {
            $masterRows = Component::query()
                ->where('part_number', 'like', $prefix . '%')
                ->orderBy('part_number')
                ->limit(30)
                ->get(['id', 'part_number', 'name', 'source']);

            foreach ($masterRows as $row) {
                $pn = strtoupper(trim((string) $row->part_number));
                if (!str_starts_with($pn, $prefix) || strlen($pn) < 15) {
                    continue;
                }
                $digit = substr($pn, 14, 1);
                if (preg_match('/^[0-9]$/', $digit)) {
                    $usedMap[$digit] = true;
                }
                if (count($matches) < 6) {
                    $matches[] = [
                        'code' => $pn,
                        'name' => (string) $row->name,
                        'source' => 'master',
                        'label' => 'Master Komponen',
                    ];
                }
            }
        }

        if (Schema::hasTable('component_generator_items')) {
            $queueQuery = ComponentGeneratorItem::query()
                ->whereNotIn('item_status', ['eliminated_duplicate', 'rejected_head'])
                ->where(function ($q) use ($prefix) {
                    $q->where('final_code', 'like', $prefix . '%')
                      ->orWhere('generated_code', 'like', $prefix . '%');
                });

            if ($excludeItemId !== null) {
                $queueQuery->where('id', '!=', $excludeItemId);
            }

            $queueRows = $queueQuery->limit(30)->get(['id', 'final_code', 'generated_code', 'final_name', 'requested_name']);
            foreach ($queueRows as $qRow) {
                foreach ([$qRow->final_code, $qRow->generated_code] as $candidateCode) {
                    $code = strtoupper(trim((string) ($candidateCode ?? '')));
                    if ($code === '' || !str_starts_with($code, $prefix) || strlen($code) < 15) {
                        continue;
                    }
                    $digit = substr($code, 14, 1);
                    if (preg_match('/^[0-9]$/', $digit)) {
                        $usedMap[$digit] = true;
                    }
                    if (count($matches) < 8) {
                        $matches[] = [
                            'code' => $code,
                            'name' => (string) ($qRow->final_name ?: $qRow->requested_name),
                            'source' => 'queue',
                            'label' => 'Antrean Generator Aktif',
                        ];
                    }
                }
            }
        }

        $usedDigits = array_map('strval', array_keys($usedMap));
        sort($usedDigits, SORT_STRING);

        $allDigits = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];
        $availableDigits = array_values(array_diff($allDigits, $usedDigits));
        $suggested = $availableDigits[0] ?? null;
        $exhausted = ($suggested === null);

        return [
            'prefix14' => $prefix,
            'suggested' => $suggested,
            'used_digits' => $usedDigits,
            'available_digits' => $availableDigits,
            'exhausted' => $exhausted,
            'warning' => $exhausted
                ? "Running number 0–9 untuk prefix {$prefix} sudah terpakai semua. Kebijakan setelah angka 9 belum ditetapkan; harap koordinasikan dengan Kepala Engineering."
                : null,
            'exact_matches' => $matches,
        ];
    }

    /**
     * Auto-prefill cerdas dari data Tahap 1 Gudang ke BoM Code Builder di Tahap 2 Verifikasi Engineering
     * tanpa pernah mengubah dimensi fisik asli di database.
     * Sekaligus langsung mencoba auto-generate kode 15 karakter + cek Running Number (0–9) bila data Langkah 1 sudah cukup.
     *
     * @return array<string, mixed>
     */
    public function buildPrefillFromItem(ComponentGeneratorItem $item): array
    {
        $savedPayload = is_array($item->bom_segments_payload) ? $item->bom_segments_payload : null;

        // Ekstrak angka dimensi fisik (mm) -> konversi otomatis ke cm (pembulatan) & mm (pembulatan)
        $lenMm = $this->parsePositiveNumericMm($item->length_mm);
        $widMm = $this->parsePositiveNumericMm($item->width_or_diameter_mm);
        $thkMm = $this->parsePositiveNumericMm($item->thickness_or_height_mm);

        $dimsCm = [
            'length' => $lenMm !== null ? (string) min(999, max(0, (int) round($lenMm / 10))) : '',
            'width' => $widMm !== null ? (string) min(999, max(0, (int) round($widMm / 10))) : '',
            'thickness' => $thkMm !== null ? (string) min(999, max(0, (int) round($thkMm / 10))) : '',
        ];

        $dimsMm = [
            'length' => $lenMm !== null ? (string) min(999, max(0, (int) round($lenMm))) : '',
            'width' => $widMm !== null ? (string) min(999, max(0, (int) round($widMm))) : '',
            'thickness' => $thkMm !== null ? (string) min(999, max(0, (int) round($thkMm))) : '',
        ];

        $stage1RawMm = [
            'length' => trim((string) ($item->length_mm ?? '')),
            'width' => trim((string) ($item->width_or_diameter_mm ?? '')),
            'thickness' => trim((string) ($item->thickness_or_height_mm ?? '')),
        ];

        $guessedSa = $this->guessSubAssemblyMasterCode((string) ($item->sub_assembly_type ?? ''));
        $guessedKaroseri = $this->guessKaroseriMasterCode((string) ($item->unit_type ?? ''));
        $guessedMaterial = $this->guessMaterialMasterCode((string) ($item->material_type ?? ''));

        $stage1PrefilledKeys = [];
        if ($guessedSa !== null) {
            $stage1PrefilledKeys[] = 'sub_assembly';
        }
        if ($guessedKaroseri !== null) {
            $stage1PrefilledKeys[] = 'karoseri';
        }
        if ($guessedMaterial !== null) {
            $stage1PrefilledKeys[] = 'material';
        }
        if ($dimsCm['length'] !== '') {
            $stage1PrefilledKeys[] = 'length';
        }
        if ($dimsCm['width'] !== '') {
            $stage1PrefilledKeys[] = 'width';
        }
        if ($dimsMm['thickness'] !== '') {
            $stage1PrefilledKeys[] = 'thickness';
        }

        if ($item->bom_level && !empty($savedPayload)) {
            $savedLevel = strtoupper((string) $item->bom_level);
            $savedSa = $item->bom_sub_assembly_code ? strtoupper((string) $item->bom_sub_assembly_code) : null;
            $initialResult = $this->tryAutoAssembleInitial($savedLevel, $savedSa, $savedPayload, false, $item->id);

            return [
                'level_code' => $savedLevel,
                'sub_assembly_code' => $savedSa ?? '',
                'values' => $savedPayload,
                'dimensions_cm' => $dimsCm,
                'dimensions_mm' => $dimsMm,
                'stage1_raw_mm' => $stage1RawMm,
                'stage1_prefilled_keys' => $stage1PrefilledKeys,
                'from_saved' => true,
                'initial_result' => $initialResult,
                'auto_generated_code' => $initialResult['code'] ?? null,
                'auto_generated_level' => $initialResult['level_code'] ?? $savedLevel,
                'auto_generated_sa' => $initialResult['sub_assembly_code'] ?? ($savedSa ?? ''),
                'auto_generated_values' => $initialResult['values'] ?? $savedPayload,
            ];
        }

        // Tebak Level awal secara ringan: Assy -> A, lainnya -> C (Engineering bebas ubah 1 klik)
        $catLower = strtolower(trim((string) ($item->category ?? '')));
        $defaultLevel = ($catLower === 'assy') ? 'A' : 'C';

        $values = [
            'sub_assembly' => $guessedSa ?? '',
            'karoseri' => $guessedKaroseri ?? '',
            'material' => $guessedMaterial ?? '',
            'length' => $dimsCm['length'],
            'width' => $dimsCm['width'],
            'thickness' => $defaultLevel === 'C' ? $dimsMm['thickness'] : $dimsCm['thickness'],
            'running' => '0',
        ];

        $initialResult = $this->tryAutoAssembleInitial(
            $defaultLevel,
            $defaultLevel === 'S' ? $guessedSa : null,
            $values,
            true,
            $item->id
        );

        if ($initialResult !== null && isset($initialResult['values']['running'])) {
            $values['running'] = (string) $initialResult['values']['running'];
        }

        return [
            'level_code' => $defaultLevel,
            'sub_assembly_code' => $guessedSa ?? '',
            'values' => $values,
            'dimensions_cm' => $dimsCm,
            'dimensions_mm' => $dimsMm,
            'stage1_raw_mm' => $stage1RawMm,
            'stage1_prefilled_keys' => $stage1PrefilledKeys,
            'from_saved' => false,
            'initial_result' => $initialResult,
            'auto_generated_code' => $initialResult['code'] ?? null,
            'auto_generated_level' => $initialResult['level_code'] ?? null,
            'auto_generated_sa' => $initialResult['sub_assembly_code'] ?? '',
            'auto_generated_values' => $initialResult['values'] ?? null,
        ];
    }

    /**
     * Coba auto-assemble kode 15 karakter secara aman tanpa melempar exception bila masih ada segmen belum lengkap.
     *
     * @param  array<string, mixed>  $inputs
     * @return array<string, mixed>|null
     */
    protected function tryAutoAssembleInitial(
        string $levelCode,
        ?string $subAssemblyCode,
        array $inputs,
        bool $autoRunning,
        ?int $excludeItemId
    ): ?array {
        try {
            return $this->validateAndAssemble($levelCode, $subAssemblyCode, $inputs, $autoRunning, $excludeItemId);
        } catch (ValidationException) {
            return null;
        }
    }

    /**
     * Parsing dimensi mm (mendukung desimal koma/titik dan awalan simbol seperti ⌀ 32).
     */
    protected function parsePositiveNumericMm(?string $raw): ?float
    {
        $s = trim((string) ($raw ?? ''));
        if ($s === '' || $s === '-') {
            return null;
        }

        // Ambil angka pertama yang muncul (mis. "⌀ 32 mm" -> 32, "4,21" -> 4.21)
        if (preg_match('/(\d+(?:[.,]\d+)?)/', $s, $m)) {
            $val = (float) str_replace(',', '.', $m[1]);
            return $val >= 0 ? $val : null;
        }

        return null;
    }

    /**
     * Cocokkan teks dari Tahap 1 terhadap kode/nama pada BomCodeMaster aktif.
     */
    protected function matchMasterCode(string $groupKey, string $text): ?string
    {
        $needle = strtolower(trim($text));
        if ($needle === '' || !Schema::hasTable('bom_code_masters')) {
            return null;
        }

        $candidates = BomCodeMaster::active()->forGroup($groupKey)->get(['code', 'name']);

        // 1. Exact code atau exact name
        foreach ($candidates as $c) {
            if (strtolower($c->code) === $needle || strtolower($c->name) === $needle) {
                return strtoupper((string) $c->code);
            }
        }

        // 2. Substring match (mis. "Dump Truck 6x4" cocok "Dump Truck" -> DT)
        foreach ($candidates as $c) {
            $nameLower = strtolower((string) $c->name);
            if ($nameLower !== '' && (str_contains($needle, $nameLower) || str_contains($nameLower, $needle))) {
                return strtoupper((string) $c->code);
            }
        }

        return null;
    }

    /**
     * Cocokkan Tipe Sub Assembly Tahap 1 (termasuk alias historis seperti "Front Panel" -> FP).
     */
    protected function guessSubAssemblyMasterCode(string $saText): ?string
    {
        $direct = $this->matchMasterCode('sub_assembly', $saText);
        if ($direct !== null) {
            return $direct;
        }

        $lower = strtolower(trim($saText));
        if ($lower === '' || !Schema::hasTable('bom_code_masters')) {
            return null;
        }

        $activeCodes = BomCodeMaster::active()->forGroup('sub_assembly')->pluck('code')->map(fn ($c) => strtoupper((string) $c))->all();
        $aliases = [
            'FP' => ['front panel', 'headboard', 'front guard'],
            'SA' => ['fender', 'mudguard'],
            'SR' => ['side guard'],
        ];

        foreach ($aliases as $code => $keywords) {
            if (!in_array($code, $activeCodes, true)) {
                continue;
            }
            foreach ($keywords as $kw) {
                if (str_contains($lower, $kw)) {
                    return $code;
                }
            }
        }

        return null;
    }

    /**
     * Cocokkan Tipe Unit / Karoseri Tahap 1 (mendukung alias lama seperti "Tangki", "Wingbox", "Trailer").
     */
    protected function guessKaroseriMasterCode(string $unitText): ?string
    {
        $direct = $this->matchMasterCode('karoseri', $unitText);
        if ($direct !== null) {
            return $direct;
        }

        $lower = strtolower(trim($unitText));
        if ($lower === '' || str_contains($lower, 'umum') || str_contains($lower, 'universal') || !Schema::hasTable('bom_code_masters')) {
            return null;
        }

        $activeCodes = BomCodeMaster::active()->forGroup('karoseri')->pluck('code')->map(fn ($c) => strtoupper((string) $c))->all();
        $aliases = [
            'DT' => ['dump', 'coal body', 'scow end', 'utype', 'u-type'],
            'TK' => ['tangki', 'tank'],
            'SP' => ['wingbox', 'wing box', 'trailer', 'flatbed', 'flat deck', 'cargo', 'self loader', 'compactor', 'loading ramp', 'box', 'hi blow', 'human carrier'],
        ];

        foreach ($aliases as $code => $keywords) {
            if (!in_array($code, $activeCodes, true)) {
                continue;
            }
            foreach ($keywords as $kw) {
                if (str_contains($lower, $kw)) {
                    return $code;
                }
            }
        }

        return null;
    }

    /**
     * Pencocokan jenis bahan Tahap 1 ke 22 kode resmi Material Level 3 (Tabel G — EPC-FO-018 Rev 0.3).
     */
    protected function guessMaterialMasterCode(string $materialText): ?string
    {
        $direct = $this->matchMasterCode('material', $materialText);
        if ($direct !== null) {
            return $direct;
        }

        $lower = strtolower(trim($materialText));
        if ($lower === '' || !Schema::hasTable('bom_code_masters')) {
            return null;
        }

        $activeCodes = BomCodeMaster::active()->forGroup('material')->pluck('code')->map(fn ($c) => strtoupper((string) $c))->all();

        // Diurutkan dari spesifik ke umum agar tidak salah tebak (mis. Plat Stainless -> P2 sebelum generic plat -> P1)
        $hints = [
            'P2' => ['stainless', 'sus 304', 'sus304', 'ss304', 'inox'],
            'P3' => ['st52', 'st-52', 'steel plate st52'],
            'P4' => ['hardox', 'wear plate'],
            'P5' => ['sm490', 'sm-490', 'high tensile'],
            'PS' => ['plat strip', 'strip bar', 'flat bar'],
            'P1' => ['plat hitam', 'sphc', 'ss400', 'st37', 'spcc', 'mild steel', 'plat baja', 'plat'],
            'T2' => ['sch 80', 'sch80', 'schedule 80'],
            'T1' => ['sch 40', 'sch40', 'schedule 40', 'seamless'],
            'T3' => ['tube hitam', 'pipa hitam', 'pipa besi', 'tube', 'pipa'],
            'A2' => ['st-60', 'st60', 's45c'],
            'A4' => ['beton ulir', 'ulir'],
            'A3' => ['beton polos', 'besi beton'],
            'A1' => ['st-41', 'st41', 'as bulat', 'shaft', 'round bar', 'besi as', 'as '],
            'HR' => ['hollow rectangular', 'rectangular', 'rhs'],
            'HS' => ['hollow square', 'square', 'shs', 'pipa kotak'],
            'HA' => ['hollow bar', 'hollow'],
            'UN' => ['unp', 'kanal u', 'channel'],
            'IW' => ['iwf', 'wide flange'],
            'HE' => ['h-beam', 'hbeam', 'h beam'],
            'HX' => ['hexagonal', 'hex bar', 'segi enam'],
            'SI' => ['siku', 'angle bar'],
            'KC' => ['kayu', 'wood'],
        ];

        foreach ($hints as $code => $keywords) {
            if (!in_array($code, $activeCodes, true)) {
                continue;
            }
            foreach ($keywords as $kw) {
                if (str_contains($lower, $kw)) {
                    return $code;
                }
            }
        }

        return null;
    }
}

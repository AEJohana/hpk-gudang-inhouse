<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cetak ECR - {{ $ecr->ecr_number }}</title>
    <style>
        @page {
            size: A4 portrait;
            margin: 12mm 14mm;
        }
        * {
            box-sizing: border-box;
        }
        body {
            margin: 0;
            padding: 0;
            font-family: 'Segoe UI', Arial, Helvetica, sans-serif;
            color: #0f172a;
            background: #e2e8f0;
            font-size: 11px;
            line-height: 1.45;
        }
        .toolbar {
            position: sticky;
            top: 0;
            z-index: 20;
            background: #0a2342;
            color: #fff;
            padding: 10px 20px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
        }
        .toolbar-actions {
            display: flex;
            gap: 8px;
        }
        .btn {
            padding: 7px 14px;
            border-radius: 8px;
            font-size: 12px;
            font-weight: 600;
            text-decoration: none;
            border: none;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }
        .btn-back {
            background: rgba(255, 255, 255, 0.14);
            color: #fff;
        }
        .btn-print {
            background: #f59e0b;
            color: #0f172a;
        }
        .sheet {
            width: 210mm;
            min-height: 273mm;
            margin: 16px auto;
            background: #ffffff;
            padding: 10mm 12mm;
            box-shadow: 0 8px 30px rgba(15, 23, 42, 0.16);
        }
        .doc-frame {
            border: 1.5px solid #0f172a;
            padding: 7mm 8mm;
        }
        .header-table {
            width: 100%;
            border-collapse: collapse;
            border-bottom: 1.5px solid #0f172a;
            margin-bottom: 14px;
            padding-bottom: 10px;
        }
        .header-table td {
            vertical-align: middle;
            padding-bottom: 10px;
        }
        .brand-logo {
            width: 48px;
            height: 48px;
            object-fit: contain;
        }
        .company-name {
            font-size: 13px;
            font-weight: 800;
            letter-spacing: 0.4px;
            color: #0a2342;
            margin: 0;
        }
        .company-sub {
            font-size: 10px;
            color: #475569;
            margin: 2px 0 0;
        }
        .doc-title-box {
            text-align: right;
        }
        .doc-title {
            font-size: 14px;
            font-weight: 800;
            color: #0f172a;
            margin: 0;
            letter-spacing: 0.5px;
        }
        .doc-number {
            font-family: Consolas, 'Courier New', monospace;
            font-size: 12px;
            font-weight: 700;
            color: #4c1d95;
            margin-top: 2px;
        }
        .status-pill {
            display: inline-block;
            margin-top: 4px;
            padding: 2px 8px;
            border-radius: 999px;
            font-size: 9px;
            font-weight: 700;
            text-transform: uppercase;
            border: 1px solid #94a3b8;
            color: #0f172a;
        }
        .section-title {
            font-size: 10px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.6px;
            background: #f1f5f9;
            border: 1px solid #cbd5e1;
            padding: 5px 8px;
            margin: 12px 0 6px;
            color: #0f172a;
        }
        table.info-grid,
        table.diff-table {
            width: 100%;
            border-collapse: collapse;
        }
        table.info-grid td {
            border: 1px solid #cbd5e1;
            padding: 6px 8px;
            vertical-align: top;
        }
        .label-cell {
            width: 24%;
            background: #f8fafc;
            font-weight: 700;
            color: #334155;
        }
        table.diff-table th,
        table.diff-table td {
            border: 1px solid #cbd5e1;
            padding: 6px 8px;
            text-align: left;
            vertical-align: top;
        }
        table.diff-table th {
            background: #f8fafc;
            font-size: 10px;
            text-transform: uppercase;
            color: #334155;
        }
        .mono {
            font-family: Consolas, 'Courier New', monospace;
        }
        .changed-cell {
            background: #faf5ff;
            font-weight: 700;
            color: #3b0764;
        }
        .text-box {
            border: 1px solid #cbd5e1;
            padding: 8px 10px;
            min-height: 46px;
            white-space: pre-line;
            background: #ffffff;
        }
        .signature-grid {
            width: 100%;
            border-collapse: collapse;
            margin-top: 22px;
        }
        .signature-grid td {
            width: 50%;
            border: 1px solid #cbd5e1;
            padding: 10px 14px;
            text-align: center;
            vertical-align: top;
        }
        .sig-role {
            font-size: 10px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            color: #334155;
            margin-bottom: 4px;
        }
        .sig-space {
            height: 62px;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .sig-img {
            max-height: 56px;
            max-width: 160px;
            object-fit: contain;
        }
        .sig-line {
            border-top: 1px solid #0f172a;
            margin: 4px auto 4px;
            width: 78%;
        }
        .sig-name {
            font-size: 11px;
            font-weight: 700;
            color: #0f172a;
        }
        .sig-date {
            font-size: 9.5px;
            color: #64748b;
            margin-top: 2px;
        }
        .footer-note {
            margin-top: 12px;
            font-size: 9px;
            color: #64748b;
            display: flex;
            justify-content: space-between;
        }
        @media print {
            body {
                background: #ffffff;
            }
            .toolbar {
                display: none !important;
            }
            .sheet {
                width: auto;
                min-height: auto;
                margin: 0;
                padding: 0;
                box-shadow: none;
            }
        }
    </style>
</head>
<body>
    @php
        $oldDims = is_array($ecr->old_dimensions) ? $ecr->old_dimensions : [];
        $newDims = is_array($ecr->new_dimensions) ? $ecr->new_dimensions : [];
        $snapshot = is_array($ecr->impact_snapshot) ? $ecr->impact_snapshot : [];
        $stockDisplay = $snapshot['total_stock'] ?? ($ecr->component?->total_stock ?? 0);
        $rackCode = $ecr->component?->defaultLocation
            ? $ecr->component->defaultLocation->formatSpecificCode($ecr->component->default_shelf_level, $ecr->component->default_slot_number)
            : 'HOLDING';
        $requesterSig = $ecr->requestedBy?->signature_path ? asset('storage/' . $ecr->requestedBy->signature_path) : null;
        $approverSig = $ecr->approvedBy?->signature_path ? asset('storage/' . $ecr->approvedBy->signature_path) : null;
    @endphp

    <div class="toolbar">
        <div>
            <strong>Pratinjau Cetak Lembar ECR (A4 Portrait)</strong> &mdash; {{ $ecr->ecr_number }}
        </div>
        <div class="toolbar-actions">
            <a href="{{ route('ecrs.show', $ecr) }}" class="btn btn-back">&larr; Kembali</a>
            <button type="button" onclick="window.print()" class="btn btn-print">Cetak Dokumen A4</button>
        </div>
    </div>

    <div class="sheet">
        <div class="doc-frame">
            {{-- Kop Resmi --}}
            <table class="header-table">
                <tr>
                    <td style="width: 58px;">
                        <img src="{{ asset('images/logo_hpk.webp') }}" alt="Logo HPK" class="brand-logo">
                    </td>
                    <td>
                        <p class="company-name">PT. HYDRAXLE PERKASA KAROSERI</p>
                        <p class="company-sub">Warehouse Management System &bull; Gudang In-House Karoseri</p>
                    </td>
                    <td class="doc-title-box">
                        <p class="doc-title">ENGINEERING CHANGE REQUEST (ECR)</p>
                        <div class="doc-number">
                            {{ $ecr->ecr_number }}@if($ecr->revision_code) &bull; {{ $ecr->revision_code }}@endif
                        </div>
                        <span class="status-pill">{{ $ecr->status_badge['label'] }}</span>
                    </td>
                </tr>
            </table>

            {{-- 1. Identitas Dokumen & Komponen Target --}}
            <div class="section-title">1. Informasi Dokumen &amp; Komponen Target</div>
            <table class="info-grid">
                <tr>
                    <td class="label-cell">Judul Revisi</td>
                    <td colspan="3"><strong>{{ $ecr->title }}</strong></td>
                </tr>
                <tr>
                    <td class="label-cell">Kode Part (Part Number)</td>
                    <td class="mono" style="width: 26%;"><strong>{{ $ecr->component?->part_number ?? '-' }}</strong></td>
                    <td class="label-cell">Tanggal Pengajuan</td>
                    <td>{{ $ecr->created_at?->format('d M Y, H:i') ?? '-' }} WIB</td>
                </tr>
                <tr>
                    <td class="label-cell">Nama Komponen</td>
                    <td>{{ $ecr->old_name ?: ($ecr->component?->name ?? '-') }}</td>
                    <td class="label-cell">Jenis Revisi</td>
                    <td>{{ $ecr->revision_type_label }}</td>
                </tr>
                <tr>
                    <td class="label-cell">Lokasi Rak &amp; Stok</td>
                    <td>
                        <span class="mono">{{ $rackCode }}</span> &bull;
                        Stok: <strong>{{ rtrim(rtrim(number_format((float) $stockDisplay, 2, '.', ''), '0'), '.') }} {{ $ecr->component?->uom ?? 'PCS' }}</strong>
                    </td>
                    <td class="label-cell">Kebijakan Stok Lama</td>
                    <td><strong>{{ $ecr->stock_policy_label }}</strong></td>
                </tr>
            </table>

            {{-- 2. Perbandingan Perubahan --}}
            <div class="section-title">2. Perbandingan Perubahan (Sebelum vs Sesudah Revisi)</div>
            @if ($ecr->revision_type === 'spec_change')
                <table class="diff-table">
                    <thead>
                        <tr>
                            <th style="width: 26%;">Aspek Perubahan</th>
                            <th style="width: 37%;">Sebelum Revisi (Lama)</th>
                            <th style="width: 37%;">Sesudah Revisi (Baru)</th>
                        </tr>
                    </thead>
                    <tbody>
                        @php $nameChanged = !empty($ecr->new_name) && $ecr->new_name !== ($ecr->old_name ?: $ecr->component?->name); @endphp
                        <tr>
                            <td><strong>Nama Komponen</strong></td>
                            <td>{{ $ecr->old_name ?: ($ecr->component?->name ?? '-') }}</td>
                            <td class="{{ $nameChanged ? 'changed-cell' : '' }}">{{ $ecr->new_name ?: ($ecr->old_name ?: ($ecr->component?->name ?? '-')) }}</td>
                        </tr>
                        @foreach ([
                            'length_mm' => 'Panjang (mm)',
                            'width_or_diameter_mm' => 'Diameter / Lebar (mm)',
                            'thickness_or_height_mm' => 'Tebal / Tinggi (mm)',
                        ] as $dimKey => $dimLabel)
                            @php
                                $oldVal = $oldDims[$dimKey] ?? null;
                                $newVal = $newDims[$dimKey] ?? $oldVal;
                                $changed = (string) ($oldVal ?? '') !== (string) ($newVal ?? '');
                            @endphp
                            <tr>
                                <td><strong>{{ $dimLabel }}</strong></td>
                                <td class="mono">{{ $oldVal ?: '-' }}</td>
                                <td class="mono {{ $changed ? 'changed-cell' : '' }}">{{ $newVal ?: '-' }}</td>
                            </tr>
                        @endforeach
                        <tr>
                            <td><strong>Dokumen / Gambar CAD</strong></td>
                            <td>{{ $ecr->old_document_path ? basename($ecr->old_document_path) : 'Tidak ada / tetap' }}</td>
                            <td class="{{ $ecr->document_path ? 'changed-cell' : '' }}">
                                {{ $ecr->document_path ? basename($ecr->document_path) : 'Tidak berubah' }}
                                @if ($ecr->document_path && $ecr->apply_document_to_master)
                                    (Diterapkan ke Master Part)
                                @endif
                            </td>
                        </tr>
                    </tbody>
                </table>
            @elseif ($ecr->revision_type === 'part_replacement')
                <table class="diff-table">
                    <thead>
                        <tr>
                            <th style="width: 50%;">Komponen Lama (Digantikan)</th>
                            <th style="width: 50%;">Komponen Pengganti Resmi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td>
                                <div class="mono"><strong>{{ $ecr->component?->part_number ?? '-' }}</strong></div>
                                <div>{{ $ecr->component?->name ?? '-' }}</div>
                            </td>
                            <td class="changed-cell">
                                <div class="mono"><strong>{{ $ecr->replacementComponent?->part_number ?? '-' }}</strong></div>
                                <div>{{ $ecr->replacementComponent?->name ?? '-' }}</div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            @else
                <table class="info-grid">
                    <tr>
                        <td class="label-cell">Status Penghentian</td>
                        <td>Komponen <strong>{{ $ecr->component?->part_number ?? '-' }}</strong> diajukan untuk <strong>Discontinue (Penghentian Pemakaian)</strong> dengan kebijakan stok lama: <strong>{{ $ecr->stock_policy_label }}</strong>.</td>
                    </tr>
                </table>
            @endif

            {{-- 3. Alasan Perubahan --}}
            <div class="section-title">3. Alasan &amp; Latar Belakang Perubahan</div>
            <div class="text-box">{{ $ecr->reason }}</div>

            {{-- 4. Catatan Persetujuan / Penolakan --}}
            <div class="section-title">4. Keputusan &amp; Catatan Persetujuan</div>
            <div class="text-box">{{ $ecr->approval_notes ?: ($ecr->status === 'submitted' ? 'Menunggu keputusan persetujuan.' : 'Tidak ada catatan tambahan.') }}</div>

            {{-- 5. Blok 2 Tanda Tangan Formal: Pengaju & Disetujui Oleh --}}
            <table class="signature-grid">
                <tr>
                    <td>
                        <div class="sig-role">Diajukan Oleh (Pengaju)</div>
                        <div class="sig-space">
                            @if ($requesterSig)
                                <img src="{{ $requesterSig }}" alt="TTD Pengaju" class="sig-img">
                            @endif
                        </div>
                        <div class="sig-line"></div>
                        <div class="sig-name">{{ $ecr->requestedBy?->name ?? '( ............................ )' }}</div>
                        <div class="sig-date">Tanggal: {{ $ecr->created_at?->format('d M Y') ?? '-' }}</div>
                    </td>
                    <td>
                        <div class="sig-role">{{ $ecr->status === 'rejected' ? 'Ditolak Oleh' : 'Disetujui Oleh (Approver)' }}</div>
                        <div class="sig-space">
                            @if ($approverSig && $ecr->approved_by)
                                <img src="{{ $approverSig }}" alt="TTD Approver" class="sig-img">
                            @endif
                        </div>
                        <div class="sig-line"></div>
                        <div class="sig-name">{{ $ecr->approvedBy?->name ?? '( ............................ )' }}</div>
                        <div class="sig-date">Tanggal: {{ $ecr->approved_at ? $ecr->approved_at->format('d M Y') : '.... / .... / ........' }}</div>
                    </td>
                </tr>
            </table>

            <div class="footer-note">
                <span>Dokumen resmi WMS HPK &bull; {{ $ecr->ecr_number }}</span>
                <span>Dicetak pada: {{ now()->format('d M Y H:i') }} WIB</span>
            </div>
        </div>
    </div>
</body>
</html>

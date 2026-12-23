@php
    // Normalisasi input single vs multiple
    $requests = isset($qrRequests) ? $qrRequests : collect([$qrRequest]);

    // Bangun $sheetPackages otomatis bila view dipanggil langsung tanpa controller (mis. unit test)
    if (!isset($sheetPackages)) {
        $maxPerPdf = 200;
        $sheetPackages = [];
        $fallbackGroups = [
            [
                'key' => 'rack',
                'label' => 'Label QR Rak',
                'prefix' => 'QR_Rak',
                'multiplier' => 10,
                'tickets' => $requests->filter(fn ($q) => $q->label_type === 'rack'),
            ],
            [
                'key' => 'card',
                'label' => 'Label QR Kartu',
                'prefix' => 'QR_Kartu',
                'multiplier' => 1,
                'tickets' => $requests->filter(fn ($q) => in_array($q->label_type, ['card', 'item', 'box'], true)),
            ],
        ];
        foreach ($fallbackGroups as $grp) {
            $parts = [];
            $curItems = [];
            $curCount = 0;
            foreach ($grp['tickets'] as $t) {
                $c = $t->component;
                if (!$c) continue;
                $rem = max(1, (int) $t->print_qty) * $grp['multiplier'];
                while ($rem > 0) {
                    $take = min($rem, $maxPerPdf - $curCount);
                    $curItems[] = [
                        'part_number' => (string) ($c->part_number ?? '-'),
                        'name' => (string) ($c->name ?? 'Komponen'),
                        'count' => $take,
                    ];
                    $curCount += $take;
                    $rem -= $take;
                    if ($curCount >= $maxPerPdf) {
                        $parts[] = ['items' => $curItems, 'sticker_count' => $curCount];
                        $curItems = [];
                        $curCount = 0;
                    }
                }
            }
            if ($curCount > 0) {
                $parts[] = ['items' => $curItems, 'sticker_count' => $curCount];
            }
            $totalInGroup = count($parts);
            $pStart = 1;
            foreach ($parts as $i => $part) {
                $pIdx = $i + 1;
                $pCount = (int) ceil($part['sticker_count'] / 20);
                $pEnd = $pStart + $pCount - 1;
                $rangeTag = $pStart === $pEnd ? "Hal-{$pStart}" : "Hal-{$pStart}-{$pEnd}";
                $sheetPackages[] = [
                    'id' => "{$grp['key']}-{$pIdx}",
                    'group' => $grp['key'],
                    'group_label' => $grp['label'],
                    'part_index' => $pIdx,
                    'total_parts_in_group' => $totalInGroup,
                    'page_start' => $pStart,
                    'page_end' => $pEnd,
                    'page_count' => $pCount,
                    'sticker_count' => $part['sticker_count'],
                    'filename' => $totalInGroup > 1
                        ? "{$grp['prefix']}_Bagian-{$pIdx}_{$rangeTag}.pdf"
                        : "{$grp['prefix']}_{$rangeTag}.pdf",
                    'items' => $part['items'],
                ];
                $pStart = $pEnd + 1;
            }
        }
    }

    $rackPackages = array_values(array_filter($sheetPackages, fn (array $p) => $p['group'] === 'rack'));
    $cardPackages = array_values(array_filter($sheetPackages, fn (array $p) => $p['group'] === 'card'));
    $totalPackages = count($sheetPackages);
    $totalLabels = array_sum(array_map(fn (array $p) => (int) ($p['sticker_count'] ?? 0), $sheetPackages));
    $totalPagesAll = array_sum(array_map(fn (array $p) => (int) ($p['page_count'] ?? 0), $sheetPackages));
    $isMultiPackage = $totalPackages > 1;
    $isLargeRender = $totalLabels > 200;

    $sortByLabel = match($sortBy ?? null) {
        'part_number' => 'Kode Part (A–Z)',
        'name' => 'Nama Komponen (A–Z)',
        'rack' => 'Alamat Rak Fisik',
        default => null,
    };

    // Siapkan SSR pages:
    // - Untuk <= 200 stiker: render seluruh halaman agar cetak langsung & test eksisting 100% utuh
    // - Untuk > 200 stiker: render hanya Paket 1 (maks 10 halaman / 200 stiker) agar browser tetap super cepat,
    //   sementara Bagian 2..N di-render on-demand saat user klik "Lihat & Print"
    $packagesToSsr = $isLargeRender ? array_slice($sheetPackages, 0, 1) : $sheetPackages;
    $initialActivePackage = $sheetPackages[0] ?? null;

    // Cache QR SVG per part_number+name untuk SSR cepat
    $compByKey = [];
    foreach ($requests as $t) {
        if ($t->component) {
            $k = ($t->component->name ?? '') . ';' . ($t->component->part_number ?? '');
            if (!isset($compByKey[$k])) {
                $compByKey[$k] = $t->component;
            }
        }
    }

    $qrSvgCache = [];
    $ssrPages = [];
    foreach ($packagesToSsr as $pkg) {
        $flat = [];
        foreach ($pkg['items'] as $item) {
            $k = ($item['name'] ?? '') . ';' . ($item['part_number'] ?? '');
            if (!isset($qrSvgCache[$k])) {
                $compObj = $compByKey[$k] ?? new \App\Models\Component([
                    'part_number' => $item['part_number'],
                    'name' => $item['name'],
                ]);
                $qrSvgCache[$k] = $compObj->qr_code_svg;
            }
            for ($c = 0; $c < (int) $item['count']; $c++) {
                $flat[] = [
                    'part_number' => $item['part_number'],
                    'name' => $item['name'],
                    'qr_svg' => $qrSvgCache[$k],
                ];
            }
        }
        foreach (array_chunk($flat, 20) as $pageItems) {
            $ssrPages[] = [
                'group' => $pkg['group'],
                'items' => $pageItems,
            ];
        }
    }

    $zipFilename = 'Label_QR_HPK_' . date('Ymd_Hi') . '.zip';
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cetak &amp; Download Label QR A4 - PT Hydraxle Perkasa</title>
    @vite(['resources/js/app.js'])
    <style>
        @page {
            size: A4 portrait;
            margin: 0;
        }
        * {
            box-sizing: border-box;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        body {
            font-family: Arial, Helvetica, sans-serif;
            margin: 0;
            padding: 18px 0 32px 0;
            background: #e2e8f0;
            color: #0f172a;
        }
        .hub-container {
            width: 210mm;
            max-width: calc(100vw - 24px);
            margin: 0 auto 16px auto;
            background: #ffffff;
            border: 1px solid #cbd5e1;
            border-radius: 14px;
            box-shadow: 0 10px 25px -5px rgba(15, 23, 42, 0.12);
            overflow: hidden;
        }
        .hub-header {
            background: #0a2342;
            color: #ffffff;
            padding: 14px 18px;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
        }
        .hub-title {
            font-size: 15px;
            font-weight: 800;
            letter-spacing: -0.2px;
        }
        .hub-subtitle {
            font-size: 11.5px;
            color: #cbd5e1;
            margin-top: 3px;
        }
        .hub-actions {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 8px;
        }
        .btn {
            border: none;
            border-radius: 9px;
            padding: 8px 14px;
            font-size: 12px;
            font-weight: 700;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            transition: opacity 0.15s ease, background 0.15s ease;
            white-space: nowrap;
        }
        .btn:hover:not(:disabled) { opacity: 0.92; }
        .btn:disabled { opacity: 0.55; cursor: not-allowed; }
        .btn-zip { background: #f59e0b; color: #0f172a; }
        .btn-pdf { background: #0e7490; color: #ffffff; }
        .btn-print { background: #0284c7; color: #ffffff; }
        .btn-preview { background: #f1f5f9; color: #0f172a; border: 1px solid #cbd5e1; }
        .btn-preview.active { background: #0a2342; color: #ffffff; border-color: #0a2342; }
        .btn-close { background: rgba(255,255,255,0.16); color: #ffffff; }
        .hub-body {
            padding: 14px 18px;
            display: flex;
            flex-direction: column;
            gap: 14px;
        }
        .group-block {
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            overflow: hidden;
        }
        .group-header {
            padding: 9px 14px;
            font-size: 12px;
            font-weight: 800;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            flex-wrap: wrap;
        }
        .group-header.rack { background: #ecfdf5; color: #065f46; border-bottom: 1px solid #a7f3d0; }
        .group-header.card { background: #ecfeff; color: #155e75; border-bottom: 1px solid #a5f3fc; }
        .package-list {
            display: flex;
            flex-direction: column;
        }
        .package-row {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            padding: 10px 14px;
            border-top: 1px solid #f1f5f9;
            background: #ffffff;
        }
        .package-row:first-child { border-top: none; }
        .package-row.is-active { background: #f8fafc; }
        .package-meta {
            display: flex;
            flex-direction: column;
            gap: 2px;
            min-width: 0;
        }
        .package-name {
            font-family: 'Courier New', Courier, monospace;
            font-size: 12px;
            font-weight: 800;
            color: #0f172a;
        }
        .package-info {
            font-size: 11px;
            color: #64748b;
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }
        .badge-done {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            padding: 1px 7px;
            border-radius: 999px;
            background: #dcfce7;
            color: #166534;
            border: 1px solid #86efac;
            font-size: 10.5px;
            font-weight: 800;
        }
        .progress-bar-box {
            display: none;
            padding: 10px 14px;
            background: #fffbeb;
            border-bottom: 1px solid #fde68a;
            font-size: 12px;
            font-weight: 700;
            color: #92400e;
        }
        .progress-bar-box.show { display: block; }
        .preview-stage-bar {
            width: 210mm;
            max-width: calc(100vw - 24px);
            margin: 0 auto 10px auto;
            padding: 9px 14px;
            background: #ffffff;
            border: 1px solid #cbd5e1;
            border-radius: 10px;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            font-size: 12px;
            color: #334155;
        }

        /* ========================================================= */
        /* UKURAN KERTAS A4 FISIK & GRID 2x10 (20 STIKER / HALAMAN)  */
        /* ========================================================= */
        .page-sheet {
            width: 210mm;
            height: 297mm;
            max-height: 297mm;
            padding: 10.2mm 8mm;
            margin: 0 auto 10mm auto;
            background: #fff;
            box-sizing: border-box;
            box-shadow: 0 4px 16px rgba(15, 23, 42, 0.1);
            page-break-after: always;
            break-after: page;
            overflow: hidden;
            display: flex;
            flex-direction: column;
            justify-content: flex-start;
            align-items: center;
        }
        .page-sheet:last-child {
            page-break-after: auto;
            break-after: auto;
            margin-bottom: 0;
        }
        .labels-grid {
            display: grid;
            grid-template-columns: 95mm 95mm;
            gap: 2.4mm 4mm;
            width: 194mm;
            margin: 0 auto;
        }
        .label-wrapper {
            border: 1px solid #000;
            width: 95mm;
            height: 25.5mm;
            max-height: 25.5mm;
            box-sizing: border-box;
            display: flex;
            align-items: stretch;
            padding: 1.2mm;
            background: #fff;
            overflow: hidden;
        }
        .label-info-box {
            border: 1px solid #000;
            padding: 1.5mm 1.7mm;
            flex: 1;
            display: flex;
            flex-direction: column;
            justify-content: flex-start;
            box-sizing: border-box;
            min-width: 0;
        }
        .label-title {
            font-size: 7pt;
            font-weight: 900;
            font-family: Arial, sans-serif;
            letter-spacing: 0.2px;
            line-height: 1.1;
            margin-bottom: 1.8mm;
            text-transform: uppercase;
            color: #000;
        }
        .label-fields-table {
            width: 100%;
            border-collapse: collapse;
            font-family: Arial, sans-serif;
            font-size: 6pt;
            line-height: 1.25;
        }
        .label-fields-table tr { vertical-align: top; }
        .label-fields-table tr:first-child td { padding-bottom: 0.9mm; }
        .field-label {
            width: 22mm;
            white-space: nowrap;
            font-weight: normal;
            color: #000;
        }
        .field-colon {
            width: 2.5mm;
            text-align: center;
            font-weight: bold;
            color: #000;
        }
        .field-val {
            font-weight: bold;
            font-family: 'Courier New', Courier, monospace;
            font-size: 6.3pt;
            color: #000;
            word-break: break-all;
        }
        .field-val.name-text {
            font-family: Arial, sans-serif;
            font-size: 6pt;
            font-weight: bold;
            line-height: 1.18;
            max-height: 8.2mm;
            overflow: hidden;
            overflow-wrap: break-word;
            word-break: normal;
            display: -webkit-box;
            -webkit-line-clamp: 3;
            -webkit-box-orient: vertical;
        }
        .label-qr-box {
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            align-self: center;
        }
        .label-qr-box svg,
        .label-qr-box img {
            width: 100%;
            height: 100%;
            display: block;
        }
        .rack-label .label-qr-box {
            width: 21.5mm;
            height: 21.5mm;
            margin: 0 1.5mm;
        }
        .rack-empty-box {
            width: 16.5mm;
            border: 1px solid #000;
            flex-shrink: 0;
            background: #fff;
            box-sizing: border-box;
        }
        .card-label .label-info-box {
            margin-right: 1.5mm;
        }
        .card-label .label-qr-box {
            width: 22.5mm;
            height: 22.5mm;
        }

        @media print {
            html, body {
                width: 210mm;
                height: auto !important;
                margin: 0 !important;
                padding: 0 !important;
                background: #fff !important;
            }
            .no-print {
                display: none !important;
            }
            .page-sheet {
                width: 210mm !important;
                height: 297mm !important;
                max-height: 297mm !important;
                padding: 10.2mm 8mm !important;
                margin: 0 !important;
                border: none !important;
                box-shadow: none !important;
                page-break-after: always;
                break-after: page;
                overflow: hidden !important;
            }
            .page-sheet:last-child {
                page-break-after: auto !important;
                break-after: auto !important;
            }
        }
    </style>
</head>
<body>

    <!-- PANEL PUSAT CETAK & DOWNLOAD PDF (TIDAK IKUT TERCETAK) -->
    <div class="hub-container no-print">
        <div class="hub-header">
            <div>
                <div class="hub-title">
                    @if ($isMultiPackage)
                        Paket File Siap Cetak / Download ({{ $totalPackages }} File PDF Terpisah)
                    @else
                        Pratinjau Dokumen Cetak Lembar A4
                    @endif
                </div>
                <div class="hub-subtitle">
                    {{ $requests->count() }} Tiket Permintaan (Total: {{ $totalLabels }} Stiker Fisik • {{ $totalPagesAll }} Lembar A4)
                    @if ($sortByLabel)
                        • Urut: <strong style="color:#fff;">{{ $sortByLabel }}</strong>
                    @endif
                </div>
            </div>

            <div class="hub-actions">
                @if ($isMultiPackage)
                    <button type="button" id="btnDownloadAllZip" class="btn btn-zip">
                        📦 Download Semua (.ZIP — {{ $totalPackages }} PDF)
                    </button>
                @elseif ($initialActivePackage)
                    <button type="button" id="btnDownloadSinglePdf" class="btn btn-pdf">
                        📥 Download PDF (A4)
                    </button>
                    <button type="button" onclick="window.print()" class="btn btn-print">
                        🖨️ Cetak Langsung
                    </button>
                @endif
                <button type="button" onclick="window.close()" class="btn btn-close">
                    Tutup
                </button>
            </div>
        </div>

        <div id="zipProgressBar" class="progress-bar-box">
            Menyiapkan file PDF...
        </div>

        @if ($isMultiPackage)
            <div class="hub-body">
                <div style="font-size: 11.5px; color: #475569; line-height: 1.5;">
                    Program otomatis memisahkan file <strong>Label QR Rak</strong> dan <strong>Label QR Kartu</strong> serta membagi per <strong>10 halaman (200 stiker)</strong> agar ukuran A4 presisi, ringan dibuka, dan printer tidak macet.
                    Klik <strong>Download Semua (.ZIP)</strong> untuk mengunduh seluruh file sekaligus, atau unduh / cetak satu per satu di bawah:
                </div>

                @if (count($rackPackages) > 0)
                    <div class="group-block">
                        <div class="group-header rack">
                            <span>🏷️ File Label QR Rak (Format 3 Kotak)</span>
                            <span>{{ count($rackPackages) }} File PDF • {{ array_sum(array_column($rackPackages, 'sticker_count')) }} Stiker</span>
                        </div>
                        <div class="package-list">
                            @foreach ($rackPackages as $pkg)
                                <div class="package-row {{ $initialActivePackage && $initialActivePackage['id'] === $pkg['id'] ? 'is-active' : '' }}" data-package-row="{{ $pkg['id'] }}">
                                    <div class="package-meta">
                                        <span class="package-name">📄 {{ $pkg['filename'] }}</span>
                                        <span class="package-info">
                                            <span>Bagian {{ $pkg['part_index'] }} dari {{ $pkg['total_parts_in_group'] }}</span>
                                            <span>•</span>
                                            <span>{{ $pkg['page_start'] === $pkg['page_end'] ? 'Hal ' . $pkg['page_start'] : 'Hal ' . $pkg['page_start'] . '–' . $pkg['page_end'] }} ({{ $pkg['page_count'] }} lembar A4)</span>
                                            <span>•</span>
                                            <span>{{ $pkg['sticker_count'] }} stiker</span>
                                            <span class="badge-done" data-done-badge="{{ $pkg['id'] }}" style="display: none;">✓ Sudah Diunduh / Dicetak</span>
                                        </span>
                                    </div>
                                    <div style="display: flex; align-items: center; gap: 6px; flex-wrap: wrap;">
                                        <button type="button" class="btn btn-pdf" data-download-pkg="{{ $pkg['id'] }}">
                                            📥 Download PDF
                                        </button>
                                        <button type="button" class="btn btn-preview {{ $initialActivePackage && $initialActivePackage['id'] === $pkg['id'] ? 'active' : '' }}" data-preview-pkg="{{ $pkg['id'] }}">
                                            👁️ Lihat &amp; Print
                                        </button>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif

                @if (count($cardPackages) > 0)
                    <div class="group-block">
                        <div class="group-header card">
                            <span>🪪 File Label QR Kartu (Format 2 Kotak)</span>
                            <span>{{ count($cardPackages) }} File PDF • {{ array_sum(array_column($cardPackages, 'sticker_count')) }} Stiker</span>
                        </div>
                        <div class="package-list">
                            @foreach ($cardPackages as $pkg)
                                <div class="package-row {{ $initialActivePackage && $initialActivePackage['id'] === $pkg['id'] ? 'is-active' : '' }}" data-package-row="{{ $pkg['id'] }}">
                                    <div class="package-meta">
                                        <span class="package-name">📄 {{ $pkg['filename'] }}</span>
                                        <span class="package-info">
                                            <span>Bagian {{ $pkg['part_index'] }} dari {{ $pkg['total_parts_in_group'] }}</span>
                                            <span>•</span>
                                            <span>{{ $pkg['page_start'] === $pkg['page_end'] ? 'Hal ' . $pkg['page_start'] : 'Hal ' . $pkg['page_start'] . '–' . $pkg['page_end'] }} ({{ $pkg['page_count'] }} lembar A4)</span>
                                            <span>•</span>
                                            <span>{{ $pkg['sticker_count'] }} stiker</span>
                                            <span class="badge-done" data-done-badge="{{ $pkg['id'] }}" style="display: none;">✓ Sudah Diunduh / Dicetak</span>
                                        </span>
                                    </div>
                                    <div style="display: flex; align-items: center; gap: 6px; flex-wrap: wrap;">
                                        <button type="button" class="btn btn-pdf" data-download-pkg="{{ $pkg['id'] }}">
                                            📥 Download PDF
                                        </button>
                                        <button type="button" class="btn btn-preview {{ $initialActivePackage && $initialActivePackage['id'] === $pkg['id'] ? 'active' : '' }}" data-preview-pkg="{{ $pkg['id'] }}">
                                            👁️ Lihat &amp; Print
                                        </button>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif
            </div>
        @endif
    </div>

    @if ($isMultiPackage && $initialActivePackage)
        <div class="preview-stage-bar no-print" id="activePreviewBar">
            <div>
                <span style="color:#64748b;">Pratinjau Kertas A4 Aktif:</span>
                <strong id="activePreviewTitle" style="font-family: 'Courier New', monospace; color:#0f172a; margin-left: 4px;">
                    @if ($isLargeRender)
                        {{ $initialActivePackage['filename'] }} ({{ $initialActivePackage['page_count'] }} lembar A4 • {{ $initialActivePackage['sticker_count'] }} stiker)
                    @else
                        Semua Halaman ({{ $totalPagesAll }} lembar A4 • {{ $totalLabels }} stiker)
                    @endif
                </strong>
            </div>
            <button type="button" id="btnPrintActiveStage" class="btn btn-print">
                🖨️ Print Pratinjau Ini
            </button>
        </div>
    @endif

    <!-- AREA PRATINJAU LEMBAR A4 (YANG IKUT TERCETAK SAAT WINDOW.PRINT) -->
    <div id="active-preview-stage">
        @foreach ($ssrPages as $page)
            <div class="page-sheet">
                <div class="labels-grid">
                    @foreach ($page['items'] as $label)
                        @if ($page['group'] === 'rack')
                            <div class="label-wrapper rack-label">
                                <div class="label-info-box">
                                    <div class="label-title">KARTU QR KOMPONEN</div>
                                    <table class="label-fields-table">
                                        <tr>
                                            <td class="field-label">Kode Komponen</td>
                                            <td class="field-colon">:</td>
                                            <td class="field-val">{{ $label['part_number'] }}</td>
                                        </tr>
                                        <tr>
                                            <td class="field-label">Nama Komponen</td>
                                            <td class="field-colon">:</td>
                                            <td class="field-val name-text">{{ $label['name'] }}</td>
                                        </tr>
                                    </table>
                                </div>
                                <div class="label-qr-box">
                                    {!! $label['qr_svg'] !!}
                                </div>
                                <div class="rack-empty-box"></div>
                            </div>
                        @else
                            <div class="label-wrapper card-label">
                                <div class="label-info-box">
                                    <div class="label-title">KARTU QR KOMPONEN</div>
                                    <table class="label-fields-table">
                                        <tr>
                                            <td class="field-label">Kode Komponen</td>
                                            <td class="field-colon">:</td>
                                            <td class="field-val">{{ $label['part_number'] }}</td>
                                        </tr>
                                        <tr>
                                            <td class="field-label">Nama Komponen</td>
                                            <td class="field-colon">:</td>
                                            <td class="field-val name-text">{{ $label['name'] }}</td>
                                        </tr>
                                    </table>
                                </div>
                                <div class="label-qr-box">
                                    {!! $label['qr_svg'] !!}
                                </div>
                            </div>
                        @endif
                    @endforeach
                </div>
            </div>
        @endforeach
    </div>

    <script>
        (function () {
            const packages = @json($sheetPackages);
            const zipFilename = @json($zipFilename);
            const packagesById = {};
            packages.forEach(p => { packagesById[p.id] = p; });

            let activePackageId = packages.length > 0 ? packages[0].id : null;
            let isBusy = false;

            const progressBox = document.getElementById('zipProgressBar');
            const stageEl = document.getElementById('active-preview-stage');
            const activeTitleEl = document.getElementById('activePreviewTitle');

            function showProgress(text) {
                if (!progressBox) return;
                progressBox.textContent = text;
                progressBox.classList.add('show');
            }

            function hideProgress() {
                if (!progressBox) return;
                progressBox.classList.remove('show');
            }

            function markDone(pkgId) {
                const badge = document.querySelector(`[data-done-badge="${pkgId}"]`);
                if (badge) {
                    badge.style.display = 'inline-flex';
                }
            }

            function setActiveRowUi(pkgId) {
                activePackageId = pkgId;
                document.querySelectorAll('[data-package-row]').forEach(el => {
                    el.classList.toggle('is-active', el.getAttribute('data-package-row') === pkgId);
                });
                document.querySelectorAll('[data-preview-pkg]').forEach(btn => {
                    btn.classList.toggle('active', btn.getAttribute('data-preview-pkg') === pkgId);
                });
            }

            function ensurePdfHelper() {
                if (!window.HpkQrSheetPdf) {
                    alert('Generator PDF sedang dimuat, silakan tunggu 1-2 detik lalu klik ulang.');
                    return false;
                }
                return true;
            }

            // 1. Download Single PDF (mode 1 paket)
            const singlePdfBtn = document.getElementById('btnDownloadSinglePdf');
            if (singlePdfBtn && packages.length === 1) {
                singlePdfBtn.addEventListener('click', async function () {
                    if (isBusy || !ensurePdfHelper()) return;
                    isBusy = true;
                    const prevText = singlePdfBtn.textContent;
                    singlePdfBtn.disabled = true;
                    singlePdfBtn.textContent = '⏳ Menyiapkan PDF...';
                    try {
                        await window.HpkQrSheetPdf.downloadQrLabelPackagePdf(packages[0]);
                    } finally {
                        singlePdfBtn.disabled = false;
                        singlePdfBtn.textContent = prevText;
                        isBusy = false;
                    }
                });
            }

            // 2. Download Semua Paket sebagai 1 file .ZIP
            const zipBtn = document.getElementById('btnDownloadAllZip');
            if (zipBtn && packages.length > 1) {
                zipBtn.addEventListener('click', async function () {
                    if (isBusy || !ensurePdfHelper()) return;
                    isBusy = true;
                    const prevText = zipBtn.textContent;
                    zipBtn.disabled = true;
                    zipBtn.textContent = '⏳ Membuat Paket ZIP...';
                    try {
                        await window.HpkQrSheetPdf.downloadQrLabelPackagesZip(packages, zipFilename, (p) => {
                            showProgress(`Menyiapkan file PDF ${p.current} dari ${p.total}: ${p.filename}...`);
                        });
                        packages.forEach(p => markDone(p.id));
                        showProgress(`✓ Selesai! ${packages.length} file PDF berhasil dibungkus dalam ${zipFilename}.`);
                        setTimeout(hideProgress, 4500);
                    } catch (err) {
                        console.error(err);
                        alert('Gagal membuat file ZIP. Silakan coba unduh PDF satu per satu.');
                        hideProgress();
                    } finally {
                        zipBtn.disabled = false;
                        zipBtn.textContent = prevText;
                        isBusy = false;
                    }
                });
            }

            // 3. Download PDF per Bagian
            document.querySelectorAll('[data-download-pkg]').forEach(btn => {
                btn.addEventListener('click', async function () {
                    if (isBusy || !ensurePdfHelper()) return;
                    const pkg = packagesById[btn.getAttribute('data-download-pkg')];
                    if (!pkg) return;

                    isBusy = true;
                    const prevText = btn.textContent;
                    btn.disabled = true;
                    btn.textContent = '⏳ Menyiapkan...';
                    try {
                        await window.HpkQrSheetPdf.downloadQrLabelPackagePdf(pkg);
                        markDone(pkg.id);
                    } catch (err) {
                        console.error(err);
                        alert('Gagal membuat PDF untuk ' + pkg.filename);
                    } finally {
                        btn.disabled = false;
                        btn.textContent = prevText;
                        isBusy = false;
                    }
                });
            });

            // 4. Pratinjau & Print per Bagian (Render on-demand maks. 10 halaman)
            document.querySelectorAll('[data-preview-pkg]').forEach(btn => {
                btn.addEventListener('click', async function () {
                    if (isBusy || !ensurePdfHelper()) return;
                    const pkg = packagesById[btn.getAttribute('data-preview-pkg')];
                    if (!pkg || !stageEl) return;

                    isBusy = true;
                    const prevText = btn.textContent;
                    btn.disabled = true;
                    btn.textContent = '⏳ Memuat...';
                    try {
                        const html = await window.HpkQrSheetPdf.renderPackagePreviewPagesHtml(pkg);
                        stageEl.innerHTML = html;
                        setActiveRowUi(pkg.id);
                        if (activeTitleEl) {
                            activeTitleEl.textContent = `${pkg.filename} (${pkg.page_count} lembar A4 • ${pkg.sticker_count} stiker)`;
                        }
                        const bar = document.getElementById('activePreviewBar');
                        if (bar) {
                            bar.scrollIntoView({ behavior: 'smooth', block: 'start' });
                        }
                    } catch (err) {
                        console.error(err);
                        alert('Gagal memuat pratinjau untuk ' + pkg.filename);
                    } finally {
                        btn.disabled = false;
                        btn.textContent = prevText;
                        isBusy = false;
                    }
                });
            });

            // 5. Cetak Pratinjau Aktif
            const printStageBtn = document.getElementById('btnPrintActiveStage');
            if (printStageBtn) {
                printStageBtn.addEventListener('click', function () {
                    if (activePackageId) {
                        markDone(activePackageId);
                    }
                    window.print();
                });
            }
        })();
    </script>
</body>
</html>

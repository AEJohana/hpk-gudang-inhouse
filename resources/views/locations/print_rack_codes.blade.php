@php
    $pages = array_chunk($formattedCodes, 68);
    $totalLabels = count($formattedCodes);
    $totalPages = count($pages);
    $resolvedTitle = $printTitle ?? ('Pratinjau Cetak Kode Rak: ' . ($location?->clean_rack_code ?? 'Massal'));
    $resolvedSubtitle = $printSubtitle ?? null;
    $safeRackCode = preg_replace('/[^A-Za-z0-9\-_]+/', '-', (string) ($location?->clean_rack_code ?? 'massal'));
    $resolvedPdfFilename = $pdfFilename ?? ('kode-rak-' . strtolower(trim((string) $safeRackCode, '-') ?: 'label') . '.pdf');
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $resolvedTitle }} - PT Hydraxle Perkasa</title>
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
            padding: 24mm 0 12mm 0;
            background: #e2e8f0;
            color: #000;
        }
        .toolbar-no-print {
            position: fixed;
            top: 14px;
            left: 50%;
            transform: translateX(-50%);
            z-index: 1000;
            background: #ffffff;
            padding: 10px 18px;
            border: 1px solid #cbd5e1;
            border-radius: 12px;
            box-shadow: 0 10px 25px -5px rgba(15, 23, 42, 0.15);
            display: flex;
            align-items: center;
            gap: 14px;
            max-width: 95vw;
            flex-wrap: wrap;
        }
        .btn-action {
            border: none;
            border-radius: 8px;
            padding: 8px 14px;
            font-size: 13px;
            font-weight: 700;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            transition: opacity 0.15s ease;
        }
        .btn-action:hover {
            opacity: 0.9;
        }
        .btn-pdf {
            background: #0a2342;
            color: #ffffff;
        }
        .btn-print {
            background: #0284c7;
            color: #ffffff;
        }
        .btn-close {
            background: #e2e8f0;
            color: #334155;
        }
        .page-sheet {
            width: 210mm;
            height: 297mm;
            max-height: 297mm;
            padding: 14.5mm 8mm;
            margin: 0 auto 10mm auto;
            background: #ffffff;
            box-shadow: 0 4px 18px rgba(15, 23, 42, 0.12);
            page-break-after: always;
            break-after: page;
            overflow: hidden;
        }
        .page-sheet:last-child {
            page-break-after: auto;
            break-after: auto;
            margin-bottom: 0;
        }
        .rack-codes-grid {
            display: grid;
            grid-template-columns: repeat(4, 45.5mm);
            gap: 4mm 4mm;
            width: 194mm;
        }
        .rack-code-box {
            width: 45.5mm;
            height: 12mm;
            border: 1.15mm solid #000000;
            background: #ffffff;
            display: flex;
            align-items: center;
            justify-content: center;
            text-align: center;
            padding: 0 1mm;
            font-family: 'Arial Black', Arial, Helvetica, sans-serif;
            font-weight: 900;
            font-size: 16.5pt;
            line-height: 1;
            color: #000000;
            -webkit-text-stroke: 0.35px #000000;
            letter-spacing: 0.15px;
            white-space: nowrap;
            overflow: hidden;
        }
        .rack-code-box.is-medium {
            font-size: 13.5pt;
        }
        .rack-code-box.is-long {
            font-size: 11pt;
        }
        @media print {
            body {
                background: #ffffff;
                padding: 0;
            }
            .toolbar-no-print {
                display: none !important;
            }
            .page-sheet {
                box-shadow: none;
                margin: 0;
            }
        }
    </style>
</head>
<body>
    <div class="toolbar-no-print">
        <div>
            <div style="font-size: 13px; font-weight: 700; color: #0f172a;">
                {{ $resolvedTitle }}
            </div>
            <div style="font-size: 11px; color: #64748b;">
                @if($resolvedSubtitle)
                    <strong style="color: #334155;">{{ $resolvedSubtitle }}</strong> &bull;
                @endif
                {{ $totalLabels }} Label Terpilih &bull; {{ $totalPages }} Halaman A4 (4 Kolom &times; 17 Baris)
            </div>
        </div>
        <div style="display: flex; align-items: center; gap: 8px;">
            <button type="button" id="btnDownloadPdf" class="btn-action btn-pdf">
                Download PDF
            </button>
            <button type="button" onclick="window.print()" class="btn-action btn-print">
                Cetak Langsung
            </button>
            <button type="button" onclick="window.close()" class="btn-action btn-close">
                Tutup
            </button>
        </div>
    </div>

    @foreach ($pages as $pageItems)
        <div class="page-sheet">
            <div class="rack-codes-grid">
                @foreach ($pageItems as $code)
                    @php
                        $len = strlen($code);
                        $sizeClass = $len > 16 ? 'is-long' : ($len > 12 ? 'is-medium' : '');
                    @endphp
                    <div class="rack-code-box {{ $sizeClass }}">
                        {{ $code }}
                    </div>
                @endforeach
            </div>
        </div>
    @endforeach

    <script>
        document.getElementById('btnDownloadPdf')?.addEventListener('click', function () {
            const codes = @json($formattedCodes);
            const filename = @json($resolvedPdfFilename);
            if (typeof window.downloadRackCodesPdf === 'function') {
                window.downloadRackCodesPdf(codes, filename);
            } else {
                alert('Generator PDF sedang dimuat, silakan coba beberapa detik lagi atau gunakan tombol Cetak Langsung (Save as PDF).');
            }
        });
    </script>
</body>
</html>

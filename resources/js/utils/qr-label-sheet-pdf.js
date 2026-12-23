import { jsPDF } from 'jspdf';
import QRCode from 'qrcode';

const qrDataUrlCache = new Map();
const qrAliasCache = new Map();
let qrAliasCounter = 0;

/**
 * Bangkitkan QR DataURL tajam dengan payload 2-in-1 bebas rak (Nama Komponen;Kode Komponen)
 * dan simpan dalam cache memori agar komponen berulang hanya dirender 1x.
 */
async function getQrImageEntry(partNumber, name) {
    const payload = `${name || ''};${partNumber || ''}`;
    if (qrDataUrlCache.has(payload)) {
        return {
            dataUrl: qrDataUrlCache.get(payload),
            alias: qrAliasCache.get(payload),
        };
    }

    const dataUrl = await QRCode.toDataURL(payload, {
        errorCorrectionLevel: 'M',
        margin: 1,
        width: 240,
        color: {
            dark: '#000000',
            light: '#ffffff',
        },
    });

    qrAliasCounter += 1;
    const alias = `qr_part_${qrAliasCounter}`;
    qrDataUrlCache.set(payload, dataUrl);
    qrAliasCache.set(payload, alias);

    return { dataUrl, alias };
}

/**
 * Ekspansi item run-length paket menjadi array stiker datar (maks. 200 stiker = 10 halaman A4).
 */
function expandPackageStickers(pkg) {
    const stickers = [];
    const items = Array.isArray(pkg?.items) ? pkg.items : [];
    for (const item of items) {
        const count = Math.max(1, parseInt(item.count, 10) || 1);
        const partNumber = String(item.part_number ?? '-');
        const name = String(item.name ?? 'Komponen');
        for (let i = 0; i < count; i++) {
            stickers.push({ part_number: partNumber, name });
        }
    }
    return stickers;
}

/**
 * Bangun dokumen jsPDF A4 Portrait (210mm x 297mm, grid 2x10 = 20 stiker/halaman)
 * dengan presisi 1:1 terhadap print_sheet.blade.php (Rak 3-blok & Kartu 2-blok, bebas Kode Rak).
 */
async function buildPackagePdfDocument(pkg) {
    const stickers = expandPackageStickers(pkg);
    const isRack = pkg?.group === 'rack';

    // Pre-generate QR code unik di paket ini
    const uniquePairs = new Map();
    for (const s of stickers) {
        const key = `${s.name};${s.part_number}`;
        if (!uniquePairs.has(key)) {
            uniquePairs.set(key, s);
        }
    }
    for (const pair of uniquePairs.values()) {
        await getQrImageEntry(pair.part_number, pair.name);
    }

    const doc = new jsPDF({
        orientation: 'portrait',
        unit: 'mm',
        format: 'a4',
        compress: true,
    });

    const cols = 2;
    const rows = 10;
    const perPage = cols * rows; // 20 stiker / halaman

    const marginX = 8;
    const marginY = 10.2;
    const gapX = 4;
    const gapY = 2.4;
    const boxW = 95;
    const boxH = 25.5;
    const innerPad = 1.2;

    const lineColor = 0;
    const borderWidth = 0.28;

    for (let idx = 0; idx < stickers.length; idx++) {
        if (idx > 0 && idx % perPage === 0) {
            doc.addPage('a4', 'portrait');
        }

        const sticker = stickers[idx];
        const posInPage = idx % perPage;
        const row = Math.floor(posInPage / cols);
        const col = posInPage % cols;

        const x = marginX + col * (boxW + gapX);
        const y = marginY + row * (boxH + gapY);

        // 1. Bingkai luar stiker (95mm x 25.5mm)
        doc.setFillColor(255, 255, 255);
        doc.setDrawColor(lineColor);
        doc.setLineWidth(borderWidth);
        doc.rect(x, y, boxW, boxH, 'FD');

        const ix = x + innerPad;
        const iy = y + innerPad;
        const iw = boxW - innerPad * 2; // 92.6mm
        const ih = boxH - innerPad * 2; // 23.1mm

        let infoW;
        let qrSize;
        let qrX;
        let qrY;

        if (isRack) {
            // Format Label QR Rak (3 Blok: Info Box | QR 21.5mm | Kotak Kosong 16.5mm)
            const emptyW = 16.5;
            const emptyX = ix + iw - emptyW;
            doc.rect(emptyX, iy, emptyW, ih, 'S');

            qrSize = 21.5;
            qrX = emptyX - 1.5 - qrSize;
            qrY = iy + (ih - qrSize) / 2;
            infoW = qrX - 1.5 - ix;
        } else {
            // Format Label QR Kartu (2 Blok: Info Box Lebar | QR 22.5mm)
            qrSize = 22.5;
            qrX = ix + iw - qrSize;
            qrY = iy + (ih - qrSize) / 2;
            infoW = qrX - 1.5 - ix;
        }

        // 2. Bingkai kotak teks info komponen
        doc.rect(ix, iy, infoW, ih, 'S');

        // 3. Isi teks (KARTU QR KOMPONEN, Kode Komponen, Nama Komponen — bebas Kode Rak)
        const textPadX = 1.6;
        const labelX = ix + textPadX;
        const colonX = labelX + 16.6;
        const valX = colonX + 2.0;
        const valMaxW = Math.max(12, infoW - (valX - ix) - 1.3);

        doc.setTextColor(0, 0, 0);

        // Judul
        doc.setFont('helvetica', 'bold');
        doc.setFontSize(7);
        doc.text('KARTU QR KOMPONEN', labelX, iy + 3.6);

        // Baris 1: Kode Komponen
        const row1Y = iy + 7.2;
        doc.setFont('helvetica', 'normal');
        doc.setFontSize(5.7);
        doc.text('Kode Komponen', labelX, row1Y);
        doc.setFont('helvetica', 'bold');
        doc.text(':', colonX, row1Y);

        doc.setFont('courier', 'bold');
        doc.setFontSize(6.1);
        let codeLines = doc.splitTextToSize(sticker.part_number, valMaxW);
        if (codeLines.length > 2) {
            codeLines = codeLines.slice(0, 2);
        }
        doc.text(codeLines, valX, row1Y, { lineHeightFactor: 1.15 });

        // Baris 2: Nama Komponen (posisi adaptif mengikuti tinggi baris kode)
        const codeHeight = codeLines.length * 2.55;
        const row2Y = row1Y + Math.max(3.3, codeHeight + 0.9);
        doc.setFont('helvetica', 'normal');
        doc.setFontSize(5.7);
        doc.text('Nama Komponen', labelX, row2Y);
        doc.setFont('helvetica', 'bold');
        doc.text(':', colonX, row2Y);

        doc.setFont('helvetica', 'bold');
        doc.setFontSize(5.8);
        let nameLines = doc.splitTextToSize(sticker.name, valMaxW);
        const maxNameLines = codeLines.length > 1 ? 2 : 3;
        if (nameLines.length > maxNameLines) {
            nameLines = nameLines.slice(0, maxNameLines);
            const lastIdx = nameLines.length - 1;
            const trimmed = String(nameLines[lastIdx] || '').trim();
            nameLines[lastIdx] = trimmed.length > 2 ? `${trimmed.slice(0, -1)}…` : trimmed;
        }
        doc.text(nameLines, valX, row2Y, { lineHeightFactor: 1.18 });

        // 4. Gambar QR Code tajam (cached alias agar ukuran PDF hemat)
        const qrEntry = await getQrImageEntry(sticker.part_number, sticker.name);
        doc.addImage(qrEntry.dataUrl, 'PNG', qrX, qrY, qrSize, qrSize, qrEntry.alias, 'FAST');
    }

    return doc;
}

/**
 * Unduh 1 file paket PDF presisi A4.
 */
export async function downloadQrLabelPackagePdf(pkg) {
    if (!pkg || !Array.isArray(pkg.items) || pkg.items.length === 0) {
        return;
    }
    const doc = await buildPackagePdfDocument(pkg);
    doc.save(pkg.filename || 'Label_QR_Komponen.pdf');
}

// =========================================================================
// Pure Zero-Dependency PKZIP (STORE mode + IEEE CRC32) untuk unduh multi-PDF
// =========================================================================
const crc32Table = (() => {
    const table = new Uint32Array(256);
    for (let n = 0; n < 256; n++) {
        let c = n;
        for (let k = 0; k < 8; k++) {
            c = (c & 1) ? (0xedb88320 ^ (c >>> 1)) : (c >>> 1);
        }
        table[n] = c >>> 0;
    }
    return table;
})();

function computeCrc32(bytes) {
    let crc = 0xffffffff;
    for (let i = 0; i < bytes.length; i++) {
        crc = crc32Table[(crc ^ bytes[i]) & 0xff] ^ (crc >>> 8);
    }
    return (crc ^ 0xffffffff) >>> 0;
}

function getDosDateTime(date = new Date()) {
    const dosTime = ((date.getHours() & 0x1f) << 11)
        | ((date.getMinutes() & 0x3f) << 5)
        | ((Math.floor(date.getSeconds() / 2)) & 0x1f);
    const dosDate = (((Math.max(1980, date.getFullYear()) - 1980) & 0x7f) << 9)
        | (((date.getMonth() + 1) & 0x0f) << 5)
        | (date.getDate() & 0x1f);
    return { dosTime, dosDate };
}

function buildStoreZipBlob(files) {
    const encoder = new TextEncoder();
    const { dosTime, dosDate } = getDosDateTime();
    const localParts = [];
    const centralParts = [];
    let offset = 0;

    for (const file of files) {
        const nameBytes = encoder.encode(file.name);
        const data = file.bytes;
        const crc = computeCrc32(data);
        const size = data.length;

        // Local File Header (30 bytes + filename)
        const localHeader = new Uint8Array(30 + nameBytes.length);
        const lv = new DataView(localHeader.buffer);
        lv.setUint32(0, 0x04034b50, true);
        lv.setUint16(4, 20, true);
        lv.setUint16(6, 0x0800, true); // UTF-8
        lv.setUint16(8, 0, true); // STORE
        lv.setUint16(10, dosTime, true);
        lv.setUint16(12, dosDate, true);
        lv.setUint32(14, crc, true);
        lv.setUint32(18, size, true);
        lv.setUint32(22, size, true);
        lv.setUint16(26, nameBytes.length, true);
        lv.setUint16(28, 0, true);
        localHeader.set(nameBytes, 30);

        localParts.push(localHeader, data);

        // Central Directory Header (46 bytes + filename)
        const centralHeader = new Uint8Array(46 + nameBytes.length);
        const cv = new DataView(centralHeader.buffer);
        cv.setUint32(0, 0x02014b50, true);
        cv.setUint16(4, 20, true);
        cv.setUint16(6, 20, true);
        cv.setUint16(8, 0x0800, true);
        cv.setUint16(10, 0, true);
        cv.setUint16(12, dosTime, true);
        cv.setUint16(14, dosDate, true);
        cv.setUint32(16, crc, true);
        cv.setUint32(20, size, true);
        cv.setUint32(24, size, true);
        cv.setUint16(28, nameBytes.length, true);
        cv.setUint16(30, 0, true);
        cv.setUint16(32, 0, true);
        cv.setUint16(34, 0, true);
        cv.setUint16(36, 0, true);
        cv.setUint32(38, 0, true);
        cv.setUint32(42, offset, true);
        centralHeader.set(nameBytes, 46);

        centralParts.push(centralHeader);
        offset += localHeader.length + size;
    }

    let centralSize = 0;
    for (const part of centralParts) {
        centralSize += part.length;
    }

    // End of Central Directory Record (22 bytes)
    const eocd = new Uint8Array(22);
    const ev = new DataView(eocd.buffer);
    ev.setUint32(0, 0x06054b50, true);
    ev.setUint16(4, 0, true);
    ev.setUint16(6, 0, true);
    ev.setUint16(8, files.length, true);
    ev.setUint16(10, files.length, true);
    ev.setUint32(12, centralSize, true);
    ev.setUint32(16, offset, true);
    ev.setUint16(20, 0, true);

    return new Blob([...localParts, ...centralParts, eocd], { type: 'application/zip' });
}

/**
 * Bangun seluruh file PDF terpisah dan unduh sekaligus sebagai 1 file .ZIP standar.
 */
export async function downloadQrLabelPackagesZip(packages, zipFilename = 'Label_QR_HPK.zip', onProgress = null) {
    if (!Array.isArray(packages) || packages.length === 0) {
        return;
    }

    const zipFiles = [];
    const total = packages.length;

    for (let i = 0; i < total; i++) {
        const pkg = packages[i];
        if (typeof onProgress === 'function') {
            onProgress({ current: i + 1, total, filename: pkg.filename });
        }
        // Beri jeda microtask agar UI progress bar sempat update halus
        await new Promise((resolve) => setTimeout(resolve, 10));

        const doc = await buildPackagePdfDocument(pkg);
        const arrayBuffer = doc.output('arraybuffer');
        zipFiles.push({
            name: pkg.filename || `Label_QR_${i + 1}.pdf`,
            bytes: new Uint8Array(arrayBuffer),
        });
    }

    const blob = buildStoreZipBlob(zipFiles);
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = zipFilename;
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
    setTimeout(() => URL.revokeObjectURL(url), 10000);
}

function escapeHtml(str) {
    return String(str ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

/**
 * Render cepat pratinjau halaman A4 (maks. 10 halaman / 200 stiker) untuk 1 paket aktif
 * agar browser tetap ringan saat berpindah antar bagian & mencetak langsung.
 */
export async function renderPackagePreviewPagesHtml(pkg) {
    const stickers = expandPackageStickers(pkg);
    const isRack = pkg?.group === 'rack';
    const wrapperClass = isRack ? 'rack-label' : 'card-label';

    const qrMap = new Map();
    for (const s of stickers) {
        const key = `${s.name};${s.part_number}`;
        if (!qrMap.has(key)) {
            const entry = await getQrImageEntry(s.part_number, s.name);
            qrMap.set(key, entry.dataUrl);
        }
    }

    const pagesHtml = [];
    for (let start = 0; start < stickers.length; start += 20) {
        const chunk = stickers.slice(start, start + 20);
        const cardsHtml = chunk.map((s) => {
            const qrSrc = qrMap.get(`${s.name};${s.part_number}`) || '';
            const safeCode = escapeHtml(s.part_number);
            const safeName = escapeHtml(s.name);
            return `
                <div class="label-wrapper ${wrapperClass}">
                    <div class="label-info-box">
                        <div class="label-title">KARTU QR KOMPONEN</div>
                        <table class="label-fields-table">
                            <tr>
                                <td class="field-label">Kode Komponen</td>
                                <td class="field-colon">:</td>
                                <td class="field-val">${safeCode}</td>
                            </tr>
                            <tr>
                                <td class="field-label">Nama Komponen</td>
                                <td class="field-colon">:</td>
                                <td class="field-val name-text">${safeName}</td>
                            </tr>
                        </table>
                    </div>
                    <div class="label-qr-box">
                        <img src="${qrSrc}" alt="QR ${safeCode}" style="width:100%;height:100%;display:block;image-rendering:pixelated;">
                    </div>
                    ${isRack ? '<div class="rack-empty-box"></div>' : ''}
                </div>
            `;
        }).join('');

        pagesHtml.push(`<div class="page-sheet"><div class="labels-grid">${cardsHtml}</div></div>`);
    }

    return pagesHtml.join('');
}

export const HpkQrSheetPdf = {
    downloadQrLabelPackagePdf,
    downloadQrLabelPackagesZip,
    renderPackagePreviewPagesHtml,
};

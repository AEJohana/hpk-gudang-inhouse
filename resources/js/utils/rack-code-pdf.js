import { jsPDF } from 'jspdf';

/**
 * Generate and download an A4 portrait PDF containing rack code labels
 * in a 4-column x 13-row sequential grid (52 labels per page).
 *
 * @param {string[]} codes
 * @param {string} filename
 */
export function downloadRackCodesPdf(codes, filename = 'kode-rak.pdf') {
    if (!Array.isArray(codes) || codes.length === 0) {
        return;
    }

    const doc = new jsPDF({
        orientation: 'portrait',
        unit: 'mm',
        format: 'a4',
    });

    const cols = 4;
    const rows = 17;
    const perPage = cols * rows; // 68

    const marginX = 8;
    const marginY = 14.5;
    const gapX = 4;
    const gapY = 4;
    const boxW = 45.5; // (210 - 16 - 12) / 4 = 45.5mm
    const boxH = 12;   // 17 * 12 + 16 * 4 = 268mm (297 - 29 = 268mm)

    codes.forEach((rawCode, idx) => {
        if (idx > 0 && idx % perPage === 0) {
            doc.addPage('a4', 'portrait');
        }

        const posInPage = idx % perPage;
        const row = Math.floor(posInPage / cols);
        const col = posInPage % cols;

        const x = marginX + col * (boxW + gapX);
        const y = marginY + row * (boxH + gapY);

        // White fill + extra-bold solid black border (45.5mm x 12mm)
        doc.setFillColor(255, 255, 255);
        doc.setDrawColor(0, 0, 0);
        doc.setLineWidth(1.15);
        doc.rect(x, y, boxW, boxH, 'FD');

        // Centered extra-bold text with adaptive font size for longer codes
        const text = String(rawCode).trim();
        let fontSize = 17;
        if (text.length > 16) {
            fontSize = 11;
        } else if (text.length > 12) {
            fontSize = 13.5;
        }

        doc.setFont('helvetica', 'bold');
        doc.setFontSize(fontSize);
        doc.setTextColor(0, 0, 0);
        doc.setDrawColor(0, 0, 0);
        doc.setLineWidth(0.3);
        doc.text(text, x + boxW / 2, y + boxH / 2 + 0.4, {
            align: 'center',
            baseline: 'middle',
            renderingMode: 'fillThenStroke',
        });
    });

    doc.save(filename);
}

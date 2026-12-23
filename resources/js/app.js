import './bootstrap';
import * as Turbo from '@hotwired/turbo';
import Alpine from 'alpinejs';
import { initSmoothScroll, destroySmoothScroll } from './animations/smooth-scroll';
import { initNumberCounters, initMotionSpring, initResponsiveGridFlip, cleanupMotionEffects } from './animations/motion-effects';
import { initLiveFilters, cleanupLiveFilters } from './components/live-filter';
import { initSilentFileDrops, cleanupSilentFileDrops } from './components/silent-file-drop';
import { initSmartSelects, cleanupSmartSelects } from './components/smart-select';
import { hpkBomCodeBuilder, hpkBomStructureEditor } from './components/bom-code-builder';
import { downloadRackCodesPdf } from './utils/rack-code-pdf';
import { HpkQrSheetPdf } from './utils/qr-label-sheet-pdf';
import { HpkQrScanner } from './utils/qr-scanner';

window.Alpine = Alpine;
window.Turbo = Turbo;
window.hpkBomCodeBuilder = hpkBomCodeBuilder;
window.hpkBomStructureEditor = hpkBomStructureEditor;
window.downloadRackCodesPdf = downloadRackCodesPdf;
window.HpkQrSheetPdf = HpkQrSheetPdf;
window.HpkQrScanner = HpkQrScanner;

// Inisialisasi komponen interaktif pada setiap navigasi Turbo
function initPageInteractions() {
    initSmoothScroll();
    initNumberCounters();
    initMotionSpring();
    initResponsiveGridFlip();
    initLiveFilters();
    initSilentFileDrops();
    initSmartSelects();
}

// Lifecycle listener: Turbo load menangani pemuatan awal dan setiap navigasi berikutnya
document.addEventListener('turbo:load', initPageInteractions);

// Ensure Alpine initializes properly on Turbo renders
document.addEventListener('turbo:render', () => {
    if (window.Alpine) {
        window.Alpine.initTree(document.body);
    }
    initSmartSelects();
});

// Lifecycle listener: Bersihkan sebelum pergantian halaman Turbo
document.addEventListener('turbo:before-render', () => {
    destroySmoothScroll();
    cleanupMotionEffects();
    cleanupLiveFilters();
    cleanupSilentFileDrops();
    cleanupSmartSelects();
});

// Safely close camera scanner before leaving page
document.addEventListener('turbo:before-visit', () => {
    if (window._stopGlobalScanner) {
        window._stopGlobalScanner();
    }
    destroySmoothScroll();
    cleanupMotionEffects();
    cleanupLiveFilters();
    cleanupSilentFileDrops();
    cleanupSmartSelects();
});

Alpine.start();
Turbo.start();

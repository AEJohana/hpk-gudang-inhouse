/**
 * HPK Gudang Inhouse — Shared QR & Barcode Scanner Utility
 *
 * Memberikan konfigurasi optimal dan konsisten untuk html5-qrcode:
 * - Memfokuskan format barcode (QR + 1D industri) agar decoder ZXing jauh lebih ringan & cepat
 * - Mengaktifkan hardware BarcodeDetector API browser bila tersedia
 * - Menggunakan qrbox dinamis proporsional agar resolusi canvas decoder tinggi tanpa distorsi
 * - Meminta kamera HD (ideal 1280x720) & continuous autofocus dengan fallback otomatis aman
 */

const PREFERRED_FORMAT_KEYS = [
    'QR_CODE',
    'CODE_128',
    'CODE_39',
    'CODE_93',
    'EAN_13',
    'EAN_8',
    'UPC_A',
    'UPC_E',
    'ITF',
];

function getSupportedFormats() {
    if (typeof window === 'undefined' || typeof window.Html5QrcodeSupportedFormats === 'undefined') {
        return undefined;
    }

    const formats = PREFERRED_FORMAT_KEYS
        .map((key) => window.Html5QrcodeSupportedFormats[key])
        .filter((val) => val !== undefined && val !== null);

    return formats.length > 0 ? formats : undefined;
}

function createInstance(elementId) {
    if (typeof window === 'undefined' || typeof window.Html5Qrcode === 'undefined') {
        throw new Error('Html5Qrcode library is not loaded.');
    }

    const formatsToSupport = getSupportedFormats();
    const initConfig = {
        verbose: false,
        useBarCodeDetectorIfSupported: true,
        experimentalFeatures: {
            useBarCodeDetectorIfSupported: true,
        },
    };

    if (formatsToSupport) {
        initConfig.formatsToSupport = formatsToSupport;
    }

    return new window.Html5Qrcode(elementId, initConfig);
}

function buildQrBoxCalculator(options = {}) {
    const mobileCap = Number(options.mobileMaxBox || 220);
    const desktopCap = Number(options.desktopMaxBox || 250);
    const ratio = Number(options.boxRatio || 0.80);
    const minBox = Number(options.minBox || 150);

    return (viewfinderWidth, viewfinderHeight) => {
        const minEdge = Math.min(viewfinderWidth, viewfinderHeight);
        const cap = (typeof window !== 'undefined' && window.innerWidth < 640) ? mobileCap : desktopCap;
        const target = Math.floor(minEdge * ratio);
        const clamped = Math.max(minBox, Math.min(cap, target));
        const safeSize = Math.max(50, Math.min(clamped, Math.floor(minEdge) - 10));
        return { width: safeSize, height: safeSize };
    };
}

function buildScanConfig(options = {}, includeVideoConstraints = true) {
    const config = {
        fps: Number(options.fps || 15),
        qrbox: buildQrBoxCalculator(options),
        disableFlip: options.disableFlip !== false,
    };

    if (includeVideoConstraints) {
        config.videoConstraints = {
            facingMode: options.facingMode || 'environment',
            width: { ideal: Number(options.idealWidth || 1280) },
            height: { ideal: Number(options.idealHeight || 720) },
        };
    }

    return config;
}

function waitForElementWidth(element, maxFrames = 6) {
    return new Promise((resolve) => {
        let frames = 0;
        const check = () => {
            if (!element || element.clientWidth > 0 || frames >= maxFrames) {
                resolve();
                return;
            }
            frames += 1;
            window.requestAnimationFrame(check);
        };
        window.requestAnimationFrame(check);
    });
}

async function applyContinuousFocusIfSupported(scanner) {
    try {
        if (!scanner || typeof scanner.getRunningTrackCapabilities !== 'function') {
            return;
        }
        const capabilities = scanner.getRunningTrackCapabilities();
        if (capabilities && Array.isArray(capabilities.focusMode) && capabilities.focusMode.includes('continuous')) {
            await scanner.applyVideoConstraints({
                advanced: [{ focusMode: 'continuous' }],
            });
        }
    } catch (_) {
        // Beberapa browser/perangkat tidak mengizinkan perubahan focusMode runtime — aman diabaikan
    }
}

async function startWithFallback(scanner, element, options, onSuccess, onError) {
    await waitForElementWidth(element);

    const cameraConfig = { facingMode: (options && options.facingMode) || 'environment' };
    const errorCb = typeof onError === 'function' ? onError : () => {};

    try {
        await scanner.start(
            cameraConfig,
            buildScanConfig(options, true),
            onSuccess,
            errorCb
        );
    } catch (primaryErr) {
        // Jangan fallback bila user menolak izin atau konteks non-HTTPS
        const errText = String(primaryErr?.name || primaryErr || '');
        if (/NotAllowedError|PermissionDenied|NotFoundError|NotReadableError/i.test(errText)) {
            throw primaryErr;
        }

        // Fallback aman tanpa videoConstraints HD untuk perangkat/browser lama
        await scanner.start(
            cameraConfig,
            buildScanConfig(options, false),
            onSuccess,
            errorCb
        );
    }

    await applyContinuousFocusIfSupported(scanner);
}

function getCameraErrorMessage(err) {
    if (typeof window !== 'undefined' && window.isSecureContext === false) {
        return 'Kamera memerlukan koneksi HTTPS atau localhost agar diizinkan browser. Silakan gunakan HTTPS atau ketik kode part / gunakan barcode scanner gun.';
    }

    const name = String(err?.name || '');
    const msg = String(err?.message || err || '');

    if (/NotAllowedError|PermissionDenied/i.test(name) || /Permission denied/i.test(msg)) {
        return 'Izin kamera ditolak oleh browser. Aktifkan izin kamera pada pengaturan browser, atau masukkan kode part / gunakan barcode scanner gun.';
    }

    if (/NotFoundError|DevicesNotFound/i.test(name)) {
        return 'Kamera tidak ditemukan pada perangkat ini. Silakan masukkan kode part atau gunakan barcode scanner gun.';
    }

    if (/NotReadableError|TrackStartError/i.test(name)) {
        return 'Kamera sedang digunakan oleh aplikasi atau tab lain. Tutup aplikasi kamera lain lalu coba lagi, atau gunakan input manual.';
    }

    return 'Kamera tidak dapat diakses (izin kamera belum diberikan atau diblokir browser). Silakan masukkan kode part atau gunakan barcode scanner gun.';
}

export const HpkQrScanner = {
    getSupportedFormats,
    createInstance,
    buildScanConfig,
    startWithFallback,
    getCameraErrorMessage,
};

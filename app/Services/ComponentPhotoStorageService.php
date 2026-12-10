<?php

namespace App\Services;

use App\Models\Component;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;

class ComponentPhotoStorageService
{
    /**
     * Supported technical drawing and photo extensions.
     */
    public const SUPPORTED_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp', 'pdf', 'svg'];

    /**
     * Get candidate extensions including uppercase variants for Linux case-sensitive filesystems.
     */
    public function getCandidateExtensions(): array
    {
        $exts = [];
        foreach (self::SUPPORTED_EXTENSIONS as $ext) {
            $exts[] = strtolower($ext);
            $exts[] = strtoupper($ext);
        }
        return array_values(array_unique($exts));
    }

    /**
     * Resolve public directory path safely even in isolated testing containers.
     */
    public function resolvePublicPath(string $path = ''): string
    {
        $base = '';
        if (function_exists('app') && method_exists(app(), 'publicPath')) {
            $base = public_path();
        } elseif (function_exists('app') && method_exists(app(), 'basePath')) {
            $base = base_path('public');
        } else {
            $base = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'public';
        }

        $cleanPath = ltrim(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $path), '\\/');
        return $cleanPath ? rtrim($base, '\\/') . DIRECTORY_SEPARATOR . $cleanPath : $base;
    }

    /**
     * Get the primary external storage directory (e.g. Z:\... or D:\Ali Magang\KOMPONEN or /mnt/nas-gudang/...).
     */
    public function getExternalDirectory(): string
    {
        $dir = '';
        if (function_exists('config') && app()->has('config')) {
            $dir = config('services.components.photo_dir') ?: env('COMPONENT_EXTERNAL_PHOTO_DIR', 'Z:\08.Project\04. HPK Digitalisasi Program\04. Gudang-Komponen\Komonpen Gudang In House');
        } else {
            $dir = env('COMPONENT_EXTERNAL_PHOTO_DIR', 'Z:\08.Project\04. HPK Digitalisasi Program\04. Gudang-Komponen\Komonpen Gudang In House');
        }

        $dir = trim((string)$dir, " \t\n\r\0\x0B\"'");

        // Normalisasi path Linux jika pengguna menulis mnt/... tanpa leading slash
        if (!empty($dir) && !str_starts_with($dir, '/') && !preg_match('/^[a-zA-Z]:/', $dir) && !str_starts_with($dir, '\\\\') && str_starts_with($dir, 'mnt/')) {
            $dir = '/' . $dir;
        }

        // Auto-resolve jika .env produksi menulis 'Gudang Komponen In House' sementara folder fisik NAS bernama 'Komonpen Gudang In House'
        if (!empty($dir) && !@is_dir($dir)) {
            $altDir = null;
            if (str_contains($dir, 'Gudang Komponen In House')) {
                $altDir = str_replace('Gudang Komponen In House', 'Komonpen Gudang In House', $dir);
            } elseif (str_contains($dir, 'Komonpen Gudang In House')) {
                $altDir = str_replace('Komonpen Gudang In House', 'Gudang Komponen In House', $dir);
            }

            if ($altDir && $altDir !== $dir && @is_dir($altDir)) {
                if (!self::$externalDirTypoLogged) {
                    self::$externalDirTypoLogged = true;
                    Log::warning("ComponentPhotoStorageService: path konfigurasi [{$dir}] tidak ditemukan; dialihkan otomatis ke folder NAS yang ada [{$altDir}]. Harap selaraskan COMPONENT_EXTERNAL_PHOTO_DIR di .env.");
                }
                return $altDir;
            }
        }

        return $dir;
    }

    /**
     * Get fallback UNC path for external master directory (\\192.168.1.150\...).
     */
    public function getUncDirectory(): string
    {
        $extDir = $this->getExternalDirectory();
        if (preg_match('/^[zZ]:/i', $extDir)) {
            $subPath = ltrim(preg_replace('/^[zZ]:[\\\\\/]*/i', '', $extDir), '\\/');
            return '\\\\192.168.1.150\\HPK_Eng_Online\\' . $subPath;
        }
        return '\\\\192.168.1.150\\HPK_Eng_Online\\08.Project\\04. HPK Digitalisasi Program\\04. Gudang-Komponen\\Komonpen Gudang In House';
    }

    /**
     * Get dedicated directory for ad-hoc / new components created via Work Request.
     * Path: Z:\08.Project\04. HPK Digitalisasi Program\04. Gudang-Komponen\Komonpen Gudang In House\NewKomponenWR
     */
    public function getNewWrComponentDirectory(): string
    {
        return rtrim($this->getExternalDirectory(), '\\/') . DIRECTORY_SEPARATOR . 'NewKomponenWR';
    }

    /**
     * Get fallback UNC path for NewKomponenWR.
     */
    public function getNewWrUncDirectory(): string
    {
        return rtrim($this->getUncDirectory(), '\\/') . DIRECTORY_SEPARATOR . 'NewKomponenWR';
    }

    /**
     * Check if a directory is physically writable (safe for Windows SMB Mapped Drives).
     */
    public function isDirectoryWritable(?string $dir): bool
    {
        if (!$dir || !file_exists($dir) || !is_dir($dir)) {
            return false;
        }

        $testFile = rtrim($dir, '\\/') . DIRECTORY_SEPARATOR . '.test_perm_' . uniqid();
        $ok = @file_put_contents($testFile, '1');
        if ($ok !== false) {
            @unlink($testFile);
            return true;
        }

        return false;
    }

    /**
     * Get the local webroot mirror directory (public/uploads/components).
     */
    public function getMirrorDirectory(): string
    {
        return $this->resolvePublicPath('uploads/components');
    }

    /**
     * Sanitize part number to a safe filesystem string.
     */
    public function sanitizePartNumber(string $partNumber): string
    {
        $clean = preg_replace('/[^a-zA-Z0-9_-]/', '-', trim($partNumber));
        return $clean ?: 'part-' . time();
    }

    /**
     * Get fallback local storage directory inside storage/app/public/uploads/components
     * for environments where public/ is read-only.
     */
    public function getFallbackStorageDirectory(): string
    {
        if (function_exists('storage_path')) {
            return storage_path('app' . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'components');
        }

        return dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'components';
    }

    /**
     * Store an uploaded file (JPG, PNG, PDF, etc.) directly to Drive Z: (Master or NewKomponenWR)
     * with standard naming [part_number].[ext] and sync to mirror.
     */
    public function storeUploadedFile(UploadedFile $file, string $partNumber, bool $isNewWr = false): ?string
    {
        $cleanPn = $this->sanitizePartNumber($partNumber);
        $ext = strtolower($file->getClientOriginalExtension() ?: $file->guessExtension() ?: 'jpg');
        $fileName = "{$cleanPn}.{$ext}";

        $this->ensureDirectoriesExist();
        $this->cleanExistingFilesForPart($cleanPn, $ext, $isNewWr);

        $mirrorDir = $this->getMirrorDirectory();
        $fallbackDir = $this->getFallbackStorageDirectory();
        $targetNasDir = $isNewWr ? $this->getNewWrComponentDirectory() : $this->getExternalDirectory();
        $targetUncDir = $isNewWr ? $this->getNewWrUncDirectory() : $this->getUncDirectory();
        $destDir = $this->isDirectoryWritable($targetNasDir)
            ? $targetNasDir
            : ($this->isDirectoryWritable($targetUncDir) ? $targetUncDir : null);

        $stored = false;
        $savedLocalPath = null;

        // 1. Simpan salinan ke cermin webroot public/uploads/components/ atau fallback storage/app/public/uploads/components/
        $localTargetDir = null;
        if ($this->isDirectoryWritable($mirrorDir)) {
            $localTargetDir = $mirrorDir;
        } else {
            if (!file_exists($fallbackDir)) {
                @mkdir($fallbackDir, 0775, true);
            }
            if ($this->isDirectoryWritable($fallbackDir)) {
                $localTargetDir = $fallbackDir;
            }
        }

        if ($localTargetDir) {
            try {
                $file->move($localTargetDir, $fileName);
                $savedLocalPath = $localTargetDir . DIRECTORY_SEPARATOR . $fileName;
                $stored = true;
            } catch (\Throwable $e) {
                Log::warning("ComponentPhotoStorageService: gagal move ke {$localTargetDir}: " . $e->getMessage());
            }
        }

        // 2. Simpan fisik ke Drive Z: / UNC (Folder Utama Master atau Subfolder NewKomponenWR)
        $nasSaved = false;
        if ($destDir) {
            $nasTargetFile = rtrim($destDir, '\\/') . DIRECTORY_SEPARATOR . $fileName;
            if ($savedLocalPath && @file_exists($savedLocalPath)) {
                if (@copy($savedLocalPath, $nasTargetFile)) {
                    $stored = true;
                    $nasSaved = true;
                }
            } elseif ($file->getRealPath() && @file_exists($file->getRealPath())) {
                $raw = @file_get_contents($file->getRealPath());
                if ($raw !== false && @file_put_contents($nasTargetFile, $raw) !== false) {
                    $stored = true;
                    $nasSaved = true;
                }
            }

            if (!$nasSaved) {
                Log::warning("ComponentPhotoStorageService: gagal menyalin [{$fileName}] ke direktori NAS [{$destDir}].");
            }
        } elseif (!empty($targetNasDir)) {
            Log::warning("ComponentPhotoStorageService: direktori NAS tidak ditemukan atau tidak writable untuk [{$fileName}] (target: {$targetNasDir}). File hanya tersimpan di lokal: " . ($savedLocalPath ?: 'TIDAK TERSIMPAN'));
        }

        if (!$stored) {
            Log::warning("ComponentPhotoStorageService: tidak ada direktori penyimpanan yang writable untuk {$fileName}.");
        }

        // 3. Reset cache memori dan Laravel
        $this->clearCache();

        return $stored ? "uploads/components/{$fileName}" : null;
    }

    /**
     * Store camera snapshot (base64 string) to Drive Z: (Master or NewKomponenWR) and mirror.
     */
    public function storeBase64(string $base64Data, string $partNumber, bool $isNewWr = false): ?string
    {
        $imageParts = explode(';base64,', $base64Data);
        if (count($imageParts) !== 2) {
            return null;
        }

        $binary = base64_decode($imageParts[1]);
        if (!$binary) {
            return null;
        }

        return $this->storeBinary($binary, $partNumber, 'jpg', $isNewWr);
    }

    /**
     * Resolve the writable NAS/UNC directory for component photos, or null if unreachable.
     */
    public function resolveWritableNasDirectory(bool $isNewWr = false): ?string
    {
        $targetNasDir = $isNewWr ? $this->getNewWrComponentDirectory() : $this->getExternalDirectory();
        if ($this->isDirectoryWritable($targetNasDir)) {
            return $targetNasDir;
        }

        $targetUncDir = $isNewWr ? $this->getNewWrUncDirectory() : $this->getUncDirectory();
        if ($this->isDirectoryWritable($targetUncDir)) {
            return $targetUncDir;
        }

        return null;
    }

    /**
     * Check whether NAS storage (primary or UNC fallback) is currently connected and writable.
     */
    public function isNasWritable(bool $isNewWr = false): bool
    {
        return $this->resolveWritableNasDirectory($isNewWr) !== null;
    }

    /**
     * Delete a stored component photo by its relative path (e.g. uploads/components/PART.jpg)
     * across NAS, UNC, mirror, and fallback directories. Used for batch rollback.
     */
    public function deleteStoredFileByRelativePath(string $relativePath, bool $isNewWr = false): void
    {
        $fileName = basename(str_replace(['\\', '/'], DIRECTORY_SEPARATOR, trim($relativePath)));
        if ($fileName === '' || $fileName === '.' || $fileName === '..') {
            return;
        }

        $candidateDirs = array_filter([
            $this->getMirrorDirectory(),
            $this->getFallbackStorageDirectory(),
            $isNewWr ? $this->getNewWrComponentDirectory() : $this->getExternalDirectory(),
            $isNewWr ? $this->getNewWrUncDirectory() : $this->getUncDirectory(),
        ]);

        foreach ($candidateDirs as $dir) {
            $fullPath = rtrim($dir, '\\/') . DIRECTORY_SEPARATOR . $fileName;
            if (@file_exists($fullPath) && @is_file($fullPath)) {
                @unlink($fullPath);
            }
        }

        $this->clearCache();
    }

    /**
     * Store raw binary data directly to Drive Z: (Master or NewKomponenWR) and mirror.
     *
     * @throws \RuntimeException When $requireNas is true and NAS directory is unreachable/unwritable.
     */
    public function storeBinary(string $binaryData, string $partNumber, string $ext = 'jpg', bool $isNewWr = false, bool $requireNas = false): string
    {
        $cleanPn = $this->sanitizePartNumber($partNumber);
        $cleanExt = strtolower(trim($ext, '. '));
        if (!in_array($cleanExt, self::SUPPORTED_EXTENSIONS, true)) {
            $cleanExt = 'jpg';
        }
        $fileName = "{$cleanPn}.{$cleanExt}";

        $this->ensureDirectoriesExist();

        $destDir = $this->resolveWritableNasDirectory($isNewWr);
        if ($requireNas && !$destDir) {
            throw new \RuntimeException("Direktori NAS tidak terhubung atau tidak memiliki izin tulis saat menyimpan foto [{$partNumber}].");
        }

        $this->cleanExistingFilesForPart($cleanPn, $cleanExt, $isNewWr);

        // 1. Simpan fisik ke Drive Z: / UNC (Folder Utama Master atau Subfolder NewKomponenWR)
        if ($destDir) {
            $nasWritten = @file_put_contents(rtrim($destDir, '\\/') . DIRECTORY_SEPARATOR . $fileName, $binaryData);
            if ($requireNas && $nasWritten === false) {
                throw new \RuntimeException("Gagal menulis file foto [{$fileName}] ke folder NAS ({$destDir}).");
            }
        }

        // 2. Simpan salinan cermin di public/uploads/components/ atau fallback storage/app/public/uploads/components/
        $mirrorDir = $this->getMirrorDirectory();
        if ($this->isDirectoryWritable($mirrorDir)) {
            @file_put_contents($mirrorDir . DIRECTORY_SEPARATOR . $fileName, $binaryData);
        } else {
            $fallbackDir = $this->getFallbackStorageDirectory();
            if (!file_exists($fallbackDir)) {
                @mkdir($fallbackDir, 0775, true);
            }
            if ($this->isDirectoryWritable($fallbackDir)) {
                @file_put_contents($fallbackDir . DIRECTORY_SEPARATOR . $fileName, $binaryData);
            }
        }

        // 3. Reset cache memori dan Laravel
        $this->clearCache();

        return "uploads/components/{$fileName}";
    }

    /**
     * In-memory cache for resolved photo paths within the same request lifecycle.
     */
    protected static array $resolvedCache = [];

    /**
     * In-memory directory indexes to avoid repetitive filesystem/SMB scans.
     */
    protected static array $dirIndexMemoryCache = [];

    /**
     * In-memory circuit breaker for unreachable/disconnected directories (e.g. offline SMB/NAS).
     */
    protected static array $unreachableDirCache = [];

    /**
     * In-memory cache generation version for instant O(1) cache invalidation.
     */
    protected static ?string $cacheVersion = null;

    /**
     * Prevent flooding logs when auto-resolving sibling NAS directory typo.
     */
    protected static bool $externalDirTypoLogged = false;

    /**
     * Normalize directory path consistently without performing blocking filesystem I/O.
     */
    protected function normalizeDirectoryPath(?string $dir): string
    {
        return rtrim(trim((string) $dir), '\\/');
    }

    /**
     * Determine whether Laravel persistent cache should be used.
     */
    protected function shouldUsePersistentCache(): bool
    {
        return function_exists('app') && app()->has('cache') && !app()->environment('testing');
    }

    /**
     * Get current cache generation version for photo indexes & negative caches.
     */
    protected function getCacheVersion(): string
    {
        if (self::$cacheVersion !== null) {
            return self::$cacheVersion;
        }

        if ($this->shouldUsePersistentCache()) {
            try {
                return self::$cacheVersion = (string) \Illuminate\Support\Facades\Cache::rememberForever('component_photo_cache_version', fn () => '1');
            } catch (\Throwable $e) {}
        }

        return self::$cacheVersion = '1';
    }

    /**
     * Clear memory caches.
     */
    public static function clearDirectoryIndexCache(): void
    {
        self::$resolvedCache = [];
        self::$dirIndexMemoryCache = [];
        self::$unreachableDirCache = [];
        self::$cacheVersion = null;
        self::$externalDirTypoLogged = false;
    }

    /**
     * Clear memory and persistent caches for photo indexing and storage status.
     */
    public function clearCache(): void
    {
        self::clearDirectoryIndexCache();
        if (function_exists('app') && app()->has('cache')) {
            try {
                \Illuminate\Support\Facades\Cache::forget('component_photo_index');
                \Illuminate\Support\Facades\Cache::forget('nas_status_info');
                $nextVersion = str_replace('.', '_', (string) microtime(true));
                \Illuminate\Support\Facades\Cache::forever('component_photo_cache_version', $nextVersion);
                self::$cacheVersion = $nextVersion;
            } catch (\Throwable $e) {
                Log::warning('ComponentPhotoStorageService: gagal mereset cache indeks foto: ' . $e->getMessage());
            }
        }
    }

    /**
     * Check if a directory is reachable using cache-first circuit breaker to prevent SMB timeouts.
     */
    public function isDirectoryAvailable(?string $dir): bool
    {
        $normalized = $this->normalizeDirectoryPath($dir);
        if ($normalized === '') {
            return false;
        }

        $cacheKey = md5($normalized);

        if (isset(self::$unreachableDirCache[$cacheKey])) {
            return false;
        }

        if (isset(self::$dirIndexMemoryCache[$cacheKey])) {
            return true;
        }

        if ($this->shouldUsePersistentCache()) {
            $ver = $this->getCacheVersion();
            try {
                if (\Illuminate\Support\Facades\Cache::has("dir_index_{$ver}_{$cacheKey}")) {
                    return true;
                }
                if (\Illuminate\Support\Facades\Cache::get("dir_unreachable_{$ver}_{$cacheKey}")) {
                    self::$unreachableDirCache[$cacheKey] = true;
                    return false;
                }
            } catch (\Throwable $e) {}
        }

        if (!@is_dir($normalized)) {
            self::$unreachableDirCache[$cacheKey] = true;
            if ($this->shouldUsePersistentCache()) {
                $ver = $this->getCacheVersion();
                try {
                    \Illuminate\Support\Facades\Cache::put("dir_unreachable_{$ver}_{$cacheKey}", true, 60);
                } catch (\Throwable $e) {}
            }
            return false;
        }

        return true;
    }

    /**
     * Get indexed filename map for a directory (keys in lowercase, values are real file basenames).
     * Uses cache-first strategy and circuit breaker so SMB shares are not probed repeatedly.
     */
    public function getDirectoryIndex(string $dir): array
    {
        $normalizedDir = $this->normalizeDirectoryPath($dir);
        if ($normalizedDir === '') {
            return [];
        }

        $cacheKey = md5($normalizedDir);

        if (isset(self::$dirIndexMemoryCache[$cacheKey])) {
            return self::$dirIndexMemoryCache[$cacheKey];
        }

        if (isset(self::$unreachableDirCache[$cacheKey])) {
            return [];
        }

        $usePersistent = $this->shouldUsePersistentCache();
        $ver = $usePersistent ? $this->getCacheVersion() : '1';

        if ($usePersistent) {
            try {
                $cached = \Illuminate\Support\Facades\Cache::get("dir_index_{$ver}_{$cacheKey}");
                if (is_array($cached)) {
                    return self::$dirIndexMemoryCache[$cacheKey] = $cached;
                }
                if (\Illuminate\Support\Facades\Cache::get("dir_unreachable_{$ver}_{$cacheKey}")) {
                    self::$unreachableDirCache[$cacheKey] = true;
                    return [];
                }
            } catch (\Throwable $e) {}
        }

        if (!@is_dir($normalizedDir)) {
            self::$unreachableDirCache[$cacheKey] = true;
            if ($usePersistent) {
                try {
                    \Illuminate\Support\Facades\Cache::put("dir_unreachable_{$ver}_{$cacheKey}", true, 60);
                } catch (\Throwable $e) {}
            }
            return [];
        }

        $files = @scandir($normalizedDir);
        if (!is_array($files)) {
            self::$unreachableDirCache[$cacheKey] = true;
            if ($usePersistent) {
                try {
                    \Illuminate\Support\Facades\Cache::put("dir_unreachable_{$ver}_{$cacheKey}", true, 60);
                } catch (\Throwable $e) {}
            }
            return [];
        }

        $index = [];
        foreach ($files as $f) {
            if ($f === '.' || $f === '..') {
                continue;
            }
            $base = pathinfo($f, PATHINFO_FILENAME);
            $raw = strtolower($base);
            $clean = strtolower(preg_replace('/[^a-zA-Z0-9_-]/', '-', $base));
            $condensed = preg_replace('/[^a-z0-9]/', '', $raw);

            $index[$raw] = $f;
            $index[$clean] = $f;
            $index[$condensed] = $f;
            $index[strtolower($f)] = $f; // Also indexed with extension
        }

        if ($usePersistent) {
            try {
                \Illuminate\Support\Facades\Cache::put("dir_index_{$ver}_{$cacheKey}", $index, 300);
            } catch (\Throwable $e) {}
        }

        return self::$dirIndexMemoryCache[$cacheKey] = $index;
    }

    /**
     * Find local physical file path for a component across external storage and mirror with high-speed caching.
     */
    public function findLocalPhoto(string $partNumber, ?string $imagePath = null): ?string
    {
        if (empty($partNumber)) {
            return null;
        }

        $cacheKey = md5(trim($partNumber) . '|' . ($imagePath ?? ''));
        if (array_key_exists($cacheKey, self::$resolvedCache)) {
            return self::$resolvedCache[$cacheKey];
        }

        if ($this->shouldUsePersistentCache()) {
            $ver = $this->getCacheVersion();
            $cacheName = "comp_photo_resolved_{$ver}_{$cacheKey}";
            try {
                $cached = \Illuminate\Support\Facades\Cache::get($cacheName);
                if ($cached === '__NONE__') {
                    return self::$resolvedCache[$cacheKey] = null;
                }
                if (is_string($cached) && $cached !== '') {
                    return self::$resolvedCache[$cacheKey] = $cached;
                }
            } catch (\Throwable $e) {}

            $resolved = $this->doFindLocalPhoto($partNumber, $imagePath);
            try {
                if ($resolved) {
                    \Illuminate\Support\Facades\Cache::put($cacheName, $resolved, 600); // 10 minutes for positive hits
                } else {
                    \Illuminate\Support\Facades\Cache::put($cacheName, '__NONE__', 60); // 60s short negative cache
                }
            } catch (\Throwable $e) {}

            return self::$resolvedCache[$cacheKey] = $resolved;
        }

        return self::$resolvedCache[$cacheKey] = $this->doFindLocalPhoto($partNumber, $imagePath);
    }

    /**
     * Search a single directory index for matching part keys or database image basename.
     */
    protected function matchFileInDirectory(string $dir, array $keysToTry, ?string $imagePath = null): ?string
    {
        if (!$this->isDirectoryAvailable($dir)) {
            return null;
        }

        $index = $this->getDirectoryIndex($dir);
        if (empty($index)) {
            return null;
        }

        $dirTrimmed = $this->normalizeDirectoryPath($dir);

        foreach ($keysToTry as $lk) {
            if (isset($index[$lk])) {
                $full = $dirTrimmed . DIRECTORY_SEPARATOR . $index[$lk];
                if (@file_exists($full) && @filesize($full) > 50) {
                    return @realpath($full) ?: $full;
                }
            }
        }

        if ($imagePath && !str_starts_with($imagePath, 'http')) {
            $baseImg = strtolower(basename($imagePath));
            if (isset($index[$baseImg])) {
                $full = $dirTrimmed . DIRECTORY_SEPARATOR . $index[$baseImg];
                if (@file_exists($full) && @filesize($full) > 50) {
                    return @realpath($full) ?: $full;
                }
            }
        }

        return null;
    }

    /**
     * Internal filesystem search for component photo prioritizing Master Shared Drive Z: (with UNC fallback) & Mirror.
     */
    protected function doFindLocalPhoto(string $partNumber, ?string $imagePath = null): ?string
    {
        $cleanPn = $this->sanitizePartNumber($partNumber);
        $rawPn = trim($partNumber);
        $condensedPn = preg_replace('/[^a-zA-Z0-9]/', '', $partNumber);

        $keysToTry = array_values(array_unique(array_filter([
            strtolower($rawPn),
            strtolower($cleanPn),
            strtolower($condensedPn)
        ])));

        // =========================================================================
        // PRIORITAS 1: MASTER NETWORK DRIVE Z: & SUBFOLDER NewKomponenWR (Fallback UNC jika Z: tidak terjangkau)
        // =========================================================================
        $extDir = $this->getExternalDirectory();
        $primaryDirs = [];
        if (!empty($extDir)) {
            $primaryDirs = array_values(array_unique(array_filter([
                $extDir,
                $this->getNewWrComponentDirectory(),
            ])));

            $anyPrimaryReachable = false;
            foreach ($primaryDirs as $dir) {
                if ($this->isDirectoryAvailable($dir)) {
                    $anyPrimaryReachable = true;
                    $found = $this->matchFileInDirectory($dir, $keysToTry, $imagePath);
                    if ($found) {
                        return $found;
                    }
                }
            }

            // Hanya fallback ke UNC jika Drive primer (Z: / mount) benar-benar tidak terjangkau
            if (!$anyPrimaryReachable) {
                $uncDirs = array_values(array_unique(array_filter([
                    $this->getUncDirectory(),
                    $this->getNewWrUncDirectory(),
                ])));
                foreach ($uncDirs as $uncDir) {
                    if (in_array($uncDir, $primaryDirs, true)) {
                        continue;
                    }
                    $found = $this->matchFileInDirectory($uncDir, $keysToTry, $imagePath);
                    if ($found) {
                        return $found;
                    }
                }
            }
        }

        // =========================================================================
        // PRIORITAS 2: Folder Cermin Lokal (public/uploads/components/ & storage fallback)
        // =========================================================================
        $mirrorDir = $this->getMirrorDirectory();
        $foundMirror = $this->matchFileInDirectory($mirrorDir, $keysToTry, $imagePath);
        if ($foundMirror) {
            return $foundMirror;
        }

        $fallbackDir = $this->getFallbackStorageDirectory();
        if ($fallbackDir !== $mirrorDir && @file_exists($fallbackDir)) {
            $foundFallback = $this->matchFileInDirectory($fallbackDir, $keysToTry, $imagePath);
            if ($foundFallback) {
                return $foundFallback;
            }
        }

        // =========================================================================
        // PRIORITAS 3: Direct file lookup berdasarkan image_path di database (bypass stale dir_index cache)
        // =========================================================================
        if ($imagePath && !str_starts_with($imagePath, 'http')) {
            $cleanRel = ltrim(str_replace(['\\', '/'], DIRECTORY_SEPARATOR, trim($imagePath)), '\\/');
            $baseFileName = basename($cleanRel);

            $directCandidates = array_filter([
                $this->resolvePublicPath($imagePath),
                $baseFileName ? rtrim($this->getFallbackStorageDirectory(), '\\/') . DIRECTORY_SEPARATOR . $baseFileName : null,
                function_exists('storage_path') ? storage_path('app' . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . $cleanRel) : null,
                ($baseFileName && !empty($extDir)) ? rtrim($this->getNewWrComponentDirectory(), '\\/') . DIRECTORY_SEPARATOR . $baseFileName : null,
                ($baseFileName && !empty($extDir)) ? rtrim($extDir, '\\/') . DIRECTORY_SEPARATOR . $baseFileName : null,
            ]);

            foreach (array_unique($directCandidates) as $candidatePath) {
                if (@file_exists($candidatePath) && @filesize($candidatePath) > 50) {
                    return @realpath($candidatePath) ?: $candidatePath;
                }
            }
        }

        // =========================================================================
        // PRIORITAS 4: Cadangan Fisik Lokal D:\Ali Magang\KOMPONEN (Jika Tersedia)
        // =========================================================================
        $localBackupDir = env('COMPONENT_LOCAL_BACKUP_DIR', 'D:\Ali Magang\KOMPONEN');
        if (!empty($localBackupDir) && !in_array($localBackupDir, $primaryDirs, true)) {
            $foundBackup = $this->matchFileInDirectory($localBackupDir, $keysToTry, $imagePath);
            if ($foundBackup) {
                return $foundBackup;
            }
        }

        return null;
    }

    /**
     * Delete existing physical photos for a part when replaced or removed.
     */
    public function cleanExistingFilesForPart(string $cleanPn, string $exceptExt = '', bool $isNewWr = false): void
    {
        $extDir = $this->getExternalDirectory();
        $candidateDirs = array_filter([
            $extDir,
            !empty($extDir) ? $this->getNewWrComponentDirectory() : null,
            $this->getMirrorDirectory(),
            $this->getFallbackStorageDirectory(),
        ]);

        // Pada Windows, sertakan jalur fallback UNC bila drive primer tidak terjangkau
        if (DIRECTORY_SEPARATOR === '\\' && (empty($extDir) || !$this->isDirectoryAvailable($extDir))) {
            $uncDir = $this->getUncDirectory();
            if (!empty($uncDir)) {
                $candidateDirs[] = $uncDir;
                $candidateDirs[] = $this->getNewWrUncDirectory();
            }
        }

        $candidateDirs = array_values(array_unique($candidateDirs));
        $candidateExts = $this->getCandidateExtensions();
        $exceptExtLower = strtolower(trim($exceptExt, '. '));

        foreach ($candidateDirs as $dir) {
            if (!@is_dir($dir)) {
                continue;
            }
            $trimmedDir = rtrim($dir, '\\/');
            foreach ($candidateExts as $ext) {
                if ($exceptExtLower !== '' && strtolower($ext) === $exceptExtLower) {
                    continue;
                }
                $fullPath = $trimmedDir . DIRECTORY_SEPARATOR . "{$cleanPn}.{$ext}";
                if (@is_file($fullPath)) {
                    @unlink($fullPath);
                }
            }
        }
    }

    /**
     * Delete all physical photos across all tiers (NAS, UNC, Mirror, Fallback) for a part and reset cache.
     */
    public function deleteAllFilesForPart(string $partNumber, bool $isNewWr = false): void
    {
        $cleanPn = $this->sanitizePartNumber($partNumber);
        $this->cleanExistingFilesForPart($cleanPn, '', $isNewWr);
        $this->clearCache();
    }

    /**
     * Ensure storage directories exist.
     */
    protected function ensureDirectoriesExist(): void
    {
        $mirrorDir = $this->getMirrorDirectory();
        if (!file_exists($mirrorDir)) {
            @mkdir($mirrorDir, 0777, true);
        }

        $newWrDir = $this->getNewWrComponentDirectory();
        if (!file_exists($newWrDir) && $this->isDirectoryWritable($this->getExternalDirectory())) {
            @mkdir($newWrDir, 0777, true);
        }

        $newWrUncDir = $this->getNewWrUncDirectory();
        if (!file_exists($newWrUncDir) && $this->isDirectoryWritable($this->getUncDirectory())) {
            @mkdir($newWrUncDir, 0777, true);
        }
    }

    /**
     * Get live health and metrics of NAS master storage and local mirror.
     */
    public function getStorageStatus(): array
    {
        $primaryDir = $this->getExternalDirectory();
        $uncDir = '\\\\192.168.1.150\\HPK_Eng_Online\\08.Project\\04. HPK Digitalisasi Program\\04. Gudang-Komponen\\Komonpen Gudang In House';
        $mirrorDir = $this->getMirrorDirectory();

        $primaryExists = !empty($primaryDir) && @file_exists($primaryDir);
        $uncExists = @file_exists($uncDir);
        $mirrorExists = @file_exists($mirrorDir);

        $primaryFiles = $primaryExists ? count(@glob(rtrim($primaryDir, '\\/') . '/*.*') ?: []) : 0;
        $uncFiles = $uncExists ? count(@glob(rtrim($uncDir, '\\/') . '/*.*') ?: []) : 0;
        $mirrorFiles = $mirrorExists ? count(@glob(rtrim($mirrorDir, '\\/') . '/*.*') ?: []) : 0;

        $totalComponents = Component::where('source', 'master')->orWhereNull('source')->count();
        $nasFilesCount = max($primaryFiles, $uncFiles);
        $pendingSyncCount = max(0, $nasFilesCount - $mirrorFiles);

        return [
            'primary_dir' => $primaryDir,
            'primary_connected' => $primaryExists,
            'primary_files_count' => $primaryFiles,
            'unc_dir' => $uncDir,
            'unc_connected' => $uncExists,
            'unc_files_count' => $uncFiles,
            'is_nas_connected' => ($primaryExists || $uncExists),
            'mirror_dir' => $mirrorDir,
            'mirror_files_count' => $mirrorFiles,
            'nas_total_files' => $nasFilesCount,
            'pending_sync_count' => $pendingSyncCount,
            'total_components' => $totalComponents,
        ];
    }

    /**
     * Synchronize photos from NAS to local webroot mirror.
     */
    public function syncNasToMirror(): array
    {
        $primaryDir = $this->getExternalDirectory();
        $uncDir = '\\\\192.168.1.150\\HPK_Eng_Online\\08.Project\\04. HPK Digitalisasi Program\\04. Gudang-Komponen\\Komonpen Gudang In House';
        $sourceDir = (@file_exists($primaryDir)) ? $primaryDir : ((@file_exists($uncDir)) ? $uncDir : null);

        if (!$sourceDir) {
            return [
                'success' => false,
                'message' => 'Tidak dapat menjangkau Server NAS (baik via Drive Z: maupun UNC IP \\\\192.168.1.150). Pastikan jaringan pabrik terhubung.',
                'synced_count' => 0,
            ];
        }

        $mirrorDir = $this->getMirrorDirectory();
        if (!file_exists($mirrorDir)) {
            @mkdir($mirrorDir, 0777, true);
        }

        $files = File::files($sourceDir);
        $synced = 0;

        foreach ($files as $file) {
            $dest = rtrim($mirrorDir, '\\/') . DIRECTORY_SEPARATOR . $file->getFilename();
            if (!file_exists($dest) || filesize($dest) !== $file->getSize()) {
                if (@copy($file->getRealPath(), $dest)) {
                    $synced++;
                }
            }
        }

        // Reset memory & Laravel cache
        self::clearDirectoryIndexCache();
        if (function_exists('app') && app()->has('cache')) {
            try {
                \Illuminate\Support\Facades\Cache::flush();
            } catch (\Throwable $e) {}
        }

        return [
            'success' => true,
            'message' => "Berhasil menyinkronkan {$synced} berkas foto dari NAS ({$sourceDir}) ke Webroot Mirror ({$mirrorDir}).",
            'synced_count' => $synced,
            'total_source_files' => count($files),
        ];
    }
}

<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Throwable;

class RestorePreCutoverHistoryCommand extends Command
{
    protected $signature = 'history:restore-pre-cutover
                            {--file= : Path berkas SQL backup pre-cutover (default: storage/app/backups/hpk_gudang_pre_cutover_20261127_014706.sql)}
                            {--dry-run : Simulasikan pemulihan dan tampilkan ringkasan tanpa menulis ke database}
                            {--include-test-transactions : Ikut pulihkan transaksi manual bertanda uji coba}
                            {--remap-sd3rd : Arahkan transaksi SD3RD0240060550-1 ke kode komponen baru SD3RD0240060550}';

    protected $description = 'Memulihkan riwayat transaksi komponen, pengajuan label QR, dan audit log dari cadangan pre-cutover secara idempoten tanpa mengubah saldo stok.';

    private const DEFAULT_BACKUP_RELATIVE_PATH = 'app/backups/hpk_gudang_pre_cutover_20261127_014706.sql';

    public function handle(): int
    {
        $backupPath = $this->resolveBackupPath($this->option('file'));
        $dryRun = (bool) $this->option('dry-run');
        $includeTestTransactions = (bool) $this->option('include-test-transactions');
        $remapSd3rd = (bool) $this->option('remap-sd3rd');

        if (!File::exists($backupPath)) {
            $this->error("Berkas cadangan SQL tidak ditemukan: {$backupPath}");

            return self::FAILURE;
        }

        $sql = File::get($backupPath);
        if ($sql === '' || $sql === false) {
            $this->error("Berkas cadangan SQL kosong atau gagal dibaca: {$backupPath}");

            return self::FAILURE;
        }

        $this->info(($dryRun ? '[DRY-RUN] ' : '') . "Membaca cadangan SQL: {$backupPath}");

        $oldComponents = $this->indexById($this->parseInsertTuples($sql, 'components'));
        $oldWorkRequests = $this->indexById($this->parseInsertTuples($sql, 'work_requests'));
        $oldTransactions = $this->parseInsertTuples($sql, 'transactions');
        $oldTransactionItems = $this->parseInsertTuples($sql, 'transaction_items');
        $oldQrRequests = $this->parseInsertTuples($sql, 'qr_requests');
        $oldActivityLogs = $this->parseInsertTuples($sql, 'activity_log');

        $liveComponentsByPart = DB::table('components')->pluck('id', 'part_number')->all();
        $liveWrByNumber = DB::table('work_requests')->pluck('id', 'wri_number')->all();
        $liveUserIds = array_flip(DB::table('users')->pluck('id')->all());
        $liveLocationIds = array_flip(DB::table('locations')->pluck('id')->all());
        $fallbackUserId = DB::table('users')->where('role', 'admin_gudang')->value('id')
            ?? DB::table('users')->orderBy('id')->value('id');

        $existingTrxNumbers = array_flip(DB::table('transactions')->pluck('transaction_number')->all());
        $existingQrNumbers = array_flip(DB::table('qr_requests')->pluck('request_number')->all());
        $existingLogCounts = $this->loadExistingActivitySignatureCounts();

        $itemsByOldTransactionId = [];
        foreach ($oldTransactionItems as $itemRow) {
            $itemsByOldTransactionId[(int) $itemRow[1]][] = $itemRow;
        }

        $summary = [
            'transactions_restored' => 0,
            'transactions_existing' => 0,
            'transactions_skipped_test' => 0,
            'transactions_skipped_missing_part' => 0,
            'transaction_items_restored' => 0,
            'qr_restored' => 0,
            'qr_existing' => 0,
            'qr_skipped_missing_part' => 0,
            'activity_restored' => 0,
            'activity_existing' => 0,
        ];
        $skippedDetails = [];

        $executeRestore = function () use (
            $dryRun,
            $includeTestTransactions,
            $remapSd3rd,
            $oldComponents,
            $oldWorkRequests,
            $oldTransactions,
            $itemsByOldTransactionId,
            $oldQrRequests,
            $oldActivityLogs,
            $liveComponentsByPart,
            $liveWrByNumber,
            $liveUserIds,
            $liveLocationIds,
            $fallbackUserId,
            &$existingTrxNumbers,
            &$existingQrNumbers,
            &$existingLogCounts,
            &$summary,
            &$skippedDetails
        ) {
            $qrIdMap = [];
            $trxIdMap = [];

            // 1. Restore Transactions & Transaction Items (tanpa menyentuh stock_balances)
            foreach ($oldTransactions as $trx) {
                $oldTrxId = (int) $trx[0];
                $trxNumber = (string) $trx[1];
                $trxNotes = (string) ($trx[5] ?? '');

                if (isset($existingTrxNumbers[$trxNumber])) {
                    $summary['transactions_existing']++;
                    $existingId = DB::table('transactions')->where('transaction_number', $trxNumber)->value('id');
                    if ($existingId) {
                        $trxIdMap[$oldTrxId] = (int) $existingId;
                    }
                    continue;
                }

                if (!$includeTestTransactions && $this->isManualTestTransaction($trx)) {
                    $summary['transactions_skipped_test']++;
                    $skippedDetails[] = "Transaksi {$trxNumber} (catatan uji coba: \"{$trxNotes}\")";
                    continue;
                }

                $rawItems = $itemsByOldTransactionId[$oldTrxId] ?? [];
                $mappedItems = [];
                $missingPartNumber = null;

                foreach ($rawItems as $item) {
                    $oldCompId = (int) $item[2];
                    $partNumber = $oldComponents[$oldCompId][1] ?? null;
                    $resolvedPart = $this->resolveTargetPartNumber($partNumber, $remapSd3rd);
                    $liveCompId = $resolvedPart !== null ? ($liveComponentsByPart[$resolvedPart] ?? null) : null;

                    if (!$liveCompId) {
                        $missingPartNumber = $partNumber ?? "#{$oldCompId}";
                        break;
                    }

                    $fromLoc = $item[3] !== null && isset($liveLocationIds[(int) $item[3]]) ? (int) $item[3] : null;
                    $toLoc = $item[4] !== null && isset($liveLocationIds[(int) $item[4]]) ? (int) $item[4] : null;

                    $mappedItems[] = [
                        'component_id' => (int) $liveCompId,
                        'from_location_id' => $fromLoc,
                        'to_location_id' => $toLoc,
                        'quantity' => $item[5],
                        'unit_price' => $item[6],
                        'notes' => $item[7],
                        'created_at' => $item[8],
                        'updated_at' => $item[9],
                    ];
                }

                if ($missingPartNumber !== null || empty($mappedItems)) {
                    $summary['transactions_skipped_missing_part']++;
                    $skippedDetails[] = "Transaksi {$trxNumber} (kode komponen {$missingPartNumber} tidak ada di master terbaru)";
                    continue;
                }

                $oldWrId = $trx[7] !== null ? (int) $trx[7] : null;
                $oldWriNumber = $oldWrId !== null ? ($oldWorkRequests[$oldWrId][1] ?? null) : null;
                $liveWrId = $this->resolveLiveWorkRequestId($oldWriNumber, $trx[4], $liveWrByNumber);

                $oldUserId = $trx[9] !== null ? (int) $trx[9] : null;
                $liveUserId = ($oldUserId && isset($liveUserIds[$oldUserId])) ? $oldUserId : $fallbackUserId;

                if (!$dryRun) {
                    $newTrxId = DB::table('transactions')->insertGetId([
                        'transaction_number' => $trxNumber,
                        'type' => $trx[2],
                        'spk_number' => $trx[3],
                        'reference_document' => $trx[4],
                        'notes' => $trx[5],
                        'work_station_id' => $trx[6] !== null ? (int) $trx[6] : null,
                        'work_request_id' => $liveWrId,
                        'recipient_name' => $trx[8],
                        'user_id' => $liveUserId,
                        'transaction_date' => $trx[10],
                        'status' => $trx[11],
                        'created_at' => $trx[12],
                        'updated_at' => $trx[13],
                    ]);

                    foreach ($mappedItems as $mappedItem) {
                        $mappedItem['transaction_id'] = $newTrxId;
                        DB::table('transaction_items')->insert($mappedItem);
                    }
                    $trxIdMap[$oldTrxId] = (int) $newTrxId;
                }

                $existingTrxNumbers[$trxNumber] = true;
                $summary['transactions_restored']++;
                $summary['transaction_items_restored'] += count($mappedItems);
            }

            // 2. Restore QR Requests (tanpa menyentuh stock_balances)
            foreach ($oldQrRequests as $qr) {
                $oldQrId = (int) $qr[0];
                $reqNumber = (string) $qr[1];

                if (isset($existingQrNumbers[$reqNumber])) {
                    $summary['qr_existing']++;
                    $existingId = DB::table('qr_requests')->where('request_number', $reqNumber)->value('id');
                    if ($existingId) {
                        $qrIdMap[$oldQrId] = (int) $existingId;
                    }
                    continue;
                }

                $oldCompId = (int) $qr[2];
                $partNumber = $oldComponents[$oldCompId][1] ?? null;
                $liveCompId = $partNumber !== null ? ($liveComponentsByPart[$partNumber] ?? null) : null;

                if (!$liveCompId) {
                    $summary['qr_skipped_missing_part']++;
                    $skippedDetails[] = "Label QR {$reqNumber} (kode komponen " . ($partNumber ?? "#{$oldCompId}") . " tidak ada di master terbaru)";
                    continue;
                }

                $oldRequesterId = $qr[7] !== null ? (int) $qr[7] : null;
                $liveRequesterId = ($oldRequesterId && isset($liveUserIds[$oldRequesterId])) ? $oldRequesterId : $fallbackUserId;

                if (!$dryRun) {
                    $newQrId = DB::table('qr_requests')->insertGetId([
                        'request_number' => $reqNumber,
                        'component_id' => (int) $liveCompId,
                        'label_type' => $qr[3],
                        'print_qty' => (int) $qr[4],
                        'notes' => $qr[5],
                        'status' => $qr[6],
                        'requested_by' => $liveRequesterId,
                        'printed_at' => $qr[8],
                        'created_at' => $qr[9],
                        'updated_at' => $qr[10],
                    ]);
                    $qrIdMap[$oldQrId] = (int) $newQrId;
                }

                $existingQrNumbers[$reqNumber] = true;
                $summary['qr_restored']++;
            }

            // 3. Restore Activity Log historis tanpa menghapus login baru
            foreach ($oldActivityLogs as $act) {
                $signature = $this->activitySignature($act[1], $act[4], $act[2], $act[10]);
                if (($existingLogCounts[$signature] ?? 0) > 0) {
                    $existingLogCounts[$signature]--;
                    $summary['activity_existing']++;
                    continue;
                }

                $oldCauserId = $act[7] !== null ? (int) $act[7] : null;
                $liveCauserId = ($oldCauserId && isset($liveUserIds[$oldCauserId])) ? $oldCauserId : null;
                $liveCauserType = $liveCauserId !== null ? $act[6] : null;

                $subjectType = $act[3];
                $oldSubjectId = $act[5] !== null ? (int) $act[5] : null;
                $properties = $act[8] ? json_decode($act[8], true) : [];
                if (!is_array($properties)) {
                    $properties = [];
                }

                $liveSubjectId = $this->resolveActivitySubjectId(
                    $subjectType,
                    $oldSubjectId,
                    $properties,
                    $oldComponents,
                    $oldWorkRequests,
                    $liveComponentsByPart,
                    $liveWrByNumber,
                    $liveUserIds,
                    $trxIdMap,
                    $qrIdMap
                );

                if (!$dryRun) {
                    DB::table('activity_log')->insert([
                        'log_name' => $act[1],
                        'description' => $act[2],
                        'subject_type' => $subjectType,
                        'event' => $act[4],
                        'subject_id' => $liveSubjectId,
                        'causer_type' => $liveCauserType,
                        'causer_id' => $liveCauserId,
                        'properties' => $act[8],
                        'batch_uuid' => $act[9],
                        'created_at' => $act[10],
                        'updated_at' => $act[11],
                    ]);
                }

                $summary['activity_restored']++;
            }
        };

        try {
            if ($dryRun) {
                $executeRestore();
            } else {
                DB::transaction($executeRestore);
            }
        } catch (Throwable $e) {
            $this->error('Pemulihan gagal dan dibatalkan sepenuhnya: ' . $e->getMessage());

            return self::FAILURE;
        }

        $this->newLine();
        $this->info(($dryRun ? '[DRY-RUN] ' : '') . 'Ringkasan Pemulihan Riwayat Pre-Cutover:');
        $this->table(
            ['Modul', 'Dipulihkan', 'Sudah Ada', 'Dilewati (Tes / Kode Tidak Ada)'],
            [
                [
                    'Transaksi Komponen (Header)',
                    $summary['transactions_restored'],
                    $summary['transactions_existing'],
                    $summary['transactions_skipped_test'] + $summary['transactions_skipped_missing_part'],
                ],
                [
                    'Item Transaksi Komponen',
                    $summary['transaction_items_restored'],
                    '-',
                    '-',
                ],
                [
                    'Pengajuan Label QR',
                    $summary['qr_restored'],
                    $summary['qr_existing'],
                    $summary['qr_skipped_missing_part'],
                ],
                [
                    'Audit / Log Aktivitas Sistem',
                    $summary['activity_restored'],
                    $summary['activity_existing'],
                    0,
                ],
            ]
        );

        if (!empty($skippedDetails)) {
            $this->warn('Daftar catatan yang dilewati:');
            foreach ($skippedDetails as $detail) {
                $this->line(' - ' . $detail);
            }
        }

        $this->line('Catatan keamanan: Tabel saldo stok (stock_balances) dan master komponen (components) TIDAK diubah sama sekali.');

        return self::SUCCESS;
    }

    private function resolveBackupPath(?string $fileOption): string
    {
        if (!$fileOption) {
            return storage_path(self::DEFAULT_BACKUP_RELATIVE_PATH);
        }

        if (File::exists($fileOption)) {
            return $fileOption;
        }

        return base_path($fileOption);
    }

    private function resolveTargetPartNumber(?string $partNumber, bool $remapSd3rd): ?string
    {
        if ($partNumber === null) {
            return null;
        }

        if ($remapSd3rd && $partNumber === 'SD3RD0240060550-1') {
            return 'SD3RD0240060550';
        }

        return $partNumber;
    }

    private function isManualTestTransaction(array $trx): bool
    {
        $trxNumber = (string) ($trx[1] ?? '');
        $notes = strtolower((string) ($trx[5] ?? ''));
        $isWriInbound = str_starts_with($trxNumber, 'TRX/IN-WRI/');

        return !$isWriInbound && str_contains($notes, 'uji coba');
    }

    private function resolveLiveWorkRequestId(?string $oldWriNumber, ?string $referenceDocument, array $liveWrByNumber): ?int
    {
        $candidates = array_filter([$oldWriNumber, $referenceDocument]);
        foreach ($candidates as $candidate) {
            if (isset($liveWrByNumber[$candidate])) {
                return (int) $liveWrByNumber[$candidate];
            }
        }

        return null;
    }

    private function resolveActivitySubjectId(
        ?string $subjectType,
        ?int $oldSubjectId,
        array $properties,
        array $oldComponents,
        array $oldWorkRequests,
        array $liveComponentsByPart,
        array $liveWrByNumber,
        array $liveUserIds,
        array $trxIdMap,
        array $qrIdMap
    ): ?int {
        if ($subjectType === null || $oldSubjectId === null) {
            return null;
        }

        return match ($subjectType) {
            'App\\Models\\User' => isset($liveUserIds[$oldSubjectId]) ? $oldSubjectId : null,
            'App\\Models\\Transaction' => $trxIdMap[$oldSubjectId] ?? null,
            'App\\Models\\QrRequest' => $qrIdMap[$oldSubjectId] ?? null,
            'App\\Models\\Component' => $this->resolveComponentSubjectId($oldSubjectId, $properties, $oldComponents, $liveComponentsByPart),
            'App\\Models\\WorkRequest' => $this->resolveWorkRequestSubjectId($oldSubjectId, $properties, $oldWorkRequests, $liveWrByNumber),
            default => null,
        };
    }

    private function resolveComponentSubjectId(int $oldSubjectId, array $properties, array $oldComponents, array $liveComponentsByPart): ?int
    {
        $partNumber = $properties['part_number'] ?? ($oldComponents[$oldSubjectId][1] ?? null);

        return ($partNumber && isset($liveComponentsByPart[$partNumber])) ? (int) $liveComponentsByPart[$partNumber] : null;
    }

    private function resolveWorkRequestSubjectId(int $oldSubjectId, array $properties, array $oldWorkRequests, array $liveWrByNumber): ?int
    {
        $wriNumber = $properties['wri_number'] ?? ($oldWorkRequests[$oldSubjectId][1] ?? null);

        return ($wriNumber && isset($liveWrByNumber[$wriNumber])) ? (int) $liveWrByNumber[$wriNumber] : null;
    }

    private function loadExistingActivitySignatureCounts(): array
    {
        $counts = [];
        $rows = DB::table('activity_log')->get(['log_name', 'event', 'description', 'created_at']);
        foreach ($rows as $row) {
            $signature = $this->activitySignature($row->log_name, $row->event, $row->description, $row->created_at);
            $counts[$signature] = ($counts[$signature] ?? 0) + 1;
        }

        return $counts;
    }

    private function activitySignature(?string $logName, ?string $event, ?string $description, ?string $createdAt): string
    {
        return implode('|', [$logName ?? '', $event ?? '', $description ?? '', $createdAt ?? '']);
    }

    private function indexById(array $rows): array
    {
        $indexed = [];
        foreach ($rows as $row) {
            if (isset($row[0])) {
                $indexed[(int) $row[0]] = $row;
            }
        }

        return $indexed;
    }

    /**
     * Mem-parsing statement INSERT INTO `<table>` VALUES (...),(...); dari dump mysqldump secara akurat karakter-per-karakter.
     */
    private function parseInsertTuples(string $sql, string $table): array
    {
        $rows = [];
        $prefix = "INSERT INTO `{$table}` VALUES ";
        $offset = 0;
        $len = strlen($sql);

        while (($pos = strpos($sql, $prefix, $offset)) !== false) {
            $i = $pos + strlen($prefix);

            while ($i < $len) {
                while ($i < $len && ($sql[$i] === ' ' || $sql[$i] === "\n" || $sql[$i] === "\r" || $sql[$i] === ',')) {
                    $i++;
                }

                if ($i >= $len || $sql[$i] === ';') {
                    $i++;
                    break;
                }

                if ($sql[$i] !== '(') {
                    break;
                }

                $i++;
                $tuple = [];
                $field = '';
                $inQuote = false;
                $wasQuoted = false;

                while ($i < $len) {
                    $ch = $sql[$i];

                    if ($inQuote) {
                        if ($ch === '\\' && $i + 1 < $len) {
                            $next = $sql[$i + 1];
                            $escapeMap = [
                                'n' => "\n",
                                'r' => "\r",
                                't' => "\t",
                                '\\' => '\\',
                                "'" => "'",
                                '"' => '"',
                                '0' => "\0",
                            ];
                            $field .= $escapeMap[$next] ?? $next;
                            $i += 2;
                            continue;
                        }

                        if ($ch === "'") {
                            if ($i + 1 < $len && $sql[$i + 1] === "'") {
                                $field .= "'";
                                $i += 2;
                                continue;
                            }

                            $inQuote = false;
                            $i++;
                            continue;
                        }

                        $field .= $ch;
                        $i++;
                        continue;
                    }

                    if ($ch === "'") {
                        $inQuote = true;
                        $wasQuoted = true;
                        $i++;
                        continue;
                    }

                    if ($ch === ',' || $ch === ')') {
                        $tuple[] = (!$wasQuoted && strtoupper($field) === 'NULL') ? null : $field;
                        $field = '';
                        $wasQuoted = false;
                        $i++;

                        if ($ch === ')') {
                            break;
                        }
                        continue;
                    }

                    $field .= $ch;
                    $i++;
                }

                $rows[] = $tuple;
            }

            $offset = $i;
        }

        return $rows;
    }
}

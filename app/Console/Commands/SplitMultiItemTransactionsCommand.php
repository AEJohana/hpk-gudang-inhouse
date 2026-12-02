<?php

namespace App\Console\Commands;

use App\Models\Transaction;
use App\Services\ActivityLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SplitMultiItemTransactionsCommand extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'transactions:split-multi-items {--dry-run : Simulasi tanpa mengubah database}';

    /**
     * The console command description.
     */
    protected $description = 'Pecah transaksi historis yang memiliki >1 item komponen menjadi 1 komponen = 1 kode transaksi tanpa mengubah stok.';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');

        $multiTransactions = Transaction::with(['items' => fn ($q) => $q->orderBy('id')])
            ->has('items', '>', 1)
            ->orderBy('id')
            ->get();

        if ($multiTransactions->isEmpty()) {
            $this->info('Tidak ditemukan transaksi multi-item. Seluruh transaksi sudah 1 komponen per kode transaksi.');
            return self::SUCCESS;
        }

        $totalItems = $multiTransactions->sum(fn ($tx) => $tx->items->count());
        $newTransactionsNeeded = $totalItems - $multiTransactions->count();

        $this->info(
            ($dryRun ? '[DRY-RUN] ' : '') .
            "Ditemukan {$multiTransactions->count()} transaksi multi-item ({$totalItems} total item). " .
            "Akan dibuat {$newTransactionsNeeded} kode transaksi pecahan baru."
        );

        $previewRows = [];
        foreach ($multiTransactions as $tx) {
            $previewRows[] = [
                $tx->transaction_number,
                $tx->type,
                $tx->transaction_date ? $tx->transaction_date->format('Y-m-d') : '-',
                $tx->items->count() . ' item -> dipecah menjadi ' . $tx->items->count() . ' transaksi',
            ];
        }
        $this->table(['No. Transaksi Asli', 'Tipe', 'Tanggal', 'Rencana Pemecahan'], $previewRows);

        if ($dryRun) {
            $this->comment('Mode --dry-run aktif: tidak ada perubahan yang ditulis ke database.');
            return self::SUCCESS;
        }

        $createdCount = 0;

        DB::transaction(function () use ($multiTransactions, &$createdCount) {
            foreach ($multiTransactions as $tx) {
                $items = $tx->items->values();
                // Item pertama (index 0) tetap menggunakan Transaction asli
                for ($i = 1; $i < $items->count(); $i++) {
                    $item = $items[$i];
                    $seq = $i + 1;
                    $newNumber = $this->generateUniqueSplitNumber($tx->transaction_number, $seq);

                    $newTx = $tx->replicate(['transaction_number']);
                    $newTx->transaction_number = $newNumber;
                    $newTx->timestamps = false;
                    $newTx->created_at = $tx->created_at;
                    $newTx->updated_at = $tx->updated_at;
                    $newTx->save();

                    $item->update(['transaction_id' => $newTx->id]);
                    $createdCount++;
                }
            }

            ActivityLogger::transaction(
                'split_historical',
                "Memecah {$multiTransactions->count()} transaksi historis multi-item menjadi {$createdCount} kode transaksi pecahan baru (1 komponen per transaksi).",
                null,
                ['parent_count' => $multiTransactions->count(), 'created_split_count' => $createdCount]
            );
        });

        $this->info("Selesai! Berhasil memecah {$multiTransactions->count()} transaksi dan membuat {$createdCount} kode transaksi pecahan baru.");
        return self::SUCCESS;
    }

    /**
     * Generate a unique transaction number derived from the parent transaction number.
     */
    protected function generateUniqueSplitNumber(string $baseNumber, int $seq): string
    {
        $candidate = "{$baseNumber}-{$seq}";
        while (Transaction::where('transaction_number', $candidate)->exists()) {
            $candidate = "{$baseNumber}-{$seq}-" . strtoupper(Str::random(3));
        }
        return $candidate;
    }
}

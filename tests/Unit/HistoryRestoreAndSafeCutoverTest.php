<?php

namespace Tests\Unit;

use App\Models\Component;
use App\Models\Location;
use App\Models\QrRequest;
use App\Models\StockBalance;
use App\Models\Transaction;
use App\Models\TransactionItem;
use App\Models\User;
use App\Models\WorkRequest;
use App\Models\WorkRequestLog;
use App\Models\WorkRequestStep;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class HistoryRestoreAndSafeCutoverTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('users');
        Schema::create('users', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('name');
            $table->string('username')->nullable();
            $table->string('password')->nullable();
            $table->string('role')->default('admin_gudang');
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::dropIfExists('departments');
        Schema::create('departments', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('code')->nullable();
            $table->string('name')->nullable();
            $table->timestamps();
        });

        Schema::dropIfExists('locations');
        Schema::create('locations', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('code')->nullable();
            $table->string('name')->nullable();
            $table->timestamps();
        });

        Schema::dropIfExists('settings');
        Schema::create('settings', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->timestamps();
        });

        Schema::dropIfExists('components');
        Schema::create('components', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('part_number')->nullable();
            $table->string('name');
            $table->string('uom')->default('PCS');
            $table->string('source')->default('master');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::dropIfExists('stock_balances');
        Schema::create('stock_balances', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('component_id');
            $table->unsignedBigInteger('location_id');
            $table->decimal('quantity', 12, 2)->default(0);
            $table->timestamps();
        });

        Schema::dropIfExists('work_requests');
        Schema::create('work_requests', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('wri_number')->unique();
            $table->unsignedBigInteger('component_id')->nullable();
            $table->string('dept_pengaju')->nullable();
            $table->string('dept_penerima')->nullable();
            $table->decimal('quantity_requested', 12, 2)->default(0);
            $table->string('status')->default('Dalam antrian');
            $table->boolean('is_final')->default(false);
            $table->timestamps();
        });

        Schema::dropIfExists('work_request_steps');
        Schema::create('work_request_steps', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('work_request_id');
            $table->integer('step_number')->default(1);
            $table->string('process_name');
            $table->string('status')->default('pending');
            $table->timestamps();
        });

        Schema::dropIfExists('work_request_logs');
        Schema::create('work_request_logs', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('work_request_id');
            $table->string('status_label')->nullable();
            $table->string('action_type')->nullable();
            $table->decimal('quantity', 12, 2)->default(0);
            $table->timestamps();
        });

        Schema::dropIfExists('transactions');
        Schema::create('transactions', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('transaction_number')->unique();
            $table->string('type');
            $table->string('spk_number')->nullable();
            $table->string('reference_document')->nullable();
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('work_station_id')->nullable();
            $table->unsignedBigInteger('work_request_id')->nullable();
            $table->string('recipient_name')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->date('transaction_date')->nullable();
            $table->string('status')->default('completed');
            $table->timestamps();
        });

        Schema::dropIfExists('transaction_items');
        Schema::create('transaction_items', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('transaction_id');
            $table->unsignedBigInteger('component_id');
            $table->unsignedBigInteger('from_location_id')->nullable();
            $table->unsignedBigInteger('to_location_id')->nullable();
            $table->decimal('quantity', 12, 2)->default(0);
            $table->decimal('unit_price', 12, 2)->default(0);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::dropIfExists('qr_requests');
        Schema::create('qr_requests', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('request_number')->unique();
            $table->unsignedBigInteger('component_id');
            $table->string('label_type')->default('rack');
            $table->integer('print_qty')->default(1);
            $table->text('notes')->nullable();
            $table->string('status')->default('pending');
            $table->unsignedBigInteger('requested_by')->nullable();
            $table->timestamp('printed_at')->nullable();
            $table->timestamps();
        });

        Schema::dropIfExists('cycle_count_items');
        Schema::dropIfExists('cycle_counts');
        Schema::dropIfExists('disposal_items');
        Schema::dropIfExists('disposals');
        Schema::dropIfExists('ecrs');

        Schema::dropIfExists('activity_log');
        Schema::create('activity_log', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('log_name')->nullable();
            $table->text('description')->nullable();
            $table->string('subject_type')->nullable();
            $table->string('event')->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('causer_type')->nullable();
            $table->unsignedBigInteger('causer_id')->nullable();
            $table->json('properties')->nullable();
            $table->string('batch_uuid')->nullable();
            $table->timestamps();
        });
    }

    public function test_restore_pre_cutover_is_idempotent_keeps_stock_unchanged_and_skips_excluded_items(): void
    {
        $user = User::create([
            'name' => 'Admin Test',
            'username' => 'admin_test',
            'password' => bcrypt('secret'),
            'role' => 'admin_gudang',
        ]);

        $loc = Location::create([
            'code' => 'A-01',
            'name' => 'Rak A1',
        ]);

        $validComp = Component::create([
            'part_number' => 'CARP11960070040',
            'name' => 'Plat Valid',
            'uom' => 'PCS',
            'source' => 'master',
            'is_active' => true,
        ]);

        StockBalance::create([
            'component_id' => $validComp->id,
            'location_id' => $loc->id,
            'quantity' => 125,
        ]);

        $wr = WorkRequest::create([
            'wri_number' => 'WR/Dept Gudang/20261022/1/CARP11960070040/1',
            'component_id' => $validComp->id,
            'dept_pengaju' => 'Dept Gudang',
            'dept_penerima' => 'Dept M1',
            'quantity_requested' => 10,
            'status' => 'Sudah Diambil',
            'is_final' => true,
        ]);

        // Pre-existing post-cutover activity log must remain intact
        DB::table('activity_log')->insert([
            'log_name' => 'auth',
            'description' => 'Login pasca cutover',
            'event' => 'login',
            'causer_type' => User::class,
            'causer_id' => $user->id,
            'created_at' => '2026-11-30 01:00:00',
            'updated_at' => '2026-11-30 01:00:00',
        ]);

        $sqlDump = <<<SQL
INSERT INTO `components` VALUES (10,'CARP11960070040','Plat Valid','bracket',NULL,'PCS',10,10,2,NULL,NULL,0,0,{$loc->id},NULL,NULL,NULL,'QR',1,'master','2026-10-01 00:00:00','2026-10-01 00:00:00'),(11,'SD3RD0240060550-1','As Ulir Lama','bracket',NULL,'PCS',10,10,2,NULL,NULL,0,0,NULL,NULL,NULL,NULL,'QR',1,'master','2026-10-01 00:00:00','2026-10-01 00:00:00'),(12,'CSBP10190151430','Part Hilang','bracket',NULL,'PCS',10,10,2,NULL,NULL,0,0,NULL,NULL,NULL,NULL,'QR',1,'master','2026-10-01 00:00:00','2026-10-01 00:00:00');
INSERT INTO `work_requests` VALUES (50,'WR/Dept Gudang/20261022/1/CARP11960070040/1');
INSERT INTO `transactions` VALUES (1,'TRX/IN-WRI/20261022/7OKM7','inbound',NULL,'WR/Dept Gudang/20261022/1/CARP11960070040/1','Penerimaan sah, dengan koma & tanda (kurung)',NULL,50,'Panji',{$user->id},'2026-10-22','completed','2026-10-22 08:00:00','2026-10-22 08:00:00'),(2,'TRX/IN-WRI/20261110/HKST8','inbound',NULL,'WRI/DeptGudang/20261110/1/SD3RD0240060550-1','Kode lama -1',NULL,NULL,'Panji',{$user->id},'2026-11-10','completed','2026-11-10 08:00:00','2026-11-10 08:00:00'),(3,'TRX-IN-202611-2E60','inbound',NULL,NULL,'uji coba',NULL,NULL,'Panji',{$user->id},'2026-11-11','completed','2026-11-11 08:00:00','2026-11-11 08:00:00');
INSERT INTO `transaction_items` VALUES (1,1,10,NULL,{$loc->id},10.00,0.00,NULL,'2026-10-22 08:00:00','2026-10-22 08:00:00'),(2,2,11,NULL,{$loc->id},5.00,0.00,NULL,'2026-11-10 08:00:00','2026-11-10 08:00:00'),(3,3,10,NULL,{$loc->id},1.00,0.00,NULL,'2026-11-11 08:00:00','2026-11-11 08:00:00');
INSERT INTO `qr_requests` VALUES (1,'QR-REQ-202610-706FG',10,'rack',1,NULL,'printed',{$user->id},'2026-10-30 01:00:00','2026-10-30 01:00:00','2026-10-30 01:00:00'),(2,'QR-REQ-202610-688',12,'card',1,NULL,'pending',{$user->id},NULL,'2026-10-30 02:00:00','2026-10-30 02:00:00');
INSERT INTO `activity_log` VALUES (10,'work_request','Persetujuan tiket #1','App\\\\Models\\\\WorkRequest','approved',50,'App\\\\Models\\\\User',{$user->id},'{"wri_number":"WR\\/Dept Gudang\\/20261022\\/1\\/CARP11960070040\\/1"}',NULL,'2026-10-30 03:00:00','2026-10-30 03:00:00'),(11,'work_request','Persetujuan tiket #1','App\\\\Models\\\\WorkRequest','approved',50,'App\\\\Models\\\\User',{$user->id},'{"wri_number":"WR\\/Dept Gudang\\/20261022\\/1\\/CARP11960070040\\/1"}',NULL,'2026-10-30 03:00:00','2026-10-30 03:00:00');
SQL;

        $tempSqlPath = storage_path('app/test_restore_backup.sql');
        file_put_contents($tempSqlPath, $sqlDump);

        try {
            // Dry run does not mutate DB
            $dryCode = Artisan::call('history:restore-pre-cutover', [
                '--file' => $tempSqlPath,
                '--dry-run' => true,
            ]);
            $this->assertSame(0, $dryCode);
            $this->assertSame(0, Transaction::count());

            // Live run 1
            $liveCode = Artisan::call('history:restore-pre-cutover', [
                '--file' => $tempSqlPath,
            ]);
            $this->assertSame(0, $liveCode);

            $this->assertSame(1, Transaction::count());
            $this->assertSame('TRX/IN-WRI/20261022/7OKM7', Transaction::first()->transaction_number);
            $this->assertSame($wr->id, Transaction::first()->work_request_id);
            $this->assertSame(1, TransactionItem::count());
            $this->assertSame($validComp->id, TransactionItem::first()->component_id);

            $this->assertSame(1, QrRequest::count());
            $this->assertSame('QR-REQ-202610-706FG', QrRequest::first()->request_number);

            // 1 existing + 2 restored (even with identical timestamps) = 3
            $this->assertSame(3, DB::table('activity_log')->count());
            $restoredWrLogs = DB::table('activity_log')->where('log_name', 'work_request')->get();
            $this->assertCount(2, $restoredWrLogs);
            $this->assertSame($wr->id, (int) $restoredWrLogs[0]->subject_id);

            // Stock balance NEVER touched
            $this->assertEquals(125.00, (float) StockBalance::sum('quantity'));

            // Live run 2 (Idempotent)
            $repeatCode = Artisan::call('history:restore-pre-cutover', [
                '--file' => $tempSqlPath,
            ]);
            $this->assertSame(0, $repeatCode);
            $this->assertSame(1, Transaction::count());
            $this->assertSame(1, QrRequest::count());
            $this->assertSame(3, DB::table('activity_log')->count());
        } finally {
            @unlink($tempSqlPath);
        }
    }

    public function test_cutover_reset_blocks_wiping_operational_history_and_supports_wr_only_scope(): void
    {
        $user = User::create([
            'name' => 'User Aman',
            'username' => 'user_aman',
            'password' => bcrypt('secret'),
            'role' => 'admin_gudang',
        ]);

        $loc = Location::create([
            'code' => 'B-01',
            'name' => 'Rak B1',
        ]);

        $comp = Component::create([
            'part_number' => 'PART-SAFE-01',
            'name' => 'Komponen Aman',
            'uom' => 'PCS',
            'source' => 'master',
            'is_active' => true,
        ]);

        StockBalance::create([
            'component_id' => $comp->id,
            'location_id' => $loc->id,
            'quantity' => 50,
        ]);

        $wr = WorkRequest::create([
            'wri_number' => 'WR/Dept Gudang/20261125/1/PART-SAFE-01/1',
            'component_id' => $comp->id,
            'dept_pengaju' => 'Dept Gudang',
            'dept_penerima' => 'Dept M1',
            'quantity_requested' => 5,
            'status' => 'Dalam antrian',
            'is_final' => false,
        ]);
        WorkRequestStep::create(['work_request_id' => $wr->id, 'step_number' => 1, 'process_name' => 'Dept M1', 'status' => 'pending']);
        WorkRequestLog::create(['work_request_id' => $wr->id, 'status_label' => 'Dalam antrian', 'action_type' => 'approve', 'quantity' => 5]);

        $trx = Transaction::create([
            'transaction_number' => 'TRX/IN-WRI/20261125/SAFE1',
            'type' => 'inbound',
            'work_request_id' => $wr->id,
            'user_id' => $user->id,
            'transaction_date' => '2026-11-25',
            'status' => 'completed',
        ]);
        TransactionItem::create([
            'transaction_id' => $trx->id,
            'component_id' => $comp->id,
            'to_location_id' => $loc->id,
            'quantity' => 5,
        ]);
        QrRequest::create([
            'request_number' => 'QR-REQ-SAFE-01',
            'component_id' => $comp->id,
            'label_type' => 'rack',
            'print_qty' => 1,
            'status' => 'printed',
            'requested_by' => $user->id,
        ]);

        // 1. Default full reset MUST abort when transactions / qr_requests exist without --force-wipe-operational
        $blockedCode = Artisan::call('system:cutover-reset', [
            '--skip-backup' => true,
            '--confirm' => true,
        ]);
        $this->assertSame(1, $blockedCode);
        $this->assertSame(1, Transaction::count());
        $this->assertSame(1, QrRequest::count());
        $this->assertSame(1, Component::count());

        // 2. --scope=wr-only clears only WR tables and unlinks transaction.work_request_id cleanly
        $wrOnlyCode = Artisan::call('system:cutover-reset', [
            '--scope' => 'wr-only',
            '--skip-backup' => true,
            '--confirm' => true,
        ]);
        $this->assertSame(0, $wrOnlyCode);
        $this->assertSame(0, WorkRequest::count());
        $this->assertSame(0, WorkRequestStep::count());
        $this->assertSame(0, WorkRequestLog::count());
        $this->assertSame(1, Component::count());
        $this->assertSame(1, StockBalance::count());
        $this->assertSame(1, Transaction::count());
        $this->assertNull(Transaction::first()->work_request_id);
        $this->assertSame(1, QrRequest::count());
        $this->assertSame(1, User::count());
        $this->assertSame(1, Location::count());
    }
}

<?php

namespace Tests\Unit;

use App\Models\WorkRequest;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class WorkRequestTimezoneTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('work_requests', function (Blueprint $table) {
            $table->id();
            $table->string('wri_number')->unique();
            $table->string('dept_pengaju')->nullable();
            $table->string('dept_penerima')->nullable();
            $table->string('status')->default('Belum Verifikasi');
            $table->string('approval_pengaju')->default('Diterima');
            $table->string('approval_penerima')->default('Menunggu');
            $table->boolean('is_final')->default(false);
            $table->timestamps();
        });
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_application_timezone_defaults_to_asia_jakarta_wib(): void
    {
        $this->assertSame('Asia/Jakarta', config('app.timezone'));
        $this->assertSame('Asia/Jakarta', date_default_timezone_get());
        $this->assertSame('Asia/Jakarta', now()->timezoneName);
        $this->assertSame(420, now()->utcOffset());
    }

    public function test_overdue_sla_uses_wib_72_hour_boundary_without_utc_drift(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 11, 30, 17, 15, 0, 'Asia/Jakarta'));

        $overdueWib = WorkRequest::create([
            'wri_number' => 'WR/Dept Gudang/20261127/1/A/1',
            'status' => 'Proses: Dept Laser Cutting (In)',
            'is_final' => false,
            'created_at' => '2026-11-27 10:40:00',
            'updated_at' => '2026-11-27 10:40:00',
        ]);

        $notYetOverdueWib = WorkRequest::create([
            'wri_number' => 'WR/Dept Gudang/20261127/2/B/1',
            'status' => 'Proses: Dept Laser Cutting (In)',
            'is_final' => false,
            'created_at' => '2026-11-27 18:00:00',
            'updated_at' => '2026-11-27 18:00:00',
        ]);

        $finalClosed = WorkRequest::create([
            'wri_number' => 'WR/Dept Gudang/20261120/1/C/1',
            'status' => 'Sudah Diambil',
            'is_final' => true,
            'created_at' => '2026-11-20 08:00:00',
            'updated_at' => '2026-11-20 12:00:00',
        ]);

        $overdueIds = WorkRequest::overdueSla()->pluck('id')->all();

        $this->assertSame([$overdueWib->id], $overdueIds);
        $this->assertTrue($overdueWib->isOverdue());
        $this->assertFalse($notYetOverdueWib->isOverdue());
        $this->assertFalse($finalClosed->isOverdue());
    }
}

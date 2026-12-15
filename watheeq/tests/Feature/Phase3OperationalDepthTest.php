<?php

namespace Tests\Feature;

use App\Services\Accounting\AccountingException;
use App\Services\Operations\OperationalDepthService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class Phase3OperationalDepthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\DatabaseSeeder::class);
    }

    public function test_fr_c1_shift_arithmetic_crosses_midnight(): void
    {
        $svc = app(OperationalDepthService::class);
        $this->assertSame(480, $svc->computeShiftMinutes('2026-06-01 22:00:00', '2026-06-01 06:00:00'));
        $this->assertSame(480, $svc->computeShiftMinutes('2026-06-01 08:00:00', '2026-06-01 16:00:00'));
    }

    public function test_fr_c2_disposal_posts_a_balanced_gain_entry_and_refuses_a_duplicate(): void
    {
        $svc = app(OperationalDepthService::class);
        $id = $svc->recordAssetDisposal(1, 50, 'sale', '2026-06-30', 10000.0, 6000.0, 5000.0);

        $disposal = DB::table('asset_disposals')->where('id', $id)->first();
        $this->assertSame(4000.0, (float) $disposal->net_book_value);
        $this->assertSame(1000.0, (float) $disposal->gain_loss);
        $this->assertNotNull($disposal->journal_entry_id);

        $lines = DB::table('journal_entry_lines')->where('journal_entry_id', $disposal->journal_entry_id)->get();
        $this->assertEqualsWithDelta((float) $lines->sum('debit'), (float) $lines->sum('credit'), 0.0005);

        $this->expectException(AccountingException::class);
        $svc->recordAssetDisposal(1, 50, 'sale', '2026-07-01', 10000.0, 6000.0, 5000.0);
    }

    public function test_fr_c3_work_order_absorbs_cost_and_posts_inventory(): void
    {
        $svc = app(OperationalDepthService::class);
        $wo = $svc->completeWorkOrder(1, 10, 100.0, 600.0, 200.0, 0.0);

        $this->assertSame(800.0, $wo['total_cost']);
        $this->assertSame(8.0, $wo['unit_cost']);

        $row = DB::table('work_orders')->where('id', $wo['id'])->first();
        $this->assertNotNull($row->journal_entry_id);
        $this->assertSame(2, DB::table('journal_entry_lines')->where('journal_entry_id', $row->journal_entry_id)->count());
    }

    public function test_fr_c4_progress_billing_withholds_retention_and_posts(): void
    {
        $svc = app(OperationalDepthService::class);
        $pb = $svc->createProgressBilling(1, 1, '2026-06', 30000.0, 10.0);

        $this->assertSame(3000.0, $pb['retention']);
        $this->assertSame(27000.0, $pb['net']);

        $row = DB::table('progress_billings')->where('id', $pb['id'])->first();
        $this->assertNotNull($row->journal_entry_id);

        $lines = DB::table('journal_entry_lines')->where('journal_entry_id', $row->journal_entry_id)->get();
        $this->assertEqualsWithDelta((float) $lines->sum('debit'), (float) $lines->sum('credit'), 0.0005);
        $this->assertSame(3, $lines->count());
    }

    public function test_fr_c5_replenishment_suggestion(): void
    {
        $svc = app(OperationalDepthService::class);
        $this->assertSame(50.0, $svc->suggestedReorderQty(10.0, 5, 20.0, 20.0));
        $this->assertSame(0.0, $svc->suggestedReorderQty(1.0, 1, 0.0, 100.0));
    }

    public function test_fr_c6_offline_queue_is_idempotent_and_capped(): void
    {
        $svc = app(OperationalDepthService::class);
        $q1 = $svc->enqueueOfflinePosSale(1, 'POS-1', 1, ['total' => 120.0], 500.0);
        $q2 = $svc->enqueueOfflinePosSale(1, 'POS-1', 1, ['total' => 120.0], 500.0);
        $this->assertSame($q1, $q2);

        $this->expectException(AccountingException::class);
        $svc->enqueueOfflinePosSale(1, 'POS-1', 2, ['total' => 900.0], 500.0);
    }
}

<?php

namespace Tests\Feature;

use App\Services\Accounting\CustomerCreditNoteService;
use App\Services\Accounting\JournalService;
use App\Services\Accounting\YearEndCloseService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class GoLiveBlockersG1G2G3Test extends TestCase
{
    use RefreshDatabase;

    public function test_g1_g2_g3_blockers_are_resolved(): void
    {
        $this->seed(\Database\Seeders\DatabaseSeeder::class);

        $revId = (int) DB::table('accounts')->insertGetId(['tenant_id' => 1, 'code' => '401', 'name' => 'Sales', 'type' => 'revenue', 'created_at' => now(), 'updated_at' => now()]);
        $arId = (int) DB::table('accounts')->insertGetId(['tenant_id' => 1, 'code' => '1120', 'name' => 'AR', 'type' => 'asset', 'created_at' => now(), 'updated_at' => now()]);
        $vatId = (int) DB::table('accounts')->insertGetId(['tenant_id' => 1, 'code' => '2130', 'name' => 'Output VAT', 'type' => 'liability', 'created_at' => now(), 'updated_at' => now()]);
        $retId = (int) (DB::table('accounts')->where('tenant_id', 1)->where('code', '302')->value('id')
            ?: DB::table('accounts')->insertGetId(['tenant_id' => 1, 'code' => '302', 'name' => 'Retained Earnings', 'type' => 'equity', 'created_at' => now(), 'updated_at' => now()]));

        // Post a sale of 100 + 16 VAT = 116
        app(JournalService::class)->post(1, '2026-06-01', 'Sale', [
            ['account_id' => $arId, 'debit' => 116.000, 'credit' => 0.0],
            ['account_id' => $revId, 'debit' => 0.0, 'credit' => 100.000],
            ['account_id' => $vatId, 'debit' => 0.0, 'credit' => 16.000],
        ], ['posting_key' => 'g123:sale:1']);

        // G3: Post a customer credit note of 50 + 8 VAT = 58
        $cnId = app(CustomerCreditNoteService::class)->postCreditNote(1, 1, 1, 50.000, 8.000, $revId, $vatId, $arId, 'Partial return');
        $this->assertDatabaseHas('customer_credit_notes', ['id' => $cnId, 'total' => 58.000]);

        // G1: Corrupt account balance and rebuild from ledger
        DB::table('accounts')->where('id', $arId)->update(['balance' => 99999.000]);
        $this->artisan('accounting:rebuild-balances --tenant=1')->assertSuccessful();
        $this->assertSame(58.0, (float) DB::table('accounts')->where('id', $arId)->value('balance'));

        // G2: Year-end close posts closing entry to Retained Earnings (302)
        $fyId = (int) DB::table('fiscal_years')->insertGetId([
            'tenant_id' => 1,
            'title' => 'FY2026',
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
            'status' => 'open',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        YearEndCloseService::closeYear(1, $fyId, 50.000, 0.000);
        $this->assertSame('closed', DB::table('fiscal_years')->where('id', $fyId)->value('status'));
        $this->assertDatabaseHas('journal_entries', ['source_type' => 'year_end_close', 'source_id' => $fyId]);
    }
}

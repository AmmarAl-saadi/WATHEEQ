<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Accounting\AuditService;
use App\Services\Accounting\JournalService;
use App\Services\Accounting\Money;
use App\Services\Platform\ApiTokenService;
use App\Services\Platform\AuditIntegrityService;
use App\Services\Platform\PerformanceProbe;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * FR-E1 write API, FR-E3 audit chain, FR-E4 restore drill, FR-E5 performance,
 * FR-F1 drill-down and FR-F2 insights.
 */
class Phase4PlatformTest extends TestCase
{
    use RefreshDatabase;

    private object $tenant;
    private int $userId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\DatabaseSeeder::class);
        $this->tenant = DB::table('tenants')->first();

        DB::table('users')->insert([
            'name' => 'Platform Admin', 'username' => 'platformadmin',
            'email' => 'platform@local.test',
            'password' => bcrypt('TempCheck2026!'),
            'role' => 'admin', 'role_name_ar' => 'مدير النظام',
            'tenant_id' => $this->tenant->id, 'is_active' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->userId = (int) User::where('role', 'admin')->orderByDesc('id')->value('id');

        $this->withSession([
            'active_user_id' => $this->userId,
            'active_tenant_id' => $this->tenant->id,
        ]);
    }

    private function token(array $abilities = ['read', 'write']): string
    {
        return app(ApiTokenService::class)
            ->issue((int) $this->tenant->id, 'integration', $abilities, $this->userId)['token'];
    }

    // ---------------------------------------------------------------- FR-E1

    public function test_fr_e1_a_write_without_a_token_is_rejected(): void
    {
        $this->postJson('/api/v1/customers', ['name' => 'No Token Ltd'])
            ->assertStatus(401)
            ->assertJsonPath('error', 'unauthenticated');
    }

    public function test_fr_e1_a_token_creates_a_customer_in_its_own_tenant(): void
    {
        $token = $this->token();

        $this->postJson('/api/v1/customers', [
            'name' => 'شركة النور',
            'email' => 'ap@example.jo',
            // A caller must not be able to choose a different tenant.
            'tenant_id' => 999999,
        ], ['Authorization' => 'Bearer ' . $token])
            ->assertStatus(201)
            ->assertJsonPath('data.name', 'شركة النور');

        $contact = DB::table('contacts')->where('name', 'شركة النور')->first();
        $this->assertNotNull($contact);
        $this->assertSame((int) $this->tenant->id, (int) $contact->tenant_id);
        $this->assertSame('customer', $contact->type);
    }

    public function test_fr_e1_a_token_without_the_write_ability_is_forbidden(): void
    {
        $token = $this->token(['read']);

        $this->postJson('/api/v1/customers', ['name' => 'Read Only'], ['Authorization' => 'Bearer ' . $token])
            ->assertStatus(403);
    }

    public function test_fr_e1_journal_posting_requires_an_idempotency_key_and_replays_safely(): void
    {
        $token = $this->token();
        $accounts = DB::table('accounts')->where('tenant_id', $this->tenant->id)->orderBy('id')->limit(2)->get();
        $this->assertCount(2, $accounts);

        $payload = [
            'date' => now()->toDateString(),
            'narration' => 'API opening entry',
            'lines' => [
                ['account_id' => $accounts[0]->id, 'debit' => 500.000],
                ['account_id' => $accounts[1]->id, 'credit' => 500.000],
            ],
        ];

        $this->postJson('/api/v1/journal-entries', $payload, ['Authorization' => 'Bearer ' . $token])
            ->assertStatus(422)
            ->assertJsonPath('error', 'idempotency_key_required');

        $headers = ['Authorization' => 'Bearer ' . $token, 'Idempotency-Key' => 'opening-2026-12'];

        $first = $this->postJson('/api/v1/journal-entries', $payload, $headers)->assertStatus(201);
        $this->assertFalse($first->json('replayed'));

        $second = $this->postJson('/api/v1/journal-entries', $payload, $headers)->assertStatus(200);
        $this->assertTrue($second->json('replayed'));
        $this->assertSame($first->json('data.id'), $second->json('data.id'));

        $this->assertSame(1, DB::table('journal_entries')->where('source_type', 'api')->count());
    }

    public function test_fr_e1_an_unbalanced_api_entry_is_refused(): void
    {
        $token = $this->token();
        $accounts = DB::table('accounts')->where('tenant_id', $this->tenant->id)->orderBy('id')->limit(2)->get();

        $this->postJson('/api/v1/journal-entries', [
            'date' => now()->toDateString(),
            'narration' => 'Unbalanced',
            'lines' => [
                ['account_id' => $accounts[0]->id, 'debit' => 500.000],
                ['account_id' => $accounts[1]->id, 'credit' => 400.000],
            ],
        ], ['Authorization' => 'Bearer ' . $token, 'Idempotency-Key' => 'unbalanced-1'])
            ->assertStatus(422)
            ->assertJsonPath('error', 'rejected');
    }

    // ---------------------------------------------------------------- FR-E3

    public function test_fr_e3_the_audit_chain_verifies_and_detects_tampering(): void
    {
        AuditService::log('test.chain', 'journal_entry', 1, null, ['ok' => true]);

        $integrity = app(AuditIntegrityService::class);
        $clean = $integrity->verify();
        $this->assertTrue($clean['ok'], 'A freshly written chain must verify.');
        $this->assertGreaterThan(0, $clean['checked']);

        // The table itself refuses UPDATE and DELETE (append-only trigger), so a
        // forged row is how a tamper is simulated here.
        $last = DB::table('audit_logs')->orderByDesc('id')->first();

        $forgedId = (int) DB::table('audit_logs')->insertGetId([
            'tenant_id' => $this->tenant->id,
            'action' => 'test.forged',
            'auditable_type' => 'journal_entry',
            'auditable_id' => 1,
            'ip' => '127.0.0.1',
            'correlation_id' => 'forged',
            'prev_hash' => $last->row_hash,
            'row_hash' => str_repeat('a', 64),
            'created_at' => now()->toDateTimeString(),
        ]);

        $broken = $integrity->verify();
        $this->assertFalse($broken['ok']);
        $this->assertSame($forgedId, $broken['first_bad_id']);
    }

    // ---------------------------------------------------------------- FR-E4

    public function test_fr_e4_the_backup_drill_records_the_rto(): void
    {
        $this->artisan('system:backup-drill')->assertExitCode(0);

        $drill = DB::table('system_drills')->where('kind', 'backup_restore')->first();

        $this->assertNotNull($drill);
        $this->assertGreaterThan(0, (float) $drill->rto_seconds);
        $this->assertGreaterThan(0, (int) $drill->tables_checked);
        $this->assertNotEmpty($drill->checksum);
    }

    // ---------------------------------------------------------------- FR-E5

    public function test_fr_e5_every_read_path_is_measured_and_recorded(): void
    {
        $samples = app(PerformanceProbe::class)->run((int) $this->tenant->id);

        $this->assertCount(4, $samples);
        $this->assertSame(
            ['chart_of_accounts', 'trial_balance', 'aging', 'recent_invoices'],
            array_column($samples, 'probe')
        );

        foreach ($samples as $sample) {
            $this->assertTrue($sample['within_budget'], $sample['probe'] . ' exceeded the budget');
        }

        $this->assertSame(4, DB::table('performance_samples')->count());
    }

    // ---------------------------------------------------------------- FR-F1

    public function test_fr_f1_the_drilldown_shows_the_journals_behind_the_account(): void
    {
        $accounts = DB::table('accounts')->where('tenant_id', $this->tenant->id)->orderBy('id')->limit(2)->get();

        app(JournalService::class)->post((int) $this->tenant->id, now()->toDateString(), 'Drilldown test', [
            ['account_id' => $accounts[0]->id, 'debit' => 250.000],
            ['account_id' => $accounts[1]->id, 'credit' => 250.000],
        ]);

        $this->get('/reports/budget-drilldown?account_id=' . $accounts[0]->id)
            ->assertOk()
            ->assertSee(t('تفصيل الانحراف'))
            ->assertSee('Drilldown test');

        $csv = $this->get('/reports/budget-drilldown?account_id=' . $accounts[0]->id . '&export=csv');
        $csv->assertOk();
        $this->assertStringStartsWith('text/csv', (string) $csv->headers->get('Content-Type'));
        $this->assertStringContainsString('Drilldown test', (string) $csv->getContent());

        // The export carries the same rows as the screen, starting with a header.
        $lines = preg_split('/\r\n|\n/', trim((string) $csv->getContent()));
        $this->assertGreaterThanOrEqual(2, count($lines));
        $this->assertStringContainsString('entry_no', $lines[0]);
        $this->assertStringContainsString('Drilldown test', implode("\n", $lines));
    }

    // ---------------------------------------------------------------- FR-F2

    public function test_fr_f2_an_overdue_invoice_raises_a_high_severity_insight(): void
    {
        $customerId = (int) DB::table('contacts')->insertGetId([
            'tenant_id' => $this->tenant->id, 'code' => 'CINS1', 'name' => 'شركة الخليج',
            'type' => 'customer', 'balance' => 0, 'credit_limit' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        DB::table('invoices')->insert([
            'tenant_id' => $this->tenant->id, 'invoice_no' => 'INV-INS-1', 'type' => 'sale',
            'contact_id' => $customerId, 'contact_name' => 'شركة الخليج',
            'date' => now()->subDays(60)->toDateString(),
            'due_date' => now()->subDays(30)->toDateString(),
            'status' => 'unpaid', 'payment_method' => 'credit',
            'subtotal' => 5000, 'tax_total' => 0, 'discount_total' => 0, 'grand_total' => 5000,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->get('/insights')
            ->assertOk()
            ->assertSee(t('نسبة الذمم المتأخرة'))
            ->assertSee('شركة الخليج');
    }

    public function test_the_platform_screen_renders_its_register(): void
    {
        $this->get('/platform')
            ->assertOk()
            ->assertSee(t('رموز الواجهة البرمجية'))
            ->assertSee(t('البوابات الموقّعة'))
            ->assertSee(t('غير موقّع'));
    }

    public function test_the_platform_screen_issues_a_token_shown_once(): void
    {
        $this->post('/platform/api-tokens', ['name' => 'test token', 'abilities' => ['read', 'write']])
            ->assertRedirect(route('erp.platform'))
            ->assertSessionHas('plain_token');

        $this->assertSame(1, DB::table('api_tokens')->count());
        $this->assertSame(64, strlen((string) DB::table('api_tokens')->value('token_hash')));
    }
}

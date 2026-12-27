<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Collections\CollectionsService;
use App\Services\Collections\DunningService;
use App\Services\Accounting\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * FR-D1 — collections ownership and promises.
 * FR-D2 — dunning levels, highest applicable, once per month.
 */
class Phase4CollectionsTest extends TestCase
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
            'name' => 'Collections Admin', 'username' => 'collectionsadmin',
            'email' => 'collections@local.test',
            'password' => bcrypt('TempCheck2026!'),
            'role' => 'admin', 'role_name_ar' => 'مدير النظام',
            'tenant_id' => $this->tenant->id, 'is_active' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $admin = User::where('role', 'admin')->orderByDesc('id')->firstOrFail();
        $this->userId = (int) $admin->id;

        $this->withSession([
            'active_user_id' => $this->userId,
            'active_tenant_id' => $this->tenant->id,
        ]);
    }

    private function customer(string $name = 'شركة الفجر'): int
    {
        return (int) DB::table('contacts')->insertGetId([
            'tenant_id' => $this->tenant->id,
            'code' => 'C' . random_int(10000, 99999),
            'name' => $name,
            'type' => 'customer',
            'balance' => 0,
            'credit_limit' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function overdueInvoice(int $customerId, float $amount, int $daysLate, string $status = 'unpaid'): int
    {
        $due = now()->subDays($daysLate)->toDateString();

        return (int) DB::table('invoices')->insertGetId([
            'tenant_id' => $this->tenant->id,
            'invoice_no' => 'INV-' . random_int(100000, 999999),
            'type' => 'sale',
            'contact_id' => $customerId,
            'contact_name' => 'عميل',
            'date' => $due,
            'due_date' => $due,
            'status' => $status,
            'payment_method' => 'credit',
            'subtotal' => $amount,
            'tax_total' => 0,
            'discount_total' => 0,
            'grand_total' => $amount,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_fr_d1_a_case_is_derived_from_the_overdue_invoice(): void
    {
        $customerId = $this->customer();
        $invoiceId = $this->overdueInvoice($customerId, 1160.000, 30);

        app(CollectionsService::class)->refresh((int) $this->tenant->id);

        $case = DB::table('collection_cases')->where('customer_id', $customerId)->first();

        $this->assertNotNull($case);
        $this->assertSame('open', $case->status);
        $this->assertSame(1160.0, Money::round($case->total_overdue));
        $this->assertSame(
            DB::table('invoices')->where('id', $invoiceId)->value('due_date'),
            $case->oldest_due_date
        );
    }

    public function test_fr_d1_a_promise_is_recorded_then_broken_after_its_date(): void
    {
        $customerId = $this->customer();
        $this->overdueInvoice($customerId, 900.000, 20);

        $collections = app(CollectionsService::class);
        $collections->refresh((int) $this->tenant->id);
        $caseId = (int) DB::table('collection_cases')->where('customer_id', $customerId)->value('id');

        $collections->assign((int) $this->tenant->id, $customerId, $this->userId);

        $this->assertSame($this->userId, (int) DB::table('collection_cases')->where('id', $caseId)->value('owner_id'));

        $collections->recordAction((int) $this->tenant->id, $caseId, [
            'kind' => 'call',
            'outcome' => 'promised',
            'promise_date' => now()->addDays(3)->toDateString(),
            'promise_amount' => 900.000,
            'note' => 'وعد بالتحويل',
        ], $this->userId);

        $promised = DB::table('collection_cases')->where('id', $caseId)->first();
        $this->assertSame('promised', $promised->status);
        $this->assertSame(now()->addDays(3)->toDateString(), $promised->promise_date);

        $broken = $collections->breakExpiredPromises((int) $this->tenant->id, now()->addDays(5)->toDateString());

        $this->assertSame(1, $broken);
        $this->assertSame('broken', DB::table('collection_cases')->where('id', $caseId)->value('status'));
        $this->assertSame(1, DB::table('collection_actions')
            ->where('case_id', $caseId)->where('kind', 'promise_broken')->count());
    }

    public function test_fr_d1_a_settled_customer_case_resolves(): void
    {
        $customerId = $this->customer();
        $invoiceId = $this->overdueInvoice($customerId, 400.000, 10);

        $collections = app(CollectionsService::class);
        $collections->refresh((int) $this->tenant->id);

        DB::table('invoices')->where('id', $invoiceId)->update(['status' => 'paid']);
        $collections->refresh((int) $this->tenant->id);

        $case = DB::table('collection_cases')->where('customer_id', $customerId)->first();
        $this->assertSame('resolved', $case->status);
        $this->assertSame(0.0, (float) $case->total_overdue);
    }

    public function test_fr_d2_issues_the_highest_level_once_per_month(): void
    {
        // Clear any pre-seeded demo overdue invoices so this test asserts strictly against its own fixture.
        DB::table('invoices')->where('tenant_id', $this->tenant->id)->delete();

        $customerId = $this->customer('شركة الأمل');
        $this->overdueInvoice($customerId, 1160.000, 31);

        $dunning = app(DunningService::class);
        $tenantId = (int) $this->tenant->id;
        $dunning->seedDefaultLevels($tenantId);

        $first = $dunning->run($tenantId);
        $second = $dunning->run($tenantId);

        $this->assertSame(1, $first['issued']);
        $this->assertSame(0, $second['issued']);

        $issues = DB::table('dunning_issues')->where('tenant_id', $tenantId)->get();
        $this->assertCount(1, $issues);
        $this->assertSame(2, (int) DB::table('dunning_levels')->where('id', $issues[0]->level_id)->value('level'));
        $this->assertSame(1160.0, Money::round($issues[0]->amount));

        // The reminder is auditable through the delivery log.
        $this->assertSame(1, DB::table('message_deliveries')
            ->where('document_type', 'dunning')->where('document_id', $issues[0]->id)->count());
    }

    public function test_fr_d2_does_not_dun_a_customer_below_the_first_level(): void
    {
        // Clear any pre-seeded demo overdue invoices so this test asserts strictly against its own fixture.
        DB::table('invoices')->where('tenant_id', $this->tenant->id)->delete();

        $customerId = $this->customer('شركة السلام');
        $this->overdueInvoice($customerId, 200.000, 5);

        $dunning = app(DunningService::class);
        $dunning->seedDefaultLevels((int) $this->tenant->id);

        $this->assertSame(0, $dunning->run((int) $this->tenant->id)['issued']);
        $this->assertSame(0, DB::table('dunning_issues')->count());
    }

    public function test_the_collections_screen_renders_bilingually_and_lists_the_case(): void
    {
        $customerId = $this->customer('شركة الرافدين');
        $this->overdueInvoice($customerId, 750.000, 45);

        $this->get('/collections')
            ->assertOk()
            ->assertSee(t('ملفات التحصيل'))
            ->assertSee('شركة الرافدين')
            ->assertSee(t('مستويات التنبيه'));
    }
}

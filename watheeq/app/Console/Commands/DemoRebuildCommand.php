<?php

namespace App\Console\Commands;

use App\Services\Accounting\AccountResolver;
use App\Services\Accounting\JournalService;
use App\Services\Accounting\PostingService;
use App\Services\Reporting\LedgerAuditService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * G1 — rebuild a demo company from real documents instead of writing numbers
 * straight into accounts.balance.
 *
 * The old seeder inserted invoices, vouchers and balances by hand, so the ledger,
 * the stored balances and the contact balances never agreed: three seeded sales
 * were even booked on the wrong side (cash credited, revenue debited).
 *
 * This command deletes the demo tenant's documents and replays a coherent month
 * through PostingService and JournalService: opening capital, two purchase bills,
 * three sales, one receipt, one payment, two expenses. Every line reaches the
 * ledger through the same code path a user click uses, so stock, cost of sales,
 * tax, contacts and journals all move together.
 *
 * It is destructive by design and refuses to run without --force. Use it on a
 * demo tenant, never on a company with real documents.
 */
class DemoRebuildCommand extends Command
{
    protected $signature = 'demo:rebuild
        {--tenant=1 : Tenant id to rebuild}
        {--force : Really delete the documents and rebuild}';

    protected $description = 'Rebuild the demo company from documents posted through PostingService (destructive)';

    public function handle(PostingService $posting, JournalService $journals, LedgerAuditService $audit): int
    {
        $tenantId = (int) $this->option('tenant');
        $tenant = DB::table('tenants')->where('id', $tenantId)->first();
        if (!$tenant) {
            $this->error("Tenant {$tenantId} does not exist.");

            return self::FAILURE;
        }

        $before = $audit->snapshot($tenantId);
        $this->line('Before: ' . ($before['ok'] ? 'books agree' : 'books DO NOT agree, gap ' . number_format($before['drift'], 3)));

        if (!$this->option('force')) {
            $this->warn('This command deletes every invoice, voucher, expense and journal entry of tenant #' . $tenantId
                . ' and rebuilds the demo month. It changes data.');
            $this->line('Nothing was changed. Run again with --force to apply.');

            return self::FAILURE;
        }

        $refs = $this->operationalRefs($tenantId);

        try {
            $snap = DB::transaction(function () use ($tenant, $tenantId, $posting, $journals, $audit, $refs) {
                $this->clearDocuments($tenantId);
                $this->postOpening($journals, $tenantId, $refs);
                $this->postTrading($posting, $tenant, $refs);

                $snap = $audit->snapshot($tenantId);
                if (!$snap['ok']) {
                    throw new RuntimeException('the rebuilt books failed the ledger audit, so nothing was saved (gap '
                        . number_format($snap['drift'], 3) . ')');
                }

                return $snap;
            });
        } catch (RuntimeException $e) {
            $this->error('Rebuild rolled back: ' . $e->getMessage());

            return self::FAILURE;
        }

        $this->info('Rebuilt tenant #' . $tenantId . ' through PostingService.');
        $this->line(sprintf('Journal: debit %s = credit %s, %d posted lines.',
            number_format($snap['debit'], 3), number_format($snap['credit'], 3), $snap['lines']));
        $this->line('Stored balances match the journal. Gap: ' . number_format($snap['drift'], 3));

        $this->table(['Operational check', 'From journal', 'From data', 'Result'], array_map(
            fn ($c) => [$c['label'], number_format($c['ledger'], 3), number_format($c['operational'], 3),
                abs($c['ledger'] - $c['operational']) < 0.0005 ? 'agree' : 'CHECK'],
            $snap['checks']
        ));

        $this->table(['Code', 'Account', 'Balance'],
            array_map(fn ($a) => [$a['code'], mb_substr($a['name'], 0, 40), number_format($a['ledger'], 3)],
                array_values(array_filter($snap['accounts'], fn ($a) => abs($a['ledger']) > 0.0005))));

        return self::SUCCESS;
    }

    /**
     * The command needs the demo chart, contacts and items to exist first.
     *
     * @return array{contacts:array<string,int>,products:array<string,object>}
     */
    private function operationalRefs(int $tenantId): array
    {
        AccountResolver::ensureDefaults($tenantId);

        $contacts = [];
        foreach (DB::table('contacts')->where('tenant_id', $tenantId)->get() as $c) {
            $contacts[(string) $c->code] = (int) $c->id;
        }

        $products = [];
        foreach (DB::table('products')->where('tenant_id', $tenantId)->get() as $p) {
            $products[(string) $p->code] = $p;
        }

        foreach (['CUST-101', 'CUST-102', 'CUST-103', 'SUPP-201', 'SUPP-202'] as $code) {
            if (!isset($contacts[$code])) {
                throw new RuntimeException("Contact {$code} is missing; seed the demo company first (php artisan db:seed).");
            }
        }
        foreach (['ITM-001', 'ITM-002', 'ITM-003', 'ITM-004', 'ITM-005'] as $code) {
            if (!isset($products[$code])) {
                throw new RuntimeException("Item {$code} is missing; seed the demo company first (php artisan db:seed).");
            }
        }

        return ['contacts' => $contacts, 'products' => $products];
    }

    /** Delete the demo documents only. Chart of accounts, contacts and items stay. */
    private function clearDocuments(int $tenantId): void
    {
        $invoiceIds = DB::table('invoices')->where('tenant_id', $tenantId)->pluck('id');
        $entryIds = DB::table('journal_entries')->where('tenant_id', $tenantId)->pluck('id');

        if ($invoiceIds->isNotEmpty()) {
            DB::table('invoice_items')->whereIn('invoice_id', $invoiceIds)->delete();
        }
        if ($entryIds->isNotEmpty()) {
            DB::table('journal_entry_lines')->whereIn('journal_entry_id', $entryIds)->delete();
            DB::table('journal_entries')->whereIn('id', $entryIds)->delete();
        }

        foreach (['invoices', 'vouchers', 'expenses', 'stock_movements', 'tax_snapshots',
                  'jofotara_outbox', 'serial_numbers', 'payment_allocations', 'dunning_issues'] as $table) {
            if (!Schema::hasTable($table) || !Schema::hasColumn($table, 'tenant_id')) {
                continue;
            }
            DB::table($table)->where('tenant_id', $tenantId)->delete();
        }

        // Fresh numbers, honest balances: the replay is the only source from here on.
        DB::table('document_sequences')->where('tenant_id', $tenantId)->delete();
        DB::table('accounts')->where('tenant_id', $tenantId)->update(['balance' => 0, 'updated_at' => now()]);
        DB::table('contacts')->where('tenant_id', $tenantId)->update(['balance' => 0, 'updated_at' => now()]);
    }

    /** Opening capital and the stock the company already holds, dated before trading. */
    private function postOpening(JournalService $journals, int $tenantId, array $refs): void
    {
        $stockValue = 0.0;
        foreach ($refs['products'] as $p) {
            $stockValue += (float) $p->quantity * (float) $p->cost_price;
        }
        $stockValue = round($stockValue, 3);

        $journals->post($tenantId, '2026-01-01', 'رصيد افتتاحي 2026: رأس المال والنقدية والمخزون الافتتاحي', [
            ['account_code' => '101', 'debit' => 8000.000, 'description' => 'نقدية افتتاحية في الصندوق'],
            ['account_code' => '102', 'debit' => 42000.000, 'description' => 'رصيد افتتاحي في البنك'],
            ['account_code' => '105', 'debit' => $stockValue, 'description' => 'مخزون افتتاحي بسعر التكلفة'],
            ['account_code' => '301', 'credit' => round(50000.000 + $stockValue, 3), 'description' => 'رأس المال المدفوع'],
        ], ['source_type' => 'opening', 'posting_key' => "opening:{$tenantId}:2026"]);
    }

    /** Purchases, sales, collections, payments and running expenses, in date order. */
    private function postTrading(PostingService $posting, object $tenant, array $refs): void
    {
        $c = $refs['contacts'];

        // Purchases on credit: the suppliers are paid later, so AP is real.
        $posting->createInvoice($tenant, [
            'type' => 'purchase', 'payment_method' => 'credit', 'contact_id' => $c['SUPP-201'],
            'date' => '2026-12-02', 'notes' => 'شراء وحدات طاقة وكوابل شبكات',
            'items' => [
                ['code' => 'ITM-001', 'qty' => 20, 'price' => 88.000],
                ['code' => 'ITM-002', 'qty' => 50, 'price' => 36.000],
            ],
        ]);
        $posting->createInvoice($tenant, [
            'type' => 'purchase', 'payment_method' => 'credit', 'contact_id' => $c['SUPP-202'],
            'date' => '2026-12-03', 'notes' => 'شراء شاشات نقاط بيع وطابعات حرارية',
            'items' => [
                ['code' => 'ITM-003', 'qty' => 10, 'price' => 110.000],
                ['code' => 'ITM-005', 'qty' => 10, 'price' => 48.000],
            ],
        ]);

        // Sales: one cash, one on credit, one by card. Each one relieves stock and books cost of sales.
        $posting->createInvoice($tenant, [
            'type' => 'sale', 'payment_method' => 'cash', 'contact_id' => $c['CUST-101'],
            'date' => '2026-12-05', 'notes' => 'بيع نقدي بموجب أمر الشراء المباشر',
            'items' => [
                ['code' => 'ITM-001', 'qty' => 5, 'price' => 135.000],
                ['code' => 'ITM-002', 'qty' => 14, 'price' => 54.000],
            ],
        ]);
        $posting->createInvoice($tenant, [
            'type' => 'sale', 'payment_method' => 'credit', 'contact_id' => $c['CUST-102'],
            'date' => '2026-12-06', 'notes' => 'توريد شاشات نقاط بيع لقسم العناية المركزة',
            'items' => [
                ['code' => 'ITM-003', 'qty' => 6, 'price' => 165.000],
                ['code' => 'ITM-005', 'qty' => 4, 'price' => 75.000],
            ],
        ]);
        $posting->createInvoice($tenant, [
            'type' => 'sale', 'payment_method' => 'card', 'contact_id' => $c['CUST-103'],
            'date' => '2026-12-07', 'notes' => 'مشروع ربط مختبرات الحاسوب بالمبنى الأكاديمي',
            'items' => [
                ['code' => 'ITM-004', 'qty' => 3, 'price' => 280.000],
                ['code' => 'ITM-001', 'qty' => 2, 'price' => 135.000],
            ],
        ]);

        // Partial collection on the credit sale: 1,000 of 1,496.400 by cheque.
        $posting->createVoucher($tenant, [
            'type' => 'receipt', 'date' => '2026-12-08', 'contact_name' => 'مستشفى السلام الدولي التخصصي',
            'amount' => 1000.000, 'payment_type' => 'cheque', 'bank_name' => 'البنك العربي',
            'cheque_no' => '994012', 'cheque_due_date' => '2026-12-20',
            'statement' => 'دفعة تحت الحساب من فاتورة المبيعات الآجلة',
        ]);

        // Partial payment to the first supplier: 1,500 of 2,041.600 by bank transfer.
        $posting->createVoucher($tenant, [
            'type' => 'payment', 'date' => '2026-12-09', 'contact_name' => 'مؤسسة الدلتا الدولية للأجهزة والتقنية',
            'amount' => 1500.000, 'payment_type' => 'bank_transfer', 'bank_name' => 'البنك العربي',
            'statement' => 'دفعة على حساب فاتورة المشتريات الآجلة',
        ]);

        // Running expenses: rent from the bank, utilities from the cash box.
        $posting->createExpense($tenant, [
            'date' => '2026-12-04', 'category' => 'إيجار المقر الإداري', 'amount' => 600.000,
            'paid_to' => 'مالك المبنى', 'payment_method' => 'تحويل بنكي',
            'description' => 'إيجار المقر الإداري لشهر كانون الأول 2026',
        ]);
        $posting->createExpense($tenant, [
            'date' => '2026-12-04', 'category' => 'كهرباء ومياه واتصالات', 'amount' => 300.000,
            'paid_to' => 'شركة الكهرباء', 'payment_method' => 'نقداً من الصندوق',
            'description' => 'فاتورة الكهرباء والإنترنت للمقر',
        ]);
    }
}

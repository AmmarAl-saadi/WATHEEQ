<?php

namespace App\Http\Controllers\Concerns\Erp;

use App\Services\Accounting\AccountingException;
use App\Services\Accounting\FinancialStatementService;
use App\Services\Corporate\CorporateStructureService;
use App\Services\Corporate\ExchangeRateService;
use App\Services\Integration\WebhookService;
use App\Services\Inventory\SerialNumberService;
use App\Support\ErrorSanitizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * v7.9 — screens for serial-level stock (§07-01), the two missing financial
 * statements (§02-05), corporate structure with exchange rates (§13-01) and
 * signed outbound webhooks (§14-04).
 */
trait HasEnterpriseGapActions
{
    // ---------------------------------------------------------------- §07-01 serials

    public function serials(Request $request, SerialNumberService $serials)
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant?->id ?? 1);

        $products = DB::table('products')->where('tenant_id', $tenantId)->orderBy('name')->get();

        $query = DB::table('serial_numbers as s')
            ->leftJoin('products as p', 's.product_id', '=', 'p.id')
            ->where('s.tenant_id', $tenantId)
            ->select('s.*', 'p.name as product_name', 'p.code as product_code');

        if ($request->filled('status')) {
            $query->where('s.status', (string) $request->get('status'));
        }
        if ($request->filled('product_id')) {
            $query->where('s.product_id', (int) $request->get('product_id'));
        }
        if ($request->filled('q')) {
            $term = '%' . str_replace(['%', '_'], ['\%', '\_'], (string) $request->get('q')) . '%';
            $query->where('s.serial_no', 'like', $term);
        }

        $list = $query->orderByDesc('s.id')->paginate(50)->withQueryString();
        $summary = $serials->summary($tenantId);

        return view('erp.serials', compact('tenant', 'products', 'list', 'summary'));
    }

    public function storeSerial(Request $request, SerialNumberService $serials)
    {
        $validated = $request->validate([
            'product_id' => 'required|numeric',
            'serials' => 'required|string|max:20000',
            'reference_type' => 'nullable|string|max:50',
            'reference_id' => 'nullable|numeric',
        ]);

        $tenant = $this->getTenant();
        $tenantId = (int) $tenant->id;

        $product = DB::table('products')->where('id', (int) $validated['product_id'])->where('tenant_id', $tenantId)->value('name');
        if (!$product) {
            return back()->withInput()->withErrors(['error' => t('الصنف المحدد لا ينتمي لهذه المنشأة.')]);
        }

        try {
            $created = $serials->register(
                $tenantId,
                (int) $validated['product_id'],
                $validated['serials'],
                $validated['reference_type'] ?? 'manual',
                isset($validated['reference_id']) ? (int) $validated['reference_id'] : null
            );
        } catch (AccountingException $e) {
            return back()->withInput()->withErrors(['error' => ErrorSanitizer::message($e)]);
        }

        $skipped = count($serials->normalise($validated['serials'])) - count($created);

        $message = $skipped > 0
            ? 'تم تسجيل :created رقماً تسلسلياً للصنف (:product) وتجاهل :skipped مسجّلاً مسبقاً.'
            : 'تم تسجيل :created رقماً تسلسلياً للصنف (:product).';

        return redirect()->route('erp.serials')->with('success', t($message, [
            'created' => count($created), 'product' => $product, 'skipped' => $skipped,
        ]));
    }

    // ------------------------------------------------------ §02-05 financial statements

    public function balanceSheet(Request $request, FinancialStatementService $statements)
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant?->id ?? 1);
        $asOf = $request->get('as_of') ?: date('Y-m-d');
        $statement = $statements->balanceSheet($tenantId, $asOf);

        return view('erp.reports.balance_sheet', compact('tenant', 'statement', 'asOf'));
    }

    public function cashFlow(Request $request, FinancialStatementService $statements)
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant?->id ?? 1);
        $from = $request->get('from') ?: date('Y-01-01');
        $to = $request->get('to') ?: date('Y-m-d');
        $statement = $statements->cashFlow($tenantId, $from, $to);

        return view('erp.reports.cash_flow', compact('tenant', 'statement', 'from', 'to'));
    }

    public function incomeStatement(Request $request, FinancialStatementService $statements)
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant?->id ?? 1);
        $from = $request->get('from') ?: date('Y-01-01');
        $to = $request->get('to') ?: date('Y-m-d');
        $statement = $statements->incomeStatement($tenantId, $from, $to);

        return view('erp.reports.income_statement', compact('tenant', 'statement', 'from', 'to'));
    }

    // ---------------------------------------------------- §13-01 company / branch / FX

    public function companies(CorporateStructureService $corporate, ExchangeRateService $fx)
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant?->id ?? 1);
        $corporate->ensureDefaultCompany($tenant);

        $companies = $corporate->companies($tenantId);
        $branches = $corporate->branches($tenantId);
        $rates = $fx->history($tenantId);
        $baseCurrency = $fx->baseCurrency($tenantId);

        return view('erp.companies', compact('tenant', 'companies', 'branches', 'rates', 'baseCurrency'));
    }

    public function storeCompany(Request $request, CorporateStructureService $corporate)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:180',
            'name_en' => 'nullable|string|max:180',
            'tax_number' => 'nullable|string|max:30',
            'commercial_record' => 'nullable|string|max:60',
            'phone' => 'nullable|string|max:40',
            'address' => 'nullable|string|max:255',
            'currency' => 'nullable|string|size:3',
        ]);

        $tenant = $this->getTenant();
        try {
            $corporate->createCompany((int) $tenant->id, $validated);
        } catch (AccountingException $e) {
            return back()->withInput()->withErrors(['error' => ErrorSanitizer::message($e)]);
        }

        return redirect()->route('erp.companies')->with('success', t('تمت إضافة الشركة.'));
    }

    public function storeBranch(Request $request, CorporateStructureService $corporate)
    {
        $validated = $request->validate([
            'company_id' => 'required|numeric',
            'code' => 'nullable|string|max:30',
            'name' => 'required|string|max:180',
            'manager' => 'nullable|string|max:120',
            'phone' => 'nullable|string|max:40',
            'address' => 'nullable|string|max:255',
            'is_active' => 'nullable|boolean',
        ]);

        $tenant = $this->getTenant();
        try {
            $corporate->createBranch((int) $tenant->id, $validated + ['is_active' => $request->boolean('is_active')]);
        } catch (AccountingException $e) {
            return back()->withInput()->withErrors(['error' => ErrorSanitizer::message($e)]);
        }

        return redirect()->route('erp.companies')->with('success', t('تمت إضافة الفرع.'));
    }

    public function storeExchangeRate(Request $request, ExchangeRateService $fx)
    {
        $validated = $request->validate([
            'currency' => 'required|string|size:3',
            'rate' => 'required|numeric|gt:0',
            'effective_from' => 'nullable|date',
        ]);

        $tenant = $this->getTenant();
        try {
            $fx->upsertRate((int) $tenant->id, $validated['currency'], (float) $validated['rate'], $validated['effective_from'] ?? null);
        } catch (AccountingException $e) {
            return back()->withInput()->withErrors(['error' => ErrorSanitizer::message($e)]);
        }

        return redirect()->route('erp.companies')->with('success', t('تم تسجيل سعر الصرف بتاريخ سريانه.'));
    }

    // ------------------------------------------------------------- §14-04 webhooks

    public function webhooks(WebhookService $webhooks)
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant?->id ?? 1);

        $endpoints = DB::table('webhook_endpoints')->where('tenant_id', $tenantId)->orderBy('id')->get();
        $deliveries = DB::table('webhook_deliveries as d')
            ->leftJoin('webhook_endpoints as e', 'd.endpoint_id', '=', 'e.id')
            ->where('d.tenant_id', $tenantId)
            ->orderByDesc('d.id')
            ->limit(50)
            ->select('d.*', 'e.name as endpoint_name')
            ->get();

        return view('erp.webhooks', [
            'tenant' => $tenant,
            'endpoints' => $endpoints,
            'deliveries' => $deliveries,
            'events' => WebhookService::EVENTS,
        ]);
    }

    public function storeWebhook(Request $request, WebhookService $webhooks)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:120',
            'url' => 'required|url|max:500',
            'secret' => 'required|string|min:24|max:255',
            'events' => 'nullable|array',
            'events.*' => 'string|max:60',
        ]);

        $tenant = $this->getTenant();
        try {
            $id = $webhooks->createEndpoint((int) $tenant->id, $validated);
        } catch (\InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['error' => ErrorSanitizer::message($e, 'webhook.store')]);
        }

        return redirect()->route('erp.webhooks')->with('success', t('تم تسجيل نقطة الويبهوك #:id. استخدم السر للتحقق من التوقيع.', ['id' => $id]));
    }

    public function testWebhook(Request $request, $id, WebhookService $webhooks)
    {
        $tenant = $this->getTenant();
        $tenantId = (int) $tenant->id;
        abort_unless(DB::table('webhook_endpoints')->where('id', (int) $id)->where('tenant_id', $tenantId)->exists(), 404);

        $ids = $webhooks->dispatch($tenantId, 'journal.posted', [
            'test' => true,
            'message' => 'Watheeq webhook connectivity test',
            'sent_at' => now()->toIso8601String(),
        ]);

        $results = [];
        foreach ($ids as $deliveryId) {
            $results[] = $webhooks->deliver((int) $deliveryId) ? 'delivered' : 'failed';
        }

        $ok = in_array('delivered', $results, true);

        return redirect()->route('erp.webhooks')->with(
            $ok ? 'success' : 'error',
            $ok ? t('تم إرسال الحدث التجريبي وتوقيعه بنجاح.') : t('فشل إرسال الحدث التجريبي؛ راجع سجل التسليم للأسباب.')
        );
    }

    public function toggleWebhook($id, WebhookService $webhooks)
    {
        $tenant = $this->getTenant();
        try {
            $active = $webhooks->toggleEndpoint((int) $tenant->id, (int) $id);
        } catch (\Throwable $e) {
            abort(404);
        }

        return redirect()->route('erp.webhooks')->with('success', $active ? t('تم تنشيط نقطة الويبهوك.') : t('تم إيقاف نقطة الويبهوك.'));
    }
}

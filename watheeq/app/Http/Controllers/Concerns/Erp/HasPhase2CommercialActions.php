<?php

namespace App\Http\Controllers\Concerns\Erp;

use App\Services\Accounting\AccountingException;
use App\Services\Commercial\CrmPipelineService;
use App\Services\Commercial\CustomerPortalService;
use App\Services\Commercial\SalesCommercialService;
use App\Support\ErrorSanitizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Phase 2 screens (FR-B1 … FR-B5). Every action is permission-gated in
 * routes/web.php; the public portal link is the only intentional exception.
 */
trait HasPhase2CommercialActions
{
    private function phase2TenantId(): int
    {
        return (int) $this->getTenant()->id;
    }

    private function phase2UserId(): int
    {
        return (int) (auth()->id() ?? session('active_user_id', 1));
    }

    // ---------------------------------------------------------------- FR-B1

    public function crmPipeline(CrmPipelineService $service)
    {
        $tenantId = $this->phase2TenantId();

        $pipelines = DB::table('crm_pipelines')->where('tenant_id', $tenantId)->orderBy('id')->get();
        $pipelineIds = $pipelines->pluck('id')->all();

        $stages = $pipelineIds
            ? DB::table('crm_stages')->whereIn('pipeline_id', $pipelineIds)->orderBy('sort')->get()
            : collect();

        $opportunities = DB::table('crm_opportunities as o')
            ->leftJoin('crm_stages as s', 's.id', '=', 'o.stage_id')
            ->where('o.tenant_id', $tenantId)
            ->orderByDesc('o.id')
            ->select('o.*', 's.name_ar as stage_name_ar', 's.name_en as stage_name_en', 's.probability', 's.is_won', 's.is_lost')
            ->get();

        $forecast = $service->forecast($tenantId);
        $contacts = DB::table('contacts')->where('tenant_id', $tenantId)->orderBy('name')->get();

        return view('erp.crm_pipeline', compact('pipelines', 'stages', 'opportunities', 'forecast', 'contacts'));
    }

    public function storeCrmPipeline(Request $request)
    {
        $validated = $request->validate(['name' => 'required|string|max:150']);
        $tenantId = $this->phase2TenantId();

        DB::transaction(function () use ($validated, $tenantId): void {
            $pipelineId = DB::table('crm_pipelines')->insertGetId([
                'tenant_id' => $tenantId,
                'name' => $validated['name'],
                'active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $defaults = [
                ['name_ar' => 'تأهيل', 'name_en' => 'Qualify', 'probability' => 25],
                ['name_ar' => 'عرض سعر', 'name_en' => 'Proposal', 'probability' => 50],
                ['name_ar' => 'تفاوض', 'name_en' => 'Negotiation', 'probability' => 75],
                ['name_ar' => 'فوز', 'name_en' => 'Won', 'probability' => 100, 'is_won' => true],
                ['name_ar' => 'خسارة', 'name_en' => 'Lost', 'probability' => 0, 'is_lost' => true],
            ];

            foreach ($defaults as $i => $stage) {
                DB::table('crm_stages')->insert($stage + [
                    'pipeline_id' => $pipelineId,
                    'sort' => $i + 1,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        });

        return redirect()->route('erp.crm.pipeline')->with('success', t('تم إنشاء مسار المبيعات ومراحله الافتراضية.'));
    }

    public function storeCrmOpportunity(Request $request, CrmPipelineService $service)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:150',
            'value' => 'required|numeric|min:0',
            'stage_id' => 'required|numeric',
            'customer_id' => 'nullable|numeric',
            'expected_close' => 'nullable|date',
        ]);

        try {
            $service->createOpportunity($this->phase2TenantId(), $validated, $this->phase2UserId());

            return redirect()->route('erp.crm.pipeline')->with('success', t('تم تسجيل الفرصة البيعية في المسار.'));
        } catch (AccountingException $e) {
            return back()->withInput()->withErrors(['error' => ErrorSanitizer::message($e)]);
        }
    }

    public function moveCrmStage(Request $request, int $id, CrmPipelineService $service)
    {
        $validated = $request->validate([
            'stage_id' => 'required|numeric',
            'reason' => 'nullable|string|max:255',
        ]);

        $opportunity = DB::table('crm_opportunities')
            ->where('id', $id)
            ->where('tenant_id', $this->phase2TenantId())
            ->firstOrFail();

        try {
            $service->moveStage((int) $opportunity->id, (int) $validated['stage_id'], $validated['reason'] ?? null, $this->phase2UserId(), $this->phase2TenantId());

            return redirect()->route('erp.crm.pipeline')->with('success', t('تم نقل الفرصة إلى المرحلة الجديدة.'));
        } catch (AccountingException $e) {
            return back()->withErrors(['error' => ErrorSanitizer::message($e)]);
        }
    }

    // ------------------------------------------------- FR-B2 / FR-B3 / FR-B4

    public function salesCommercial()
    {
        $tenantId = $this->phase2TenantId();

        $quotations = DB::table('quotations')->where('tenant_id', $tenantId)->orderByDesc('id')->limit(50)->get();

        $versions = DB::table('quotation_versions as v')
            ->join('quotations as q', 'q.id', '=', 'v.quotation_id')
            ->where('q.tenant_id', $tenantId)
            ->orderByDesc('v.id')
            ->limit(50)
            ->select('v.*', 'q.quote_no')
            ->get();

        $reservations = DB::table('stock_reservations as r')
            ->leftJoin('products as p', 'p.id', '=', 'r.product_id')
            ->where('r.tenant_id', $tenantId)
            ->orderByDesc('r.id')
            ->limit(50)
            ->select('r.*', 'p.name as product_name')
            ->get();

        $deliveryNotes = DB::table('delivery_notes')->where('tenant_id', $tenantId)->orderByDesc('id')->limit(20)->get();
        $debitNotes = DB::table('debit_notes')->where('tenant_id', $tenantId)->orderByDesc('id')->limit(20)->get();

        $products = DB::table('products')->where('tenant_id', $tenantId)->orderBy('name')->get();
        $suppliers = DB::table('contacts')->where('tenant_id', $tenantId)->whereIn('type', ['supplier', 'both'])->orderBy('name')->get();
        $customers = DB::table('contacts')->where('tenant_id', $tenantId)->whereIn('type', ['customer', 'both'])->orderBy('name')->get();
        $accounts = DB::table('accounts')->where('tenant_id', $tenantId)->orderBy('code')->get();
        $warehouses = \Illuminate\Support\Facades\Schema::hasTable('warehouses')
            ? DB::table('warehouses')->where('tenant_id', $tenantId)->orderBy('id')->get(['id', 'name'])
            : collect();
        if ($warehouses->isEmpty()) {
            $warehouses = DB::table('products')
                ->where('tenant_id', $tenantId)
                ->whereNotNull('warehouse')
                ->where('warehouse', '!=', '')
                ->distinct()
                ->orderBy('warehouse')
                ->pluck('warehouse')
                ->values()
                ->map(fn ($name, $idx) => (object) ['id' => $idx + 1, 'name' => $name]);
        }
        $salesOrders = DB::table('sales_orders')->where('tenant_id', $tenantId)->orderByDesc('id')->limit(20)->get();

        return view('erp.sales_commercial', compact(
            'quotations', 'versions', 'reservations', 'deliveryNotes', 'debitNotes',
            'products', 'suppliers', 'customers', 'accounts', 'warehouses', 'salesOrders'
        ));
    }

    public function storeQuotationVersion(Request $request, int $id, SalesCommercialService $service)
    {
        $validated = $request->validate([
            'total' => 'required|numeric|min:0',
            'reason' => 'required|string|max:150',
        ]);

        $quotation = DB::table('quotations')->where('id', $id)->where('tenant_id', $this->phase2TenantId())->firstOrFail();

        $version = $service->createQuotationVersion((int) $quotation->id, ['total' => (float) $validated['total']], $validated['reason'], $this->phase2TenantId());

        return redirect()->route('erp.sales.commercial')->with('success', t('تم إنشاء إصدار العرض رقم :version وتجميد الإصدار السابق.', ['version' => $version]));
    }

    public function storeReservation(Request $request, SalesCommercialService $service)
    {
        $validated = $request->validate([
            'warehouse_id' => 'required|numeric',
            'product_id' => 'required|numeric',
            'document_type' => 'required|string|max:40',
            'document_id' => 'required|numeric',
            'qty' => 'required|numeric|min:0.001',
        ]);

        try {
            $service->reserveStock(
                $this->phase2TenantId(),
                (int) $validated['warehouse_id'],
                (int) $validated['product_id'],
                $validated['document_type'],
                (int) $validated['document_id'],
                (float) $validated['qty']
            );
        } catch (AccountingException $e) {
            return back()->withInput()->with('error', ErrorSanitizer::message($e));
        }

        return redirect()->route('erp.sales.commercial')->with('success', t('تم حجز الكمية وتخفيض المتاح للوعد.'));
    }

    public function releaseReservation(Request $request, SalesCommercialService $service)
    {
        $validated = $request->validate([
            'document_type' => 'required|string|max:40',
            'document_id' => 'required|numeric',
        ]);

        $service->releaseReservations($validated['document_type'], (int) $validated['document_id'], $this->phase2TenantId());

        return redirect()->route('erp.sales.commercial')->with('success', t('تم تحرير الحجوزات المرتبطة بالمستند.'));
    }

    public function storeDebitNote(Request $request, SalesCommercialService $service)
    {
        $validated = $request->validate([
            'supplier_id' => 'required|numeric',
            'subtotal' => 'required|numeric|min:0',
            'tax_amount' => 'required|numeric|min:0',
            'ap_account_id' => 'required|numeric',
            'inventory_account_id' => 'required|numeric',
            'tax_account_id' => 'required|numeric',
            'reason' => 'required|string|max:255',
        ]);

        try {
            $service->postDebitNote(
                $this->phase2TenantId(),
                (int) $validated['supplier_id'],
                (float) $validated['subtotal'],
                (float) $validated['tax_amount'],
                (int) $validated['ap_account_id'],
                (int) $validated['inventory_account_id'],
                (int) $validated['tax_account_id'],
                $validated['reason']
            );

            return redirect()->route('erp.sales.commercial')->with('success', t('تم ترحيل إشعار الخصم المورد وقيده المحاسبي.'));
        } catch (AccountingException $e) {
            return back()->withInput()->withErrors(['error' => ErrorSanitizer::message($e)]);
        }
    }

    // ---------------------------------------------------------------- FR-B5

    public function customerPortal()
    {
        $tenantId = $this->phase2TenantId();

        $tokens = DB::table('portal_tokens')->where('tenant_id', $tenantId)->orderByDesc('id')->limit(50)->get();
        $deliveries = DB::table('message_deliveries')->where('tenant_id', $tenantId)->orderByDesc('id')->limit(50)->get();
        $customers = DB::table('contacts')->where('tenant_id', $tenantId)->orderBy('name')->get();

        return view('erp.customer_portal', compact('tokens', 'deliveries', 'customers'));
    }

    public function issuePortalToken(Request $request, CustomerPortalService $service)
    {
        $validated = $request->validate([
            'customer_id' => 'required|numeric',
            'ttl_hours' => 'nullable|integer|min:1|max:720',
        ]);

        $tenantId = $this->phase2TenantId();
        $customerId = (int) $validated['customer_id'];
        $customerExists = DB::table('contacts')
            ->where('tenant_id', $tenantId)
            ->where('id', $customerId)
            ->exists();
        if (! $customerExists) {
            abort(404);
        }

        $token = $service->issuePortalToken($tenantId, $customerId, (int) ($validated['ttl_hours'] ?? 48));

        return redirect()->route('erp.customer_portal')
            ->with('success', t('تم إصدار رابط بوابة العميل لمرة واحدة (صالح لمرة واحدة فقط).'))
            ->with('portal_link', route('erp.portal.view', $token));
    }

    public function storeMessageDelivery(Request $request, CustomerPortalService $service)
    {
        $validated = $request->validate([
            'channel' => 'required|in:email,whatsapp',
            'to_address' => 'required|string|max:190',
            'document_type' => 'required|string|max:40',
            'document_id' => 'required|numeric',
        ]);

        $service->logDelivery(
            $this->phase2TenantId(),
            $validated['channel'],
            $validated['to_address'],
            $validated['document_type'],
            (int) $validated['document_id']
        );

        return redirect()->route('erp.customer_portal')->with('success', t('تم تسجيل إرسال المستند إلى العميل.'));
    }

    /**
     * Public, token-scoped portal. The token is single use, so a second visit
     * with the same link shows the expired state instead of leaking data.
     */
    /** QA-107: GET shows a harmless interstitial; preview bots cannot burn the token. */
    public function customerPortalView(string $token, CustomerPortalService $service)
    {
        $valid = DB::table('portal_tokens')
            ->where('token_hash', hash('sha256', $token))
            ->whereNull('used_at')
            ->where('expires_at', '>', now())
            ->exists();

        return response()->view('erp.portal', [
            'expired' => ! $valid,
            'confirm' => $valid,
            'token' => $token,
        ]);
    }

    /** POST confirm consumes the single-use token and renders the statement. */
    public function customerPortalConfirm(string $token, CustomerPortalService $service)
    {
        $row = $service->consumePortalToken($token);

        if (! $row) {
            return response()->view('erp.portal', ['expired' => true]);
        }

        $customer = DB::table('contacts')
            ->where('tenant_id', $row->tenant_id)
            ->where('id', $row->customer_id)
            ->first();
        if (! $customer) {
            return response()->view('erp.portal', ['expired' => true]);
        }
        $invoices = DB::table('invoices')
            ->where('tenant_id', $row->tenant_id)
            ->where('contact_id', $row->customer_id)
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        $statement = \App\Services\Accounting\AgingAndCreditService::statementForContact((int) $row->tenant_id, $customer);
        $outstanding = (float) $statement['closing_balance'];
        $tenantRow = DB::table('tenants')->where('id', $row->tenant_id)->first();

        return response()->view('erp.portal', [
            'expired' => false,
            'customer' => $customer,
            'invoices' => $invoices,
            'outstanding' => $outstanding,
            'currency' => $tenantRow->currency ?? 'JOD',
            'expiresAt' => $row->expires_at,
        ]);
    }
}

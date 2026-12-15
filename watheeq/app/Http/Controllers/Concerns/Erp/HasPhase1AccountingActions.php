<?php

namespace App\Http\Controllers\Concerns\Erp;

use App\Services\Accounting\AccountingException;
use App\Services\Accounting\AmortisationService;
use App\Services\Accounting\BudgetService;
use App\Services\Accounting\ConsolidationService;
use App\Services\Accounting\RecurringJournalService;
use App\Services\Accounting\TaxClassificationService;
use App\Services\Accounting\WriteOffService;
use App\Support\ErrorSanitizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Phase 1 screens (FR-A1 … FR-A6). Every action is reached from a screen and
 * every action is permission-gated in routes/web.php.
 */
trait HasPhase1AccountingActions
{
    private function phase1TenantId(): int
    {
        return (int) $this->getTenant()->id;
    }

    private function phase1UserId(): int
    {
        return (int) (auth()->id() ?? session('active_user_id', 1));
    }

    // ---------------------------------------------------------------- FR-A1

    public function recurringJournals()
    {
        $tenantId = $this->phase1TenantId();

        $templates = DB::table('recurring_templates')
            ->where('tenant_id', $tenantId)
            ->orderByDesc('id')
            ->get();

        $runs = DB::table('recurring_runs as r')
            ->join('recurring_templates as t', 't.id', '=', 'r.template_id')
            ->where('t.tenant_id', $tenantId)
            ->orderByDesc('r.id')
            ->limit(50)
            ->select('r.*', 't.name as template_name')
            ->get();

        $accounts = DB::table('accounts')->where('tenant_id', $tenantId)->orderBy('code')->get();

        return view('erp.recurring', compact('templates', 'runs', 'accounts', 'tenantId'));
    }

    public function storeRecurringTemplate(Request $request, RecurringJournalService $service)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:150',
            'frequency' => 'required|in:daily,weekly,monthly,quarterly,annual',
            'interval' => 'nullable|integer|min:1',
            'start_date' => 'required|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
            'day_rule' => 'required|in:day_of_month,last_day,last_working_day',
            'auto_post' => 'nullable|boolean',
            'lines' => 'required|array|min:2',
            'lines.*.account_id' => 'required|numeric',
            'lines.*.side' => 'required|in:debit,credit',
            'lines.*.amount' => 'required|numeric|min:0',
        ]);

        try {
            $service->createTemplate($this->phase1TenantId(), $validated, array_map(static fn (array $line): array => [
                'account_id' => (int) $line['account_id'],
                'side' => $line['side'],
                'amount' => (float) $line['amount'],
                'description' => $line['description'] ?? null,
            ], $validated['lines']), $this->phase1UserId());

            return redirect()->route('erp.recurring')->with('success', t('تم حفظ قالب القيد الدوري بنجاح.'));
        } catch (AccountingException $e) {
            return back()->withInput()->withErrors(['error' => ErrorSanitizer::message($e)]);
        }
    }

    public function toggleRecurringTemplate(int $id)
    {
        $template = DB::table('recurring_templates')
            ->where('id', $id)
            ->where('tenant_id', $this->phase1TenantId())
            ->firstOrFail();

        DB::table('recurring_templates')->where('id', $id)->update([
            'paused_at' => $template->paused_at ? null : now(),
            'updated_at' => now(),
        ]);

        return redirect()->route('erp.recurring')->with('success', t('تم تحديث حالة القالب.'));
    }

    public function runRecurring(Request $request, RecurringJournalService $service)
    {
        $date = $request->validate(['date' => 'required|date'])['date'];

        try {
            $result = $service->runForDate($date, $this->phase1TenantId());

            return redirect()->route('erp.recurring')->with('success', t('تم تشغيل القيود الدورية: منشأ :created، مؤجل :queued، متجاوز :skipped.', $result));
        } catch (AccountingException $e) {
            return back()->withErrors(['error' => ErrorSanitizer::message($e)]);
        }
    }

    // ---------------------------------------------------------------- FR-A2

    public function amortisationSchedules()
    {
        $tenantId = $this->phase1TenantId();

        $schedules = DB::table('amortisation_schedules')
            ->where('tenant_id', $tenantId)
            ->orderByDesc('id')
            ->get();

        $selectedId = (int) request('schedule', $schedules->first()->id ?? 0);

        $rows = $selectedId
            ? DB::table('amortisation_rows')->where('schedule_id', $selectedId)->orderBy('post_date')->get()
            : collect();

        $accounts = DB::table('accounts')->where('tenant_id', $tenantId)->orderBy('code')->get();

        return view('erp.amortisation', compact('schedules', 'rows', 'accounts', 'selectedId'));
    }

    public function storeAmortisationSchedule(Request $request, AmortisationService $service)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:150',
            'account_id' => 'required|numeric',
            'offset_account_id' => 'required|numeric|different:account_id',
            'total_amount' => 'required|numeric|min:0.001',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'periods' => 'required|integer|min:1|max:120',
            'method' => 'required|in:straight_line,daily_prorated',
        ]);

        try {
            $service->createSchedule($this->phase1TenantId(), $validated);

            return redirect()->route('erp.amortisation')->with('success', t('تم إنشاء جدول الاستحقاق وتوزيع المبالغ بدقة ثلاثة أرقام عشرية.'));
        } catch (AccountingException $e) {
            return back()->withInput()->withErrors(['error' => ErrorSanitizer::message($e)]);
        }
    }

    public function postAmortisation(Request $request, AmortisationService $service)
    {
        $date = $request->validate(['date' => 'required|date'])['date'];

        try {
            $posted = $service->postDueRows($date, $this->phase1TenantId());
            $reversed = $service->reverseDueAccruals($date, $this->phase1TenantId());

            return redirect()->route('erp.amortisation')->with('success', t('تم ترحيل :posted قسط استحقاق وعكس :reversed قيد استحقاق.', ['posted' => $posted, 'reversed' => $reversed]));
        } catch (AccountingException $e) {
            return back()->withErrors(['error' => ErrorSanitizer::message($e)]);
        }
    }

    public function terminateAmortisation(Request $request, int $id, AmortisationService $service)
    {
        $validated = $request->validate([
            'date' => 'required|date',
            'reason' => 'required|string|min:3|max:255',
        ]);

        try {
            $service->terminate($id, $validated['date'], $validated['reason']);

            return redirect()->route('erp.amortisation')->with('success', t('تم إنهاء جدول الاستحقاق وترحيل الرصيد المتبقي.'));
        } catch (AccountingException $e) {
            return back()->withErrors(['error' => ErrorSanitizer::message($e)]);
        }
    }

    // ---------------------------------------------------------------- FR-A4

    public function budgets(BudgetService $service)
    {
        $tenantId = $this->phase1TenantId();

        $budgets = DB::table('budgets')->where('tenant_id', $tenantId)->orderByDesc('id')->get();
        $selectedId = (int) request('budget', $budgets->first()->id ?? 0);
        $variance = $selectedId ? $service->varianceReport($selectedId) : [];

        $accounts = DB::table('accounts')->where('tenant_id', $tenantId)->orderBy('code')->get();
        $accountNames = $accounts->pluck('name', 'id');

        return view('erp.budgets', compact('budgets', 'variance', 'accounts', 'accountNames', 'selectedId'));
    }

    public function storeBudget(Request $request, BudgetService $service)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:150',
            'fiscal_year_id' => 'nullable|numeric',
        ]);

        try {
            $service->createBudget($this->phase1TenantId(), $validated['name'], isset($validated['fiscal_year_id']) ? (int) $validated['fiscal_year_id'] : null);

            return redirect()->route('erp.budgets')->with('success', t('تم إنشاء الموازنة التقديرية.'));
        } catch (AccountingException $e) {
            return back()->withErrors(['error' => ErrorSanitizer::message($e)]);
        }
    }

    public function storeBudgetLine(Request $request, int $id, BudgetService $service)
    {
        $validated = $request->validate([
            'account_id' => 'required|numeric',
            'year' => 'required|integer|min:2000|max:2100',
            'annual_amount' => 'required|numeric|min:0',
        ]);

        $budget = DB::table('budgets')->where('id', $id)->where('tenant_id', $this->phase1TenantId())->firstOrFail();

        try {
            $service->setAnnualLine((int) $budget->id, (int) $validated['account_id'], (int) $validated['year'], (float) $validated['annual_amount']);

            return redirect()->route('erp.budgets', ['budget' => $budget->id])->with('success', t('تم توزيع المبلغ السنوي على اثني عشر شهراً.'));
        } catch (AccountingException $e) {
            return back()->withErrors(['error' => ErrorSanitizer::message($e)]);
        }
    }

    public function approveBudget(int $id, BudgetService $service)
    {
        $budget = DB::table('budgets')->where('id', $id)->where('tenant_id', $this->phase1TenantId())->firstOrFail();
        $service->approve((int) $budget->id, $this->phase1UserId());

        return redirect()->route('erp.budgets', ['budget' => $budget->id])->with('success', t('تم اعتماد الموازنة.'));
    }

    public function lockBudget(int $id, BudgetService $service)
    {
        $budget = DB::table('budgets')->where('id', $id)->where('tenant_id', $this->phase1TenantId())->firstOrFail();
        $service->lock((int) $budget->id);

        return redirect()->route('erp.budgets', ['budget' => $budget->id])->with('success', t('تم قفل الموازنة ومنع التعديل عليها.'));
    }

    // ---------------------------------------------------------------- FR-A5

    public function writeOffs()
    {
        $tenantId = $this->phase1TenantId();

        $writeOffs = DB::table('write_offs')->where('tenant_id', $tenantId)->orderByDesc('id')->get();
        $customers = DB::table('contacts')->where('tenant_id', $tenantId)->orderBy('name')->get();
        $invoices = DB::table('invoices')->where('tenant_id', $tenantId)->where('type', 'sale')->orderByDesc('id')->limit(200)->get();
        $accounts = DB::table('accounts')->where('tenant_id', $tenantId)->orderBy('code')->get();

        return view('erp.write_offs', compact('writeOffs', 'customers', 'invoices', 'accounts'));
    }

    public function storeWriteOff(Request $request, WriteOffService $service)
    {
        $validated = $request->validate([
            'customer_id' => 'required|numeric',
            'reason_code' => 'required|string|max:50',
            'note' => 'nullable|string|max:500',
            'invoice_id' => 'required|numeric',
            'amount' => 'required|numeric|min:0.001',
        ]);

        try {
            $service->createDraft($this->phase1TenantId(), (int) $validated['customer_id'], [[
                'invoice_id' => (int) $validated['invoice_id'],
                'amount' => (float) $validated['amount'],
            ]], $validated['reason_code'], $validated['note'] ?? null, $this->phase1UserId());

            return redirect()->route('erp.write_offs')->with('success', t('تم إنشاء مسودة الإعدام بانتظار اعتماد شخص آخر.'));
        } catch (AccountingException $e) {
            return back()->withInput()->withErrors(['error' => ErrorSanitizer::message($e)]);
        }
    }

    public function approveWriteOff(Request $request, int $id, WriteOffService $service)
    {
        $validated = $request->validate([
            'bad_debt_account_id' => 'required|numeric',
            'receivable_account_id' => 'required|numeric|different:bad_debt_account_id',
        ]);

        try {
            $service->approveAndPost($id, $this->phase1UserId(), (int) $validated['bad_debt_account_id'], (int) $validated['receivable_account_id']);

            return redirect()->route('erp.write_offs')->with('success', t('تم اعتماد الإعدام وترحيل قيد الدين المعدوم.'));
        } catch (AccountingException $e) {
            return back()->withErrors(['error' => ErrorSanitizer::message($e)]);
        }
    }

    // ---------------------------------------------------------------- FR-A3

    public function consolidation(ConsolidationService $service)
    {
        $tenantId = $this->phase1TenantId();

        $groups = DB::table('consolidation_groups')->where('tenant_id', $tenantId)->orderByDesc('id')->get();
        $members = DB::table('consolidation_members')->whereIn('group_id', $groups->pluck('id'))->get()->groupBy('group_id');
        $runs = DB::table('consolidation_runs')->whereIn('group_id', $groups->pluck('id'))->orderByDesc('id')->limit(50)->get();

        $selectedRunId = (int) request('run', $runs->first()->id ?? 0);
        $trialBalance = $selectedRunId ? $service->getTrialBalance($selectedRunId) : [];
        $statement = $selectedRunId ? $service->getStatement($selectedRunId) : [];
        $unmatched = [];

        if ($selectedRunId) {
            $run = DB::table('consolidation_runs')->where('id', $selectedRunId)->first();
            $unmatched = $run && $run->unmatched_ic_json ? (json_decode($run->unmatched_ic_json, true) ?: []) : [];
        }

        $companies = DB::table('companies')->where('tenant_id', $tenantId)->orderBy('name')->get();

        return view('erp.consolidation', compact('groups', 'members', 'runs', 'trialBalance', 'statement', 'unmatched', 'companies', 'selectedRunId'));
    }

    public function storeConsolidationGroup(Request $request, ConsolidationService $service)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:150',
            'parent_company_id' => 'required|numeric',
            'reporting_currency' => 'required|string|max:10',
        ]);

        try {
            $service->createGroup($this->phase1TenantId(), $validated['name'], (int) $validated['parent_company_id'], $validated['reporting_currency']);

            return redirect()->route('erp.consolidation')->with('success', t('تم إنشاء مجموعة التوحيد.'));
        } catch (AccountingException $e) {
            return back()->withErrors(['error' => ErrorSanitizer::message($e)]);
        }
    }

    public function storeConsolidationMember(Request $request, int $id, ConsolidationService $service)
    {
        $validated = $request->validate([
            'company_id' => 'required|numeric',
            'tenant_id' => 'required|numeric',
            'ownership_pct' => 'required|numeric|min:0|max:100',
            'method' => 'required|in:full,equity',
        ]);

        $group = DB::table('consolidation_groups')->where('id', $id)->where('tenant_id', $this->phase1TenantId())->firstOrFail();

        $service->addMember((int) $group->id, (int) $validated['company_id'], (float) $validated['ownership_pct'], $validated['method'], (int) $validated['tenant_id']);

        return redirect()->route('erp.consolidation')->with('success', t('تمت إضافة الشركة إلى مجموعة التوحيد.'));
    }

    public function runConsolidation(Request $request, int $id, ConsolidationService $service)
    {
        $validated = $request->validate(['period_key' => 'required|string|max:7']);

        $group = DB::table('consolidation_groups')->where('id', $id)->where('tenant_id', $this->phase1TenantId())->firstOrFail();

        try {
            $runId = $service->runConsolidation((int) $group->id, $validated['period_key'], [], [], $this->phase1UserId());

            return redirect()->route('erp.consolidation', ['run' => $runId])->with('success', t('تم تشغيل التوحيد واستبعاد الأرصدة بين الشركات.'));
        } catch (AccountingException $e) {
            return back()->withErrors(['error' => ErrorSanitizer::message($e)]);
        }
    }

    public function approveConsolidation(Request $request, int $id, ConsolidationService $service)
    {
        $service->approve($id, $this->phase1UserId());

        return redirect()->route('erp.consolidation', ['run' => $id])->with('success', t('تم اعتماد نتائج التوحيد.'));
    }

    // ---------------------------------------------------------------- FR-A6

    public function taxClassification()
    {
        $tenantId = $this->phase1TenantId();

        $codes = DB::table('tax_codes')->where('tenant_id', $tenantId)->orderBy('code')->get();
        $reasons = DB::table('tax_exemption_reasons')->orderBy('code')->get();

        return view('erp.tax_classification', compact('codes', 'reasons'));
    }

    public function storeTaxClassification(Request $request, int $id, TaxClassificationService $service)
    {
        $validated = $request->validate([
            'classification' => 'required|in:' . implode(',', TaxClassificationService::CLASSIFICATIONS),
        ]);

        $code = DB::table('tax_codes')->where('id', $id)->where('tenant_id', $this->phase1TenantId())->firstOrFail();

        DB::table('tax_codes')->where('id', $code->id)->update([
            'classification' => $validated['classification'],
            'requires_reason' => in_array($validated['classification'], ['zero_rated', 'exempt'], true),
            'updated_at' => now(),
        ]);

        return redirect()->route('erp.tax_classification')->with('success', t('تم تحديث تصنيف رمز الضريبة.'));
    }

    public function storeTaxExemptionReason(Request $request)
    {
        $validated = $request->validate([
            'code' => 'required|string|max:50|unique:tax_exemption_reasons,code',
            'name_ar' => 'required|string|max:150',
            'name_en' => 'required|string|max:150',
        ]);

        DB::table('tax_exemption_reasons')->insert($validated + [
            'tenant_id' => $this->phase1TenantId(),
            'active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return redirect()->route('erp.tax_classification')->with('success', t('تمت إضافة سبب الإعفاء الضريبي.'));
    }
}

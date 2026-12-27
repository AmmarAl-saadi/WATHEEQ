<?php

namespace App\Http\Controllers\Concerns\Erp;

use App\Services\Accounting\AccountingException;
use App\Services\Collections\CollectionsService;
use App\Services\Collections\DunningService;
use App\Services\Platform\ApiTokenService;
use App\Services\Platform\DocumentRegister;
use App\Services\Platform\InsightService;
use App\Services\Platform\ModuleSubscriptionService;
use App\Services\Platform\PerformanceProbe;
use App\Support\ErrorSanitizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phases 2 (FR-D1/D2) and 4 (FR-E1…E5, F1, F2, G1) screens.
 *
 * Every action is permission-gated in routes/web.php; volume is capped on each
 * list so a large tenant's worklist stays a page, not a download.
 */
trait HasPhase4Actions
{
    private function p4TenantId(): int
    {
        $tenant = $this->getTenant();
        if (! $tenant || empty($tenant->id)) {
            abort(403, t('تعذر تحديد المنشأة النشطة.'));
        }

        return (int) $tenant->id;
    }

    private function p4UserId(): int
    {
        return (int) (auth()->id() ?? session('active_user_id', 0));
    }

    private function isP4PlatformAdmin(): bool
    {
        $userId = $this->p4UserId();
        if ($userId <= 0) {
            return false;
        }
        $actor = DB::table('users')->where('id', $userId)->first();

        return ModuleSubscriptionService::isPlatformAdmin($actor);
    }

    private function sanitizeCsvCell(mixed $value): string
    {
        $str = (string) ($value ?? '');
        if ($str !== '' && preg_match('/^[=+\-@\t\r]/', $str) === 1) {
            return "'" . $str;
        }

        return $str;
    }

    // ------------------------------------------------------- FR-D1 / FR-D2

    public function collections(CollectionsService $collections, DunningService $dunning)
    {
        $tenantId = $this->p4TenantId();

        $collections->refresh($tenantId);
        $collections->breakExpiredPromises($tenantId);
        $dunning->seedDefaultLevels($tenantId);

        return view('erp.collections', [
            'cases' => $collections->cases($tenantId),
            'actions' => $collections->actions($tenantId),
            'summary' => $collections->summary($tenantId),
            'levels' => $dunning->levels($tenantId),
            'issues' => $dunning->issues($tenantId),
            'users' => DB::table('users')->where('tenant_id', $tenantId)->orderBy('name')->get(),
        ]);
    }

    public function refreshCollections(CollectionsService $collections, DunningService $dunning)
    {
        $tenantId = $this->p4TenantId();
        $cases = $collections->refresh($tenantId);
        $broken = $collections->breakExpiredPromises($tenantId);
        $dunning->seedDefaultLevels($tenantId);

        return redirect()->route('erp.collections')->with('success', t(
            'تم تحديث :cases ملف تحصيل و:broke وعداً منقضياً.',
            ['cases' => $cases, 'broke' => $broken]
        ));
    }

    public function assignCollection(Request $request, CollectionsService $collections)
    {
        $validated = $request->validate([
            'customer_id' => 'required|numeric',
            'owner_id' => 'nullable|numeric',
        ]);

        try {
            $collections->assign($this->p4TenantId(), (int) $validated['customer_id'],
                isset($validated['owner_id']) ? (int) $validated['owner_id'] : null);

            return redirect()->route('erp.collections')->with('success', t('تم إسناد ملف التحصيل إلى المسؤول المحدد.'));
        } catch (AccountingException $e) {
            return back()->withErrors(['error' => ErrorSanitizer::message($e)]);
        }
    }

    public function storeCollectionAction(Request $request, CollectionsService $collections)
    {
        $validated = $request->validate([
            'case_id' => 'required|numeric',
            'kind' => 'required|in:call,email,visit,note',
            'outcome' => 'nullable|string|max:40',
            'note' => 'nullable|string|max:1000',
            'promise_date' => 'nullable|date',
            'promise_amount' => 'nullable|numeric|min:0',
        ]);

        try {
            $collections->recordAction($this->p4TenantId(), (int) $validated['case_id'], $validated, $this->p4UserId());

            return redirect()->route('erp.collections')->with('success', t('تم تسجيل إجراء التحصيل على الملف.'));
        } catch (AccountingException $e) {
            return back()->withInput()->withErrors(['error' => ErrorSanitizer::message($e)]);
        }
    }

    public function storeDunningLevel(Request $request, DunningService $dunning)
    {
        $validated = $request->validate([
            'level' => 'required|integer|min:1|max:20',
            'days_overdue' => 'required|integer|min:1|max:365',
            'template_ar' => 'required|string|max:500',
            'template_en' => 'required|string|max:500',
        ]);

        $tenantId = $this->p4TenantId();

        DB::table('dunning_levels')->updateOrInsert(
            ['tenant_id' => $tenantId, 'level' => (int) $validated['level']],
            [
                'days_overdue' => (int) $validated['days_overdue'],
                'template_ar' => $validated['template_ar'],
                'template_en' => $validated['template_en'],
                'active' => true,
                'updated_at' => now(),
                'created_at' => now(),
            ]
        );

        return redirect()->route('erp.collections')->with('success', t('تم حفظ مستوى التنبيه.'));
    }

    public function runDunning(Request $request, DunningService $dunning)
    {
        $validated = $request->validate(['date' => 'nullable|date']);

        $tenantId = $this->p4TenantId();
        $dunning->seedDefaultLevels($tenantId);
        $result = $dunning->run($tenantId, $validated['date'] ?? null);

        return redirect()->route('erp.collections')->with('success', t(
            'تم إصدار :issued تنبيهاً، و:skipped عميلاً دون الحد الأول.',
            ['issued' => $result['issued'], 'skipped' => $result['skipped']]
        ));
    }

    // ------------------------------------------------------------- FR-E / G1

    public function platform(ApiTokenService $tokens, PerformanceProbe $probe)
    {
        $tenantId = $this->p4TenantId();
        $isPlatformAdmin = $this->isP4PlatformAdmin();
        $register = DocumentRegister::make();

        if ($isPlatformAdmin) {
            $drills = DB::table('system_drills')->orderByDesc('id')->limit(10)->get();
        } elseif (Schema::hasColumn('system_drills', 'tenant_id')) {
            $drills = DB::table('system_drills')->where('tenant_id', $tenantId)->orderByDesc('id')->limit(10)->get();
        } else {
            $drills = collect();
        }

        return view('erp.platform', [
            'tokens' => $tokens->tokens($tenantId),
            'drills' => $drills,
            'isPlatformAdmin' => $isPlatformAdmin,
            'samples' => $probe->latest($tenantId),
            'documents' => DocumentRegister::DOCUMENTS,
            'missing' => $register->missing(),
            'gates' => $register->gates(),
            'score' => $register->score(),
        ]);
    }

    public function storeApiToken(Request $request, ApiTokenService $tokens)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:120',
            'ttl_days' => 'nullable|integer|min:1|max:365',
            'abilities' => 'nullable|array',
            'abilities.*' => 'in:read,write',
        ]);

        $issued = $tokens->issue(
            $this->p4TenantId(),
            $validated['name'],
            $validated['abilities'] ?? ['read', 'write'],
            $this->p4UserId(),
            isset($validated['ttl_days']) ? (int) $validated['ttl_days'] : null
        );

        return redirect()->route('erp.platform')
            ->with('success', t('تم إصدار رمز واجهة برمجية. انسخه الآن؛ لن يظهر مرة أخرى.'))
            ->with('plain_token', $issued['token']);
    }

    public function revokeApiToken(int $id, ApiTokenService $tokens)
    {
        $revoked = $tokens->revoke($this->p4TenantId(), $id);

        return redirect()->route('erp.platform')->with(
            'success',
            $revoked ? t('تم إلغاء رمز الواجهة البرمجية.') : t('الرمز غير موجود أو ملغى مسبقاً.')
        );
    }

    public function runBackupDrill()
    {
        if (! $this->isP4PlatformAdmin()) {
            abort(403, t('تمرين النسخ والاستعادة مخصص لمدير المنصة الرئيسي فقط.'));
        }

        Artisan::call('system:backup-drill');

        return redirect()->route('erp.platform')
            ->with('success', t('تم تنفيذ تمرين النسخ والاستعادة وتسجيل زمن الاستعادة.'))
            ->with('drill_output', trim(Artisan::output()));
    }

    public function runPerformance(PerformanceProbe $probe)
    {
        $samples = $probe->run($this->p4TenantId());
        $over = count(array_filter($samples, fn ($s) => ! $s['within_budget']));

        return redirect()->route('erp.platform')->with(
            $over > 0 ? 'error' : 'success',
            t('تم قياس :count مساراً؛ :over منها تجاوز الميزانية.', ['count' => count($samples), 'over' => $over])
        );
    }

    // ------------------------------------------------------------- FR-F1 / F2

    public function insights(InsightService $insights)
    {
        $tenantId = $this->p4TenantId();

        return view('erp.insights', [
            'insights' => $insights->insights($tenantId),
            'series' => $insights->monthSeries($tenantId),
        ]);
    }

    /**
     * FR-F1 — the journal rows behind a variance figure, exportable unchanged as
     * CSV. The screen and the export read the same query, so they cannot diverge.
     */
    public function budgetDrilldown(Request $request)
    {
        $validated = $request->validate([
            'account_id' => 'nullable|numeric',
            'from' => 'nullable|date',
            'to' => 'nullable|date',
            'export' => 'nullable|in:csv',
        ]);

        $tenantId = $this->p4TenantId();
        $accountId = ! empty($validated['account_id'])
            ? (int) $validated['account_id']
            : (int) (DB::table('accounts')->where('tenant_id', $tenantId)->where('type', 'expense')->orderBy('code')->value('id')
                ?? DB::table('accounts')->where('tenant_id', $tenantId)->orderBy('code')->value('id')
                ?? 0);

        $query = DB::table('journal_entry_lines as l')
            ->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
            ->leftJoin('accounts as a', 'a.id', '=', 'l.account_id')
            ->where('e.tenant_id', $tenantId)
            ->where('l.account_id', $accountId)
            ->whereIn('e.status', ['posted', 'reversed']);

        if (! empty($validated['from'])) {
            $query->whereDate('e.date', '>=', $validated['from']);
        }
        if (! empty($validated['to'])) {
            $query->whereDate('e.date', '<=', $validated['to']);
        }

        $rows = $query->orderBy('e.date')->orderBy('e.id')
            ->get(['e.id', 'e.entry_no', 'e.date', 'e.narration', 'a.code as account_code', 'a.name as account_name', 'l.debit', 'l.credit']);

        if (($validated['export'] ?? null) === 'csv') {
            $handle = fopen('php://temp', 'r+');
            fputcsv($handle, ['entry_no', 'date', 'account_code', 'account_name', 'debit', 'credit', 'narration']);
            foreach ($rows as $row) {
                fputcsv($handle, [
                    $this->sanitizeCsvCell($row->entry_no),
                    $this->sanitizeCsvCell($row->date),
                    $this->sanitizeCsvCell($row->account_code),
                    $this->sanitizeCsvCell($row->account_name),
                    $this->sanitizeCsvCell($row->debit),
                    $this->sanitizeCsvCell($row->credit),
                    $this->sanitizeCsvCell($row->narration),
                ]);
            }
            rewind($handle);
            $csv = (string) stream_get_contents($handle);
            fclose($handle);

            return response($csv, 200, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="variance-drilldown-' . $accountId . '.csv"',
            ]);
        }

        $account = DB::table('accounts')->where('tenant_id', $tenantId)->where('id', $accountId)->first();

        return view('erp.report_drilldown', [
            'rows' => $rows,
            'account' => $account,
            'from' => $validated['from'] ?? null,
            'to' => $validated['to'] ?? null,
        ]);
    }
}

<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesTenant;
use App\Services\Accounting\AccountingException;
use App\Services\Accounting\YearEndCloseService;
use App\Support\ErrorSanitizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * §02-04 — fiscal periods, period close/reopen and year-end close.
 *
 * The `fiscal_periods` table existed with no caller; PeriodGuard now refuses a
 * posting whose date falls inside a closed period, and this screen is the only
 * supported way to open, close or reopen one.
 */
class FiscalCalendarController extends Controller
{
    use ResolvesTenant;

    public function index()
    {
        $tenant = $this->getTenant();
        $tenantId = $tenant ? (int) $tenant->id : 1;

        $years = DB::table('fiscal_years')
            ->where('tenant_id', $tenantId)
            ->orderByDesc('start_date')
            ->get();

        $periods = Schema::hasTable('fiscal_periods')
            ? DB::table('fiscal_periods')->where('tenant_id', $tenantId)->orderBy('start_date')->get()
            : collect();

        $summary = [];
        foreach ($years as $year) {
            $summary[$year->id] = $this->totalsForYear($tenantId, $year->start_date, $year->end_date);
        }

        return view('erp.settings.fiscal_calendar', compact('tenant', 'years', 'periods', 'summary'));
    }

    public function storePeriod(Request $request)
    {
        $tenant = $this->getTenant();
        $tenantId = $tenant ? (int) $tenant->id : 1;

        $validated = $request->validate([
            'fiscal_year_id' => 'required|integer',
            'name' => 'required|string|max:60',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
        ]);

        $year = DB::table('fiscal_years')
            ->where('id', (int) $validated['fiscal_year_id'])
            ->where('tenant_id', $tenantId)
            ->first();

        if (!$year) {
            return back()->with('error', t('السنة المالية المحددة لا تنتمي لهذه المنشأة.'));
        }

        $overlap = DB::table('fiscal_periods')
            ->where('tenant_id', $tenantId)
            ->where('start_date', '<=', $validated['end_date'])
            ->where('end_date', '>=', $validated['start_date'])
            ->exists();

        if ($overlap) {
            return back()->with('error', t('الفترة المتاحة تتداخل مع فترة محاسبية قائمة للمنشأة نفسها.'));
        }

        DB::table('fiscal_periods')->insert([
            'tenant_id' => $tenantId,
            'fiscal_year_id' => (int) $validated['fiscal_year_id'],
            'name' => $validated['name'],
            'start_date' => $validated['start_date'],
            'end_date' => $validated['end_date'],
            'status' => 'open',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return redirect()->route('erp.fiscal.index')->with('success', t('تم إنشاء الفترة المحاسبية بنجاح.'));
    }

    public function closePeriod(int $id)
    {
        return $this->setPeriodStatus($id, 'closed', t('تم إقفال الفترة المحاسبية. لن يُسمح بأي ترحيل داخلها.'));
    }

    public function reopenPeriod(int $id)
    {
        return $this->setPeriodStatus($id, 'open', t('تم إعادة فتح الفترة المحاسبية.'));
    }

    public function closeYear(int $id)
    {
        $tenant = $this->getTenant();
        $tenantId = $tenant ? (int) $tenant->id : 1;

        $year = DB::table('fiscal_years')
            ->where('id', $id)
            ->where('tenant_id', $tenantId)
            ->first();

        if (!$year) {
            return back()->with('error', t('السنة المالية غير موجودة لهذه المنشأة.'));
        }

        $totals = $this->totalsForYear($tenantId, $year->start_date, $year->end_date);

        try {
            $net = YearEndCloseService::closeYear($tenantId, (int) $year->id, $totals['revenue'], $totals['expense']);
        } catch (AccountingException $e) {
            return back()->with('error', ErrorSanitizer::message($e, 'fiscal.year.close'));
        }

        return redirect()->route('erp.fiscal.index')->with(
            'success',
            t('تم إقفال السنة المالية. صافي الربح المرحّل: :net د.أ', ['net' => number_format($net, 3)])
        );
    }

    /** @return array{revenue:float,expense:float,net:float} */
    private function totalsForYear(int $tenantId, string $start, string $end): array
    {
        $row = DB::table('journal_entry_lines as l')
            ->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
            ->join('accounts as a', 'a.id', '=', 'l.account_id')
            ->where('e.tenant_id', $tenantId)
            ->whereBetween('e.date', [$start, $end])
            ->whereIn('a.type', ['revenue', 'expense'])
            ->select('a.type', DB::raw('SUM(l.credit) as credit'), DB::raw('SUM(l.debit) as debit'))
            ->groupBy('a.type')
            ->get();

        $revenue = 0.0;
        $expense = 0.0;
        foreach ($row as $line) {
            if ($line->type === 'revenue') {
                $revenue = (float) $line->credit - (float) $line->debit;
            } else {
                $expense = (float) $line->debit - (float) $line->credit;
            }
        }

        return ['revenue' => $revenue, 'expense' => $expense, 'net' => $revenue - $expense];
    }

    private function setPeriodStatus(int $id, string $status, string $message)
    {
        $tenant = $this->getTenant();
        $tenantId = $tenant ? (int) $tenant->id : 1;

        $period = DB::table('fiscal_periods')->where('id', $id)->where('tenant_id', $tenantId)->first();
        if (!$period) {
            return back()->with('error', t('الفترة المحاسبية غير موجودة لهذه المنشأة.'));
        }

        DB::table('fiscal_periods')->where('id', $id)->where('tenant_id', $tenantId)->update([
            'status' => $status,
            'updated_at' => now(),
        ]);

        return redirect()->route('erp.fiscal.index')->with('success', $message);
    }
}

<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesTenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class BankingController extends Controller
{
    use ResolvesTenant;

    public function reconciliation(Request $request)
    {
        $tenant = $this->getTenant();
        $tenantId = $tenant ? $tenant->id : 1;

        $bankAccounts = DB::table('accounts')
            ->where('tenant_id', $tenantId)
            ->where('type', 'asset')
            ->where(function ($q) {
                $q->where('code', 'like', '102%')
                  ->orWhere('name', 'like', '%بنك%')
                  ->orWhere('name', 'like', '%Bank%');
            })
            ->get();

        if ($bankAccounts->isEmpty()) {
            $bankAccounts = DB::table('accounts')
                ->where('tenant_id', $tenantId)
                ->where('type', 'asset')
                ->get();
        }

        $selectedAccountId = (int) $request->get('account_id', $bankAccounts->first()->id ?? 1);
        $selectedAccount = DB::table('accounts')->where('tenant_id', $tenantId)->where('id', $selectedAccountId)->first();

        $reconciliations = DB::table('bank_reconciliations')
            ->where('tenant_id', $tenantId)
            ->where('account_id', $selectedAccountId)
            ->orderBy('statement_date', 'desc')
            ->limit(10)
            ->get();

        $unclearedCheques = DB::table('cheques')
            ->where('tenant_id', $tenantId)
            ->whereIn('status', ['received', 'issued', 'under_collection'])
            ->orderBy('due_date', 'asc')
            ->get();

        return view('erp.banking.reconciliation', compact(
            'tenant', 'bankAccounts', 'selectedAccount', 'reconciliations', 'unclearedCheques'
        ));
    }

    public function storeReconciliation(Request $request)
    {
        $tenant = $this->getTenant();
        $tenantId = $tenant ? $tenant->id : 1;

        $validated = $request->validate([
            'account_id' => 'required|integer',
            'statement_date' => 'required|date',
            'bank_statement_balance' => 'required|numeric',
            'notes' => 'nullable|string'
        ]);

        $account = DB::table('accounts')->where('tenant_id', $tenantId)->where('id', $validated['account_id'])->first();
        if (!$account) {
            return redirect()->back()->with('error', t('الحساب البنكي غير موجود'));
        }

        // Derive true ledger balance as of statement_date from posted + reversed journal lines
        $glRow = DB::table('journal_entry_lines as l')
            ->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
            ->where('e.tenant_id', $tenantId)
            ->whereIn('e.status', ['posted', 'reversed'])
            ->where('l.account_id', $account->id)
            ->where('e.date', '<=', $validated['statement_date'])
            ->selectRaw('COALESCE(SUM(l.debit - l.credit), 0) as net')
            ->first();
        $bookBalance = round((float) ($glRow->net ?? 0), 3);
        $statementBalance = (float) $validated['bank_statement_balance'];
        $diff = $statementBalance - $bookBalance;
        $status = abs($diff) < 0.001 ? 'balanced' : 'pending';

        DB::table('bank_reconciliations')->insert([
            'tenant_id' => $tenantId,
            'account_id' => $account->id,
            'statement_date' => $validated['statement_date'],
            'bank_statement_balance' => $statementBalance,
            'book_balance' => $bookBalance,
            'difference' => $diff,
            'status' => $status,
            'notes' => $validated['notes'] ?? null,
            'created_at' => now(),
            'updated_at' => now()
        ]);

        return redirect()->route('erp.banking.reconciliation', ['account_id' => $account->id])
            ->with('success', t('تم حفظ مذكرة التسوية والمطابقة البنكية بنجاح!'));
    }
}

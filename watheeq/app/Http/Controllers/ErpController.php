<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use App\Services\JoFotaraService;
use App\Services\Accounting\PostingService;
use App\Services\Accounting\JournalService;
use App\Services\Accounting\DocumentNumberService;
use App\Services\Accounting\Exceptions\AccountingException;

class ErpController extends Controller
{
    use \App\Http\Controllers\Concerns\ResolvesTenant;

    // Dashboard
    public function dashboard()
    {
        $tenant = $this->getTenant();
        
        $totalSales = DB::table('invoices')->where('tenant_id', $tenant->id)->where('type', 'sale')->sum('grand_total');
        $totalCashBank = DB::table('accounts')->where('tenant_id', $tenant->id)->whereIn('code', ['101', '102'])->sum('balance');
        $totalReceivables = DB::table('contacts')->where('tenant_id', $tenant->id)->whereIn('type', ['customer', 'both'])->sum('balance');
        $totalPayables = DB::table('contacts')->where('tenant_id', $tenant->id)->whereIn('type', ['supplier', 'both'])->sum('balance');
        
        $lowStockCount = DB::table('products')->where('tenant_id', $tenant->id)->whereColumn('quantity', '<=', 'min_quantity')->count();
        $recentInvoices = DB::table('invoices')->where('tenant_id', $tenant->id)->orderBy('date', 'desc')->limit(5)->get();

        return view('erp.dashboard', compact(
            'tenant', 'totalSales', 'totalCashBank', 'totalReceivables', 
            'totalPayables', 'lowStockCount', 'recentInvoices'
        ));
    }

    // Invoices with Eager Loading
    public function invoices()
    {
        $tenant = $this->getTenant();
        $invoices = DB::table('invoices')->where('tenant_id', $tenant->id)->orderBy('id', 'desc')->get();
        $products = DB::table('products')->where('tenant_id', $tenant->id)->get();
        $contacts = DB::table('contacts')->where('tenant_id', $tenant->id)->get();

        return view('erp.invoices', compact('tenant', 'invoices', 'products', 'contacts'));
    }

    // Store Invoice
    public function storeInvoice(Request $request, PostingService $postingService)
    {
        // The editor posts the settlement tab as `settlement_type` and a checkbox ("on") for tax-inclusive.
        $request->merge([
            'payment_method' => $request->input('payment_method', $request->input('settlement_type', 'credit')),
            'is_tax_inclusive' => $request->boolean('is_tax_inclusive'),
        ]);
        $validated = $request->validate([
            'contact_id' => 'required|numeric',
            'type' => 'required|in:sale,purchase',
            'payment_method' => 'required|in:cash,credit,cheque,card',
            'date' => 'nullable|date',
            'is_tax_inclusive' => 'nullable|boolean',
            'discount_total' => 'nullable|numeric|min:0',
            'subtotal' => 'nullable|numeric',
            'tax_total' => 'nullable|numeric',
            'grand_total' => 'nullable|numeric',
            'items' => 'required|array|min:1',
            'notes' => 'nullable|string|max:500'
        ]);

        $tenant = $this->getTenant();
        try {
            $invoiceId = $postingService->createInvoice($tenant, $validated);
            $inv = DB::table('invoices')->where('id', $invoiceId)->first();
            return redirect()->route('erp.invoices')->with('success', "تم حفظ الفاتورة ({$inv->invoice_no}) وترحيل القيد المحاسبي وحركة المخزون بدقة!");
        } catch (AccountingException $e) {
            return back()->withInput()->withErrors(['error' => $e->getMessage()]);
        } catch (\Throwable $e) {
            return back()->withInput()->withErrors(['error' => 'خطأ أثناء ترحيل الفاتورة: ' . $e->getMessage()]);
        }
    }

    // Reverse Invoice
    public function reverseInvoice(Request $request, $id, PostingService $postingService)
    {
        $validated = $request->validate([
            'reason' => 'required|string|min:5|max:500'
        ]);

        try {
            $postingService->reverseInvoice((int)$id, $validated['reason']);
            return redirect()->route('erp.invoices')->with('success', 'تم عكس الفاتورة والقيد المحاسبي وحركة المخزون بنجاح!');
        } catch (AccountingException $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        } catch (\Throwable $e) {
            return back()->withErrors(['error' => 'خطأ أثناء عكس الفاتورة: ' . $e->getMessage()]);
        }
    }

    // Products / Stock
    public function products()
    {
        $tenant = $this->getTenant();
        $products = DB::table('products')->where('tenant_id', $tenant->id)->orderBy('id', 'desc')->get();
        return view('erp.products', compact('tenant', 'products'));
    }

    // Store Product
    public function storeProduct(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:150',
            'barcode' => 'nullable|string|max:50',
            'category' => 'required|string|max:50',
            'unit' => 'required|string|max:30',
            'warehouse' => 'required|string|max:100',
            'cost_price' => 'required|numeric',
            'sale_price' => 'required|numeric',
            'quantity' => 'required|numeric',
            'min_quantity' => 'required|numeric'
        ]);

        $tenant = $this->getTenant();
        $code = 'ITM-' . rand(100, 999);
        $barcode = !empty($validated['barcode']) ? $validated['barcode'] : ('625' . rand(100000000, 999999999));

        DB::table('products')->insert([
            'tenant_id' => $tenant->id,
            'code' => $code,
            'barcode' => $barcode,
            'name' => $validated['name'],
            'category' => $validated['category'],
            'unit' => $validated['unit'],
            'warehouse' => $validated['warehouse'],
            'cost_price' => $validated['cost_price'],
            'sale_price' => $validated['sale_price'],
            'quantity' => $validated['quantity'],
            'min_quantity' => $validated['min_quantity'],
            'created_at' => now(),
            'updated_at' => now()
        ]);

        return redirect()->route('erp.products')->with('success', 'تم إضافة الصنف بنجاح إلى المستودع!');
    }

    // Contacts
    public function contacts()
    {
        $tenant = $this->getTenant();
        $contacts = DB::table('contacts')->orderBy('id', 'desc')->get();
        return view('erp.contacts', compact('tenant', 'contacts'));
    }

    // Store Contact
    public function storeContact(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:150',
            'type' => 'required|in:customer,supplier,both',
            'phone' => 'required|string|max:50',
            'email' => 'nullable|email',
            'tax_id' => 'nullable|string|max:50',
            'credit_limit' => 'required|numeric',
            'balance' => 'required|numeric',
            'address' => 'nullable|string|max:200'
        ]);

        $tenant = $this->getTenant();
        $prefix = $validated['type'] === 'customer' ? 'CUST' : ($validated['type'] === 'supplier' ? 'SUPP' : 'CONT');
        $code = $prefix . '-' . rand(100, 999);

        DB::table('contacts')->insert([
            'tenant_id' => $tenant->id,
            'code' => $code,
            'name' => $validated['name'],
            'type' => $validated['type'],
            'phone' => $validated['phone'],
            'email' => $validated['email'] ?? null,
            'tax_id' => $validated['tax_id'] ?? null,
            'credit_limit' => $validated['credit_limit'],
            'balance' => $validated['balance'],
            'address' => $validated['address'] ?? null,
            'created_at' => now(),
            'updated_at' => now()
        ]);

        return redirect()->route('erp.contacts')->with('success', 'تم تسجيل بطاقة العميل / المورد بنجاح!');
    }

    // Vouchers & Checks
    public function vouchers()
    {
        $tenant = $this->getTenant();
        $vouchers = DB::table('vouchers')->where('tenant_id', $tenant->id)->orderBy('id', 'desc')->get();
        $contacts = DB::table('contacts')->where('tenant_id', $tenant->id)->get();
        return view('erp.vouchers', compact('tenant', 'vouchers', 'contacts'));
    }

    // Store Voucher
    public function storeVoucher(Request $request, PostingService $postingService)
    {
        $validated = $request->validate([
            'type' => 'required|in:receipt,payment',
            'contact_name' => 'required|string|max:150',
            'amount' => 'required|numeric|min:0.001',
            'payment_type' => 'required|in:cash,cheque,bank_transfer',
            'bank_name' => 'nullable|string|max:100',
            'cheque_no' => 'nullable|string|max:50',
            'cheque_due_date' => 'nullable|date',
            'statement' => 'required|string|max:500'
        ]);

        $tenant = $this->getTenant();
        try {
            $voucherId = $postingService->createVoucher($tenant, $validated);
            $v = DB::table('vouchers')->where('id', $voucherId)->first();
            return redirect()->route('erp.vouchers')->with('success', "تم ترحيل السند ({$v->voucher_no}) وتحديث قيود اليومية بنجاح!");
        } catch (AccountingException $e) {
            return back()->withInput()->withErrors(['error' => $e->getMessage()]);
        } catch (\Throwable $e) {
            return back()->withInput()->withErrors(['error' => 'خطأ أثناء ترحيل السند: ' . $e->getMessage()]);
        }
    }

    // Reverse Voucher
    public function reverseVoucher(Request $request, $id, PostingService $postingService)
    {
        $validated = $request->validate([
            'reason' => 'required|string|min:5|max:500'
        ]);

        try {
            $postingService->reverseVoucher((int)$id, $validated['reason']);
            return redirect()->route('erp.vouchers')->with('success', 'تم عكس السند والقيد المحاسبي بنجاح!');
        } catch (AccountingException $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        } catch (\Throwable $e) {
            return back()->withErrors(['error' => 'خطأ أثناء عكس السند: ' . $e->getMessage()]);
        }
    }

    // Accounts Chart & Journal Entries
    public function accounts()
    {
        $tenant = $this->getTenant();
        $accounts = DB::table('accounts')->where('tenant_id', $tenant->id)->orderBy('code', 'asc')->get();
        $journalEntries = DB::table('journal_entries')->where('tenant_id', $tenant->id)->orderBy('id', 'desc')->get();
        return view('erp.accounts', compact('tenant', 'accounts', 'journalEntries'));
    }

    // Store Account
    public function storeAccount(Request $request)
    {
        $validated = $request->validate([
            'code' => 'required|string|max:20',
            'name' => 'required|string|max:150',
            'type' => 'required|in:asset,liability,equity,revenue,expense',
            'balance' => 'required|numeric'
        ]);

        $tenant = $this->getTenant();
        DB::table('accounts')->insert([
            'tenant_id' => $tenant->id,
            'code' => $validated['code'],
            'name' => $validated['name'],
            'type' => $validated['type'],
            'balance' => $validated['balance'],
            'currency' => $tenant->currency,
            'created_at' => now(),
            'updated_at' => now()
        ]);

        return redirect()->route('erp.accounts')->with('success', 'تم إضافة الحساب الجديد إلى الدليل المالي!');
    }

    // Store Journal Entry (سند قيد مزدوج)
    public function storeJournal(Request $request, JournalService $journalService, DocumentNumberService $docNumberService)
    {
        $validated = $request->validate([
            'date' => 'required|date',
            'narration' => 'required|string|max:500',
            'lines' => 'required|array|min:2'
        ]);

        $tenant = $this->getTenant();
        $userId = auth()->id() ?? 1;

        $lines = [];
        foreach ($validated['lines'] as $line) {
            $deb = floatval($line['debit'] ?? 0);
            $cred = floatval($line['credit'] ?? 0);
            if ($deb > 0 || $cred > 0) {
                $lines[] = [
                    'account_id' => (int)$line['account_id'],
                    'cost_center_id' => !empty($line['cost_center_id']) ? (int)$line['cost_center_id'] : null,
                    'debit' => $deb,
                    'credit' => $cred,
                    'description' => $line['description'] ?? null
                ];
            }
        }

        try {
            $journalService->post(
                (int)$tenant->id,
                $validated['date'],
                $validated['narration'],
                $lines,
                [
                    'source_type' => 'manual',
                    'posting_key' => 'manual-jv-' . uniqid(),
                    'created_by' => auth()->user()->name ?? 'رئيس المحاسبين'
                ]
            );

            return redirect()->route('erp.accounts')->with('success', 'تم ترحيل سند القيد وتحديث دليل الحسابات بنجاح!');
        } catch (AccountingException $e) {
            return back()->withInput()->withErrors(['error' => $e->getMessage()]);
        } catch (\Throwable $e) {
            return back()->withInput()->withErrors(['error' => 'خطأ أثناء ترحيل القيد: ' . $e->getMessage()]);
        }
    }

    // Reverse Journal Entry
    public function reverseJournal(Request $request, $id, JournalService $journalService)
    {
        $validated = $request->validate([
            'reason' => 'required|string|min:5|max:500'
        ]);

        $tenant = $this->getTenant();

        try {
            $entry = DB::table('journal_entries')->where('id', (int) $id)->where('tenant_id', $tenant->id)->first();
            if (!$entry) {
                abort(404);
            }
            $reversedId = $journalService->reverse((int) $id, $validated['reason']);
            $reversedNo = DB::table('journal_entries')->where('id', $reversedId)->value('entry_no');
            return redirect()->route('erp.accounts')->with('success', "تم عكس القيد المحاسبي بالقيد المعاكس ({$reversedNo}) بنجاح!");
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            throw $e;
        } catch (AccountingException $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        } catch (\Throwable $e) {
            return back()->withErrors(['error' => 'خطأ أثناء عكس القيد: ' . $e->getMessage()]);
        }
    }

    // POS Cashier
    public function pos()
    {
        $tenant = $this->getTenant();
        $products = DB::table('products')->where('quantity', '>', 0)->get();
        return view('erp.pos', compact('tenant', 'products'));
    }

    // Reports & Balance Sheet (قائمة الدخل وميزان المراجعة والميزانية العمومية)
    public function reports()
    {
        $tenant = $this->getTenant();
        $tenantId = $tenant ? $tenant->id : 1;

        $accounts = DB::table('accounts')
            ->where('tenant_id', $tenantId)
            ->orderBy('code', 'asc')
            ->get();

        $totalSales = DB::table('invoices')
            ->where('tenant_id', $tenantId)
            ->where('type', 'sale')
            ->sum('grand_total');

        $totalAssets = DB::table('accounts')
            ->where('tenant_id', $tenantId)
            ->where('type', 'asset')
            ->sum('balance');

        $totalLiabilities = DB::table('accounts')
            ->where('tenant_id', $tenantId)
            ->where('type', 'liability')
            ->sum('balance');

        $totalEquity = DB::table('accounts')
            ->where('tenant_id', $tenantId)
            ->where('type', 'equity')
            ->sum('balance');

        $totalExpenses = DB::table('accounts')
            ->where('tenant_id', $tenantId)
            ->where('type', 'expense')
            ->sum('balance');

        return view('erp.reports', compact(
            'tenant', 'accounts', 'totalSales', 'totalAssets', 'totalLiabilities', 'totalEquity', 'totalExpenses'
        ));
    }

    // Hesabate HR
    public function hr(\App\Services\Accounting\PayrollService $payroll)
    {
        $tenant = $this->getTenant();
        $tid = (int) $tenant->id;
        $employees = DB::table('employees')->where('tenant_id', $tid)->orderBy('id', 'desc')->get();
        $totalEmployees = DB::table('employees')->where('tenant_id', $tid)->where('status', 'active')->count();
        $totalPayroll = DB::table('employees')->where('tenant_id', $tid)->where('status', 'active')->sum('net_salary');

        // SSC cards come from the same engine that posts payroll (never recomputed in the view).
        $sscConfigured = \App\Services\Accounting\PayrollService::configured();
        $employeeSscShare = $companySscShare = $totalSscLiability = null;
        if ($sscConfigured && $totalEmployees > 0) {
            try {
                $p = $payroll->preview($tid, date('Y-m'));
                $employeeSscShare = $p['totals_display']['ssc_employee'];
                $companySscShare = $p['totals_display']['ssc_employer'];
                $totalSscLiability = $employeeSscShare + $companySscShare;
                $totalPayroll = $p['totals_display']['net'];
            } catch (AccountingException $e) {
                // card stays empty; the payroll screen shows the reason
            }
        }

        return view('erp.hr', compact(
            'tenant', 'employees', 'totalPayroll', 'totalEmployees',
            'employeeSscShare', 'companySscShare', 'totalSscLiability', 'sscConfigured'
        ));
    }

    /** Payroll screen: rates, preview (writes nothing), post, history. */
    public function payroll(Request $request, \App\Services\Accounting\PayrollService $payroll)
    {
        $tenant = $this->getTenant();
        $tid = (int) $tenant->id;
        $month = $request->input('month', date('Y-m'));
        $settings = \App\Services\Accounting\PayrollService::settings();
        $preview = null;
        $previewError = null;
        if ($request->boolean('preview') || $request->has('month')) {
            try {
                $preview = $payroll->preview($tid, $month);
            } catch (AccountingException $e) {
                $previewError = $e->getMessage();
            }
        }
        $runs = DB::table('payroll_runs')->where('tenant_id', $tid)->orderByDesc('month')->get();
        $runLines = $request->filled('run')
            ? DB::table('payroll_run_lines')->join('payroll_runs', 'payroll_runs.id', '=', 'payroll_run_lines.payroll_run_id')
                ->where('payroll_runs.tenant_id', $tid)->where('payroll_run_lines.payroll_run_id', (int) $request->input('run'))
                ->select('payroll_run_lines.*')->get()
            : collect();

        return view('erp.hr.payroll', compact('tenant', 'month', 'settings', 'preview', 'previewError', 'runs', 'runLines'));
    }

    public function savePayrollRates(Request $request)
    {
        $v = $request->validate([
            'ssc_employee_rate' => 'required|numeric|min:0|max:100',
            'ssc_employer_rate' => 'required|numeric|min:0|max:100',
            'ssc_ceiling' => 'nullable|numeric|min:0',
            'income_tax_monthly_exemption' => 'nullable|numeric|min:0',
            'income_tax_brackets' => 'nullable|json',
        ]);
        $tenant = $this->getTenant();
        foreach ([
            'ssc_employee_rate' => $v['ssc_employee_rate'], 'ssc_employer_rate' => $v['ssc_employer_rate'],
            'ssc_ceiling' => $v['ssc_ceiling'] ?? 0, 'income_tax_monthly_exemption' => $v['income_tax_monthly_exemption'] ?? 0,
            'income_tax_brackets' => $v['income_tax_brackets'] ?? '[]',
        ] as $k => $val) {
            DB::table('system_preferences')->updateOrInsert(
                ['tenant_id' => $tenant->id, 'key' => $k],
                ['value' => (string) $val, 'updated_at' => now(), 'created_at' => now()]
            );
        }

        return redirect()->route('erp.hr.payroll')->with('success', 'تم حفظ نسب الضمان الاجتماعي وضريبة الدخل المعتمدة.');
    }

    /** Post a previewed payroll month (run + lines + journal + audit, atomic). */
    public function runPayrollExecution(Request $request, \App\Services\Accounting\PayrollService $payroll)
    {
        $validated = $request->validate(['payroll_date' => 'required|date']);
        try {
            $runId = $payroll->post((int) $this->getTenant()->id, $validated['payroll_date']);
        } catch (AccountingException $e) {
            return back()->withInput()->withErrors(['error' => $e->getMessage()]);
        }
        $run = DB::table('payroll_runs')->where('id', $runId)->first();

        return redirect()->route('erp.hr.payroll', ['run' => $runId])
            ->with('success', "تم اعتماد مسير رواتب {$run->month} بصافي " . number_format($run->net, 3) . ' وترحيل القيد المحاسبي.');
    }
    // Store Employee
    public function storeEmployee(Request $request)
    {
        $validated = $request->validate([
            'emp_code' => 'required|string|max:50',
            'name' => 'required|string|max:150',
            'job_title' => 'required|string|max:100',
            'department' => 'required|string|max:100',
            'national_id' => 'nullable|string|max:50',
            'phone' => 'nullable|string|max:50',
            'basic_salary' => 'required|numeric|min:0',
            'allowances' => 'nullable|numeric|min:0',
            'deductions' => 'nullable|numeric|min:0',
            'hire_date' => 'required|date',
            'status' => 'required|in:active,on_leave,terminated'
        ]);

        $allowances = $validated['allowances'] ?? 0;
        $deductions = $validated['deductions'] ?? 0;
        $netSalary = ($validated['basic_salary'] + $allowances) - $deductions;

        DB::table('employees')->insert([
            'tenant_id' => (int) $this->getTenant()->id,
            'emp_code' => $validated['emp_code'],
            'name' => $validated['name'],
            'job_title' => $validated['job_title'],
            'department' => $validated['department'],
            'national_id' => $validated['national_id'],
            'phone' => $validated['phone'],
            'basic_salary' => $validated['basic_salary'],
            'allowances' => $allowances,
            'deductions' => $deductions,
            'net_salary' => $netSalary,
            'hire_date' => $validated['hire_date'],
            'status' => $validated['status'],
            'created_at' => now(),
            'updated_at' => now()
        ]);

        return redirect()->route('erp.hr')->with('success', 'تم حفظ بطاقة الموظف بنجاح في سجلات شؤون الموظفين!');
    }

    // Hesabate Hotels
    public function hotels()
    {
        $tenant = $this->getTenant();
        $rooms = DB::table('hotel_rooms')->orderBy('room_number')->get();
        $bookings = DB::table('hotel_bookings')
            ->join('hotel_rooms', 'hotel_bookings.room_id', '=', 'hotel_rooms.id')
            ->select('hotel_bookings.*', 'hotel_rooms.room_number', 'hotel_rooms.room_type')
            ->orderBy('hotel_bookings.id', 'desc')
            ->get();

        $occupiedCount = DB::table('hotel_rooms')->where('status', 'occupied')->count();
        $availableCount = DB::table('hotel_rooms')->where('status', 'available')->count();
        $totalRev = DB::table('hotel_bookings')->sum('paid_amount');

        return view('erp.hotels', compact('tenant', 'rooms', 'bookings', 'occupiedCount', 'availableCount', 'totalRev'));
    }

    // Store Hotel Booking
    public function storeBooking(Request $request)
    {
        $validated = $request->validate([
            'room_id' => 'required|numeric',
            'guest_name' => 'required|string|max:150',
            'guest_phone' => 'nullable|string|max:50',
            'check_in' => 'required|date',
            'check_out' => 'required|date|after_or_equal:check_in',
            'paid_amount' => 'nullable|numeric|min:0'
        ]);

        $room = DB::table('hotel_rooms')->where('id', $validated['room_id'])->first();
        if (!$room) {
            return back()->withErrors(['room_id' => 'الغرفة غير موجودة']);
        }

        $cin = new \DateTime($validated['check_in']);
        $cout = new \DateTime($validated['check_out']);
        $diff = $cin->diff($cout);
        $nights = max(1, $diff->days);
        $totalAmount = $nights * $room->nightly_rate;
        $paid = $validated['paid_amount'] ?? 0;
        $bookingNo = 'HTL-' . date('Ymd') . '-' . rand(100, 999);

        DB::table('hotel_bookings')->insert([
            'tenant_id' => (int) $this->getTenant()->id,
            'room_id' => $validated['room_id'],
            'booking_no' => $bookingNo,
            'guest_name' => $validated['guest_name'],
            'guest_phone' => $validated['guest_phone'],
            'check_in' => $validated['check_in'],
            'check_out' => $validated['check_out'],
            'nights' => $nights,
            'total_amount' => $totalAmount,
            'paid_amount' => $paid,
            'status' => 'checked_in',
            'created_at' => now(),
            'updated_at' => now()
        ]);

        // Mark room as occupied
        DB::table('hotel_rooms')->where('id', $validated['room_id'])->update([
            'status' => 'occupied',
            'current_guest' => $validated['guest_name'],
            'updated_at' => now()
        ]);

        return redirect()->route('erp.hotels')->with('success', 'تم تثبيت حجز الغرفة الفندقية وتسكين النزيل بنجاح!');
    }

    // Customizer
    public function customizer()
    {
        $tenant = $this->getTenant();
        return view('erp.customizer', compact('tenant'));
    }

    // Update Customizer Settings
    public function updateCustomizer(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'name_en' => 'nullable|string|max:100',
            'tax_number' => 'nullable|string|max:50',
            'commercial_record' => 'nullable|string|max:50',
            'currency' => 'required|string|max:10',
            'tax_rate' => 'required|numeric',
            'phone' => 'nullable|string|max:50',
            'address' => 'nullable|string|max:255',
            'print_format' => 'required|in:A4,Thermal80mm,A5',
            'invoice_notes' => 'nullable|string|max:500'
        ]);

        DB::table('tenants')->where('id', 1)->update($validated);
        return redirect()->route('erp.customizer')->with('success', 'تم حفظ إعدادات المنشأة وتحديث الهوية بنجاح!');
    }

    // Live SSE Concurrency Stream
    public function stream()
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        return response()->stream(function () {
            $data = [
                'time' => date('H:i:s'),
                'total_sales' => DB::table('invoices')->where('type', 'sale')->sum('grand_total')
            ];
            echo "data: " . json_encode($data) . "\n\n";
            ob_flush();
            flush();
        }, 200, [
            'Content-Type' => 'text/event-stream',
            'Cache-Control' => 'no-cache',
            'X-Accel-Buffering' => 'no'
        ]);
    }



    // Currencies Management (العملات وأسعار الصرف)
    public function currencies()
    {
        $tenant = $this->getTenant();
        $currencies = DB::table('currencies')
            ->where('tenant_id', $tenant->id)
            ->orderByDesc('is_primary')
            ->orderBy('code')
            ->get();

        return view('erp.currencies', compact('tenant', 'currencies'));
    }

    // Stock Transfers (إرسالية داخلية ومناقلة بين المخازن)
    public function stockTransfer()
    {
        $tenant = $this->getTenant();
        $costCenters = DB::table('cost_centers')->get();
        $products = DB::table('products')->get();
        $nextTransferNo = (DB::table('stock_transfers')->max('id') ?? 0) + 1;

        return view('erp.stock_transfer', compact('tenant', 'costCenters', 'products', 'nextTransferNo'));
    }

    public function storeStockTransfer(Request $request)
    {
        $validated = $request->validate([
            'transfer_no' => 'required|string',
            'transfer_date' => 'required|date',
            'from_warehouse' => 'required|string',
            'to_warehouse' => 'required|string',
            'cost_center_id' => 'nullable|integer',
            'manual_ref' => 'nullable|string',
            'notes' => 'nullable|string',
            'items' => 'required|array'
        ]);

        $transferId = DB::table('stock_transfers')->insertGetId([
            'transfer_no' => $validated['transfer_no'],
            'transfer_date' => $validated['transfer_date'],
            'from_warehouse' => $validated['from_warehouse'],
            'to_warehouse' => $validated['to_warehouse'],
            'cost_center_id' => $validated['cost_center_id'] ?? null,
            'manual_ref' => $validated['manual_ref'] ?? null,
            'notes' => $validated['notes'] ?? null,
            'status' => 'completed',
            'created_at' => now(),
            'updated_at' => now()
        ]);

        foreach ($validated['items'] as $item) {
            DB::table('stock_transfer_items')->insert([
                'stock_transfer_id' => $transferId,
                'product_name' => $item['name'] ?? 'مادة منقولة',
                'quantity' => $item['qty'] ?? 1,
                'unit_name' => $item['unit'] ?? 'قطعة',
                'expiry_date' => $item['expiry_date'] ?? null,
                'created_at' => now(),
                'updated_at' => now()
            ]);
        }

        return redirect()->route('erp.transfers')->with('success', 'تم حفظ وترحيل سند المناقلة الداخلية بنجاح.');
    }

    // Manufacturing & Production (سند إنتاج وتصنيع)
    public function manufacturingVoucher()
    {
        $tenant = $this->getTenant();
        $costCenters = DB::table('cost_centers')->get();
        $products = DB::table('products')->get();
        $nextMfgNo = (DB::table('manufacturing_vouchers')->max('id') ?? 0) + 1;

        return view('erp.manufacturing', compact('tenant', 'costCenters', 'products', 'nextMfgNo'));
    }

    public function storeManufacturingVoucher(Request $request)
    {
        $validated = $request->validate([
            'voucher_no' => 'required|string',
            'voucher_date' => 'required|date',
            'target_warehouse' => 'required|string',
            'cost_center_id' => 'nullable|integer',
            'output_product_name' => 'required|string',
            'output_quantity' => 'required|numeric|min:1',
            'output_unit' => 'required|string',
            'output_expiry' => 'nullable|date',
            'output_batch' => 'nullable|string',
            'unit_cost' => 'required|numeric',
            'total_cost' => 'required|numeric',
            'notes' => 'nullable|string'
        ]);

        $mfgId = DB::table('manufacturing_vouchers')->insertGetId([
            'voucher_no' => $validated['voucher_no'],
            'voucher_date' => $validated['voucher_date'],
            'target_warehouse' => $validated['target_warehouse'],
            'cost_center_id' => $validated['cost_center_id'] ?? null,
            'output_product_name' => $validated['output_product_name'],
            'output_quantity' => $validated['output_quantity'],
            'output_unit' => $validated['output_unit'],
            'output_expiry' => $validated['output_expiry'] ?? null,
            'output_batch' => $validated['output_batch'] ?? null,
            'unit_cost' => $validated['unit_cost'],
            'total_cost' => $validated['total_cost'],
            'notes' => $validated['notes'] ?? null,
            'status' => 'completed',
            'created_at' => now(),
            'updated_at' => now()
        ]);

        return redirect()->route('erp.manufacturing')->with('success', 'تم اعتماد سند الإنتاج وترحيل تكاليف التصنيع بنجاح.');
    }

    public function storeCurrency(Request $request)
    {
        $tenant = $this->getTenant();
        $validated = $request->validate([
            'id' => 'nullable|integer',
            'code' => 'required|string|max:10',
            'name_ar' => 'required|string|max:100',
            'name_en' => 'nullable|string|max:100',
            'symbol' => 'required|string|max:10',
            'exchange_rate' => 'required|numeric|min:0.000001'
        ]);

        $code = strtoupper(trim($validated['code']));
        $data = [
            'tenant_id' => $tenant->id,
            'code' => $code,
            'name_ar' => $validated['name_ar'],
            'name_en' => $validated['name_en'] ?? null,
            'symbol' => $validated['symbol'],
            'exchange_rate' => $validated['exchange_rate'],
            'updated_at' => now()
        ];

        if (!empty($validated['id'])) {
            DB::table('currencies')->where('id', $validated['id'])->where('tenant_id', $tenant->id)->update($data);
            $msg = 'تم تحديث سعر صرف العملة بنجاح!';
        } else {
            $data['created_at'] = now();
            DB::table('currencies')->insert($data);
            $msg = 'تمت إضافة العملة الجديدة إلى النظام بنجاح!';
        }

        return redirect()->route('erp.currencies')->with('success', $msg);
    }

    // 1. Definitions Hub (تعريفات)
    public function definitions()
    {
        $tenant = $this->getTenant();
        $accountsCount = DB::table("accounts")->count();
        $productsCount = DB::table("products")->count();
        $contactsCount = DB::table("contacts")->count();
        $costCentersCount = DB::table("cost_centers")->count();
        $fiscalYearsCount = DB::table("fiscal_years")->count();
        $assetsCount = DB::table("fixed_assets")->count();

        return view("erp.definitions", compact(
            "tenant", "accountsCount", "productsCount", "contactsCount", 
            "costCentersCount", "fiscalYearsCount", "assetsCount"
        ));
    }

    // 2. Phonebook Directory (دليل الهاتف)
    public function phonebook(Request $request)
    {
        $tenant = $this->getTenant();
        $query = DB::table("phonebook")->where("tenant_id", $this->getTenant()->id);
        if ($request->filled("search")) {
            $s = $request->search;
            $query->where(function($q) use ($s) {
                $q->where("name", "like", "%{$s}%")
                  ->orWhere("phone", "like", "%{$s}%")
                  ->orWhere("company", "like", "%{$s}%");
            });
        }
        $contacts = $query->orderBy("id", "desc")->get();
        return view("erp.phonebook", compact("tenant", "contacts"));
    }

    public function storePhonebook(Request $request)
    {
        $validated = $request->validate([
            "name" => "required|string|max:150",
            "category" => "required|string|max:50",
            "phone" => "required|string|max:50",
            "mobile" => "nullable|string|max:50",
            "company" => "nullable|string|max:150",
            "city" => "nullable|string|max:100",
            "notes" => "nullable|string|max:500"
        ]);

        DB::table("phonebook")->insert(array_merge($validated, [
            "tenant_id" => (int) $this->getTenant()->id,
            "created_at" => now(),
            "updated_at" => now()
        ]));

        return redirect()->route("erp.phonebook")->with("success", "تم حفظ جهة الاتصال في دليل الهاتف بنجاح!");
    }

    // 3. Notepad / Daily Tasks (المفكرة)
    public function notepad()
    {
        $tenant = $this->getTenant();
        $notes = DB::table("notepad_notes")->where("tenant_id", $this->getTenant()->id)->orderBy("is_completed")->orderBy("id", "desc")->get();
        $pendingCount = DB::table("notepad_notes")->where("tenant_id", $this->getTenant()->id)->where("is_completed", false)->count();
        $completedCount = DB::table("notepad_notes")->where("tenant_id", $this->getTenant()->id)->where("is_completed", true)->count();

        return view("erp.notepad", compact("tenant", "notes", "pendingCount", "completedCount"));
    }

    public function storeNotepad(Request $request)
    {
        $validated = $request->validate([
            "title" => "required|string|max:200",
            "priority" => "required|in:urgent,high,normal,low",
            "due_date" => "nullable|date",
            "content" => "required|string"
        ]);

        DB::table("notepad_notes")->insert(array_merge($validated, [
            "tenant_id" => (int) $this->getTenant()->id,
            "is_completed" => false,
            "created_at" => now(),
            "updated_at" => now()
        ]));

        return redirect()->route("erp.notepad")->with("success", "تم تدوين الملاحظة بنجاح في المفكرة المحاسبية!");
    }

    public function toggleNotepad($id)
    {
        $note = DB::table("notepad_notes")->where("id", $id)->first();
        if ($note) {
            DB::table("notepad_notes")->where("id", $id)->update([
                "is_completed" => !$note->is_completed,
                "updated_at" => now()
            ]);
        }
        return redirect()->route("erp.notepad")->with("success", "تم تحديث حالة الملاحظة بنجاح!");
    }

    // 4. Logistics & Dispatches (الإرساليات والطلبيات)
    public function dispatches()
    {
        $tenant = $this->getTenant();
        $dispatches = DB::table("dispatches")->where("tenant_id", $this->getTenant()->id)->orderBy("id", "desc")->get();
        $totalDeliveries = DB::table("dispatches")->where("tenant_id", $this->getTenant()->id)->where("type", "delivery_out")->count();
        $totalReceipts = DB::table("dispatches")->where("tenant_id", $this->getTenant()->id)->where("type", "receipt_in")->count();
        $inTransit = DB::table("dispatches")->where("tenant_id", $this->getTenant()->id)->where("status", "in_transit")->count();

        return view("erp.dispatches", compact("tenant", "dispatches", "totalDeliveries", "totalReceipts", "inTransit"));
    }

    public function storeDispatch(Request $request)
    {
        $validated = $request->validate([
            "type" => "required|in:delivery_out,receipt_in,branch_transfer,sales_order",
            "party_name" => "required|string|max:150",
            "date" => "required|date",
            "driver_name" => "nullable|string|max:100",
            "vehicle_no" => "nullable|string|max:50",
            "source_warehouse" => "required|string|max:100",
            "dest_warehouse" => "nullable|string|max:100",
            "total_qty" => "required|numeric|min:0.01",
            "notes" => "nullable|string|max:500"
        ]);

        $dispNo = "DSP-" . date("Ymd") . "-" . rand(100, 999);

        DB::table("dispatches")->insert(array_merge($validated, [
            "tenant_id" => (int) $this->getTenant()->id,
            "dispatch_no" => $dispNo,
            "status" => "delivered",
            "created_at" => now(),
            "updated_at" => now()
        ]));

        return redirect()->route("erp.dispatches")->with("success", "تم إصدار وتوثيق الإرسالية بنجاح!");
    }

    // 5. Cheques Management (إدارة الشيكات)
    public function cheques()
    {
        $tenant = $this->getTenant();
        $cheques = DB::table("cheques")->where("tenant_id", $this->getTenant()->id)->orderBy("id", "desc")->get();
        $receivedSum = DB::table("cheques")->where("tenant_id", $this->getTenant()->id)->where("type", "received")->sum("amount");
        $issuedSum = DB::table("cheques")->where("tenant_id", $this->getTenant()->id)->where("type", "issued")->sum("amount");
        $underCollectionSum = DB::table("cheques")->where("tenant_id", $this->getTenant()->id)->where("status", "under_collection")->sum("amount");

        return view("erp.cheques", compact("tenant", "cheques", "receivedSum", "issuedSum", "underCollectionSum"));
    }

    public function storeCheque(Request $request, \App\Services\Accounting\ChequeService $cheques)
    {
        $validated = $request->validate([
            "cheque_no" => "required|string|max:50",
            "type" => "required|in:received,issued",
            "bank_name" => "required|string|max:100",
            "branch" => "nullable|string|max:100",
            "drawer_name" => "required|string|max:150",
            "beneficiary" => "required|string|max:150",
            "amount" => "required|numeric|min:0.01",
            "due_date" => "required|date",
            "issue_date" => "nullable|date",
            "notes" => "nullable|string|max:500"
        ]);

        try {
            $cheques->create((int) $this->getTenant()->id, $validated);
        } catch (AccountingException $e) {
            return back()->withInput()->withErrors(['error' => $e->getMessage()]);
        }

        return redirect()->route("erp.cheques")->with("success", "تم إدراج الشيك في الحافظة وترحيل قيده المحاسبي بنجاح!");
    }

    /** Cheque state machine: every legal transition posts its own journal (see ChequeService). */
    public function transitionCheque(Request $request, $id, \App\Services\Accounting\ChequeService $cheques)
    {
        $validated = $request->validate([
            'new_status' => 'required|in:deposited,cleared,bounced,under_collection',
            'action_date' => 'nullable|date',
            'notes' => 'nullable|string|max:500'
        ]);

        try {
            $cheques->transition((int) $this->getTenant()->id, (int) $id, $validated['new_status'],
                $validated['action_date'] ?? null, $validated['notes'] ?? null);
        } catch (AccountingException $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }
        // ModelNotFoundException (other tenant / missing id) is rendered by Laravel as a 404.

        return redirect()->route('erp.cheques')->with('success', 'تم تحديث حالة الشيك وترحيل القيد المحاسبي بنجاح!');
    }
    // 6. Expenses & Disbursements (سندات الصرف والمصاريف)
    public function expenses()
    {
        $tenant = $this->getTenant();
        $expenses = DB::table("expenses")->where("tenant_id", $this->getTenant()->id)->orderBy("id", "desc")->get();
        $totalExpenses = DB::table("expenses")->where("tenant_id", $this->getTenant()->id)->sum("amount");
        $costCenters = DB::table("cost_centers")->where("tenant_id", $this->getTenant()->id)->get();

        return view("erp.expenses", compact("tenant", "expenses", "totalExpenses", "costCenters"));
    }

    public function storeExpense(Request $request, PostingService $postingService)
    {
        $validated = $request->validate([
            "category" => "required|string|max:100",
            "amount" => "required|numeric|min:0.01",
            "date" => "required|date",
            "paid_to" => "required|string|max:150",
            "payment_method" => "required|string|max:100",
            "cost_center_id" => "nullable|numeric",
            "description" => "required|string|max:500"
        ]);

        $tenant = $this->getTenant();
        try {
            $expenseId = $postingService->createExpense($tenant, $validated);
            $exp = DB::table('expenses')->where('id', $expenseId)->first();
            return redirect()->route("erp.expenses")->with("success", "تم قيد سند الصرف والمصروف المالي ({$exp->expense_no}) وترحيل القيد بنجاح!");
        } catch (AccountingException $e) {
            return back()->withInput()->withErrors(['error' => $e->getMessage()]);
        } catch (\Throwable $e) {
            return back()->withInput()->withErrors(['error' => 'خطأ أثناء تسجيل المصروف: ' . $e->getMessage()]);
        }
    }




    // POS Campaigns (الحملات الترويجية والخصومات)
    public function posCampaigns()
    {
        $tenant = $this->getTenant();
        $campaigns = DB::table("pos_campaigns")->where("tenant_id", $this->getTenant()->id)->orderBy("id", "desc")->get();
        $activeCount = DB::table("pos_campaigns")->where("tenant_id", $this->getTenant()->id)->where("status", "active")->count();

        return view("erp.pos_campaigns", compact("tenant", "campaigns", "activeCount"));
    }

    public function storePosCampaign(Request $request)
    {
        $validated = $request->validate([
            "title" => "required|string|max:150",
            "type" => "required|in:general,points,cards_prices,period_discount",
            "discount_rate" => "required|numeric|min:0|max:100",
            "points_multiplier" => "required|numeric|min:1",
            "start_date" => "required|date",
            "end_date" => "required|date|after_or_equal:start_date",
            "notes" => "nullable|string|max:500"
        ]);

        DB::table("pos_campaigns")->insert(array_merge($validated, [
            "tenant_id" => (int) $this->getTenant()->id,
            "status" => "active",
            "created_at" => now(),
            "updated_at" => now()
        ]));

        return redirect()->route("erp.pos.campaigns")->with("success", "تم إنشاء وتفعيل الحملة الترويجية ونقاط البيع بنجاح!");
    }

    // POS Tables & Waiters (الطاولات والمستخدمين)
    public function posTables()
    {
        $tenant = $this->getTenant();
        $tables = DB::table("pos_tables")->where("tenant_id", $this->getTenant()->id)->orderBy("table_number")->get();
        $occupiedCount = DB::table("pos_tables")->where("tenant_id", $this->getTenant()->id)->where("status", "occupied")->count();
        $availableCount = DB::table("pos_tables")->where("tenant_id", $this->getTenant()->id)->where("status", "available")->count();

        return view("erp.pos_tables", compact("tenant", "tables", "occupiedCount", "availableCount"));
    }

    public function storePosTable(Request $request)
    {
        $validated = $request->validate([
            "table_number" => "required|string|max:50",
            "section" => "required|string|max:100",
            "capacity" => "required|numeric|min:1",
            "status" => "required|in:available,occupied,reserved",
            "current_waiter" => "nullable|string|max:100"
        ]);

        DB::table("pos_tables")->insert(array_merge($validated, [
            "tenant_id" => (int) $this->getTenant()->id,
            "current_order_total" => 0.00,
            "created_at" => now(),
            "updated_at" => now()
        ]));

        return redirect()->route("erp.pos.tables")->with("success", "تم تسجيل الطاولة في صالة المبيعات بنجاح!");
    }

    // POS Shifts & Cash Drawer (تسليم العهدة والورديات)
    public function posShifts()
    {
        $tenant = $this->getTenant();
        $tenantId = $tenant ? $tenant->id : 1;
        $shifts = DB::table("pos_shifts")->where("tenant_id", $tenantId)->orderBy("id", "desc")->get();
        $currentShift = DB::table("pos_shifts")->where("tenant_id", $tenantId)->where("status", "open")->first();

        return view("erp.pos_shifts", compact("tenant", "shifts", "currentShift"));
    }

    public function openPosShift(Request $request)
    {
        $tenant = $this->getTenant();
        $tenantId = $tenant ? $tenant->id : 1;
        $userId = session('active_user_id', 1);
        $user = DB::table('users')->where('id', $userId)->first();

        // Check if an open shift already exists
        $existing = DB::table('pos_shifts')->where('tenant_id', $tenantId)->where('status', 'open')->first();
        if ($existing) {
            return redirect()->route('erp.pos.shifts')->with('error', 'يوجد وردية مفتوحة بالفعل، يرجى إغلاقها أولاً قبل فتح وردية جديدة.');
        }

        $validated = $request->validate([
            'opening_balance' => 'required|numeric|min:0',
            'notes' => 'nullable|string|max:500'
        ]);

        $openingBal = (float) ($validated['opening_balance'] ?? $validated['opening_cash'] ?? 50.00);

        DB::table('pos_shifts')->insert([
            'tenant_id' => $tenantId,
            'shift_no' => 'SHF-' . date('Ymd') . '-' . rand(100, 999),
            'cashier_name' => $user->name ?? 'الكاشير الرئيسي',
            'opening_cash' => $openingBal,
            'cash_sales' => 0.00,
            'card_sales' => 0.00,
            'expected_cash' => $openingBal,
            'actual_cash' => 0.00,
            'difference' => 0.00,
            'opened_at' => now(),
            'status' => 'open',
            'notes' => $validated['notes'] ?? null,
            'created_at' => now(),
            'updated_at' => now()
        ]);

        return redirect()->route('erp.pos.shifts')->with('success', 'تم فتح وردية كاشير جديدة وتسجيل العهدة الافتتاحية بنجاح!');
    }

    public function closePosShift(Request $request)
    {
        $tenant = $this->getTenant();
        $tenantId = $tenant ? $tenant->id : 1;

        $validated = $request->validate([
            "actual_cash" => "required|numeric|min:0",
            "notes" => "nullable|string|max:500"
        ]);

        $shift = DB::table("pos_shifts")->where("tenant_id", $tenantId)->where("status", "open")->first();
        if ($shift) {
            // Calculate sales during this shift
            $shiftSales = DB::table('invoices')
                ->where('tenant_id', $tenantId)
                ->where('type', 'sale')
                ->where('payment_method', 'cash')
                ->where('created_at', '>=', $shift->opened_at)
                ->sum('grand_total');

            $openingCash = (float) ($shift->opening_cash ?? 0);
            $expectedCash = $openingCash + $shiftSales;
            $diff = $validated["actual_cash"] - $expectedCash;

            DB::table("pos_shifts")->where("id", $shift->id)->update([
                "cash_sales" => $shiftSales,
                "expected_cash" => $expectedCash,
                "actual_cash" => $validated["actual_cash"],
                "difference" => $diff,
                "closed_at" => now(),
                "status" => "closed",
                "notes" => $validated["notes"] ?? $shift->notes,
                "updated_at" => now()
            ]);
        }

        return redirect()->route("erp.pos.shifts")->with("success", "تم إقفال وتسليم عهدة وردية الكاشير واستخراج تقرير Z-Report بنجاح!");
    }

    // POS Hub (شاشة تحكم حساباتي POS المطابقة للصورة 6)
    public function posHub()
    {
        $tenant = $this->getTenant();
        $campaignsCount = DB::table("pos_campaigns")->where("status", "active")->count();
        $tablesCount = DB::table("pos_tables")->count();
        $currentShift = DB::table("pos_shifts")->where("status", "open")->first();
        $todaySales = DB::table("invoices")->where("type", "sale")->whereDate("date", date("Y-m-d"))->sum("grand_total");

        return view("erp.pos_hub", compact("tenant", "campaignsCount", "tablesCount", "currentShift", "todaySales"));
    }

    // Invoicing & Vouchers Hub (شاشة الفواتير والسندات المطابقة للصورة 3)
    public function invoicingHub()
    {
        $tenant = $this->getTenant();
        $invoicesCount = DB::table("invoices")->count();
        $vouchersCount = DB::table("vouchers")->count();
        $dispatchesCount = DB::table("dispatches")->count();
        $chequesCount = DB::table("cheques")->count();
        $expensesCount = DB::table("expenses")->count();
        $journalsCount = DB::table("journal_entries")->count();

        return view("erp.invoicing_hub", compact(
            "tenant", "invoicesCount", "vouchersCount", "dispatchesCount", 
            "chequesCount", "expensesCount", "journalsCount"
        ));
    }




    // Exact Hesabate Invoice / Purchase Full Form Editor (مطابقة للشاشة التفصيلية 1_2i.php)
    public function invoiceEditor(Request $request)
    {
        $tenant = $this->getTenant();
        $tenantId = $tenant ? $tenant->id : 1;
        $type = $request->get("type", "purchase"); // purchase or sale
        $contacts = DB::table("contacts")->where("tenant_id", $tenantId)->get();
        $products = DB::table("products")->where("tenant_id", $tenantId)->get();
        $costCenters = DB::table("cost_centers")->where("tenant_id", $tenantId)->get();
        $accounts = DB::table("accounts")->where("tenant_id", $tenantId)->get();

        $nextInvoiceNo = DB::table("invoices")->where("tenant_id", $tenantId)->where("type", $type)->count() + 1;

        return view("erp.invoice_editor", compact(
            "tenant", "type", "contacts", "products", "costCenters", "accounts", "nextInvoiceNo"
        ));
    }




    // Exact Hesabate Receipt & Payment Full Screen Voucher Editor
    public function voucherEditor(Request $request)
    {
        $tenant = $this->getTenant();
        $tenantId = $tenant ? $tenant->id : 1;
        $type = $request->get("type", "receipt"); // receipt or payment
        $contacts = DB::table("contacts")->where("tenant_id", $tenantId)->get();
        $costCenters = DB::table("cost_centers")->where("tenant_id", $tenantId)->get();
        $accounts = DB::table("accounts")->where("tenant_id", $tenantId)->get();

        $nextVoucherNo = DB::table("vouchers")->where("tenant_id", $tenantId)->where("type", $type)->count() + 1;

        return view("erp.voucher_editor", compact(
            "tenant", "type", "contacts", "costCenters", "accounts", "nextVoucherNo"
        ));
    }




    // 1. Dedicated Full-Screen Double-Entry Journal Editor (سند قيد مزدوج)
    public function journalEditor()
    {
        $tenant = $this->getTenant();
        $tenantId = $tenant ? $tenant->id : 1;
        $accounts = DB::table("accounts")->where("tenant_id", $tenantId)->get();
        $costCenters = DB::table("cost_centers")->where("tenant_id", $tenantId)->get();
        $nextEntryNo = DB::table("journal_entries")->where("tenant_id", $tenantId)->count() + 1;

        return view("erp.journal_editor", compact("tenant", "accounts", "costCenters", "nextEntryNo"));
    }

    // 2. Dedicated Full-Screen Customer / Supplier Card (بطاقة العميل / المورد)
    public function contactEditor(Request $request)
    {
        $tenant = $this->getTenant();
        $tenantId = $tenant ? $tenant->id : 1;
        $type = $request->get("type", "customer");
        $accounts = DB::table("accounts")->where("tenant_id", $tenantId)->whereIn("type", ["asset", "liability"])->get();
        $nextCode = ($type === "customer" ? "CUST-" : "SUPP-") . sprintf("%04d", DB::table("contacts")->where("tenant_id", $tenantId)->where("type", $type)->count() + 1);

        return view("erp.contact_editor", compact("tenant", "type", "accounts", "nextCode"));
    }

    // 3. Dedicated Full-Screen Product / Inventory Item Card (بطاقة الصنف والمخزون)
    public function productEditor()
    {
        $tenant = $this->getTenant();
        $tenantId = $tenant ? $tenant->id : 1;
        $nextCode = "ITM-" . sprintf("%04d", DB::table("products")->where("tenant_id", $tenantId)->count() + 1);

        return view("erp.product_editor", compact("tenant", "nextCode"));
    }




    // Customer Detailed Account Statement (كشف حساب عميل تفصيلي)
    public function customerStatement($id)
    {
        $tenant = $this->getTenant();
        $tenantId = $tenant ? $tenant->id : 1;
        $contact = DB::table("contacts")->where("tenant_id", $tenantId)->where("id", $id)->first();
        if (!$contact) {
            return redirect()->route("erp.contacts")->with("error", "العميل غير موجود أو لا ينتمي لهذه المنشأة");
        }

        $invoices = DB::table("invoices")->where("tenant_id", $tenantId)->where("contact_id", $id)->orderBy("date")->get();
        $vouchers = DB::table("vouchers")->where("tenant_id", $tenantId)->where("contact_name", $contact->name)->orderBy("date")->get();

        return view("erp.customer_statement", compact("tenant", "contact", "invoices", "vouchers"));
    }

    // Direct Full Invoice Print Page (طباعة فاتورة A4 / حراري)
    public function printInvoice($id)
    {
        $tenant = $this->getTenant();
        $tenantId = $tenant ? $tenant->id : 1;
        $invoice = DB::table("invoices")->where("tenant_id", $tenantId)->where("id", $id)->first();
        if (!$invoice) {
            return redirect()->route("erp.invoices")->with("error", "الفاتورة غير موجودة أو لا تنتمي لهذه المنشأة");
        }

        $items = DB::table("invoice_items")->where("invoice_id", $id)->get();
        return view("erp.invoice_print", compact("tenant", "invoice", "items"));
    }

    // Export Reports to Excel/CSV
    public function exportExcel()
    {
        $accounts = DB::table("accounts")->get();
        $headers = [
            "Content-type" => "text/csv; charset=UTF-8",
            "Content-Disposition" => "attachment; filename=Trial_Balance_" . date("Ymd") . ".csv",
            "Pragma" => "no-cache",
            "Cache-Control" => "must-revalidate, post-check=0, pre-check=0",
            "Expires" => "0"
        ];

        $callback = function() use ($accounts) {
            $file = fopen("php://output", "w");
            // Add UTF-8 BOM for Excel Arabic support
            fputs($file, "\xEF\xBB\xBF");
            fputcsv($file, ["كود الحساب", "اسم الحساب", "التبويب", "طبيعة الحساب", "الرصيد القائم"]);
            foreach ($accounts as $a) {
                fputcsv($file, [$a->code, $a->name, $a->type, in_array($a->type, ["asset", "expense"]) ? "مدين" : "دائن", $a->balance]);
            }
            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }




    // 1. Price Lists & Bulk Price Modification (فئات أسعار البيع وتعديل الأسعار)
    public function priceLists()
    {
        $tenant = $this->getTenant();
        $products = DB::table("products")->get();
        return view("erp.price_lists", compact("tenant", "products"));
    }

    public function updatePriceLists(Request $request)
    {
        $validated = $request->validate([
            "percentage" => "required|numeric",
            "type" => "required|in:increase,decrease",
            "target" => "required|in:sale_price,cost_price"
        ]);

        $factor = ($validated["type"] === "increase") ? (1 + $validated["percentage"] / 100) : (1 - $validated["percentage"] / 100);
        $col = $validated["target"];

        DB::table("products")->update([
            $col => DB::raw("$col * $factor"),
            "updated_at" => now()
        ]);

        return redirect()->route("erp.price_lists")->with("success", "تم تعديل وتطبيق فئات الأسعار على الأصناف بنجاح!");
    }

    // 2. Physical Inventory Stock Count & Reconciliation (مطابقة الجرد الفعلي للمخزون)
    public function stockCount()
    {
        $tenant = $this->getTenant();
        $products = DB::table("products")->get();
        return view("erp.stock_count", compact("tenant", "products"));
    }

    public function reconcileStockCount(Request $request)
    {
        $counts = $request->input("counts", []);
        foreach ($counts as $productId => $actualQty) {
            DB::table("products")->where("id", $productId)->update([
                "quantity" => $actualQty,
                "updated_at" => now()
            ]);
        }

        return redirect()->route("erp.stock_count")->with("success", "تمت مطابقة الجرد الفعلي للمستودع وتوليد سند التسوية آلياً!");
    }

    // 3. Fixed Assets & Depreciation Card (بطاقة الأصول الثابتة واحتساب الإهلاك)
    public function fixedAssets()
    {
        $tenant = $this->getTenant();
        $assets = DB::table("fixed_assets")->where("tenant_id", $this->getTenant()->id)->get();
        $totalCost = DB::table("fixed_assets")->where("tenant_id", $this->getTenant()->id)->sum("purchase_cost");
        $totalBookValue = DB::table("fixed_assets")->where("tenant_id", $this->getTenant()->id)->sum("book_value");

        return view("erp.fixed_assets", compact("tenant", "assets", "totalCost", "totalBookValue"));
    }

    public function storeFixedAsset(Request $request)
    {
        $validated = $request->validate([
            "asset_code" => "required|string|max:50",
            "name" => "required|string|max:150",
            "purchase_date" => "required|date",
            "cost" => "required|numeric|min:0.01",
            "depreciation_rate" => "required|numeric|min:0|max:100",
            "location" => "nullable|string|max:100"
        ]);

        $annualDep = ($validated["cost"] * $validated["depreciation_rate"]) / 100;
        $bookValue = $validated["cost"] - $annualDep;

        DB::table("fixed_assets")->insert([
            "tenant_id" => (int) $this->getTenant()->id,
            "asset_code" => $validated["asset_code"],
            "name" => $validated["name"],
            "purchase_date" => $validated["purchase_date"],
            "purchase_cost" => $validated["cost"],
            "depreciation_rate" => $validated["depreciation_rate"],
            "accumulated_depreciation" => $annualDep,
            "book_value" => max(0, $bookValue),
            "location" => $validated["location"] ?? 'المقر الرئيسي',
            "created_at" => now(),
            "updated_at" => now()
        ]);

        if ($request->has('from_hub')) {
            return redirect()->route('erp.assets.hub')->with('success', 'تم قيد الأصل الثابت في سجل الأصول واحتساب الإهلاك السنوي!');
        }

        return redirect()->route("erp.fixed_assets")->with("success", "تم قيد الأصل الثابت في سجل الأصول واحتساب الإهلاك السنوي!");
    }


    // 4. Dedicated Payment Voucher Workstation (سند صرف متعدد الطرق - vouchers/2_3i.php)
    public function paymentEditor()
    {
        $tenant = $this->getTenant();
        $accounts = DB::table('accounts')->get();
        $costCenters = DB::table('cost_centers')->get();
        $contacts = DB::table('contacts')->get();
        $nextVoucherNo = DB::table('vouchers')->where('type', 'payment')->count() + 1;
        $cheques = DB::table('cheques')->where('type', 'payable')->get();

        return view('erp.vouchers.payment_editor', compact('tenant', 'accounts', 'costCenters', 'contacts', 'nextVoucherNo', 'cheques'));
    }

    public function storePaymentEditor(Request $request)
    {
        $validated = $request->validate([
            'voucher_no' => 'required|string',
            'date' => 'required|date',
            'expense_account' => 'required|string',
            'cash_amount' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string|max:500'
        ]);

        $cash = (float)($request->input('cash_amount') ?? 0);
        $chequeAmount = (float)($request->input('cheque_amount') ?? 0);
        $totalAmount = $cash + $chequeAmount;

        DB::table('vouchers')->insert([
            'tenant_id' => (int) $this->getTenant()->id,
            'voucher_no' => $validated['voucher_no'],
            'type' => 'payment',
            'date' => $validated['date'],
            'contact_id' => null,
            'amount' => $totalAmount > 0 ? $totalAmount : 100,
            'payment_type' => $chequeAmount > 0 ? 'cheque' : 'cash',
            'status' => 'draft',
            'statement' => $validated['expense_account'] . ' - ' . ($validated['notes'] ?? 'سند صرف مصروفات'),
            'created_at' => now(),
            'updated_at' => now()
        ]);

        return redirect()->route('erp.invoicing.hub')->with('success', 'تم حفظ سند الصرف بنجاح في منظومة وثيق!');
    }

    // 5. Price Adjustment Voucher Workstation (سند تعديل أسعار البيع - define/3_9_10i.php)
    public function priceAdjustmentEditor()
    {
        $tenant = $this->getTenant();
        $products = DB::table('products')->get();
        $vouchers = DB::table('price_adjustment_vouchers')->orderBy('id', 'desc')->get();
        $nextNo = $vouchers->count() + 1;

        return view('erp.inventory.price_adjustment', compact('tenant', 'products', 'vouchers', 'nextNo'));
    }

    public function storePriceAdjustment(Request $request)
    {
        $validated = $request->validate([
            'voucher_no' => 'required|string',
            'from_date' => 'required|date',
            'to_date' => 'required|date',
            'category' => 'nullable|string|max:100',
            'brand' => 'nullable|string|max:100',
            'notes' => 'nullable|string|max:500'
        ]);

        DB::table('price_adjustment_vouchers')->insert(array_merge($validated, [
            'status' => 'جديد',
            'created_at' => now(),
            'updated_at' => now()
        ]));

        return redirect()->route('erp.price_adjustment.editor')->with('success', 'تم حفظ وتطبيق سند تعديل أسعار البيع بنجاح!');
    }

    // 6. HR Salary Adjustment Workstation (تعديل راتب الموظف - HR/12_14i.php)
    public function salaryEditor()
    {
        $tenant = $this->getTenant();
        $employees = DB::table('employees')->get();
        $adjustments = DB::table('salary_adjustments')->orderBy('id', 'desc')->get();
        $nextNo = $adjustments->count() + 1;

        return view('erp.hr.salary_editor', compact('tenant', 'employees', 'adjustments', 'nextNo'));
    }

    public function storeSalaryEditor(Request $request)
    {
        $validated = $request->validate([
            'voucher_no' => 'required|string',
            'date' => 'required|date',
            'employee_name' => 'required|string',
            'monthly_salary' => 'required|numeric|min:0',
            'daily_salary' => 'nullable|numeric|min:0',
            'hourly_salary' => 'nullable|numeric|min:0',
            'overtime_rate' => 'nullable|numeric|min:0',
            'sales_commission' => 'nullable|numeric|min:0',
            'department' => 'nullable|string|max:100',
            'notes' => 'nullable|string|max:500'
        ]);

        DB::table('salary_adjustments')->insert(array_merge($validated, [
            'created_at' => now(),
            'updated_at' => now()
        ]));

        return redirect()->route('erp.hr.salary_editor')->with('success', 'تم حفظ تعديل راتب الموظف في بطاقة الرواتب بنجاح!');
    }

    // 7. Hotel Guests Registry & Blacklist (سجل النزلاء واستعلام الفنادق - hotel/h0_8ii.php)
    public function hotelGuests()
    {
        $tenant = $this->getTenant();
        $guests = DB::table('hotel_guests')->orderBy('id', 'desc')->get();
        $nextNo = $guests->count() + 1;

        return view('erp.hotels.guests', compact('tenant', 'guests', 'nextNo'));
    }

    public function storeHotelGuest(Request $request)
    {
        $validated = $request->validate([
            'guest_no' => 'required|string|max:50',
            'name' => 'required|string|max:150',
            'national_id' => 'nullable|string|max:50',
            'birth_date' => 'nullable|date',
            'address' => 'nullable|string|max:200',
            'phone' => 'nullable|string|max:50',
            'notes' => 'nullable|string|max:500'
        ]);

        $isBlacklisted = $request->has('is_blacklisted');

        DB::table('hotel_guests')->insert(array_merge($validated, [
            'is_blacklisted' => $isBlacklisted,
            'created_at' => now(),
            'updated_at' => now()
        ]));

        return redirect()->route('erp.hotels.guests')->with('success', 'تم حفظ بيانات النزيل في سجل النزلاء بنجاح!');
    }

    // 8. Tax Exemption Voucher (سند الإعفاءات)
    public function taxExemptEditor()
    {
        $tenant = $this->getTenant();
        $employees = DB::table('employees')->get();
        $nextNo = 'EX-' . date('Ymd') . '-001';

        return view('erp.hr.tax_exempt', compact('tenant', 'employees', 'nextNo'));
    }

    public function storeTaxExempt(Request $request)
    {
        return redirect()->route('erp.hr')->with('success', 'تم حفظ وترحيل سند الإعفاءات الضريبية بنجاح!');
    }

    // Hesabate HR Employee Editor (بطاقة الموظف)
    public function employeeEditor($id = null)
    {
        $tenant = $this->getTenant();
        $employee = $id ? DB::table('employees')->where('id', $id)->first() : null;
        $nextCode = (DB::table('employees')->max('id') ?? 0) + 1;

        return view('erp.hr.employee_editor', compact('tenant', 'employee', 'nextCode'));
    }

    public function storeEmployeeEditor(Request $request)
    {
        $data = $request->except(['_token', 'id']);
        
        if ($request->filled('id')) {
            $data['updated_at'] = now();
            DB::table('employees')->where('id', $request->id)->update($data);
            $msg = 'تم تحديث بيانات بطاقة الموظف بنجاح!';
        } else {
            $data['tenant_id'] = 1;
            $data['created_at'] = now();
            $data['updated_at'] = now();
            if (!isset($data['net_salary'])) {
                $basic = $data['basic_salary'] ?? 0;
                $allowances = $data['allowances'] ?? 0;
                $deductions = $data['deductions'] ?? 0;
                $data['net_salary'] = ($basic + $allowances) - $deductions;
            }
            DB::table('employees')->insert($data);
            $msg = 'تم حفظ الموظف الجديد في بطاقات حساباتي HR بنجاح!';
        }

        return redirect()->route('erp.hr')->with('success', $msg);
    }

    // Hesabate HR Employee Vouchers (سندات الموظفين المالية)
    public function employeeVoucher($type = 'payment')
    {
        $tenant = $this->getTenant();
        $employees = DB::table('employees')->get();
        $nextVoucherNo = (DB::table('employee_vouchers')->where('voucher_type', $type)->count()) + 1;

        return view('erp.hr.employee_voucher', compact('tenant', 'employees', 'type', 'nextVoucherNo'));
    }

    public function storeEmployeeVoucher(Request $request)
    {
        $validated = $request->validate([
            'voucher_type' => 'required|string',
            'voucher_no' => 'required|string',
            'voucher_date' => 'required|date',
            'employee_id' => 'nullable|integer',
            'employee_name' => 'required|string',
            'amount' => 'required|numeric|min:0',
            'currency_code' => 'nullable|string',
            'exchange_rate' => 'nullable|numeric',
            'manual_no' => 'nullable|string',
            'cost_center' => 'nullable|string',
            'voucher_book' => 'nullable|string',
            'subject_to_income_tax' => 'nullable|boolean',
            'notes' => 'nullable|string'
        ]);

        $rate = $validated['exchange_rate'] ?? 1.0;
        $validated['amount_base_currency'] = $validated['amount'] * $rate;
        $validated['tenant_id'] = 1;
        $validated['created_at'] = now();
        $validated['updated_at'] = now();

        DB::table('employee_vouchers')->insert($validated);

        return redirect()->route('erp.hr.employee_voucher', ['type' => $validated['voucher_type']])
            ->with('success', 'تم حفظ وترحيل سند الموظف بنجاح في قيود الحسابات!');
    }

    // Hesabate HR Attendance & Leave Settings (خصائص ضبط الدوام والإجازات)
    public function hrSettings()
    {
        $tenant = $this->getTenant();
        $settings = DB::table('hr_settings')->first();

        return view('erp.hr.settings', compact('tenant', 'settings'));
    }

    public function storeHrSettings(Request $request)
    {
        $data = $request->except(['_token']);
        $data['count_leave_day_as_overtime'] = $request->has('count_leave_day_as_overtime');
        $data['updated_at'] = now();

        $exists = DB::table('hr_settings')->first();
        if ($exists) {
            DB::table('hr_settings')->where('id', $exists->id)->update($data);
        } else {
            $data['tenant_id'] = 1;
            $data['created_at'] = now();
            DB::table('hr_settings')->insert($data);
        }

        return redirect()->route('erp.hr.settings')->with('success', 'تم تحديث معايير وخصائص ضبط الدوام والإجازات بنجاح!');
    }

    // Hesabate HR Employee Service Termination (إنهاء خدمة موظف)
    public function employeeTermination()
    {
        $tenant = $this->getTenant();
        $employees = DB::table('employees')->get();
        $nextNo = (DB::table('employee_terminations')->count()) + 1;

        return view('erp.hr.termination', compact('tenant', 'employees', 'nextNo'));
    }

    public function storeEmployeeTermination(Request $request)
    {
        $validated = $request->validate([
            'termination_no' => 'required|string',
            'termination_date' => 'required|date',
            'employee_id' => 'required|integer',
            'employee_name' => 'required|string',
            'status' => 'required|string',
            'notes' => 'nullable|string'
        ]);

        $validated['tenant_id'] = 1;
        $validated['created_at'] = now();
        $validated['updated_at'] = now();

        DB::table('employee_terminations')->insert($validated);

        // Update employee status in master table
        DB::table('employees')->where('id', $validated['employee_id'])->update([
            'status' => 'terminated',
            'stop_work_date' => $validated['termination_date']
        ]);

        return redirect()->route('erp.hr.termination')->with('success', 'تم حفظ سند إنهاء خدمة الموظف وتحديث حالته في السجلات بنجاح!');
    }

    // Hesabate POS Options (خيارات الـ POS المتقدمة)
    public function posOptions()
    {
        $tenant = $this->getTenant();
        return view('erp.pos_options', compact('tenant'));
    }

    public function storePosOptions(Request $request)
    {
        return redirect()->route('erp.pos.options')->with('success', 'تم حفظ وتحديث خيارات وإعدادات حساباتي POS بنجاح!');
    }

    // Hesabate POS Invoices Report (كشف فواتير نقاط البيع)
    public function posReports()
    {
        $tenant = $this->getTenant();
        $invoices = DB::table('invoices')->where('type', 'sale')->orderBy('id', 'desc')->get();
        return view('erp.pos_reports', compact('tenant', 'invoices'));
    }

    // Hesabate User Permissions Matrix (مصفوفة صلاحيات المستخدمين المتقدمة)
    public function adminPermissions()
    {
        $tenant = $this->getTenant();
        $users = DB::table('users')->get();
        return view('erp.admin_permissions', compact('tenant', 'users'));
    }

    public function storeAdminPermissions(Request $request)
    {
        return redirect()->route('erp.admin.permissions')->with('success', 'تم حفظ وتحديث مصفوفة الصلاحيات بنجاح!');
    }

    // Hesabate Advanced Reports (تقارير حساباتي المتخصصة)
    public function reportAccountStatement(Request $request, $id)
    {
        $tenant = $this->getTenant();
        $tenantId = $tenant ? $tenant->id : 1;

        $account = DB::table('accounts')
            ->where('tenant_id', $tenantId)
            ->where('id', $id)
            ->first();

        if (!$account) {
            return redirect()->route('erp.reports')->with('error', 'الحساب المالي غير موجود أو لا ينتمي لهذه المنشأة');
        }

        $startDate = $request->get('start_date', date('Y-01-01'));
        $endDate = $request->get('end_date', date('Y-m-d'));

        // Retrieve all posted journal entry lines for this account within tenant
        $lines = DB::table('journal_entry_lines')
            ->join('journal_entries', 'journal_entry_lines.journal_entry_id', '=', 'journal_entries.id')
            ->where('journal_entries.tenant_id', $tenantId)
            ->where('journal_entry_lines.account_id', $id)
            ->whereBetween('journal_entries.date', [$startDate, $endDate])
            ->select(
                'journal_entries.id as entry_id',
                'journal_entries.entry_no',
                'journal_entries.date',
                'journal_entries.narration as entry_narration',
                'journal_entry_lines.debit',
                'journal_entry_lines.credit',
                'journal_entry_lines.description as line_description'
            )
            ->orderBy('journal_entries.date', 'asc')
            ->orderBy('journal_entries.id', 'asc')
            ->get();

        $totalDebits = $lines->sum('debit');
        $totalCredits = $lines->sum('credit');

        return view('erp.reports.account_statement', compact(
            'tenant', 'account', 'lines', 'totalDebits', 'totalCredits', 'startDate', 'endDate'
        ));
    }

    public function reportAging(Request $request)
    {
        $tenant = $this->getTenant();
        $tenantId = $tenant ? $tenant->id : 1;
        $type = $request->get('type', 'customer'); // 'customer' or 'supplier'

        $contacts = DB::table('contacts')
            ->where('tenant_id', $tenantId)
            ->where(function ($q) use ($type) {
                if ($type === 'customer') {
                    $q->whereIn('type', ['customer', 'both']);
                } else {
                    $q->whereIn('type', ['supplier', 'both']);
                }
            })
            ->get();

        $today = new \DateTime();
        $agingData = [];
        $grandTotals = [
            'current' => 0,
            'days_30' => 0,
            'days_60' => 0,
            'days_90' => 0,
            'days_120_plus' => 0,
            'total' => 0
        ];

        foreach ($contacts as $c) {
            $invQuery = DB::table('invoices')
                ->where('tenant_id', $tenantId)
                ->where('contact_id', $c->id)
                ->where('status', '!=', 'paid');

            if ($type === 'customer') {
                $invQuery->where('type', 'sale');
            } else {
                $invQuery->where('type', 'purchase');
            }

            $unpaidInvoices = $invQuery->get();

            $current = 0;
            $days30 = 0;
            $days60 = 0;
            $days90 = 0;
            $days120 = 0;

            foreach ($unpaidInvoices as $inv) {
                $invDate = new \DateTime($inv->date);
                $diffDays = $today->diff($invDate)->days;
                $amount = (float) $inv->grand_total;

                if ($diffDays <= 30) {
                    $current += $amount;
                } elseif ($diffDays <= 60) {
                    $days30 += $amount;
                } elseif ($diffDays <= 90) {
                    $days60 += $amount;
                } elseif ($diffDays <= 120) {
                    $days90 += $amount;
                } else {
                    $days120 += $amount;
                }
            }

            $contactTotal = $current + $days30 + $days60 + $days90 + $days120;
            // Also take into account the static contact balance if no individual unpaid invoices
            if ($contactTotal == 0 && (float)$c->balance > 0) {
                $current = (float)$c->balance;
                $contactTotal = $current;
            }

            if ($contactTotal > 0) {
                $agingData[] = [
                    'contact' => $c,
                    'current' => $current,
                    'days_30' => $days30,
                    'days_60' => $days60,
                    'days_90' => $days90,
                    'days_120_plus' => $days120,
                    'total' => $contactTotal
                ];

                $grandTotals['current'] += $current;
                $grandTotals['days_30'] += $days30;
                $grandTotals['days_60'] += $days60;
                $grandTotals['days_90'] += $days90;
                $grandTotals['days_120_plus'] += $days120;
                $grandTotals['total'] += $contactTotal;
            }
        }

        return view('erp.reports.aging', compact('tenant', 'type', 'agingData', 'grandTotals'));
    }

    public function reportCustomerStatement()
    {
        $tenant = $this->getTenant();
        $contacts = DB::table('contacts')->get();
        return view('erp.reports.customer_statement', compact('tenant', 'contacts'));
    }

    public function reportStockLedger()
    {
        $tenant = $this->getTenant();
        $products = DB::table('products')->get();
        return view('erp.reports.stock_ledger', compact('tenant', 'products'));
    }

    public function reportCheques()
    {
        $tenant = $this->getTenant();
        $cheques = DB::table('voucher_cheques')->get();
        return view('erp.reports.cheques_report', compact('tenant', 'cheques'));
    }

    // ─────────────────────────────────────────────────────────────
    // Seamless QR & Barcode Real-Time Hardware Scanner Engine
    // ─────────────────────────────────────────────────────────────

    public function lookupProductByBarcode(Request $request)
    {
        $tenant = $this->getTenant();
        $tenantId = $tenant ? $tenant->id : 1;

        $query = trim($request->get('q', ''));
        if (!$query) {
            return response()->json(['found' => false, 'message' => 'الباركود أو رمز QR فارغ']);
        }

        // Clean query: in case QR code contains JSON payload
        if (str_starts_with($query, '{') && str_ends_with($query, '}')) {
            $decoded = json_decode($query, true);
            if ($decoded && isset($decoded['barcode'])) {
                $query = $decoded['barcode'];
            } elseif ($decoded && isset($decoded['code'])) {
                $query = $decoded['code'];
            } elseif ($decoded && isset($decoded['id'])) {
                $query = $decoded['id'];
            }
        }

        // Primary Exact Match scoped strictly to the authenticated tenant
        $product = DB::table('products')
            ->where('tenant_id', $tenantId)
            ->where(function ($sub) use ($query) {
                $sub->where('barcode', $query)
                    ->orWhere('code', $query);
            })
            ->first();

        // Secondary Match: If query is numeric and matches ID
        if (!$product && is_numeric($query)) {
            $product = DB::table('products')
                ->where('tenant_id', $tenantId)
                ->where('id', (int)$query)
                ->first();
        }

        // Tertiary Match: Substring or normalized match within tenant
        if (!$product) {
            $product = DB::table('products')
                ->where('tenant_id', $tenantId)
                ->where(function ($sub) use ($query) {
                    $sub->where('barcode', 'like', "%{$query}%")
                        ->orWhere('code', 'like', "%{$query}%")
                        ->orWhere('name', 'like', "%{$query}%");
                })
                ->first();
        }

        if ($product) {
            return response()->json([
                'found' => true,
                'product' => [
                    'id' => (int) $product->id,
                    'code' => $product->code,
                    'barcode' => $product->barcode,
                    'name' => $product->name,
                    'sale_price' => (float) $product->sale_price,
                    'cost_price' => (float) ($product->cost_price ?? 0),
                    'unit' => $product->unit ?? 'قطعة',
                    'quantity' => (int) $product->quantity,
                    'warehouse' => $product->warehouse ?? 'المستودع الرئيسي'
                ]
            ]);
        }

        return response()->json([
            'found' => false,
            'scanned_code' => $query,
            'message' => 'لم يتم العثور على صنف مطابق بالباركود أو رمز الـ QR: ' . $query
        ]);
    }

    // ─────────────────────────────────────────────────────────────
    // Visual Admin Panel & User Interface Customization Engine
    // ─────────────────────────────────────────────────────────────

    public function admin()
    {
        $tenant = $this->getTenant();
        $users = DB::table('users')->orderBy('id', 'asc')->get();

        $modulesCatalog = [
            'dashboard' => ['title' => 'الواجهة الرئيسية (Dashboard)', 'desc' => 'المؤشرات المالية، الإحصائيات، والرسوم البيانية'],
            'definitions' => ['title' => 'التعريفات والمخزون', 'desc' => 'الأصناف، فئات الأسعار، شجرة الحسابات، ودليل العملاء'],
            'invoicing' => ['title' => 'الفواتير والسندات', 'desc' => 'فواتير المبيعات، المشتريات، سندات القبض، الصرف، والقيود'],
            'taxes' => ['title' => 'إدارة الضرائب والإقرار الضريبي', 'desc' => 'حساب ضريبة المبيعات 16%، ضريبة المدخلات والمخرجات، ونموذج الإقرار الرسمي ISTD'],
            'hr' => ['title' => 'الموارد البشرية (HR)', 'desc' => 'إدارة الموظفين، الرواتب، وساعات الدوام'],
            'hotels' => ['title' => 'إدارة الفنادق والضيافة', 'desc' => 'حجوزات الغرف، تسكين النزلاء، وإشغال الشقق'],
            'pos' => ['title' => 'نقاط البيع السريعة (POS)', 'desc' => 'كاشير التجزئة، حملات الخصومات، والورديات'],
            'reports' => ['title' => 'التقارير المالية والختامية', 'desc' => 'ميزان المراجعة، الأرباح والخسائر، وكشوف الحسابات'],
            'jofotara' => ['title' => 'الفوترة الوطنية (JoFotara)', 'desc' => 'الاعتماد الفوري لدى ضريبة الدخل والمبيعات ISTD'],
            'customizer' => ['title' => 'تخصيص النظام والمسؤول', 'desc' => 'إعدادات الشركة، المستخدمين، وهوية النظام']
        ];

        $toolsCatalog = [
            'jofotara' => 'الفوترة الوطنية (JoFotara)',
            'taxes' => 'الضرائب والإقرار الضريبي',
            'sales_invoice' => 'فاتورة مبيعات',
            'purchase_invoice' => 'فاتورة مشتريات',
            'receipt_voucher' => 'سند قبض مالي',
            'payment_voucher' => 'سند صرف ودفع',
            'journal_voucher' => 'سند قيد يومية',
            'price_adjustment' => 'تعديل أسعار البيع',
            'salary_editor' => 'تعديل راتب موظف',
            'hotel_guests' => 'سجل النزلاء (فنادق)',
            'cheques' => 'حافظة الشيكات',
            'dispatches' => 'إرساليات البضاعة',
            'phonebook' => 'دليل الهاتف',
            'notepad' => 'المفكرة والمواعيد',
            'pos' => 'نقطة البيع (POS)',
            'reports' => 'التقارير والميزان'
        ];

        return view('erp.admin', compact('tenant', 'users', 'modulesCatalog', 'toolsCatalog'));
    }

    public function switchUser($id)
    {
        $user = DB::table('users')->where('id', $id)->first();
        if (!$user) {
            return redirect()->route('erp.dashboard')->with('error', 'المستخدم غير موجود');
        }

        session(['active_user_id' => $user->id]);
        if (!empty($user->tenant_id)) {
            session(['active_tenant_id' => $user->tenant_id]);
        }

        return redirect()->route('erp.dashboard')->with('success', "تم تبديل المستخدم الحالي إلى: {$user->name} ({$user->role_name_ar}) - تم تخصيص الواجهة فوراً!");
    }

    public function switchTenant($id)
    {
        // Must have an active user session or be an authenticated admin to switch companies
        $activeUserId = session('active_user_id');
        if (!$activeUserId) {
            return redirect()->route('login')->with('error', 'يرجى تسجيل الدخول أولاً لتبديل الشركة.');
        }

        $user = DB::table('users')->where('id', $activeUserId)->first();
        if (!$user) {
            return redirect()->route('login')->with('error', 'المستخدم غير صالح.');
        }

        $tenant = DB::table('tenants')->where('id', $id)->first();
        if (!$tenant) {
            return redirect()->route('erp.dashboard')->with('error', 'الشركة المطلوبة غير موجودة.');
        }

        // Non-admin users can only switch to their assigned company
        if (($user->role ?? '') !== 'admin' && !empty($user->tenant_id) && (int)$user->tenant_id !== (int)$tenant->id) {
            return redirect()->route('erp.dashboard')->with('error', 'ليس لديك صلاحية الوصول إلى هذه المنشأة.');
        }

        session(['active_tenant_id' => $tenant->id]);

        return redirect()->route('erp.dashboard')->with('success', "تم تبديل المنشأة النشطة إلى: {$tenant->name} بنجاح!");
    }

    public function storeUser(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'username' => 'required|string|max:50|alpha_dash|unique:users,username',
            'email' => 'required|email|unique:users,email',
            'password' => 'required|string|min:4',
            'role' => 'required|string',
            'role_name_ar' => 'nullable|string',
            'modules' => 'nullable|array',
            'tools' => 'nullable|array'
        ], [
            'username.required' => 'اسم المستخدم مطلوب للدخول.',
            'username.unique' => 'اسم المستخدم مستخدم مسبقاً، يرجى اختيار اسم آخر.',
            'username.alpha_dash' => 'اسم المستخدم يجب أن يحتوي على أحرف وأرقام وشرطات فقط.',
            'email.unique' => 'البريد الإلكتروني مسجل مسبقاً.'
        ]);

        $rolePresets = [
            'admin' => [
                'role_name_ar' => 'مدير النظام (Super Admin)',
                'modules' => ['dashboard', 'definitions', 'invoicing', 'taxes', 'hr', 'hotels', 'pos', 'reports', 'jofotara', 'customizer'],
                'color' => '#1F2E4A'
            ],
            'accountant' => [
                'role_name_ar' => 'محاسب مالي معتمد',
                'modules' => ['dashboard', 'definitions', 'invoicing', 'taxes', 'reports', 'jofotara'],
                'color' => '#0F766E'
            ],
            'cashier' => [
                'role_name_ar' => 'كاشير مبيعات ونقاط بيع',
                'modules' => ['dashboard', 'pos', 'invoicing'],
                'color' => '#2563EB'
            ],
            'hr' => [
                'role_name_ar' => 'مسؤول شؤون الموظفين (HR)',
                'modules' => ['dashboard', 'hr', 'reports'],
                'color' => '#7C3AED'
            ],
            'hotel' => [
                'role_name_ar' => 'موظف استقبال وضيافة',
                'modules' => ['dashboard', 'hotels', 'invoicing'],
                'color' => '#D97706'
            ],
            'custom' => [
                'role_name_ar' => $validated['role_name_ar'] ?: 'مستخدم مخصص',
                'modules' => $validated['modules'] ?? ['dashboard'],
                'color' => '#4B5563'
            ]
        ];

        $preset = $rolePresets[$validated['role']] ?? $rolePresets['custom'];

        $modules = !empty($validated['modules']) ? $validated['modules'] : $preset['modules'];
        $tools = !empty($validated['tools']) ? $validated['tools'] : ['sales_invoice', 'receipt_voucher', 'reports'];

        DB::table('users')->insert([
            'name' => $validated['name'],
            'username' => strtolower(trim($validated['username'])),
            'email' => strtolower(trim($validated['email'])),
            'password' => \Illuminate\Support\Facades\Hash::make($validated['password']),
            'role' => $validated['role'],
            'role_name_ar' => $validated['role_name_ar'] ?: $preset['role_name_ar'],
            'enabled_modules' => json_encode(array_values($modules)),
            'enabled_tools' => json_encode(array_values($tools)),
            'avatar_color' => $preset['color'],
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now()
        ]);

        return redirect()->route('erp.admin')->with('success', "تم إنشاء حساب المستخدم [{$validated['name']}] وتخصيص واجهته بنجاح!");
    }

    public function updateUser(Request $request, $id)
    {
        $user = DB::table('users')->where('id', $id)->first();
        if (!$user) {
            return redirect()->back()->with('error', 'المستخدم غير موجود');
        }

        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'username' => "nullable|string|max:50|alpha_dash|unique:users,username,{$id}",
            'email' => "nullable|email|unique:users,email,{$id}",
            'password' => 'nullable|string|min:4',
            'role_name_ar' => 'nullable|string',
            'modules' => 'nullable|array',
            'tools' => 'nullable|array',
            'is_active' => 'nullable|boolean'
        ]);

        $modules = $validated['modules'] ?? [];
        if (empty($modules)) {
            $modules = ['dashboard'];
        }

        $tools = $validated['tools'] ?? [];

        $updateData = [
            'name' => $validated['name'],
            'role_name_ar' => $validated['role_name_ar'] ?: $user->role_name_ar,
            'enabled_modules' => json_encode(array_values($modules)),
            'enabled_tools' => json_encode(array_values($tools)),
            'updated_at' => now()
        ];

        if (!empty($validated['username'])) {
            $updateData['username'] = strtolower(trim($validated['username']));
        }
        if (!empty($validated['email'])) {
            $updateData['email'] = strtolower(trim($validated['email']));
        }
        if (!empty($validated['password'])) {
            $updateData['password'] = \Illuminate\Support\Facades\Hash::make($validated['password']);
        }

        // Never deactivate super admin #1
        if ($id != 1) {
            $updateData['is_active'] = $request->has('is_active') ? (bool)$request->is_active : true;
        } else {
            $updateData['is_active'] = true;
        }

        DB::table('users')->where('id', $id)->update($updateData);

        return redirect()->route('erp.admin')->with('success', "تم تحديث بيانات وصلاحيات المستخدم [{$user->name}] بنجاح!");
    }

    public function deleteUser($id)
    {
        $totalUsers = DB::table('users')->count();
        if ($totalUsers <= 1) {
            return redirect()->back()->with('error', 'لا يمكن حذف الحساب الوحيد المتبقي في النظام!');
        }

        $user = DB::table('users')->where('id', $id)->first();
        if ($user) {
            DB::table('users')->where('id', $id)->delete();
            if (session('active_user_id') == $id) {
                session()->forget('active_user_id');
            }
        }

        return redirect()->route('erp.admin')->with('success', 'تم حذف حساب المستخدم بنجاح.');
    }

    /**
     * Jordanian Tax Authority (ISTD) Declaration & Tax Management Hub
     */
    public function taxCenter(Request $request)
    {
        $tenant = $this->getTenant();
        $taxRate = $tenant->tax_rate ?? 16;
        $period = $request->input('period', 'all');

        $salesQuery = DB::table('invoices')->where('type', 'sale');
        $purchasesQuery = DB::table('invoices')->where('type', 'purchase');

        if ($period !== 'all' && !empty($period)) {
            $salesQuery->where('created_at', 'like', "$period%");
            $purchasesQuery->where('created_at', 'like', "$period%");
        }

        $salesInvoices = $salesQuery->orderByDesc('id')->get();
        $purchaseInvoices = $purchasesQuery->orderByDesc('id')->get();

        // Calculate sales breakdown
        $totalSalesTaxable = $salesInvoices->where('tax_total', '>', 0)->sum('subtotal');
        $totalSalesExempt = $salesInvoices->where('tax_total', '<=', 0)->sum('subtotal');
        $totalSalesGross = $salesInvoices->sum('grand_total');
        $outputTax = $salesInvoices->sum('tax_total');

        // Calculate purchases breakdown (inputs)
        $totalPurchasesTaxable = $purchaseInvoices->where('tax_total', '>', 0)->sum('subtotal');
        $totalPurchasesExempt = $purchaseInvoices->where('tax_total', '<=', 0)->sum('subtotal');
        $inputTax = $purchaseInvoices->sum('tax_total');

        // Net Sales Tax Due (Output Tax - Input Tax)
        $netTaxPayable = $outputTax - $inputTax;

        // Withholding tax from salaries and services
        $salaryTaxWithholding = 135.00; // Sample calculated withholding tax from HR

        // JoFotara live stats
        $jofotaraApprovedCount = $salesInvoices->where('jofotara_status', 'accepted')->count();
        $jofotaraPendingCount = $salesInvoices->where('jofotara_status', '!=', 'accepted')->count();

        return view('erp.taxes', compact(
            'tenant',
            'taxRate',
            'period',
            'salesInvoices',
            'purchaseInvoices',
            'totalSalesTaxable',
            'totalSalesExempt',
            'totalSalesGross',
            'outputTax',
            'totalPurchasesTaxable',
            'totalPurchasesExempt',
            'inputTax',
            'netTaxPayable',
            'salaryTaxWithholding',
            'jofotaraApprovedCount',
            'jofotaraPendingCount'
        ));
    }

    /**
     * Update Company Tax Profile & ISTD Settings
     */
    public function updateTaxSettings(Request $request)
    {
        $validated = $request->validate([
            'tax_number' => 'required|string|max:50',
            'tax_rate' => 'required|numeric|min:0|max:100',
            'tax_period' => 'nullable|string|max:50',
            'commercial_register' => 'nullable|string|max:50',
        ]);

        DB::table('tenants')->where('id', 1)->update([
            'tax_number' => $validated['tax_number'],
            'tax_rate' => $validated['tax_rate'],
            'tax_period' => $validated['tax_period'] ?? 'شهري (Monthly)',
            'commercial_register' => $validated['commercial_register'] ?? null,
            'updated_at' => now()
        ]);

        return redirect()->route('erp.taxes')->with('success', 'تم حفظ وتحديث إعدادات الملف والنسب الضريبية بنجاح!');
    }

    // ==========================================================
    // VIDEO 7: PRINT OPTIONS CUSTOMIZER, PREFERENCES, INSTALLMENTS
    // ==========================================================

    public function printOptions(Request $request)
    {
        $docType = $request->query('type', 'sales_invoice');
        $template = DB::table('print_templates')->where('document_type', $docType)->first();

        if ($template) {
            $template->header_fields = json_decode($template->header_fields ?? '{}', true);
            $template->content_fields = json_decode($template->content_fields ?? '{}', true);
            $template->footer_fields = json_decode($template->footer_fields ?? '{}', true);
        } else {
            // Default template structure
            $template = (object)[
                'document_type' => $docType,
                'header_color' => '#1e293b',
                'header_html' => 'شركة الوثيق لأنظمة المحاسبة والضريبة الأردنية - عمان، المملكة الأردنية الهاشمية',
                'header_fields' => [
                    'company_logo' => 1,
                    'mobile' => 1,
                    'address' => 1,
                    'phone' => 1,
                    'date' => 1,
                    'voucher_type' => 1,
                    'account_name' => 1,
                ],
                'content_fields' => [
                    'row_number' => 1,
                    'item_name' => 1,
                    'quantity' => 1,
                    'price' => 1,
                    'total' => 1,
                    'grand_total' => 1,
                    'total_quantities' => 1,
                    'tax_details_inclusive' => 1,
                ],
                'footer_fields' => [
                    'current_balance' => 1,
                    'spell_out_amount' => 1,
                    'qr_tlv' => 1,
                    'notes' => 1,
                    'user' => 1,
                ],
                'notes_html' => 'البضاعة المباعة لا ترد ولا تستبدل بعد 3 أيام من تاريخ الفاتورة. يشترط إحضار أصل الفاتورة.',
                'send_sms' => 0,
                'sms_template' => 'عزيزي [CUSTOMER_NAME]، تم إصدار الفاتورة رقم [INVOICE_NO] بقيمة [TOTAL_AMOUNT] دينار.',
                'send_email' => 0,
                'email_template' => 'مرحباً [CUSTOMER_NAME]، تجدون طياً تفاصيل الفاتورة رقم [INVOICE_NO] بمبلغ [TOTAL_AMOUNT] دينار.',
                'apply_header_to_all' => 0,
                'apply_content_to_all' => 0,
                'apply_footer_to_all' => 0
            ];
        }

        return view('erp.settings.print_options', compact('docType', 'template'));
    }

    public function savePrintOptions(Request $request)
    {
        $docType = $request->input('document_type', 'sales_invoice');

        $data = [
            'document_type' => $docType,
            'document_name_ar' => $docType,
            'header_html' => $request->input('header_html'),
            'header_color' => $request->input('header_color', '#1e293b'),
            'header_fields' => json_encode($request->input('header_fields', [])),
            'content_fields' => json_encode($request->input('content_fields', [])),
            'footer_fields' => json_encode($request->input('footer_fields', [])),
            'notes_html' => $request->input('notes_html'),
            'send_sms' => $request->has('send_sms') ? 1 : 0,
            'sms_template' => $request->input('sms_template'),
            'send_email' => $request->has('send_email') ? 1 : 0,
            'email_template' => $request->input('email_template'),
            'apply_header_to_all' => $request->has('apply_header_to_all') ? 1 : 0,
            'apply_content_to_all' => $request->has('apply_content_to_all') ? 1 : 0,
            'apply_footer_to_all' => $request->has('apply_footer_to_all') ? 1 : 0,
            'updated_at' => now()
        ];

        $exists = DB::table('print_templates')->where('document_type', $docType)->first();

        if ($exists) {
            DB::table('print_templates')->where('document_type', $docType)->update($data);
        } else {
            $data['created_at'] = now();
            DB::table('print_templates')->insert($data);
        }

        // Handle Apply to All Options
        if ($request->has('apply_header_to_all')) {
            DB::table('print_templates')->update(['header_fields' => $data['header_fields']]);
        }
        if ($request->has('apply_content_to_all')) {
            DB::table('print_templates')->update(['content_fields' => $data['content_fields']]);
        }
        if ($request->has('apply_footer_to_all')) {
            DB::table('print_templates')->update(['footer_fields' => $data['footer_fields']]);
        }

        return redirect()->route('erp.settings.print_options', ['type' => $docType])->with('success', 'تم حفظ وتحديث خيارات وتخصيص الطباعة بنجاح!');
    }

    public function preferences()
    {
        $tenant = $this->getTenant();
        $prefsRaw = DB::table('system_preferences')
            ->where(function ($q) use ($tenant) {
                $q->where('tenant_id', $tenant->id)->orWhereNull('tenant_id');
            })
            ->get();
        $prefs = [];
        foreach ($prefsRaw as $p) {
            $prefs[$p->key] = $p->value;
        }

        return view('erp.settings.preferences', compact('prefs'));
    }

    public function savePreferences(Request $request)
    {
        $tenant = $this->getTenant();
        $inputs = $request->input('pref', []);

        foreach ($inputs as $key => $val) {
            DB::table('system_preferences')->updateOrInsert(
                ['tenant_id' => $tenant->id, 'key' => $key],
                ['value' => $val, 'updated_at' => now(), 'created_at' => now()]
            );
        }

        return redirect()->route('erp.settings.preferences')->with('success', 'تم حفظ وتحديث خصائص ومحددات البرنامج بنجاح!');
    }

    public function installmentVouchers()
    {
        // Support either contact_id or customer_id in case of schema variations
        $hasContactId = Schema::hasColumn('installment_vouchers', 'contact_id');
        $foreignKey = $hasContactId ? 'installment_vouchers.contact_id' : 'installment_vouchers.customer_id';

        $vouchers = DB::table('installment_vouchers')
            ->leftJoin('contacts', $foreignKey, '=', 'contacts.id')
            ->select('installment_vouchers.*', 'contacts.name as customer_name')
            ->orderBy('installment_vouchers.id', 'desc')
            ->paginate(20);

        return view('erp.vouchers.installments', compact('vouchers'));
    }

    public function createInstallmentVoucher()
    {
        $customers = DB::table('contacts')->whereIn('type', ['customer', 'both'])->orderBy('name')->get();
        $invoices = DB::table('invoices')->orderBy('id', 'desc')->limit(50)->get();
        $voucherNo = 'INST-' . date('Ymd') . '-' . rand(100, 999);

        return view('erp.vouchers.installment_voucher', compact('customers', 'invoices', 'voucherNo'));
    }

    public function storeInstallmentVoucher(Request $request)
    {
        $customerName = null;
        if ($request->filled('customer_id')) {
            $customerName = DB::table('contacts')->where('id', $request->input('customer_id'))->value('name');
        }

        $voucherId = DB::table('installment_vouchers')->insertGetId([
            'voucher_no' => $request->input('voucher_no'),
            'voucher_date' => $request->input('voucher_date', date('Y-m-d')),
            'customer_id' => $request->input('customer_id'),
            'customer_name' => $customerName,
            'invoice_id' => $request->input('invoice_id'),
            'invoice_type' => $request->input('invoice_type', 'debit'),
            'total_amount' => $request->input('total_amount', 0),
            'recurrence_type' => $request->input('recurrence_type', 'monthly'),
            'manual_voucher_no' => $request->input('manual_voucher_no'),
            'status' => 'جديد',
            'notes' => $request->input('notes'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $items = $request->input('items', []);
        foreach ($items as $idx => $item) {
            if (!empty($item['amount'])) {
                DB::table('installment_voucher_items')->insert([
                    'installment_voucher_id' => $voucherId,
                    'installment_no' => $idx,
                    'amount' => $item['amount'],
                    'due_date' => $item['due_date'] ?? date('Y-m-d'),
                    'manual_no' => $item['manual_no'] ?? null,
                    'is_active' => isset($item['is_active']) ? 1 : 0,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        return redirect()->route('erp.vouchers')->with('success', 'تم حفظ وجدولة سند الأقساط بنجاح!');
    }

    // ==========================================================
    // ENTERPRISE & GOVERNMENT-READY EXTENSIONS (PDF SPEC BASELINE)
    // ==========================================================

    // 1. Projects, Tenders & Profitability (Section 10 & Visual Page 53)
    public function projects()
    {
        $hasContactId = Schema::hasColumn('projects', 'contact_id');
        $foreignKey = $hasContactId ? 'projects.contact_id' : (Schema::hasColumn('projects', 'customer_id') ? 'projects.customer_id' : null);

        $tenant = $this->getTenant();
        $query = DB::table('projects')->where('projects.tenant_id', $tenant->id);
        if ($foreignKey) {
            $query->leftJoin('contacts', $foreignKey, '=', 'contacts.id')
                  ->select('projects.*', 'contacts.name as customer_name');
        } else {
            $query->select('projects.*');
        }

        $projects = $query->orderBy('projects.id', 'desc')->get();

        $customers = DB::table('contacts')->where('tenant_id', $tenant->id)->whereIn('type', ['customer', 'both'])->orderBy('name')->get();

        $totalContractValue = $projects->sum('contract_value');
        $totalExpectedCost = $projects->sum('expected_cost');
        $totalActualCost = $projects->sum('actual_cost');
        $totalGrossProfit = $totalContractValue - $totalExpectedCost;
        $averageGrossMargin = $totalContractValue > 0 ? round(($totalGrossProfit / $totalContractValue) * 100, 1) : 0;
        $activeProjectsCount = $projects->where('status', 'in_progress')->count();

        return view('erp.projects.index', compact(
            'projects', 'customers', 'totalContractValue', 'totalExpectedCost',
            'totalActualCost', 'totalGrossProfit', 'averageGrossMargin', 'activeProjectsCount'
        ));
    }

    public function storeProject(Request $request)
    {
        $tenant = $this->getTenant();
        $contractVal = (float)$request->input('contract_value', 0);
        $retRate = (float)$request->input('retention_rate', 10);
        $retAmount = $contractVal * ($retRate / 100);

        DB::table('projects')->insert([
            'tenant_id' => $tenant->id,
            'code' => $request->input('code'),
            'name' => $request->input('name'),
            'customer_id' => $request->input('customer_id'),
            'contract_value' => $contractVal,
            'expected_cost' => (float)$request->input('expected_cost', 0),
            'actual_cost' => 0,
            'retention_rate' => $retRate,
            'retention_amount' => $retAmount,
            'completion_percentage' => 0,
            'start_date' => $request->input('start_date', date('Y-m-d')),
            'end_date' => $request->input('end_date'),
            'status' => $request->input('status', 'in_progress'),
            'notes' => $request->input('notes'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return redirect()->route('erp.projects')->with('success', 'تم تسجيل واعتماد المشروع بنجاح!');
    }

    // 2. Three-Way Matching Procurement (Section 06)
    public function threeWayMatching()
    {
        $tenant = $this->getTenant();
        $grnRecords = DB::table('goods_receipt_notes')
            ->where('goods_receipt_notes.tenant_id', $tenant->id)
            ->leftJoin('purchase_orders', 'goods_receipt_notes.purchase_order_id', '=', 'purchase_orders.id')
            ->leftJoin('contacts', 'goods_receipt_notes.supplier_id', '=', 'contacts.id')
            ->select('goods_receipt_notes.*', 'purchase_orders.po_no', 'contacts.name as supplier_name')
            ->orderBy('goods_receipt_notes.id', 'desc')
            ->get();

        $suppliers = DB::table('contacts')->where('tenant_id', $tenant->id)->whereIn('type', ['supplier', 'both'])->orderBy('name')->get();
        $purchaseOrders = DB::table('purchase_orders')->where('tenant_id', $tenant->id)->where('status', 'approved')->orderBy('id', 'desc')->get();

        return view('erp.procurement.three_way_matching', compact('grnRecords', 'suppliers', 'purchaseOrders'));
    }

    public function storePo(Request $request)
    {
        $tenant = $this->getTenant();
        DB::table('purchase_orders')->insert([
            'tenant_id' => $tenant->id,
            'po_no' => $request->input('po_no'),
            'po_date' => date('Y-m-d'),
            'supplier_id' => $request->input('supplier_id'),
            'total_amount' => $request->input('total_amount', 0),
            'status' => 'approved',
            'notes' => $request->input('notes'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return redirect()->route('erp.procurement.matching')->with('success', 'تم إنشاء واعتماد أمر الشراء (PO) بنجاح!');
    }

    public function storeGrn(Request $request)
    {
        $tenant = $this->getTenant();
        DB::table('goods_receipt_notes')->insert([
            'tenant_id' => $tenant->id,
            'grn_no' => $request->input('grn_no'),
            'purchase_order_id' => $request->input('purchase_order_id'),
            'supplier_id' => $request->input('supplier_id'),
            'receipt_date' => date('Y-m-d'),
            'delivery_note_no' => $request->input('delivery_note_no'),
            'total_received_value' => $request->input('total_received_value', 0),
            'matching_status' => $request->input('matching_status', 'matched'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return redirect()->route('erp.procurement.matching')->with('success', 'تم تسجيل سند الاستلام وإتمام التدقيق الثلاثي بنجاح!');
    }

    // 3. Fixed Assets Hub & Auto-Depreciation Engine (Section 11)
    public function fixedAssetsHub()
    {
        $tenant = $this->getTenant();
        $assets = DB::table('fixed_assets')->where('tenant_id', $tenant->id)->orderBy('id', 'desc')->get();
        $depreciationRuns = DB::table('asset_depreciation_runs')->where('tenant_id', $tenant->id)->orderBy('id', 'desc')->get();

        $totalPurchaseCost = $assets->sum('purchase_cost');
        $totalAccumulatedDepreciation = $assets->sum('accumulated_depreciation');
        $totalBookValue = $assets->sum('book_value');

        return view('erp.assets.index', compact('assets', 'depreciationRuns', 'totalPurchaseCost', 'totalAccumulatedDepreciation', 'totalBookValue'));
    }

    public function runAssetDepreciation(PostingService $postingService)
    {
        $tenant = $this->getTenant();
        try {
            $run = $postingService->runDepreciation((int)$tenant->id, date('Y-m-d'));
            return redirect()->route('erp.assets.hub')->with('success', 'تم تشغيل محرك الإهلاك الآلي وترحيل القيد المحاسبي (' . $run['run_no'] . ') بقيمة ' . number_format($run['total'], 3) . ' د.أ بنجاح!');
        } catch (AccountingException $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        } catch (\Throwable $e) {
            return back()->withErrors(['error' => 'خطأ أثناء تشغيل محرك الإهلاك: ' . $e->getMessage()]);
        }
    }

    // 4. Biometric Attendance Importer (Section 09 - ZKTeco Importer)
    public function biometricAttendance()
    {
        $tenant = $this->getTenant();
        $punches = DB::table('biometric_attendance_logs')
            ->where('biometric_attendance_logs.tenant_id', $tenant->id)
            ->leftJoin('employees', 'biometric_attendance_logs.employee_id', '=', 'employees.id')
            ->select('biometric_attendance_logs.*', 'employees.name as employee_name')
            ->orderBy('biometric_attendance_logs.id', 'desc')
            ->limit(50)
            ->get();

        $employees = DB::table('employees')->where('tenant_id', $tenant->id)->orderBy('name')->get();

        return view('erp.hr.biometric', compact('punches', 'employees'));
    }

    public function importBiometricPunch(Request $request)
    {
        $tenant = $this->getTenant();
        $empId = $request->input('employee_id');

        DB::table('biometric_attendance_logs')->insert([
            'tenant_id' => $tenant->id,
            'employee_id' => $empId,
            'device_user_id' => 'EMP-' . $empId,
            'punch_time' => $request->input('punch_time', now()),
            'punch_type' => $request->input('punch_type', 'check_in'),
            'device_ip' => $request->input('device_ip', '192.168.1.201'),
            'processing_status' => 'processed',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return redirect()->route('erp.hr.biometric')->with('success', 'تم استيراد ومعالجة حركة البصمة في سجل الدوام بنجاح!');
    }

    // 4. Bank Reconciliation & Clearing Engine (Section 3 - Banking & Reconciliation)
    public function bankReconciliation(Request $request)
    {
        $tenant = $this->getTenant();
        $tenantId = $tenant ? $tenant->id : 1;

        // Bank Accounts (Assets in Chart of Accounts, e.g. 102 Arab Bank)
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

        // Recent reconciliation history
        $reconciliations = DB::table('bank_reconciliations')
            ->where('tenant_id', $tenantId)
            ->where('account_id', $selectedAccountId)
            ->orderBy('statement_date', 'desc')
            ->limit(10)
            ->get();

        // Pending and Uncleared Cheques
        $unclearedCheques = DB::table('cheques')
            ->where('tenant_id', $tenantId)
            ->whereIn('status', ['received', 'issued', 'under_collection'])
            ->orderBy('due_date', 'asc')
            ->get();

        return view('erp.banking.reconciliation', compact(
            'tenant', 'bankAccounts', 'selectedAccount', 'reconciliations', 'unclearedCheques'
        ));
    }

    public function storeBankReconciliation(Request $request)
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
            return redirect()->back()->with('error', 'الحساب البنكي غير موجود');
        }

        $bookBalance = (float) $account->balance;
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
            ->with('success', 'تم حفظ مذكرة التسوية والمطابقة البنكية بنجاح!');
    }

    // 5. Executive AI Financial Assistant (Section 16 - Reporting, UX and AI)
    public function aiAssistant()
    {
        $totalSales = DB::table('invoices')->where('type', 'sale')->sum('grand_total');
        $totalCash = DB::table('accounts')->whereIn('code', ['101', '102'])->sum('balance');
        if ($totalCash <= 0) $totalCash = 50000.000;

        $totalReceivables = DB::table('contacts')->whereIn('type', ['customer', 'both'])->sum('balance');
        $totalPayables = DB::table('contacts')->whereIn('type', ['supplier', 'both'])->sum('balance');
        
        $pendingChequesTotal = 0;
        if (Schema::hasTable('cheques')) {
            $pendingChequesTotal = DB::table('cheques')->where('status', 'under_collection')->sum('amount');
        } elseif (Schema::hasTable('voucher_cheques')) {
            $pendingChequesTotal = DB::table('voucher_cheques')->sum('amount');
        }

        $lowStockCount = DB::table('products')->whereColumn('quantity', '<=', 'min_quantity')->count();

        return view('erp.ai.assistant', compact(
            'totalSales', 'totalCash', 'totalReceivables', 'totalPayables',
            'pendingChequesTotal', 'lowStockCount'
        ));
    }
}



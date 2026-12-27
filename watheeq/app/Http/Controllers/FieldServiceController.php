<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesTenant;
use App\Services\Accounting\AccountingException;
use App\Services\Accounting\AuditService;
use App\Services\Accounting\JournalService;
use App\Services\Accounting\Money;
use App\Support\ErrorSanitizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class FieldServiceController extends Controller
{
    use ResolvesTenant;

    public function index()
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant ? $tenant->id : 1);

        $orders = Schema::hasTable('field_service_orders')
            ? DB::table('field_service_orders')->where('tenant_id', $tenantId)->orderBy('id', 'desc')->get()
            : collect();

        $customers = DB::table('contacts')
            ->where('tenant_id', $tenantId)
            ->whereIn('type', ['customer', 'both'])
            ->orderBy('name')
            ->get();

        return view('erp.field_service.index', compact('tenant', 'orders', 'customers'));
    }

    public function store(Request $request)
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant ? $tenant->id : 1);

        $v = $request->validate([
            'contact_id' => 'nullable|integer',
            'customer_name' => 'required_without:contact_id|nullable|string|max:150',
            'technician_name' => 'nullable|string|max:120',
            'service_type' => 'required|string|max:100',
            'scheduled_date' => 'nullable|date',
            'service_fee' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string|max:1000',
        ]);

        $customerName = trim((string) ($v['customer_name'] ?? ''));
        $contact = null;
        if (!empty($v['contact_id'])) {
            $contact = DB::table('contacts')
                ->where('tenant_id', $tenantId)
                ->where('id', (int) $v['contact_id'])
                ->first();
            if (!$contact) {
                return back()->withInput()->with('error', t('العميل المحدد غير موجود في هذه المنشأة.'));
            }
            $customerName = (string) $contact->name;
        }

        if ($customerName === '') {
            return back()->withInput()->with('error', t('يرجى تحديد اسم العميل.'));
        }

        $orderNo = 'FSO-' . date('Ymd') . '-' . random_int(100, 999);
        $notes = trim((string) ($v['notes'] ?? ''));
        if ($contact && !str_contains($notes, 'contact_id:')) {
            $notes = trim($notes . ($notes !== '' ? ' | ' : '') . "[contact_id:{$contact->id}]");
        }

        $row = [
            'tenant_id' => $tenantId,
            'order_no' => $orderNo,
            'customer_name' => $customerName,
            'technician_name' => $v['technician_name'] ?? null,
            'service_type' => $v['service_type'],
            'scheduled_date' => $v['scheduled_date'] ?? date('Y-m-d'),
            'service_fee' => Money::round((float) ($v['service_fee'] ?? 0)),
            'status' => 'scheduled',
            'notes' => $notes !== '' ? $notes : null,
            'created_at' => now(),
            'updated_at' => now(),
        ];
        if ($contact && Schema::hasColumn('field_service_orders', 'contact_id')) {
            $row['contact_id'] = (int) $contact->id;
        }

        DB::table('field_service_orders')->insert($row);

        return back()->with('success', t('تم إنشاء أمر الخدمة الميدانية (:no) بنجاح.', ['no' => $orderNo]));
    }

    public function updateStatus(Request $request, int $id, JournalService $journals)
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant ? $tenant->id : 1);

        $v = $request->validate([
            'status' => 'required|in:scheduled,in_progress,completed,cancelled',
            'reason' => 'nullable|string|max:255',
        ]);

        $order = DB::table('field_service_orders')
            ->where('id', $id)
            ->where('tenant_id', $tenantId)
            ->first();

        if (!$order) {
            return back()->with('error', t('أمر الخدمة غير موجود.'));
        }

        $current = (string) ($order->status ?? 'scheduled');
        $target = (string) $v['status'];

        // Idempotent no-op if status is unchanged
        if ($current === $target) {
            return back()->with('success', t('تم تحديث حالة أمر الخدمة.'));
        }

        // QA-069: Strict state machine — cancelled is terminal; completed can only be reversed to cancelled
        if ($current === 'cancelled') {
            return back()->with('error', t('لا يمكن تغيير حالة أمر خدمة ملغى.'));
        }
        if ($current === 'completed' && $target !== 'cancelled') {
            return back()->with('error', t('لا يمكن إرجاع أمر خدمة مكتمل إلى حالة سابقة؛ يمكنك فقط إلغاؤه بعكس القيد المحاسبي.'));
        }

        $fee = Money::round((float) ($order->service_fee ?? 0));
        $cancelReason = trim((string) ($v['reason'] ?? '')) ?: t('إلغاء أمر خدمة ميدانية مكتمل (:no)', ['no' => $order->order_no]);

        try {
            DB::transaction(function () use ($tenantId, $id, $order, $current, $target, $fee, $cancelReason, $journals): void {
                $locked = DB::table('field_service_orders')
                    ->where('id', $id)
                    ->where('tenant_id', $tenantId)
                    ->lockForUpdate()
                    ->first();

                if (!$locked) {
                    throw new AccountingException(t('أمر الخدمة غير موجود.'));
                }

                // Resolve linked contact (via column or exact tenant contact name) to keep AR subledger in sync
                $linkedContact = null;
                if (Schema::hasColumn('field_service_orders', 'contact_id') && !empty($locked->contact_id)) {
                    $linkedContact = DB::table('contacts')
                        ->where('tenant_id', $tenantId)
                        ->where('id', (int) $locked->contact_id)
                        ->first();
                }
                if (!$linkedContact && !empty($locked->customer_name)) {
                    $linkedContact = DB::table('contacts')
                        ->where('tenant_id', $tenantId)
                        ->where('name', $locked->customer_name)
                        ->first();
                }

                if ($target === 'completed' && $fee >= 0.001) {
                    $journals->post(
                        $tenantId,
                        date('Y-m-d'),
                        'إيراد صيانة ميدانية (' . $locked->order_no . ') - ' . $locked->customer_name,
                        [
                            ['role' => 'receivable', 'debit' => $fee, 'description' => 'ذمة صيانة — ' . $locked->customer_name],
                            ['role' => 'revenue', 'credit' => $fee, 'description' => $locked->service_type],
                        ],
                        [
                            'source_type' => 'field_service',
                            'source_id' => $id,
                            'posting_key' => "field_service:{$tenantId}:{$id}",
                        ]
                    );
                    if ($linkedContact) {
                        DB::table('contacts')
                            ->where('tenant_id', $tenantId)
                            ->where('id', (int) $linkedContact->id)
                            ->increment('balance', $fee);
                    }
                } elseif ($current === 'completed' && $target === 'cancelled') {
                    // QA-069: Reverse posted revenue GL atomically when cancelling a completed order!
                    $postedJe = DB::table('journal_entries')
                        ->where('tenant_id', $tenantId)
                        ->where('source_type', 'field_service')
                        ->where('source_id', $id)
                        ->where('status', 'posted')
                        ->orderByDesc('id')
                        ->first();

                    if ($postedJe) {
                        $journals->reverse((int) $postedJe->id, $cancelReason, date('Y-m-d'), true);
                    }
                    if ($linkedContact && $fee >= 0.001) {
                        DB::table('contacts')
                            ->where('tenant_id', $tenantId)
                            ->where('id', (int) $linkedContact->id)
                            ->decrement('balance', $fee);
                    }
                }

                DB::table('field_service_orders')
                    ->where('id', $id)
                    ->where('tenant_id', $tenantId)
                    ->update(['status' => $target, 'updated_at' => now()]);

                AuditService::log(
                    'field_service.status_changed',
                    'field_service_order',
                    $id,
                    ['status' => $current],
                    ['status' => $target, 'fee' => $fee],
                    $target === 'cancelled' ? $cancelReason : null,
                    $tenantId
                );
            });
        } catch (AccountingException $e) {
            return back()->with('error', ErrorSanitizer::message($e, 'field_service.status'));
        }

        return back()->with('success', $current === 'completed' && $target === 'cancelled'
            ? t('تم إلغاء أمر الخدمة وعكس القيد المحاسبي المرتبط بنجاح.')
            : t('تم تحديث حالة أمر الخدمة.'));
    }
}

<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesTenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SalesOrderController extends Controller
{
    use ResolvesTenant;

    public function storeQuotation(Request $request)
    {
        $tenant = $this->getTenant();
        $tenantId = $tenant ? (int) $tenant->id : 1;

        $v = $request->validate([
            'customer_id' => 'required|integer',
            'quote_date' => 'required|date',
            'valid_until' => 'nullable|date',
            'total_amount' => 'required|numeric|min:0',
        ]);

        if (!DB::table('contacts')->where('tenant_id', $tenantId)->where('id', (int) $v['customer_id'])->exists()) {
            return back()->withInput()->with('error', t('العميل المحدد غير موجود في هذه المنشأة.'));
        }

        $quoteNo = 'QT-' . date('Ymd') . '-' . random_int(100, 999);
        DB::table('quotations')->insert([
            'tenant_id' => $tenantId,
            'quote_no' => $quoteNo,
            'customer_id' => $v['customer_id'],
            'quote_date' => $v['quote_date'],
            'valid_until' => $v['valid_until'] ?? null,
            'total_amount' => $v['total_amount'],
            'status' => 'draft',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return back()->with('success', t('تم إنشاء عرض السعر (:no) بنجاح.', ['no' => $quoteNo]));
    }

    public function convertToOrder(int $quotationId)
    {
        $tenant = $this->getTenant();
        $tenantId = $tenant ? (int) $tenant->id : 1;

        $quote = DB::table('quotations')->where('id', $quotationId)->where('tenant_id', $tenantId)->first();
        if (!$quote) {
            abort(404);
        }
        if (($quote->status ?? '') === 'converted') {
            return back()->with('error', t('تم تحويل عرض السعر هذا إلى أمر بيع مسبقاً.'));
        }

        $orderNo = 'SO-' . date('Ymd') . '-' . random_int(100, 999);
        DB::table('sales_orders')->insert([
            'tenant_id' => $tenantId,
            'order_no' => $orderNo,
            'quotation_id' => $quote->id,
            'customer_id' => $quote->customer_id,
            'order_date' => date('Y-m-d'),
            'total_amount' => $quote->total_amount,
            'status' => 'confirmed',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('quotations')->where('id', $quote->id)->update(['status' => 'converted', 'updated_at' => now()]);

        return back()->with('success', t('تم تحويل عرض السعر إلى أمر بيع (:no).', ['no' => $orderNo]));
    }
}

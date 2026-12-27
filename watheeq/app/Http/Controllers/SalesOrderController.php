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

    public function printQuotation(int $quotationId)
    {
        $tenant = $this->getTenant();
        $tenantId = $tenant ? (int) $tenant->id : 1;

        $quotation = DB::table('quotations')
            ->where('id', $quotationId)
            ->where('tenant_id', $tenantId)
            ->first();
        if (!$quotation) {
            abort(404);
        }

        $customer = !empty($quotation->customer_id)
            ? DB::table('contacts')->where('id', $quotation->customer_id)->where('tenant_id', $tenantId)->first()
            : null;

        $printTemplate = \App\Services\Platform\PrintTemplateService::forDocument('sales_quotation', $tenantId);
        $taxRate = (float) ($tenant->tax_rate ?? 16);
        $totalAmount = (float) ($quotation->total_amount ?? 0);

        // Try loading latest version items if quotation_versions has structured JSON items
        $lines = [];
        if (\Illuminate\Support\Facades\Schema::hasTable('quotation_versions')) {
            $latestVersion = DB::table('quotation_versions')
                ->where('quotation_id', $quotation->id)
                ->orderByDesc('version_no')
                ->first();
            $rawItems = $latestVersion && !empty($latestVersion->items_json)
                ? (json_decode((string) $latestVersion->items_json, true) ?: [])
                : [];
            foreach ($rawItems as $it) {
                $qty = (float) ($it['quantity'] ?? ($it['qty'] ?? 1));
                $price = (float) ($it['unit_price'] ?? ($it['price'] ?? 0));
                $net = (float) ($it['subtotal'] ?? ($qty * $price));
                $tax = (float) ($it['tax_amount'] ?? round($net * ($taxRate / 100), 3));
                $lines[] = [
                    'code' => (string) ($it['code'] ?? ($it['product_code'] ?? '')),
                    'name' => (string) ($it['name'] ?? ($it['product_name'] ?? t('بند عرض سعر'))),
                    'description' => (string) ($it['description'] ?? ''),
                    'unit' => (string) ($it['unit'] ?? ''),
                    'image' => $it['image'] ?? null,
                    'qty' => $qty,
                    'price' => $price,
                    'discount' => (float) ($it['discount'] ?? 0),
                    'discount_pct' => (float) ($it['discount_pct'] ?? 0),
                    'net' => $net,
                    'tax' => $tax,
                    'tax_rate' => $taxRate,
                    'total' => $net + $tax,
                ];
            }
        }

        if (empty($lines)) {
            $divisor = 1 + ($taxRate / 100);
            $net = $divisor > 0 ? round($totalAmount / $divisor, 3) : $totalAmount;
            $tax = round($totalAmount - $net, 3);
            $lines[] = [
                'code' => '',
                'name' => t('عرض السعر رقم :no', ['no' => $quotation->quote_no]),
                'description' => (string) ($quotation->notes ?? ''),
                'unit' => '',
                'image' => null,
                'qty' => 1,
                'price' => $net,
                'discount' => 0.0,
                'discount_pct' => 0.0,
                'net' => $net,
                'tax' => $tax,
                'tax_rate' => $taxRate,
                'total' => $totalAmount,
            ];
            $subtotal = $net;
            $taxTotal = $tax;
            $grandTotal = $totalAmount;
        } else {
            $subtotal = round(array_sum(array_column($lines, 'net')), 3);
            $taxTotal = round(array_sum(array_column($lines, 'tax')), 3);
            $grandTotal = round($subtotal + $taxTotal, 3);
        }

        $quoteTotals = compact('subtotal', 'taxTotal', 'grandTotal');
        $renderedHeader = \App\Services\Platform\PrintTemplateService::renderMergeTags(
            (string) ($printTemplate->header_html ?? ''),
            $tenant,
            null,
            $customer
        );
        $renderedNotes = \App\Services\Platform\PrintTemplateService::renderMergeTags(
            (string) ($printTemplate->notes_html ?? ''),
            $tenant,
            null,
            $customer
        );
        $issuerName = session('active_user_name') ?: null;

        return view('erp.quotation_print', compact(
            'tenant',
            'quotation',
            'customer',
            'lines',
            'quoteTotals',
            'printTemplate',
            'renderedHeader',
            'renderedNotes',
            'issuerName'
        ));
    }
}

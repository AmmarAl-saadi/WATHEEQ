<!DOCTYPE html>
<html lang="{{ app()->getLocale() === 'en' ? 'en' : 'ar' }}" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ t('بوابة العميل | وثيق ERP') }}</title>
    <style>
        body { font-family: system-ui, -apple-system, 'Segoe UI', sans-serif; background: #F8F9FA; color: #1F2E4A; margin: 0; padding: 24px; }
        .card { max-width: 860px; margin: 0 auto; background: #fff; border: 1px solid #E6E7E9; border-radius: 16px; padding: 24px; }
        h1 { font-size: 20px; margin: 0 0 4px; }
        p.sub { color: #6B7280; font-size: 12px; margin: 0 0 20px; }
        .table-wrap { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; font-size: 12px; }
        th { background: #1F2E4A; color: #fff; text-align: inherit; padding: 8px; }
        td { padding: 8px; border-bottom: 1px solid #EEF0F2; }
        .empty { color: #9CA3AF; text-align: center; padding: 24px; }
        .total { margin-top: 16px; font-size: 14px; font-weight: 700; }
        .expired { background: #FFF1F2; border: 1px solid #FECDD3; color: #9F1239; padding: 16px; border-radius: 12px; font-size: 13px; }
    </style>
</head>
<body>
    <div class="card">
        <h1>{{ t('بوابة العميل') }}</h1>

        @if($expired)
            <p class="sub">{{ t('وثيق لإدارة الأعمال') }}</p>
            <div class="expired">{{ t('انتهت صلاحية هذا الرابط أو تم استخدامه مسبقاً. يرجى طلب رابط جديد من إدارة الشركة.') }}</div>
        @else
            <p class="sub">{{ $customer->name ?? t('عميل') }} — {{ t('كشف الفواتير والمستحقات') }}</p>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>{{ t('رقم الفاتورة') }}</th>
                            <th>{{ t('التاريخ') }}</th>
                            <th>{{ t('الإجمالي') }}</th>
                            <th>{{ t('الحالة') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($invoices as $invoice)
                            <tr>
                                <td>{{ $invoice->invoice_no }}</td>
                                <td>{{ $invoice->date }}</td>
                                <td>{{ number_format($invoice->grand_total ?? 0, 3) }}</td>
                                <td>{{ $invoice->status ?? $invoice->document_status }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="empty">{{ t('لا توجد فواتير') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="total">{{ t('إجمالي المستحق:') }} {{ number_format($outstanding, 3) }}</div>
        @endif
    </div>
</body>
</html>

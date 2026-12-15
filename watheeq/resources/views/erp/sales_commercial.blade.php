@extends('layouts.app')

@section('title', t('الدورة التجارية للبيع | وثيق ERP'))

@section('content')
<div class="space-y-6">
    <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm">
        <h2 class="text-xl font-bold text-[#1F2E4A]">{{ t('الدورة التجارية: إصدارات العروض والحجوزات وإشعارات الخصم') }}</h2>
        <p class="text-xs text-gray-500">{{ t('تجميد الإصدارات، المتاح للوعد بعد الحجز، وخصم المورد بقيد محاسبي متوازن') }}</p>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
            <div class="px-4 py-3 border-b bg-gray-50 font-bold text-sm text-[#1F2E4A]">{{ t('إصدارات عروض الأسعار') }}</div>
            <div class="overflow-x-auto">
                <table class="w-full text-right text-xs">
                    <thead class="bg-[#1F2E4A] text-white">
                        <tr>
                            <th class="py-2 px-3">{{ t('العرض') }}</th>
                            <th class="py-2 px-3">{{ t('الإصدار') }}</th>
                            <th class="py-2 px-3">{{ t('السبب') }}</th>
                            <th class="py-2 px-3">{{ t('مجمّد') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse($versions as $version)
                        <tr>
                            <td class="py-2 px-3 font-mono">{{ $version->quote_no }}</td>
                            <td class="py-2 px-3 font-bold">v{{ $version->version }}</td>
                            <td class="py-2 px-3">{{ $version->change_reason }}</td>
                            <td class="py-2 px-3">{{ $version->frozen_at ? t('نعم') : t('لا') }}</td>
                        </tr>
                        @empty
                        <tr><td colspan="4" class="py-6 text-center text-gray-400">{{ t('لا توجد إصدارات بعد') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <form action="{{ route('erp.sales.commercial') }}" method="GET" class="hidden"></form>
            <div class="p-3 border-t bg-gray-50">
                <form action="" method="POST" class="flex flex-wrap gap-2 text-xs" id="versionForm">
                    @csrf
                    <select id="quotationSelect" class="p-2 border rounded-lg bg-white">
                        @foreach($quotations as $quotation)
                            <option value="{{ $quotation->id }}">{{ $quotation->quote_no }}</option>
                        @endforeach
                    </select>
                    <input type="number" step="0.001" name="total" required placeholder="{{ t('الإجمالي') }}" class="p-2 border rounded-lg bg-white font-mono w-32">
                    <input type="text" name="reason" required placeholder="{{ t('سبب التغيير') }}" class="p-2 border rounded-lg bg-white">
                    <button type="submit" class="px-3 py-2 bg-[#1F2E4A] text-white font-bold rounded-lg">{{ t('إصدار جديد') }}</button>
                </form>
                <script>
                    document.getElementById('quotationSelect').addEventListener('change', function () {
                        document.getElementById('versionForm').action = '/commercial/quotations/' + this.value + '/versions';
                    });
                    document.getElementById('versionForm').action = '/commercial/quotations/' + document.getElementById('quotationSelect').value + '/versions';
                </script>
            </div>
        </div>

        <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
            <div class="px-4 py-3 border-b bg-gray-50 font-bold text-sm text-[#1F2E4A]">{{ t('حجوزات المخزون') }}</div>
            <div class="overflow-x-auto">
                <table class="w-full text-right text-xs">
                    <thead class="bg-[#1F2E4A] text-white">
                        <tr>
                            <th class="py-2 px-3">{{ t('الصنف') }}</th>
                            <th class="py-2 px-3">{{ t('المستند') }}</th>
                            <th class="py-2 px-3">{{ t('الكمية') }}</th>
                            <th class="py-2 px-3">{{ t('الحالة') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse($reservations as $reservation)
                        <tr>
                            <td class="py-2 px-3 font-bold">{{ $reservation->product_name ?? $reservation->product_id }}</td>
                            <td class="py-2 px-3 font-mono">{{ $reservation->document_type }}#{{ $reservation->document_id }}</td>
                            <td class="py-2 px-3 font-mono">{{ number_format($reservation->qty, 3) }}</td>
                            <td class="py-2 px-3">{{ $reservation->status }}</td>
                        </tr>
                        @empty
                        <tr><td colspan="4" class="py-6 text-center text-gray-400">{{ t('لا توجد حجوزات') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="p-3 border-t bg-gray-50 grid grid-cols-1 sm:grid-cols-2 gap-3">
                <form action="{{ route('erp.sales.reservations.store') }}" method="POST" class="space-y-2 text-xs">
                    @csrf
                    <input type="number" name="warehouse_id" required value="1" min="1" placeholder="{{ t('رقم المستودع') }}" class="w-full p-2 border rounded-lg bg-white font-mono">
                    <select name="product_id" required class="w-full p-2 border rounded-lg bg-white">
                        @foreach($products as $product)
                            <option value="{{ $product->id }}">{{ $product->name }}</option>
                        @endforeach
                    </select>
                    <div class="flex gap-2">
                        <input type="text" name="document_type" required value="sales_order" class="p-2 border rounded-lg bg-white w-28">
                        <input type="number" name="document_id" required placeholder="{{ t('رقم المستند') }}" class="p-2 border rounded-lg bg-white font-mono w-24">
                        <input type="number" step="0.001" name="qty" required placeholder="{{ t('الكمية') }}" class="p-2 border rounded-lg bg-white font-mono w-24">
                    </div>
                    <button type="submit" class="w-full py-2 bg-[#1F2E4A] text-white font-bold rounded-lg">{{ t('حجز') }}</button>
                </form>
                <form action="{{ route('erp.sales.reservations.release') }}" method="POST" class="space-y-2 text-xs">
                    @csrf
                    <input type="text" name="document_type" required value="sales_order" class="w-full p-2 border rounded-lg bg-white">
                    <input type="number" name="document_id" required placeholder="{{ t('رقم المستند') }}" class="w-full p-2 border rounded-lg bg-white font-mono">
                    <button type="submit" class="w-full py-2 bg-gray-800 text-white font-bold rounded-lg">{{ t('تحرير الحجوزات') }}</button>
                </form>
            </div>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div class="lg:col-span-2 bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
            <div class="px-4 py-3 border-b bg-gray-50 font-bold text-sm text-[#1F2E4A]">{{ t('إشعارات الخصم من الموردين') }}</div>
            <div class="overflow-x-auto">
                <table class="w-full text-right text-xs">
                    <thead class="bg-[#1F2E4A] text-white">
                        <tr>
                            <th class="py-2 px-3">{{ t('الرقم') }}</th>
                            <th class="py-2 px-3">{{ t('المورد') }}</th>
                            <th class="py-2 px-3">{{ t('السبب') }}</th>
                            <th class="py-2 px-3">{{ t('الإجمالي') }}</th>
                            <th class="py-2 px-3">{{ t('القيد') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse($debitNotes as $note)
                        <tr>
                            <td class="py-2 px-3 font-mono">#{{ $note->id }}</td>
                            <td class="py-2 px-3">{{ $note->supplier_id }}</td>
                            <td class="py-2 px-3">{{ $note->reason }}</td>
                            <td class="py-2 px-3 font-mono">{{ number_format($note->total, 3) }}</td>
                            <td class="py-2 px-3 font-mono">{{ $note->journal_entry_id ?? '—' }}</td>
                        </tr>
                        @empty
                        <tr><td colspan="5" class="py-6 text-center text-gray-400">{{ t('لا توجد إشعارات خصم') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4 space-y-2 text-xs">
            <h3 class="font-bold text-sm text-[#1F2E4A]">{{ t('إشعار خصم جديد') }}</h3>
            <form action="{{ route('erp.sales.debit_notes.store') }}" method="POST" class="space-y-2">
                @csrf
                <select name="supplier_id" required class="w-full p-2 border rounded-lg bg-gray-50">
                    @foreach($suppliers as $supplier)
                        <option value="{{ $supplier->id }}">{{ $supplier->name }}</option>
                    @endforeach
                </select>
                <div class="grid grid-cols-2 gap-2">
                    <input type="number" step="0.001" name="subtotal" required placeholder="{{ t('الصافي') }}" class="p-2 border rounded-lg bg-gray-50 font-mono">
                    <input type="number" step="0.001" name="tax_amount" required value="0.000" class="p-2 border rounded-lg bg-gray-50 font-mono">
                </div>
                <select name="ap_account_id" required class="w-full p-2 border rounded-lg bg-gray-50">
                    @foreach($accounts as $account)
                        <option value="{{ $account->id }}">[{{ $account->code }}] {{ $account->name }}</option>
                    @endforeach
                </select>
                <select name="inventory_account_id" required class="w-full p-2 border rounded-lg bg-gray-50">
                    @foreach($accounts as $account)
                        <option value="{{ $account->id }}">[{{ $account->code }}] {{ $account->name }}</option>
                    @endforeach
                </select>
                <select name="tax_account_id" required class="w-full p-2 border rounded-lg bg-gray-50">
                    @foreach($accounts as $account)
                        <option value="{{ $account->id }}">[{{ $account->code }}] {{ $account->name }}</option>
                    @endforeach
                </select>
                <input type="text" name="reason" required placeholder="{{ t('السبب') }}" class="w-full p-2 border rounded-lg bg-gray-50">
                <button type="submit" class="w-full py-2 bg-[#1F2E4A] text-white font-bold rounded-lg">{{ t('ترحيل الإشعار') }}</button>
            </form>
        </div>
    </div>
</div>
@endsection

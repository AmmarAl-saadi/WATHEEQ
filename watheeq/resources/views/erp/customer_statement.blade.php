@extends('layouts.app')

@section('title', 'كشف حساب عميل مفصل | وثيق ERP')

@section('content')
<div class="space-y-4 font-sans text-xs" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">

    <!-- Action Bar -->
    <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm flex flex-col md:flex-row justify-between items-start md:items-center gap-3 no-print">
        <div>
            <h2 class="text-base font-black text-[#1F2E4A]">{{ t('كشف حساب مفصل لحركات الذمم (Statement of Account)') }}</h2>
            <p class="text-[11px] text-gray-500">{{ t('حركات الفواتير، المقبوضات، المردودات، ورصيد الذمة القائم للعميل:') }} <span class="font-bold text-gray-900">{{ $contact->name }}</span></p>
        </div>
        <div class="flex gap-2">
            <button onclick="window.print()" class="px-4 py-1.5 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded font-bold shadow-sm transition">
                {{ t('طباعة كشف الحساب (A4)') }}
            </button>
            <a href="{{ route('erp.contacts') }}" class="px-3 py-1.5 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded font-bold border transition">
                {{ t('العودة لدليل العملاء') }}
            </a>
        </div>
    </div>

    <!-- Official Printable Document Header -->
    <div id="printableA4Area" class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6 space-y-4">
        
        <!-- Corporate Header -->
        <div class="border-b-2 border-[#1F2E4A] pb-4 flex justify-between items-start">
            <div>
                <h1 class="text-xl font-black text-[#1F2E4A]">{{ $tenant->name ?? t('وثيق لإدارة الأعمال') }}</h1>
                <p class="text-xs text-gray-600 font-medium">{{ $tenant->name_en ?? 'National ERP System' }}</p>
                <p class="text-[11px] text-gray-500 mt-1">{{ t('الرقم الضريبي:') }} {{ $tenant->tax_number ?? '—' }} {{ t('| السجل التجاري:') }} {{ $tenant->commercial_register ?? $tenant->commercial_record ?? '—' }}</p>
            </div>
            <div class="text-end font-mono">
                <span class="px-2.5 py-1 bg-[#1F2E4A]/10 text-[#1F2E4A] font-bold rounded text-xs block mb-1">{{ t('كشف حساب ذمة عميل') }}</span>
                <span class="text-xs text-gray-500">{{ t('التاريخ:') }} {{ date('Y-m-d') }}</span>
            </div>
        </div>

        <!-- Contact Info Card -->
        <div class="bg-[#F8F9FA] p-3.5 rounded-xl border border-gray-200 grid grid-cols-2 md:grid-cols-4 gap-3 text-xs">
            <div>
                <span class="text-gray-500 block text-[10px]">{{ t('كود العميل:') }}</span>
                <span class="font-bold font-mono text-gray-800">{{ $contact->code }}</span>
            </div>
            <div>
                <span class="text-gray-500 block text-[10px]">{{ t('اسم العميل / الشركة:') }}</span>
                <span class="font-bold text-gray-900">{{ $contact->name }}</span>
            </div>
            <div>
                <span class="text-gray-500 block text-[10px]">{{ t('رقم الهاتف / الاتصال:') }}</span>
                <span class="font-bold font-mono text-gray-800">{{ $contact->phone ?? '-' }}</span>
            </div>
            <div>
                <span class="text-gray-500 block text-[10px]">{{ t('سقف حد الدين الائتماني:') }}</span>
                <span class="font-bold font-mono text-rose-700">{{ number_format((float) $contact->credit_limit, 3) }} {{ $tenant->currency ?? 'JOD' }}</span>
            </div>
        </div>

        <!-- Transactions Ledger Table -->
        @php
            $stmtRows = $statement['rows'] ?? [];
            $closingBalance = (float) ($statement['closing_balance'] ?? 0);
            $totalDebit = (float) ($statement['total_debit'] ?? 0);
            $totalCredit = (float) ($statement['total_credit'] ?? 0);
        @endphp
        <div class="overflow-x-auto border rounded-xl">
            <table class="w-full text-start text-xs">
                <thead class="bg-[#1F2E4A] text-white font-bold text-[11px]">
                    <tr>
                        <th class="py-2.5 px-3">{{ t('التاريخ') }}</th>
                        <th class="py-2.5 px-3">{{ t('رقم الحركة / المستند') }}</th>
                        <th class="py-2.5 px-3">{{ t('نوع الحركة') }}</th>
                        <th class="py-2.5 px-3">{{ t('البيان والشرح التفصيلي') }}</th>
                        <th class="py-2.5 px-3 text-end font-mono">{{ t('مدين (+)') }}</th>
                        <th class="py-2.5 px-3 text-end font-mono">{{ t('دائن (-)') }}</th>
                        <th class="py-2.5 px-3 text-end font-mono">{{ t('الرصيد التراكمي') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200 font-medium">
                    @forelse($stmtRows as $row)
                        <tr class="hover:bg-gray-50/80 transition">
                            <td class="py-2 px-3 font-mono text-gray-600">{{ $row->date }}</td>
                            <td class="py-2 px-3 font-mono font-bold text-[#1F2E4A]">{{ $row->ref }}</td>
                            <td class="py-2 px-3">
                                <span class="px-2 py-0.5 rounded text-[10px] font-bold {{ $row->badge }}">{{ $row->label }}</span>
                            </td>
                            <td class="py-2 px-3 text-gray-700">{{ $row->description }}</td>
                            <td class="py-2 px-3 text-end font-mono font-bold {{ $row->debit > 0 ? 'text-gray-900' : 'text-gray-400' }}">
                                {{ $row->debit > 0 ? number_format((float) $row->debit, 3) : '-' }}
                            </td>
                            <td class="py-2 px-3 text-end font-mono font-bold {{ $row->credit > 0 ? 'text-emerald-700' : 'text-gray-400' }}">
                                {{ $row->credit > 0 ? number_format((float) $row->credit, 3) : '-' }}
                            </td>
                            <td class="py-2 px-3 text-end font-mono font-black text-[#1F2E4A] bg-[#1F2E4A]/5">{{ number_format((float) $row->running_balance, 3) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="py-6 text-center text-gray-400">{{ t('لا توجد حركات مسجلة لهذا الحساب.') }}</td>
                        </tr>
                    @endforelse
                </tbody>
                @if(!empty($stmtRows))
                    <tfoot class="bg-gray-100 font-bold text-gray-900 border-t">
                        <tr>
                            <td colspan="4" class="py-2.5 px-3 text-end">{{ t('مجموع الحركات والرصيد النهائي:') }}</td>
                            <td class="py-2.5 px-3 text-end font-mono">{{ number_format($totalDebit, 3) }}</td>
                            <td class="py-2.5 px-3 text-end font-mono text-emerald-700">{{ number_format($totalCredit, 3) }}</td>
                            <td class="py-2.5 px-3 text-end font-mono font-black text-[#1F2E4A]">{{ number_format($closingBalance, 3) }}</td>
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>

        <!-- Closing Balance Summary Box -->
        <div class="bg-gray-50 p-4 rounded-xl border border-gray-200 flex flex-col sm:flex-row justify-between items-center gap-3">
            <div class="text-xs text-gray-600">
                <span class="font-bold">{{ t('الموقف المالي النهائي:') }}</span>
                {{ ($contact->type ?? '') === 'supplier' ? t('الرصيد المستحق للمورد حتى تاريخ') : t('الرصيد المستحق بذمة العميل حتى تاريخ') }} {{ date('Y-m-d') }}
            </div>
            <div class="flex items-center gap-3">
                <span class="font-black text-sm text-gray-800">{{ t('الرصيد الصافي القائم:') }}</span>
                <span class="font-mono font-black text-xl text-[#1F2E4A] bg-[#1F2E4A]/10 px-4 py-1 rounded-xl">
                    {{ number_format($closingBalance, 3) }} {{ $tenant->currency ?? 'JOD' }}
                </span>
            </div>
        </div>

    </div>

</div>
@endsection



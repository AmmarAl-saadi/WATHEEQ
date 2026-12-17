@extends('layouts.app')

@section('title', 'حافظة وعمليات الشيكات البنكية | وثيق ERP')

@section('content')
<div class="space-y-4 font-sans" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">

    <!-- Hesabate-Style Top Action Bar (Frame 5_3i) -->
    <div class="bg-white p-3 rounded-2xl border border-gray-200 shadow-sm flex flex-col md:flex-row justify-between items-start md:items-center gap-3 no-print">
        <div>
            <div class="flex items-center gap-2">
                <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-[#1F2E4A]/10 text-[#1F2E4A] border border-[#1F2E4A]/20">{{ t('البنوك والشيكات') }}</span>
                <span class="text-xs font-black text-gray-800">{{ t('عمليات الشيكات الصادرة والواردة وتواريخ الاستحقاق') }}</span>
            </div>
            <p class="text-[11px] text-gray-500 mt-0.5">{{ t('إدارة ومتابعة الشيكات الواردة، الصادرة، المجيرة، والمرتجعة في البنوك الأردنية') }}</p>
        </div>

        <div class="flex items-center gap-2 flex-wrap">
            <button onclick="document.getElementById('newChequeModal').classList.remove('hidden')" class="px-3.5 py-1.5 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded-xl text-xs font-bold transition shadow-sm">
                {{ t('+ تسجيل شيك جديد') }}
            </button>
            <button onclick="window.print()" class="px-3.5 py-1.5 border border-gray-300 hover:bg-gray-50 text-gray-700 rounded-xl text-xs font-bold transition">
                {{ t('طباعة الحافظة') }}
            </button>
        </div>
    </div>

    <!-- Hesabate Cheque Search & Filter Ribbon (Frame 5_3i exact) -->
    <div class="bg-[#F8F9FA] p-3 rounded-xl border border-gray-200 shadow-sm space-y-2.5 text-xs">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b pb-2">
            <span class="font-black text-xs text-[#1F2E4A]">{{ t('البحث عن الشيكات والفلترة السريعة:') }}</span>
            <div class="flex flex-wrap items-center gap-2 w-full sm:w-auto min-w-0">
                <span class="font-bold text-gray-600">{{ t('العملية المجمعة:') }}</span>
                <select id="bulkChequeAction" class="bg-white border rounded px-2 py-1 font-bold min-w-0 max-w-full flex-1 sm:flex-none">
                    <option value="">{{ t('اختر العملية...') }}</option>
                    <option value="clear">{{ t('تحصيل وصرف الشيكات المحددة') }}</option>
                    <option value="deposit">{{ t('إيداع في حساب البنك') }}</option>
                    <option value="endorse">{{ t('تجيير الشيك لمورد آخر') }}</option>
                    <option value="bounce">{{ t('تعليم كشيك مرتجع') }}</option>
                </select>
                <button type="button" onclick="applyBulkChequeAction()" class="px-3 py-1 bg-emerald-600 hover:bg-emerald-700 text-white font-bold rounded shrink-0">
                    {{ t('تطبيق') }}
                </button>
            </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-12 gap-2 items-center">
            <div class="md:col-span-3 flex items-center gap-2 min-w-0">
                <span class="w-16 shrink-0 font-bold text-gray-600 text-end">{{ t('الصندوق:') }}</span>
                <select class="flex-1 min-w-0 bg-white border border-gray-300 rounded px-2 py-1">
                    <option>{{ t('الكل (جميع الصناديق)') }}</option>
                    <option>{{ t('صندوق الشيكات الواردة - عمان') }}</option>
                    <option>{{ t('صندوق الشيكات - فرع إربد') }}</option>
                </select>
            </div>

            <div class="md:col-span-3 flex items-center gap-2 min-w-0">
                <span class="w-16 shrink-0 font-bold text-gray-600 text-end">{{ t('البنك:') }}</span>
                <select class="flex-1 min-w-0 bg-white border border-gray-300 rounded px-2 py-1">
                    <option>{{ t('الكل (جميع البنوك)') }}</option>
                    <option>{{ t('البنك العربي (Arab Bank)') }}</option>
                    <option>{{ t('بنك الإسكان للتجارة والتمويل') }}</option>
                    <option>{{ t('بنك الاتحاد') }}</option>
                    <option>{{ t('البنك الأهلي الأردني') }}</option>
                </select>
            </div>

            <div class="md:col-span-3 flex items-center gap-2 min-w-0">
                <span class="w-12 shrink-0 font-bold text-gray-600 text-end">{{ t('الحالة:') }}</span>
                <select class="flex-1 min-w-0 bg-white border border-gray-300 rounded px-2 py-1 font-bold">
                    <option>{{ t('الكل') }}</option>
                    <option>{{ t('برسم التحصيل') }}</option>
                    <option>{{ t('مودع بالبنك') }}</option>
                    <option>{{ t('محصل / مقبوض') }}</option>
                    <option>{{ t('مجير') }}</option>
                    <option>{{ t('مرتجع بدون رصيد') }}</option>
                </select>
            </div>

            <div class="md:col-span-3 flex flex-wrap sm:flex-nowrap items-center gap-1.5 min-w-0">
                <span class="w-16 shrink-0 font-bold text-gray-600 text-end">{{ t('الاستحقاق:') }}</span>
                <input type="date" value="{{ date('Y-m-d') }}" class="flex-1 min-w-0 bg-white border rounded px-1.5 py-1 font-mono text-[11px]">
                <span class="text-gray-400">{{ t('إلى') }}</span>
                <input type="date" value="{{ date('Y-m-d', strtotime('+90 days')) }}" class="flex-1 min-w-0 bg-white border rounded px-1.5 py-1 font-mono text-[11px]">
            </div>
        </div>
    </div>

    <!-- Quick Stats -->
    <div class="grid grid-cols-1 sm:grid-cols-4 gap-3 text-xs">
        <div class="bg-white p-3.5 rounded-xl border border-gray-200 shadow-sm">
            <div class="text-[11px] text-gray-500 font-bold mb-1">{{ t('شيكات واردة (حقوق المنشأة)') }}</div>
            <div class="text-xl font-black text-emerald-700">{{ number_format($receivedSum, 3) }} <span class="text-xs font-normal text-gray-600">{{ $tenant->currency ?? 'JOD' }}</span></div>
            <div class="text-[10px] text-gray-400 mt-0.5">{{ t('مقبوضة من العملاء برسم التحصيل') }}</div>
        </div>

        <div class="bg-white p-3.5 rounded-xl border border-gray-200 shadow-sm">
            <div class="text-[11px] text-gray-500 font-bold mb-1">{{ t('شيكات صادرة (التزامات للموردين)') }}</div>
            <div class="text-xl font-black text-rose-600">{{ number_format($issuedSum, 3) }} <span class="text-xs font-normal text-gray-600">{{ $tenant->currency ?? 'JOD' }}</span></div>
            <div class="text-[10px] text-gray-400 mt-0.5">{{ t('مسحوبة على حسابات الشركة البنكية') }}</div>
        </div>

        <div class="bg-white p-3.5 rounded-xl border border-gray-200 shadow-sm">
            <div class="text-[11px] text-gray-500 font-bold mb-1">{{ t('شيكات قيد التحصيل الفوري') }}</div>
            <div class="text-xl font-black text-[#1F2E4A]">{{ number_format($underCollectionSum, 3) }} <span class="text-xs font-normal text-gray-600">{{ $tenant->currency ?? 'JOD' }}</span></div>
            <div class="text-[10px] text-gray-400 mt-0.5">{{ t('مستحقة الصرف خلال الـ 30 يوماً القادمة') }}</div>
        </div>

        <div class="bg-white p-3.5 rounded-xl border border-gray-200 shadow-sm">
            <div class="text-[11px] text-gray-500 font-bold mb-1">{{ t('شيكات مجيرة أو مرتجعة') }}</div>
            <div class="text-xl font-black text-amber-600">0.000 <span class="text-xs font-normal text-gray-600">{{ $tenant->currency ?? 'JOD' }}</span></div>
            <div class="text-[10px] text-gray-400 mt-0.5">{{ t('تحت المتابعة القانونية والمالية') }}</div>
        </div>
    </div>

    <!-- Cheques Table / Printable A4 Area -->
    <div id="printableA4Area" class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden text-xs">
        <div class="p-3 border-b border-gray-200 bg-gray-50/70 flex justify-between items-center">
            <h2 class="text-xs font-black text-gray-800">{{ t('قائمة الشيكات وسجلات الصرف') }}</h2>
            <span class="text-[11px] text-gray-500 font-mono">{{ t('العدد الإجمالي:') }} {{ count($cheques) }}</span>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-start text-xs">
                <thead>
                    <tr class="bg-gray-100 text-gray-600 border-b border-gray-200 font-bold text-[11px]">
                        <th class="py-2.5 px-3 text-center w-8"><input type="checkbox" id="selectAllCheques"></th>
                        <th class="py-2.5 px-3">{{ t('رقم الشيك') }}</th>
                        <th class="py-2.5 px-3">{{ t('النوع') }}</th>
                        <th class="py-2.5 px-3">{{ t('البنك والفرع') }}</th>
                        <th class="py-2.5 px-3">{{ t('الساحب') }}</th>
                        <th class="py-2.5 px-3">{{ t('المستفيد') }}</th>
                        <th class="py-2.5 px-3 font-mono text-center">{{ t('تاريخ الاستحقاق') }}</th>
                        <th class="py-2.5 px-3 text-left font-mono">{{ t('قيمة الشيك') }}</th>
                        <th class="py-2.5 px-3 text-center">{{ t('حالة الشيك') }}</th>
                        <th class="py-2.5 px-3 text-center">{{ t('إجراءات') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 font-medium">
                    @forelse($cheques as $chq)
                        <tr class="hover:bg-gray-50/80 transition">
                            <td class="py-2 px-3 text-center"><input type="checkbox" class="chq-checkbox"></td>
                            <td class="py-2 px-3 font-mono font-bold text-[#1F2E4A]">{{ $chq->cheque_no }}</td>
                            <td class="py-2 px-3">
                                @if($chq->type === 'received')
                                    <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-emerald-100 text-emerald-800">{{ t('شيك وارد') }}</span>
                                @else
                                    <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-rose-100 text-rose-800">{{ t('شيك صادر') }}</span>
                                @endif
                            </td>
                            <td class="py-2 px-3 text-gray-800">
                                {{ $chq->bank_name }} <span class="text-[10px] text-gray-400">({{ $chq->branch ?? t('الرئيسي') }})</span>
                            </td>
                            <td class="py-2 px-3 text-gray-700">{{ $chq->drawer_name }}</td>
                            <td class="py-2 px-3 text-gray-700 font-medium">{{ $chq->beneficiary }}</td>
                            <td class="py-2 px-3 font-mono font-bold text-gray-900 text-center">{{ $chq->due_date }}</td>
                            <td class="py-2 px-3 text-left font-mono font-black text-gray-900 bg-gray-50/50">
                                {{ number_format($chq->amount, 3) }} {{ $tenant->currency ?? 'JOD' }}
                            </td>
                            <td class="py-2 px-3 text-center">
                                @if($chq->status === 'under_collection')
                                    <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-amber-100 text-amber-800">{{ t('برسم التحصيل') }}</span>
                                @elseif($chq->status === 'deposited')
                                    <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-blue-100 text-blue-800">{{ t('مودع بالبنك') }}</span>
                                @elseif($chq->status === 'cleared')
                                    <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-emerald-100 text-emerald-800">{{ t('محصل / مسدد') }}</span>
                                @elseif($chq->status === 'bounced')
                                    <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-rose-100 text-rose-800">{{ t('مرتجع') }}</span>
                                @else
                                    <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-gray-100 text-gray-800">{{ $chq->status }}</span>
                                @endif
                            </td>
                            <td class="py-2 px-3 text-center">
                                <div class="flex items-center justify-center gap-1.5">
                                    @php
                                        $labels = ['deposited' => [t('إيداع بالبنك'), 'blue'], 'cleared' => [$chq->type === 'issued' ? t('تم الصرف') : t('تم التحصيل'), 'emerald'], 'bounced' => [t('مرتجع'), 'rose'], 'under_collection' => [t('إعادة تقديم'), 'amber']];
                                    @endphp
                                    @forelse(\App\Services\Accounting\ChequeService::allowedFrom($chq->status, $chq->type) as $next)
                                        <form method="POST" action="{{ route('erp.cheques.transition', $chq->id) }}" onsubmit="return confirm('{{ t('تأكيد: :action للشيك رقم :no؟ سيتم ترحيل القيد المحاسبي المناسب.', ['action' => $labels[$next][0], 'no' => $chq->cheque_no]) }}')">
                                            @csrf
                                            <input type="hidden" name="new_status" value="{{ $next }}">
                                            <input type="hidden" name="action_date" value="{{ date('Y-m-d') }}">
                                            <button type="submit" class="px-1.5 py-0.5 bg-{{ $labels[$next][1] }}-50 hover:bg-{{ $labels[$next][1] }}-100 text-{{ $labels[$next][1] }}-700 rounded text-[11px] font-bold border border-{{ $labels[$next][1] }}-200">{{ $labels[$next][0] }}</button>
                                        </form>
                                    @empty
                                        <span class="text-[10px] text-gray-400">—</span>
                                    @endforelse
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="10" class="text-center py-8 text-gray-400">
                                {{ t('لا توجد شيكات مسجلة حالياً في الحافظة. اضغط على "+ تسجيل شيك جديد" للإضافة.') }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

</div>

<!-- Modal: New Cheque Entry -->
<div id="newChequeModal" class="hidden fixed inset-0 z-50 bg-black/60 flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl max-w-lg w-full p-5 space-y-4 shadow-2xl" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">
        <div class="flex justify-between items-center border-b pb-2">
            <h4 class="font-bold text-sm text-[#1F2E4A]">{{ t('تسجيل شيك بنكي جديد في الحافظة') }}</h4>
            <button onclick="document.getElementById('newChequeModal').classList.add('hidden')" class="text-gray-400 hover:text-gray-700 font-bold text-sm">✕</button>
        </div>

        <form method="POST" action="{{ route('erp.cheques.store') }}" class="space-y-3 text-xs">
            @csrf
            <div class="grid grid-cols-2 gap-2">
                <div>
                    <label class="block font-bold text-gray-600 mb-1">{{ t('نوع الشيك:') }}</label>
                    <select name="type" class="w-full bg-white border rounded px-2 py-1 font-bold">
                        <option value="received">{{ t('شيك وارد (مقبوض من عميل)') }}</option>
                        <option value="issued">{{ t('شيك صادر (مدفوع لمورد)') }}</option>
                    </select>
                </div>
                <div>
                    <label class="block font-bold text-gray-600 mb-1">{{ t('رقم الشيك:') }}</label>
                    <input type="text" name="cheque_no" required placeholder="{{ t('مثال: 0092812') }}" class="w-full bg-white border rounded px-2 py-1 font-mono">
                </div>
            </div>

            <div class="grid grid-cols-2 gap-2">
                <div>
                    <label class="block font-bold text-gray-600 mb-1">{{ t('اسم البنك:') }}</label>
                    <input type="text" name="bank_name" required placeholder="{{ t('البنك العربي') }}" class="w-full bg-white border rounded px-2 py-1">
                </div>
                <div>
                    <label class="block font-bold text-gray-600 mb-1">{{ t('الفرع:') }}</label>
                    <input type="text" name="branch" placeholder="{{ t('الشميساني') }}" class="w-full bg-white border rounded px-2 py-1">
                </div>
            </div>

            <div class="grid grid-cols-2 gap-2">
                <div>
                    <label class="block font-bold text-gray-600 mb-1">{{ t('الساحب:') }}</label>
                    <input type="text" name="drawer_name" required placeholder="{{ t('اسم محرر الشيك') }}" class="w-full bg-white border rounded px-2 py-1">
                </div>
                <div>
                    <label class="block font-bold text-gray-600 mb-1">{{ t('المستفيد:') }}</label>
                    <input type="text" name="beneficiary" required value="شركة وثيق لحلول الأعمال" class="w-full bg-white border rounded px-2 py-1">
                </div>
            </div>

            <div class="grid grid-cols-2 gap-2">
                <div>
                    <label class="block font-bold text-gray-600 mb-1">{{ t('قيمة الشيك:') }}</label>
                    <input type="number" step="0.001" name="amount" required placeholder="1000.000" class="w-full bg-white border rounded px-2 py-1 font-mono font-bold text-left">
                </div>
                <div>
                    <label class="block font-bold text-gray-600 mb-1">{{ t('تاريخ الاستحقاق:') }}</label>
                    <input type="date" name="due_date" value="{{ date('Y-m-d') }}" required class="w-full bg-white border rounded px-2 py-1 font-mono">
                </div>
            </div>

            <div class="border-t pt-3 flex justify-end gap-2">
                <button type="button" onclick="document.getElementById('newChequeModal').classList.add('hidden')" class="px-4 py-1.5 bg-gray-100 hover:bg-gray-200 text-gray-700 font-bold rounded-lg text-xs">{{ t('إلغاء') }}</button>
                <button type="submit" class="px-5 py-1.5 bg-[#1F2E4A] hover:bg-[#343A40] text-white font-bold rounded-lg text-xs shadow-sm">{{ t('حفظ الشيك') }}</button>
            </div>
        </form>
    </div>
</div>

<script>
    // Status changes are real server-side POSTs (one form per legal transition).
    // The old bulk action only displayed a success message without saving anything; use the per-row buttons.
    function applyBulkChequeAction() {
        alert(@json(t('الإجراء الجماعي غير مفعّل بعد. استخدم أزرار الإجراءات في كل صف لتنفيذ العملية وترحيل القيد.')));
    }
</script>
@endsection

@extends('layouts.app')

@section('title', t('العملاء والذمم المدينة والدائنة | وثيق ERP'))

@section('content')
<div class="space-y-6 min-w-0 max-w-full" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">
    <!-- Top Action Bar -->
    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4 bg-white p-4 rounded-xl border border-gray-200 shadow-sm no-print">
        <div class="min-w-0">
            <h2 class="text-xl font-bold text-[#1F2E4A]">{{ t('إدارة العملاء والموردين (الذمم المدينة والدائنة)') }}</h2>
            <p class="text-xs text-gray-500">{{ t('كشوفات الحسابات، الأرصدة القائمة، السقوف الائتمانية والبيانات الضريبية') }}</p>
        </div>
        <div class="flex flex-wrap items-center gap-2 w-full sm:w-auto">
            <button type="button" onclick="document.getElementById('newContactModal').classList.remove('hidden')" class="px-4 py-2 bg-[#1F2E4A] hover:bg-[#243b2a] text-white text-xs font-bold rounded-lg shadow transition flex items-center gap-1.5 whitespace-nowrap">
                <span>+</span> {{ t('إضافة عميل / مورد جديد') }}
            </button>
            <button type="button" onclick="window.print()" class="px-3 py-2 bg-[#1F2E4A] hover:bg-[#343A40] text-white text-xs font-bold rounded-lg shadow transition flex items-center gap-1 whitespace-nowrap">
                <i class="bi bi-printer"></i> {{ t('طباعة كشف الذمم') }}
            </button>
        </div>
    </div>

    <!-- Summary Metrics -->
    @php
        $totalCustomerDebt = $contactTotals['customer'];
        $totalSupplierDebt = $contactTotals['supplier'];
    @endphp
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 no-print">
        <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm">
            <span class="text-xs font-semibold text-gray-500">{{ t('إجمالي الذمم المدينة (مستحقة لدى العملاء)') }}</span>
            <h3 class="text-2xl font-black text-[#1F2E4A] mt-1">{{ number_format($totalCustomerDebt, 3) }} <span class="text-xs font-bold text-[#1F2E4A]">{{ $tenant->currency }}</span></h3>
            <p class="text-[10px] text-gray-400 mt-1">{{ t('حقوق مالية مستحقة للمنشأة') }}</p>
        </div>
        <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm">
            <span class="text-xs font-semibold text-gray-500">{{ t('إجمالي الذمم الدائنة (مطلوبة للموردين)') }}</span>
            <h3 class="text-2xl font-black text-red-600 mt-1">{{ number_format($totalSupplierDebt, 3) }} <span class="text-xs font-bold text-[#1F2E4A]">{{ $tenant->currency }}</span></h3>
            <p class="text-[10px] text-gray-400 mt-1">{{ t('التزامات واجبة السداد') }}</p>
        </div>
        <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm">
            <span class="text-xs font-semibold text-gray-500">{{ t('صافي الموقف المالي للذمم') }}</span>
            <h3 class="text-2xl font-black text-gray-900 mt-1">{{ number_format($totalCustomerDebt - $totalSupplierDebt, 3) }} <span class="text-xs font-bold text-[#1F2E4A]">{{ $tenant->currency }}</span></h3>
            <p class="text-[10px] text-gray-400 mt-1">{{ t('الفارق بين المستحقات والالتزامات') }}</p>
        </div>
    </div>

    <!-- Contacts Table -->
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="p-4 border-b border-gray-100 flex flex-col sm:flex-row justify-between items-center gap-3 no-print">
            <input 
                type="text" 
                id="searchContactTable" 
                placeholder="{{ t('بحث بالاسم، رقم الهاتف، أو الرقم الضريبي...') }}" 
                oninput="filterContactTable()" 
                class="w-full sm:w-80 text-xs p-2.5 border rounded-lg bg-gray-50 focus:outline-none focus:ring-1 focus:ring-[#1F2E4A]"
            >
            <div class="flex flex-wrap gap-2">
                <button type="button" onclick="filterType('all')" class="px-3 py-1.5 text-xs font-bold rounded-lg bg-[#1F2E4A] text-white">{{ t('الكل') }}</button>
                <button type="button" onclick="filterType('customer')" class="px-3 py-1.5 text-xs font-bold rounded-lg bg-gray-100 text-gray-700 hover:bg-gray-200">{{ t('العملاء') }}</button>
                <button type="button" onclick="filterType('supplier')" class="px-3 py-1.5 text-xs font-bold rounded-lg bg-gray-100 text-gray-700 hover:bg-gray-200">{{ t('الموردين') }}</button>
            </div>
        </div>

        <div class="overflow-x-auto w-full max-w-full">
            <table class="w-full text-start text-xs" id="contactTable">
                <thead class="bg-[#1F2E4A] text-white font-bold">
                    <tr>
                        <th class="py-3 px-4 whitespace-nowrap">{{ t('كود الحساب') }}</th>
                        <th class="py-3 px-4 whitespace-nowrap">{{ t('الاسم التجاري / العميل') }}</th>
                        <th class="py-3 px-4 whitespace-nowrap">{{ t('التصنيف') }}</th>
                        <th class="py-3 px-4 whitespace-nowrap">{{ t('الهاتف والبريد') }}</th>
                        <th class="py-3 px-4 whitespace-nowrap">{{ t('الرقم الضريبي') }}</th>
                        <th class="py-3 px-4 whitespace-nowrap">{{ t('السقف الائتماني') }}</th>
                        <th class="py-3 px-4 text-end whitespace-nowrap">{{ t('الرصيد القائم') }}</th>
                        <th class="py-3 px-4 text-center no-print whitespace-nowrap">{{ t('الإجراءات') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 font-medium">
                    @foreach($contacts as $c)
                    <tr class="hover:bg-gray-50 transition contact-row" data-type="{{ $c->type }}">
                        <td class="py-3.5 px-4 font-mono font-bold text-[#1F2E4A] whitespace-nowrap">{{ $c->code }}</td>
                        <td class="py-3.5 px-4">
                            <span class="font-bold text-gray-800 block">{{ $c->name }}</span>
                            <span class="text-[11px] text-gray-400">{{ $c->address ?? t('لا يوجد عنوان') }}</span>
                        </td>
                        <td class="py-3.5 px-4 whitespace-nowrap">
                            <span class="px-2 py-0.5 rounded text-[10px] font-bold {{ $c->type === 'customer' ? 'bg-blue-100 text-blue-800' : ($c->type === 'supplier' ? 'bg-purple-100 text-purple-800' : 'bg-emerald-100 text-emerald-800') }}">
                                {{ $c->type === 'customer' ? t('عميل مدين') : ($c->type === 'supplier' ? t('مورد دائن') : t('عميل ومورد')) }}
                            </span>
                        </td>
                        <td class="py-3.5 px-4 font-mono">
                            <span class="block text-gray-700">{{ $c->phone }}</span>
                            <span class="text-[10px] text-gray-400">{{ $c->email ?? '' }}</span>
                        </td>
                        <td class="py-3.5 px-4 font-mono text-gray-500 whitespace-nowrap">{{ $c->tax_id ?? t('غير مسجل') }}</td>
                        <td class="py-3.5 px-4 font-mono text-gray-600 whitespace-nowrap">{{ number_format($c->credit_limit, 3) }} {{ $tenant->currency }}</td>
                        <td class="py-3.5 px-4 text-end font-mono font-black text-sm whitespace-nowrap {{ $c->balance > 0 ? 'text-[#1F2E4A]' : 'text-gray-700' }}">
                            {{ number_format($c->balance, 3) }} {{ $tenant->currency }}
                        </td>
                        <td class="py-3.5 px-4 text-center no-print whitespace-nowrap">
                            <div class="inline-flex flex-wrap items-center justify-center gap-1">
                                <a href="{{ route('erp.contacts.statement', $c->id) }}" class="px-2.5 py-1 bg-[#1F2E4A]/10 hover:bg-[#1F2E4A] text-[#1F2E4A] hover:text-white rounded text-[11px] font-bold transition">
                                    {{ t('كشف الحساب التفصيلي') }}
                                </a>
                                <button type="button" data-contact='@json($c)' data-statement-url="{{ route('erp.contacts.statement', $c->id) }}" onclick="openStatementModal(this)" class="px-2.5 py-1 bg-gray-100 hover:bg-[#1F2E4A] hover:text-white rounded text-[11px] font-bold transition">
                                    {{ t('كشف حساب') }}
                                </button>
                                <button type="button"
                                    data-id="{{ $c->id }}"
                                    data-name="{{ $c->name }}"
                                    data-type="{{ $c->type }}"
                                    data-phone="{{ $c->phone ?? '' }}"
                                    data-email="{{ $c->email ?? '' }}"
                                    data-tax-id="{{ $c->tax_id ?? '' }}"
                                    data-credit-limit="{{ number_format((float) $c->credit_limit, 3, '.', '') }}"
                                    data-address="{{ $c->address ?? '' }}"
                                    onclick="openEditContactModal(this)"
                                    class="px-2 py-1 bg-slate-100 hover:bg-slate-200 text-[#1F2E4A] rounded text-[11px] font-bold transition">
                                    {{ t('تعديل') }}
                                </button>
                                <form method="POST" action="{{ route('erp.contacts.delete', $c->id) }}" class="inline m-0" onsubmit="return confirm(@js(t('هل أنت متأكد من حذف جهة الاتصال هذه؟')))">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="px-2 py-1 bg-rose-50 hover:bg-rose-100 text-rose-700 rounded text-[11px] font-bold transition">{{ t('حذف') }}</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="px-4 py-3 border-t border-gray-100 no-print">{{ $contacts->links() }}</div>
    </div>
</div>

<!-- Modal: New Contact Form -->
<div id="newContactModal" class="hidden fixed inset-0 z-50 bg-black/60 flex items-center justify-center p-4 overflow-y-auto no-print">
    <div class="bg-white rounded-2xl max-w-lg w-full p-6 shadow-2xl space-y-4 my-8">
        <div class="flex justify-between items-center pb-3 border-b">
            <h3 class="text-base font-bold text-[#1F2E4A]">{{ t('تسجيل بطاقة عميل أو مورد جديد') }}</h3>
            <button onclick="document.getElementById('newContactModal').classList.add('hidden')" class="text-gray-400 text-xl font-bold">&times;</button>
        </div>

        <form action="{{ route('erp.contacts.store') }}" method="POST" class="space-y-3">
            @csrf
            <div>
                <label class="block text-xs font-semibold mb-1">{{ t('الاسم الكامل / الاسم التجاري للشركة') }}</label>
                <input type="text" name="name" required placeholder="{{ t('مثال: شركة القدس للتجهيزات الفنية') }}" class="w-full text-xs p-2.5 border rounded-lg bg-gray-50">
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
                <div>
                    <label class="block font-semibold mb-1">{{ t('نوع الجهة') }}</label>
                    <select name="type" class="w-full p-2.5 border rounded-lg bg-gray-50">
                        <option value="customer">{{ t('عميل (مبيعات / ذمم مدينة)') }}</option>
                        <option value="supplier">{{ t('مورد (مشتريات / ذمم دائنة)') }}</option>
                        <option value="both">{{ t('عميل ومورد معاً') }}</option>
                    </select>
                </div>
                <div>
                    <label class="block font-semibold mb-1">{{ t('رقم الهاتف / الموبايل') }}</label>
                    <input type="text" name="phone" required placeholder="079XXXXXXX" class="w-full p-2.5 border rounded-lg bg-gray-50 font-mono">
                </div>
                <div>
                    <label class="block font-semibold mb-1">{{ t('الرقم الضريبي للمنشأة') }}</label>
                    <input type="text" name="tax_id" placeholder="{{ t('الرقم الوطني / الضريبي') }}" class="w-full p-2.5 border rounded-lg bg-gray-50 font-mono">
                </div>
                <div>
                    <label class="block font-semibold mb-1">{{ t('السقف الائتماني المالي') }}</label>
                    <input type="number" step="0.001" name="credit_limit" value="5000.00" class="w-full p-2.5 border rounded-lg bg-gray-50 font-mono">
                </div>
                <div>
                    <label class="block font-semibold mb-1">{{ t('الرصيد الافتتاحي القائم') }}</label>
                    <input type="number" step="0.001" name="balance" value="0.00" class="w-full p-2.5 border rounded-lg bg-gray-50 font-mono font-bold text-[#1F2E4A]">
                </div>
                <div>
                    <label class="block font-semibold mb-1">{{ t('البريد الإلكتروني') }}</label>
                    <input type="email" name="email" placeholder="account@company.jo" class="w-full p-2.5 border rounded-lg bg-gray-50 font-mono">
                </div>
                <div class="sm:col-span-2">
                    <label class="block font-semibold mb-1">{{ t('العنوان بالتفصيل') }}</label>
                    <input type="text" name="address" placeholder="{{ t('المدينة، الشارع، المجمع...') }}" class="w-full p-2.5 border rounded-lg bg-gray-50">
                </div>
            </div>

            <div class="flex justify-end gap-2 pt-3 border-t">
                <button type="button" onclick="document.getElementById('newContactModal').classList.add('hidden')" class="px-4 py-2 text-xs font-bold text-gray-500 bg-gray-100 rounded-lg">{{ t('إلغاء') }}</button>
                <button type="submit" class="px-6 py-2 text-xs font-bold text-white bg-[#1F2E4A] rounded-lg shadow">{{ t('حفظ البيانات') }}</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal: Edit Contact Form -->
<div id="editContactModal" class="hidden fixed inset-0 z-50 bg-black/60 flex items-center justify-center p-4 overflow-y-auto no-print">
    <div class="bg-white rounded-2xl max-w-lg w-full p-6 shadow-2xl space-y-4 my-8" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">
        <div class="flex justify-between items-center pb-3 border-b">
            <h3 class="text-base font-bold text-[#1F2E4A]">{{ t('تعديل بيانات العميل أو المورد') }}</h3>
            <button type="button" onclick="document.getElementById('editContactModal').classList.add('hidden')" class="text-gray-400 text-xl font-bold">&times;</button>
        </div>

        <form id="editContactForm" action="" method="POST" class="space-y-3">
            @csrf
            @method('PUT')
            <div>
                <label class="block text-xs font-semibold mb-1">{{ t('الاسم الكامل / الاسم التجاري للشركة') }}</label>
                <input type="text" id="editContactName" name="name" required class="w-full text-xs p-2.5 border rounded-lg bg-gray-50">
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
                <div>
                    <label class="block font-semibold mb-1">{{ t('نوع الجهة') }}</label>
                    <select id="editContactType" name="type" class="w-full p-2.5 border rounded-lg bg-gray-50">
                        <option value="customer">{{ t('عميل (مبيعات / ذمم مدينة)') }}</option>
                        <option value="supplier">{{ t('مورد (مشتريات / ذمم دائنة)') }}</option>
                        <option value="both">{{ t('عميل ومورد معاً') }}</option>
                    </select>
                </div>
                <div>
                    <label class="block font-semibold mb-1">{{ t('رقم الهاتف / الموبايل') }}</label>
                    <input type="text" id="editContactPhone" name="phone" required class="w-full p-2.5 border rounded-lg bg-gray-50 font-mono">
                </div>
                <div>
                    <label class="block font-semibold mb-1">{{ t('الرقم الضريبي للمنشأة') }}</label>
                    <input type="text" id="editContactTaxId" name="tax_id" class="w-full p-2.5 border rounded-lg bg-gray-50 font-mono">
                </div>
                <div>
                    <label class="block font-semibold mb-1">{{ t('السقف الائتماني المالي') }}</label>
                    <input type="number" step="0.001" min="0" id="editContactCreditLimit" name="credit_limit" class="w-full p-2.5 border rounded-lg bg-gray-50 font-mono">
                </div>
                <div class="sm:col-span-2">
                    <label class="block font-semibold mb-1">{{ t('البريد الإلكتروني') }}</label>
                    <input type="email" id="editContactEmail" name="email" class="w-full p-2.5 border rounded-lg bg-gray-50 font-mono">
                </div>
                <div class="sm:col-span-2">
                    <label class="block font-semibold mb-1">{{ t('العنوان بالتفصيل') }}</label>
                    <input type="text" id="editContactAddress" name="address" class="w-full p-2.5 border rounded-lg bg-gray-50">
                </div>
            </div>

            <div class="flex justify-end gap-2 pt-3 border-t">
                <button type="button" onclick="document.getElementById('editContactModal').classList.add('hidden')" class="px-4 py-2 text-xs font-bold text-gray-500 bg-gray-100 rounded-lg">{{ t('إلغاء') }}</button>
                <button type="submit" class="px-6 py-2 text-xs font-bold text-white bg-[#1F2E4A] rounded-lg shadow">{{ t('حفظ التعديلات') }}</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal: Account Statement Preview (كشف حساب تفصيلي) -->
<div id="statementModal" class="hidden fixed inset-0 z-50 bg-black/60 flex items-center justify-center p-4 overflow-y-auto">
    <div class="bg-white rounded-2xl max-w-2xl w-full p-6 shadow-2xl space-y-4 my-8" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">
        <div class="flex justify-end no-print">
            <button type="button" onclick="document.getElementById('statementModal').classList.add('hidden')" class="text-gray-400 hover:text-gray-700 font-bold text-xl leading-none">&times;</button>
        </div>

        <div id="printableContactStatement" class="space-y-4">
            <div class="flex justify-between items-start pb-3 border-b-2 border-[#1F2E4A]">
                <div>
                    <div class="text-[11px] font-bold text-gray-500">{{ $tenant->name ?? t('وثيق لإدارة الأعمال') }}</div>
                    <h3 class="text-base font-black text-[#1F2E4A] mt-0.5">{{ t('كشف حساب مالي تفصيلي') }}</h3>
                    <p id="stmtContactName" class="text-xs font-bold text-gray-800 mt-1"></p>
                    <span id="stmtCode" class="text-[11px] font-mono text-gray-500 block mt-0.5"></span>
                </div>
                <div class="text-end text-[11px] font-mono text-gray-500">
                    <div>{{ t('التاريخ:') }} {{ date('Y-m-d') }}</div>
                </div>
            </div>

            <div class="p-4 bg-gray-50 rounded-xl border border-gray-200 flex flex-wrap justify-between items-center gap-2 text-xs">
                <span class="font-bold text-gray-700">{{ t('الرصيد النهائي المستحق:') }}</span>
                <strong id="stmtBalance" class="text-base font-black text-[#1F2E4A] font-mono"></strong>
            </div>
        </div>

        <div class="pt-3 border-t flex flex-wrap justify-between items-center gap-2 no-print">
            <a id="stmtFullLink" href="#" class="px-3.5 py-2 bg-gray-100 hover:bg-gray-200 text-[#1F2E4A] text-xs font-bold rounded-lg transition">
                {{ t('كشف الحساب التفصيلي') }}
            </a>
            <div class="flex flex-wrap gap-2">
                <button type="button" onclick="watheeqPrint('printableContactStatement', 'a4')" class="px-4 py-2 bg-[#1F2E4A] hover:bg-[#343A40] text-white text-xs font-bold rounded-lg shadow transition">
                    {{ t('طباعة كشف الحساب') }}
                </button>
                <button type="button" onclick="document.getElementById('statementModal').classList.add('hidden')" class="px-4 py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 text-xs font-bold rounded-lg transition">
                    {{ t('إغلاق') }}
                </button>
            </div>
        </div>
    </div>
</div>

<script>
    const CONTACTS_LABELS = {
        codePrefix: @json(t('كود الحساب: ')),
        phonePrefix: @json(t(' • هاتف: ')),
        currency: @json($tenant->currency ?? 'JOD'),
    };

    function filterContactTable() {
        const query = document.getElementById('searchContactTable').value.toLowerCase();
        const rows = document.querySelectorAll('.contact-row');
        rows.forEach(r => {
            const text = r.innerText.toLowerCase();
            r.style.display = text.includes(query) ? '' : 'none';
        });
    }

    function filterType(type) {
        const rows = document.querySelectorAll('.contact-row');
        rows.forEach(r => {
            if (type === 'all' || r.dataset.type === type || r.dataset.type === 'both') {
                r.style.display = '';
            } else {
                r.style.display = 'none';
            }
        });
    }

    function openStatementModal(btnOrContact) {
        let contact = btnOrContact;
        let statementUrl = '#';
        if (btnOrContact && btnOrContact.dataset && btnOrContact.dataset.contact) {
            contact = JSON.parse(btnOrContact.dataset.contact);
            statementUrl = btnOrContact.dataset.statementUrl || ('/contacts/' + contact.id + '/statement');
        } else if (contact && contact.id) {
            statementUrl = '/contacts/' + contact.id + '/statement';
        }
        document.getElementById('stmtContactName').innerText = contact.name || '';
        document.getElementById('stmtCode').innerText = CONTACTS_LABELS.codePrefix + (contact.code || '') + CONTACTS_LABELS.phonePrefix + (contact.phone || '-');
        document.getElementById('stmtBalance').innerText = parseFloat(contact.balance || 0).toFixed(3) + ' ' + CONTACTS_LABELS.currency;
        const fullLink = document.getElementById('stmtFullLink');
        if (fullLink) {
            fullLink.href = statementUrl;
        }
        document.getElementById('statementModal').classList.remove('hidden');
    }

    function openEditContactModal(btn) {
        const d = btn.dataset;
        document.getElementById('editContactForm').action = '/contacts/' + d.id;
        document.getElementById('editContactName').value = d.name || '';
        document.getElementById('editContactType').value = d.type || 'customer';
        document.getElementById('editContactPhone').value = d.phone || '';
        document.getElementById('editContactTaxId').value = d.taxId || '';
        document.getElementById('editContactCreditLimit').value = d.creditLimit || '0.000';
        document.getElementById('editContactEmail').value = d.email || '';
        document.getElementById('editContactAddress').value = d.address || '';
        document.getElementById('editContactModal').classList.remove('hidden');
    }
</script>
@endsection



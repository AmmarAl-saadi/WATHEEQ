@extends('layouts.app')

@section('title', t('استيراد البيانات') . ' | وثيق ERP')

@section('content')
@php $isEn = app()->getLocale() === 'en'; @endphp
<div class="max-w-4xl mx-auto space-y-5 font-sans text-xs" dir="{{ $isEn ? 'ltr' : 'rtl' }}">
    <div class="bg-white rounded-2xl shadow-sm border border-gray-200 overflow-hidden">
        <div class="px-6 py-4 bg-[#1F2E4A] text-white flex flex-wrap justify-between items-center gap-3">
            <div>
                <h1 class="text-lg font-black">{{ t('استيراد البيانات الجماعي (Universal Data Importer)') }}</h1>
                <p class="text-xs text-slate-300 mt-0.5">{{ t('استيراد المنتجات والعملاء والموردين والحسابات والموظفين من ملفات Excel (.xlsx) أو CSV أو Word (.docx) أو JSON') }}</p>
            </div>
            <span class="px-2.5 py-1 rounded-lg bg-white/15 text-[11px] font-bold">XLSX / XLS / CSV / JSON / DOCX / PDF</span>
        </div>

        <div class="p-6 space-y-5">
            @if(session('status'))
                <div class="p-3.5 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-bold space-y-1">
                    <div>{{ session('status') }}</div>
                    @if(is_array(session('import_summaries')) && count(session('import_summaries')) > 0)
                        <ul class="list-disc list-inside text-[11px] font-medium text-emerald-900 mt-1 space-y-0.5">
                            @foreach(session('import_summaries') as $summaryLine)
                                <li>{{ $summaryLine }}</li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            @endif
            @if(session('error'))
                <div class="p-3.5 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs font-bold">
                    {{ session('error') }}
                </div>
            @endif

            <form action="{{ route('erp.import.store') }}" method="POST" enctype="multipart/form-data" class="space-y-4">
                @csrf
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-bold text-[#1F2E4A] mb-1.5">{{ t('وجهة الاستيراد') }}</label>
                        <select name="target" id="importTargetSelect" onchange="updateImportTemplateHint()" class="w-full rounded-xl border border-gray-300 px-3 py-2.5 text-xs font-bold bg-gray-50 focus:outline-none focus:ring-1 focus:ring-[#1F2E4A]">
                            <option value="auto" @selected($target === 'auto')>{{ t('تعرّف تلقائي ذكي (ملف واحد أو عدة ملفات معاً)') }}</option>
                            <option value="products" @selected($target === 'products')>{{ t('المنتجات (POS والمخزون)') }}</option>
                            <option value="item_movements" @selected($target === 'item_movements')>{{ t('حركات الأصناف (حساباتي — استخراج الأصناف والرصيد)') }}</option>
                            <option value="sales_invoices" @selected($target === 'sales_invoices')>{{ t('كشف فواتير المبيعات (حساباتي — فواتير وعملاء)') }}</option>
                            <option value="customers" @selected($target === 'customers')>{{ t('العملاء (المبيعات وCRM)') }}</option>
                            <option value="suppliers" @selected($target === 'suppliers')>{{ t('الموردين (المشتريات)') }}</option>
                            <option value="accounts" @selected($target === 'accounts')>{{ t('شجرة الحسابات (المحاسبة)') }}</option>
                            <option value="employees" @selected($target === 'employees')>{{ t('الموظفين (الموارد البشرية)') }}</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-[#1F2E4A] mb-1.5">{{ t('اختر الملف') }} (.xlsx, .xls, .csv, .txt, .docx, .pdf, .json)</label>
                        <input type="file" name="files[]" multiple accept=".xlsx,.xls,.csv,.txt,.docx,.pdf,.json" required class="w-full text-xs text-gray-700 border border-gray-300 rounded-xl p-2 bg-gray-50">
                    </div>
                </div>

                <!-- Sample Template Downloads & Column Schema Guide (QA-095) -->
                <div class="p-4 rounded-xl bg-slate-50 border border-slate-200 space-y-2.5">
                    <div class="flex flex-wrap justify-between items-center gap-2">
                        <span class="font-black text-[#1F2E4A] text-xs">{{ t('نماذج جاهزة للتحميل (Templates):') }}</span>
                        <div class="flex flex-wrap gap-2">
                            <button type="button" onclick="downloadImportTemplate('csv')" class="px-3 py-1.5 bg-emerald-700 hover:bg-emerald-800 text-white rounded-lg text-[11px] font-bold inline-flex items-center gap-1 transition">
                                <i class="bi bi-filetype-csv"></i> {{ t('تحميل نموذج CSV') }}
                            </button>
                            <button type="button" onclick="downloadImportTemplate('json')" class="px-3 py-1.5 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded-lg text-[11px] font-bold inline-flex items-center gap-1 transition">
                                <i class="bi bi-filetype-json"></i> {{ t('تحميل نموذج JSON') }}
                            </button>
                        </div>
                    </div>
                    <div class="text-[11px] text-gray-600">
                        <span class="font-bold text-gray-800">{{ t('الأعمدة المدعومة للوجهة المختارة:') }}</span>
                        <code id="importColumnsGuide" class="block mt-1 p-2 bg-white border rounded-lg font-mono text-[11px] text-[#1F2E4A]"></code>
                    </div>
                    <div class="text-[11px] text-amber-800 bg-amber-50 border border-amber-200 rounded-lg px-3 py-2">
                        <i class="bi bi-info-circle"></i>
                        {{ t('ملاحظة: عند استيراد منتجات بكميات افتتاحية (> 0)، يقوم النظام تلقائياً بتسجيل حركة مخزنية وقيد افتتاحي متوازن في الأستاذ العام. ملفات الـ PDF المصورة أو المضغوطة غير مدعومة — يرجى استخدام Excel (.xlsx) أو CSV.') }}
                    </div>
                </div>

                <div class="flex justify-end">
                    <button type="submit" class="px-6 py-2.5 rounded-xl bg-[#1F2E4A] text-white text-xs font-bold hover:bg-[#343A40] shadow-sm transition inline-flex items-center gap-1.5">
                        <i class="bi bi-cloud-upload"></i> {{ t('استيراد الآن') }}
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    const IMPORT_TEMPLATES = {
        products: {
            headers: ['code', 'barcode', 'name', 'name_en', 'category', 'brand', 'unit', 'cost_price', 'sale_price', 'quantity', 'min_quantity'],
            sample: ['SKU-1001', '6251000001001', @json('شاشة عرض LED 24'), 'LED Monitor 24', @json('إلكترونيات'), 'Samsung', @json('قطعة'), '85.000', '125.000', '10', '2'],
        },
        customers: {
            headers: ['code', 'name', 'phone', 'email'],
            sample: ['CUST-1001', @json('شركة الأفق للتجارة'), '0790001122', 'info@horizon.jo'],
        },
        suppliers: {
            headers: ['code', 'name', 'phone', 'email'],
            sample: ['SUP-1001', @json('مؤسسة المورد الحديث'), '0795554433', 'supply@modern.jo'],
        },
        accounts: {
            headers: ['code', 'name', 'type'],
            sample: ['519', @json('مصروفات تشغيلية متنوعة'), 'expense'],
        },
        employees: {
            headers: ['name', 'basic_salary'],
            sample: [@json('أحمد خالد المنصور'), '750.000'],
        },
    };

    function updateImportTemplateHint() {
        const target = document.getElementById('importTargetSelect')?.value || 'products';
        const tpl = IMPORT_TEMPLATES[target] || IMPORT_TEMPLATES.products;
        const guide = document.getElementById('importColumnsGuide');
        if (guide) guide.textContent = tpl.headers.join(', ');
    }

    function downloadImportTemplate(format) {
        const target = document.getElementById('importTargetSelect')?.value || 'products';
        const tpl = IMPORT_TEMPLATES[target] || IMPORT_TEMPLATES.products;
        let content = '';
        let mime = 'text/csv;charset=utf-8;';
        let ext = 'csv';

        if (format === 'json') {
            const obj = {};
            tpl.headers.forEach((h, i) => { obj[h] = tpl.sample[i] ?? ''; });
            content = JSON.stringify([obj], null, 2);
            mime = 'application/json;charset=utf-8;';
            ext = 'json';
        } else {
            const esc = (v) => '"' + String(v).replace(/"/g, '""') + '"';
            content = "\uFEFF" + tpl.headers.join(',') + "\n" + tpl.sample.map(esc).join(',') + "\n";
        }

        const blob = new Blob([content], { type: mime });
        const a = document.createElement('a');
        a.href = URL.createObjectURL(blob);
        a.download = `watheeq_${target}_template.${ext}`;
        a.click();
    }

    document.addEventListener('DOMContentLoaded', updateImportTemplateHint);
</script>
@endsection

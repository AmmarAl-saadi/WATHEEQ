@extends('layouts.app')

@section('title', t('توحيد القوائم المالية | وثيق ERP'))

@section('content')
<div class="space-y-6">
    <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm">
        <h2 class="text-xl font-bold text-[#1F2E4A]">{{ t('توحيد القوائم المالية للمجموعة (Consolidation)') }}</h2>
        <p class="text-xs text-gray-500">{{ t('ترجمة العملات، استبعاد الأرصدة بين الشركات، وقوائم موحدة') }}</p>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4 space-y-3">
            <h3 class="font-bold text-sm text-[#1F2E4A]">{{ t('مجموعة توحيد جديدة') }}</h3>
            <form action="{{ route('erp.consolidation.groups.store') }}" method="POST" class="grid grid-cols-2 gap-2 text-xs">
                @csrf
                <input type="text" name="name" required placeholder="{{ t('اسم المجموعة') }}" class="col-span-2 p-2 border rounded-lg bg-gray-50">
                <select name="parent_company_id" required class="p-2 border rounded-lg bg-gray-50">
                    @foreach($companies as $company)
                        <option value="{{ $company->id }}">{{ $company->name }}</option>
                    @endforeach
                </select>
                <input type="text" name="reporting_currency" required value="JOD" class="p-2 border rounded-lg bg-gray-50 font-mono">
                <button type="submit" class="col-span-2 py-2 bg-[#1F2E4A] text-white font-bold rounded-lg">{{ t('إنشاء المجموعة') }}</button>
            </form>
        </div>

        @foreach($groups as $group)
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4 space-y-3">
            <div class="flex justify-between items-center">
                <h3 class="font-bold text-sm text-[#1F2E4A]">{{ $group->name }} · {{ $group->reporting_currency }}</h3>
                <form action="{{ route('erp.consolidation.run', $group->id) }}" method="POST" class="flex gap-1">
                    @csrf
                    <input type="text" name="period_key" required value="{{ date('Y-m') }}" class="p-1.5 border rounded text-[11px] font-mono w-24">
                    <button type="submit" class="px-3 py-1.5 bg-[#1F2E4A] text-white text-[11px] font-bold rounded">{{ t('تشغيل') }}</button>
                </form>
            </div>

            <div class="text-xs space-y-1">
                @foreach($members[$group->id] ?? [] as $member)
                    <div class="flex justify-between bg-gray-50 rounded px-2 py-1">
                        <span>{{ $companies->firstWhere('id', $member->company_id)->name ?? ('#' . $member->company_id) }}</span>
                        <span class="font-mono">{{ (float) $member->ownership_pct }}% · {{ $member->method }}</span>
                    </div>
                @endforeach
            </div>

            <form action="{{ route('erp.consolidation.members.store', $group->id) }}" method="POST" class="grid grid-cols-2 gap-2 text-xs">
                @csrf
                <select name="company_id" required class="p-1.5 border rounded">
                    @foreach($companies as $company)
                        <option value="{{ $company->id }}">{{ $company->name }}</option>
                    @endforeach
                </select>
                <input type="number" name="tenant_id" required value="1" placeholder="{{ t('دفتر المنشأة') }}" class="p-1.5 border rounded font-mono">
                <input type="number" step="0.001" name="ownership_pct" required value="100" class="p-1.5 border rounded font-mono">
                <select name="method" class="p-1.5 border rounded">
                    <option value="full">{{ t('توحيد كامل') }}</option>
                    <option value="equity">{{ t('طريقة حقوق الملكية') }}</option>
                </select>
                <button type="submit" class="col-span-2 py-1.5 bg-gray-800 text-white font-bold rounded">{{ t('إضافة شركة') }}</button>
            </form>
        </div>
        @endforeach
    </div>

    <div class="flex gap-2 flex-wrap">
        @foreach($runs as $run)
            <a href="{{ route('erp.consolidation', ['run' => $run->id]) }}"
               class="px-3 py-1.5 rounded-lg text-xs font-bold border {{ $run->id == $selectedRunId ? 'bg-[#1F2E4A] text-white border-[#1F2E4A]' : 'bg-white text-gray-700 border-gray-200' }}">
                {{ t('تشغيل') }} #{{ $run->id }} · {{ $run->period_key }} · {{ $run->status }}
            </a>
        @endforeach
    </div>

    @if($selectedRunId)
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
            <div class="px-4 py-3 border-b bg-gray-50 font-bold text-sm text-[#1F2E4A]">{{ t('ميزان المراجعة الموحد') }}</div>
            <div class="overflow-x-auto">
                <table class="w-full text-right text-xs">
                    <thead class="bg-[#1F2E4A] text-white">
                        <tr>
                            <th class="py-2 px-3">{{ t('الرمز') }}</th>
                            <th class="py-2 px-3">{{ t('الحساب') }}</th>
                            <th class="py-2 px-3">{{ t('مدين') }}</th>
                            <th class="py-2 px-3">{{ t('دائن') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach($trialBalance as $line)
                        <tr>
                            <td class="py-2 px-3 font-mono">{{ $line['code'] }}</td>
                            <td class="py-2 px-3 font-bold">{{ $line['name'] }}</td>
                            <td class="py-2 px-3 font-mono">{{ number_format($line['debit'], 3) }}</td>
                            <td class="py-2 px-3 font-mono">{{ number_format($line['credit'], 3) }}</td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <div class="space-y-4">
            <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4">
                <div class="flex justify-between items-center mb-3">
                    <h3 class="font-bold text-sm text-[#1F2E4A]">{{ t('القوائم الموحدة') }}</h3>
                    <form action="{{ route('erp.consolidation.approve', $selectedRunId) }}" method="POST">
                        @csrf
                        <button type="submit" class="px-3 py-1.5 bg-emerald-700 text-white text-[11px] font-bold rounded">{{ t('اعتماد النتائج') }}</button>
                    </form>
                </div>
                <div class="grid grid-cols-2 gap-2 text-xs">
                    <div class="bg-gray-50 rounded p-2">{{ t('الأصول') }} <span class="block font-mono font-bold">{{ number_format($statement['asset'] ?? 0, 3) }}</span></div>
                    <div class="bg-gray-50 rounded p-2">{{ t('الخصوم') }} <span class="block font-mono font-bold">{{ number_format($statement['liability'] ?? 0, 3) }}</span></div>
                    <div class="bg-gray-50 rounded p-2">{{ t('حقوق الملكية') }} <span class="block font-mono font-bold">{{ number_format($statement['equity_total'] ?? 0, 3) }}</span></div>
                    <div class="bg-gray-50 rounded p-2">{{ t('الإيرادات') }} <span class="block font-mono font-bold">{{ number_format($statement['revenue'] ?? 0, 3) }}</span></div>
                    <div class="bg-gray-50 rounded p-2">{{ t('المصروفات') }} <span class="block font-mono font-bold">{{ number_format($statement['expense'] ?? 0, 3) }}</span></div>
                    <div class="bg-gray-50 rounded p-2">{{ t('صافي الربح') }} <span class="block font-mono font-bold">{{ number_format($statement['profit'] ?? 0, 3) }}</span></div>
                </div>
            </div>

            <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4">
                <h3 class="font-bold text-sm text-[#1F2E4A] mb-2">{{ t('أرصدة بين الشركات غير مطابقة') }}</h3>
                @forelse($unmatched as $item)
                    <div class="flex justify-between text-xs bg-amber-50 border border-amber-200 rounded px-2 py-1 mb-1">
                        <span>[{{ $item['code'] }}] {{ $item['name'] }}</span>
                        <span class="font-mono font-bold">{{ number_format($item['residual'], 3) }} {{ $item['side'] }}</span>
                    </div>
                @empty
                    <p class="text-xs text-gray-400">{{ t('كل الأرصدة بين الشركات مطابقة') }}</p>
                @endforelse
            </div>
        </div>
    </div>
    @endif
</div>
@endsection

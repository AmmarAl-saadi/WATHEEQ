<?php

namespace App\Services\Corporate;

use App\Services\Accounting\AccountingException;
use Illuminate\Support\Facades\DB;

/**
 * §13-01 — one ERP tenant can hold several legal companies, each with its own
 * tax number and branches. Documents keep pointing at the tenant; the company
 * and branch are the legal/operational identity printed on them.
 */
class CorporateStructureService
{
    /** @return array<int,object> */
    public function companies(int $tenantId)
    {
        return DB::table('companies')
            ->where('tenant_id', $tenantId)
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get();
    }

    public function ensureDefaultCompany(object $tenant): object
    {
        $tenantId = (int) $tenant->id;
        $existing = DB::table('companies')->where('tenant_id', $tenantId)->orderByDesc('is_default')->first();
        if ($existing) {
            return $existing;
        }

        $id = DB::table('companies')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => $tenant->name,
            'name_en' => $tenant->name_en ?? null,
            'tax_number' => $tenant->tax_number ?? null,
            'commercial_record' => $tenant->commercial_record ?? null,
            'phone' => $tenant->phone ?? null,
            'address' => $tenant->address ?? null,
            'currency' => $tenant->currency ?? 'JOD',
            'is_default' => true,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return DB::table('companies')->where('id', $id)->first();
    }

    public function createCompany(int $tenantId, array $data): int
    {
        $name = trim((string) ($data['name'] ?? ''));
        if ($name === '') {
            throw new AccountingException(t('اسم الشركة إلزامي.'));
        }
        $taxNumber = trim((string) ($data['tax_number'] ?? ''));
        if ($taxNumber !== '' && !preg_match('/^\d{5,20}$/', $taxNumber)) {
            throw new AccountingException(t('الرقم الضريبي يجب أن يتكون من أرقام فقط (5 إلى 20 رقماً).'));
        }
        if ($taxNumber !== '' && DB::table('companies')->where('tenant_id', $tenantId)->where('tax_number', $taxNumber)->exists()) {
            throw new AccountingException(t('الرقم الضريبي مسجّل لشركة أخرى في هذه المنشأة.'));
        }

        $isFirst = !DB::table('companies')->where('tenant_id', $tenantId)->exists();

        return (int) DB::table('companies')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => $name,
            'name_en' => $data['name_en'] ?? null,
            'tax_number' => $taxNumber !== '' ? $taxNumber : null,
            'commercial_record' => $data['commercial_record'] ?? null,
            'phone' => $data['phone'] ?? null,
            'address' => $data['address'] ?? null,
            'currency' => strtoupper((string) ($data['currency'] ?? 'JOD')),
            'is_default' => $isFirst,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** @return array<int,object> */
    public function branches(int $tenantId)
    {
        return DB::table('branches as b')
            ->leftJoin('companies as c', 'b.company_id', '=', 'c.id')
            ->where('b.tenant_id', $tenantId)
            ->orderBy('c.name')
            ->orderBy('b.code')
            ->select('b.*', 'c.name as company_name')
            ->get();
    }

    public function createBranch(int $tenantId, array $data): int
    {
        $name = trim((string) ($data['name'] ?? ''));
        if ($name === '') {
            throw new AccountingException(t('اسم الفرع إلزامي.'));
        }
        $companyId = (int) ($data['company_id'] ?? 0);
        if (!DB::table('companies')->where('id', $companyId)->where('tenant_id', $tenantId)->exists()) {
            throw new AccountingException(t('الشركة المحددة لا تنتمي لهذه المنشأة.'));
        }

        $code = trim((string) ($data['code'] ?? ''));
        if ($code === '') {
            $next = (int) DB::table('branches')->where('tenant_id', $tenantId)->count() + 1;
            $code = 'BR-' . str_pad((string) $next, 3, '0', STR_PAD_LEFT);
        }
        if (DB::table('branches')->where('tenant_id', $tenantId)->where('code', $code)->exists()) {
            throw new AccountingException(t('كود الفرع (:code) مستخدم مسبقاً.', ['code' => $code]));
        }

        return (int) DB::table('branches')->insertGetId([
            'tenant_id' => $tenantId,
            'company_id' => $companyId,
            'code' => $code,
            'name' => $name,
            'manager' => $data['manager'] ?? null,
            'phone' => $data['phone'] ?? null,
            'address' => $data['address'] ?? null,
            'is_active' => !empty($data['is_active']),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function setDefaultCompany(int $tenantId, int $companyId): void
    {
        if (!DB::table('companies')->where('id', $companyId)->where('tenant_id', $tenantId)->exists()) {
            throw new AccountingException(t('الشركة المحددة لا تنتمي لهذه المنشأة.'));
        }

        DB::transaction(function () use ($tenantId, $companyId) {
            DB::table('companies')->where('tenant_id', $tenantId)->update(['is_default' => false, 'updated_at' => now()]);
            DB::table('companies')->where('id', $companyId)->where('tenant_id', $tenantId)
                ->update(['is_default' => true, 'updated_at' => now()]);
        });
    }
}

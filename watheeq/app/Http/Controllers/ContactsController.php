<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesTenant;
use App\Services\Accounting\AuditService;
use App\Services\Accounting\Money;
use App\Support\ErrorSanitizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ContactsController extends Controller
{
    use ResolvesTenant;

    public function update(Request $request, int $id)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:150',
            'type' => 'required|in:customer,supplier,both',
            'phone' => 'required|string|max:50',
            'email' => 'nullable|email|max:150',
            'tax_id' => 'nullable|string|max:50',
            'credit_limit' => 'required|numeric|min:0',
            'address' => 'nullable|string|max:200',
        ]);

        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant->id ?? 1);

        $contact = DB::table('contacts')
            ->where('tenant_id', $tenantId)
            ->where('id', $id)
            ->first();

        if (!$contact) {
            return redirect()->route('erp.contacts')->with('error', t('العميل أو المورد غير موجود.'));
        }

        $payload = [
            'name' => trim($validated['name']),
            'type' => $validated['type'],
            'phone' => trim($validated['phone']),
            'email' => !empty($validated['email']) ? trim($validated['email']) : null,
            'tax_id' => !empty($validated['tax_id']) ? trim($validated['tax_id']) : null,
            'credit_limit' => Money::round((float) $validated['credit_limit']),
            'address' => !empty($validated['address']) ? trim($validated['address']) : null,
            'updated_at' => now(),
        ];

        try {
            DB::transaction(function () use ($tenantId, $id, $contact, $payload): void {
                DB::table('contacts')
                    ->where('tenant_id', $tenantId)
                    ->where('id', $id)
                    ->update($payload);

                if ($payload['name'] !== $contact->name) {
                    if (Schema::hasTable('vouchers') && Schema::hasColumn('vouchers', 'contact_name')) {
                        DB::table('vouchers')
                            ->where('tenant_id', $tenantId)
                            ->where('contact_name', $contact->name)
                            ->update(['contact_name' => $payload['name'], 'updated_at' => now()]);
                    }
                    if (Schema::hasTable('invoices') && Schema::hasColumn('invoices', 'contact_name')) {
                        DB::table('invoices')
                            ->where('tenant_id', $tenantId)
                            ->where('contact_id', $id)
                            ->update(['contact_name' => $payload['name'], 'updated_at' => now()]);
                    }
                }
            });

            if (Schema::hasTable('audit_logs')) {
                $after = DB::table('contacts')->where('tenant_id', $tenantId)->where('id', $id)->first();
                AuditService::log('contact.updated', 'contacts', $id, $contact, $after, null, $tenantId);
            }
        } catch (\Throwable $e) {
            return back()->withInput()->with('error', ErrorSanitizer::message($e, 'contacts.update'));
        }

        return redirect()->route('erp.contacts')->with('success', t('تم تحديث بيانات العميل / المورد بنجاح!'));
    }

    public function destroy(int $id)
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant->id ?? 1);

        $contact = DB::table('contacts')
            ->where('tenant_id', $tenantId)
            ->where('id', $id)
            ->first();

        if (!$contact) {
            return redirect()->route('erp.contacts')->with('error', t('العميل أو المورد غير موجود.'));
        }

        try {
            $hasInvoices = Schema::hasTable('invoices') && DB::table('invoices')
                ->where('tenant_id', $tenantId)
                ->where('contact_id', $id)
                ->exists();

            $hasVouchers = false;
            if (Schema::hasTable('vouchers')) {
                if (Schema::hasColumn('vouchers', 'contact_id')) {
                    $hasVouchers = DB::table('vouchers')
                        ->where('tenant_id', $tenantId)
                        ->where('contact_id', $id)
                        ->exists();
                } else {
                    $hasVouchers = DB::table('vouchers')
                        ->where('tenant_id', $tenantId)
                        ->where('contact_name', $contact->name)
                        ->exists();
                }
            }

            $hasRelatedDocs = false;
            foreach ([
                ['purchase_orders', 'supplier_id'],
                ['goods_receipt_notes', 'supplier_id'],
                ['projects', 'customer_id'],
                ['projects', 'contact_id'],
                ['quotations', 'contact_id'],
                ['cheques', 'contact_id'],
            ] as [$tbl, $col]) {
                if (Schema::hasTable($tbl) && Schema::hasColumn($tbl, $col)) {
                    $q = DB::table($tbl)->where($col, $id);
                    if (Schema::hasColumn($tbl, 'tenant_id')) {
                        $q->where('tenant_id', $tenantId);
                    }
                    if ($q->exists()) {
                        $hasRelatedDocs = true;
                        break;
                    }
                }
            }

            if ($hasInvoices || $hasVouchers || $hasRelatedDocs || abs((float) $contact->balance) >= 0.001) {
                return redirect()->route('erp.contacts')->with('error', t('لا يمكن حذف جهة اتصال مرتبطة بفواتير أو سندات أو لها رصيد قائم.'));
            }

            DB::table('contacts')
                ->where('tenant_id', $tenantId)
                ->where('id', $id)
                ->delete();

            if (Schema::hasTable('audit_logs')) {
                AuditService::log('contact.deleted', 'contacts', $id, $contact, null, null, $tenantId);
            }
        } catch (\Throwable $e) {
            return redirect()->route('erp.contacts')->with('error', ErrorSanitizer::message($e, 'contacts.destroy'));
        }

        return redirect()->route('erp.contacts')->with('success', t('تم حذف العميل / المورد بنجاح!'));
    }
}

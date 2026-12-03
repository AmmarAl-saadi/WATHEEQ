<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * B-05 / CT-13 — seed the permission catalogue that every `erp.*` route
 * references through EnforcePermission.
 *
 * Idempotent: re-running inserts only what is missing, so it is safe on an
 * existing installation and safe to replay in phpMyAdmin.
 */
return new class extends Migration
{
    /** @var array<string,string> */
    private array $moduleLabels = [
        'dashboard' => 'لوحة التحكم / Dashboard',
        'definitions' => 'التعريفات / Definitions',
        'accounting' => 'المحاسبة / Accounting',
        'invoicing' => 'الفوترة والسندات / Invoicing',
        'inventory' => 'المخزون / Inventory',
        'contacts' => 'العملاء والموردون / Contacts',
        'cheques' => 'الشيكات / Cheques',
        'expenses' => 'المصاريف / Expenses',
        'assets' => 'الأصول الثابتة / Fixed assets',
        'hr' => 'الموارد البشرية / HR',
        'hotels' => 'الفنادق / Hotels',
        'pos' => 'نقاط البيع / POS',
        'reports' => 'التقارير / Reports',
        'utilities' => 'الأدوات / Utilities',
        'jofotara' => 'الفوترة الوطنية / JoFotara',
        'taxes' => 'الضرائب / Taxes',
        'admin' => 'الإدارة / Administration',
        'settings' => 'الإعدادات / Settings',
        'projects' => 'المشاريع / Projects',
        'purchasing' => 'المشتريات / Purchasing',
        'banking' => 'البنوك / Banking',
        'ai' => 'المساعد الذكي / AI assistant',
        'crm' => 'إدارة العملاء / CRM',
        'manufacturing' => 'التصنيع / Manufacturing',
        'field_service' => 'الخدمة الميدانية / Field service',
    ];

    /** @var array<string,string> */
    private array $actionLabels = [
        'view' => 'عرض / view',
        'create' => 'إنشاء / create',
        'manage' => 'إدارة / manage',
        'update' => 'تعديل / update',
        'reverse' => 'عكس / reverse',
        'submit' => 'إرسال / submit',
        'export' => 'تصدير / export',
    ];

    public function up(): void
    {
        if (!Schema::hasTable('permissions')) {
            return;
        }

        $now = now();
        foreach (\App\Services\Security\PermissionCatalogue::all() as $name => $module) {
            if (!Schema::hasTable('permissions')) {
                break;
            }
            $action = str_contains($name, '.') ? substr($name, strpos($name, '.') + 1) : $name;
            DB::table('permissions')->insertOrIgnore([
                'name' => $name,
                'module' => $module,
                'label' => ($this->moduleLabels[$module] ?? $module) . ' — ' . ($this->actionLabels[$action] ?? $action),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('permissions')) {
            return;
        }

        DB::table('permissions')
            ->whereIn('name', \App\Services\Security\PermissionCatalogue::names())
            ->delete();
    }
};

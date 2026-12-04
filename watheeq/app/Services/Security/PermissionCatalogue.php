<?php

namespace App\Services\Security;

/**
 * Single source of truth for the permission names used by the route table.
 *
 * `routes/web.php` attaches one of these names to every screen and every
 * mutating action through EnforcePermission; the RBAC migration seeds the same
 * catalogue into `permissions`, so an administrator can build the matrix on the
 * admin screen instead of editing code.
 */
class PermissionCatalogue
{
    /** @var array<string,string> permission => module */
    public const PERMISSIONS = [
        'dashboard.view' => 'dashboard',

        'definitions.view' => 'definitions',
        'definitions.manage' => 'definitions',

        'accounting.view' => 'accounting',
        'accounting.create' => 'accounting',
        'accounting.manage' => 'accounting',
        'accounting.reverse' => 'accounting',

        'invoicing.view' => 'invoicing',
        'invoicing.create' => 'invoicing',
        'invoicing.reverse' => 'invoicing',

        'inventory.view' => 'inventory',
        'inventory.manage' => 'inventory',

        'contacts.view' => 'contacts',
        'contacts.manage' => 'contacts',

        'cheques.view' => 'cheques',
        'cheques.manage' => 'cheques',

        'expenses.view' => 'expenses',
        'expenses.create' => 'expenses',

        'assets.view' => 'assets',
        'assets.manage' => 'assets',

        'hr.view' => 'hr',
        'hr.manage' => 'hr',

        'hotels.view' => 'hotels',
        'hotels.manage' => 'hotels',

        'pos.view' => 'pos',
        'pos.manage' => 'pos',

        'reports.view' => 'reports',
        'reports.export' => 'reports',

        'utilities.view' => 'utilities',
        'utilities.manage' => 'utilities',

        'jofotara.view' => 'jofotara',
        'jofotara.manage' => 'jofotara',
        'jofotara.submit' => 'jofotara',

        'taxes.view' => 'taxes',
        'taxes.manage' => 'taxes',

        'admin.view' => 'admin',
        'admin.manage' => 'admin',

        'settings.view' => 'settings',
        'settings.manage' => 'settings',

        'projects.view' => 'projects',
        'projects.manage' => 'projects',

        'purchasing.view' => 'purchasing',
        'purchasing.create' => 'purchasing',
        'purchasing.approve' => 'purchasing',

        'banking.view' => 'banking',
        'banking.manage' => 'banking',

        'ai.view' => 'ai',

        'crm.view' => 'crm',
        'crm.create' => 'crm',

        'manufacturing.view' => 'manufacturing',
        'manufacturing.create' => 'manufacturing',

        'field_service.view' => 'field_service',
        'field_service.create' => 'field_service',
        'field_service.update' => 'field_service',
    ];

    /** @return array<string,string> */
    public static function all(): array
    {
        return self::PERMISSIONS;
    }

    /** @return array<int,string> */
    public static function names(): array
    {
        return array_keys(self::PERMISSIONS);
    }
}

<?php

/**
 * §16-02 — role labels seeded with the application and the tax abbreviation.
 *
 * Role names are stored per user (`users.role_name_ar`) and may be customised by
 * an administrator, so rendering goes through `t()`: the seeded labels translate,
 * a custom label falls back to the text the administrator typed.
 */
return [
    'مدير النظام (Super Admin)' => 'System administrator (Super Admin)',
    'مدير النظام' => 'System administrator',
    'محاسب مالي معتمد' => 'Certified accountant',
    'كاشير مبيعات ونقاط بيع' => 'Sales and POS cashier',
    'مسؤولة شؤون الموظفين (HR)' => 'HR officer',
    'موظف استقبال وضيافة' => 'Reception and hospitality clerk',
    'مدير' => 'Manager',
    'المدير العام' => 'General manager',
    'ض.م' => 'VAT',
];

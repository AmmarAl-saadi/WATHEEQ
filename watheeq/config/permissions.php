<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Route permission matrix (B-05 / CT-13, §15-01, QA-024)
    |--------------------------------------------------------------------------
    | Every `erp.*` route carries an explicit permission name. Fail-closed is
    | enforced by default: any non-admin user with zero `user_roles` rows is
    | denied access unless WATHEEQ_LEGACY_RBAC_OPEN=true is explicitly opted
    | in during a legacy upgrade window.
    */
    'legacy_unassigned_users_open' => (bool) env('WATHEEQ_LEGACY_RBAC_OPEN', false),
];

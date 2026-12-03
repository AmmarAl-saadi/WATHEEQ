<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Route permission matrix (B-05 / CT-13, §15-01)
    |--------------------------------------------------------------------------
    | Every `erp.*` route carries an explicit permission name. Accounts that
    | have never been assigned a role keep the legacy module gate so an
    | existing deployment does not lock itself out on upgrade; set this to
    | false once every user has a role in the admin matrix.
    */
    'legacy_unassigned_users_open' => (bool) env('WATHEEQ_LEGACY_RBAC_OPEN', true),
];

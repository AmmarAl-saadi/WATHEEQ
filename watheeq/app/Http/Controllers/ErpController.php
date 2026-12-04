<?php

namespace App\Http\Controllers;

class ErpController extends Controller
{
    use \App\Http\Controllers\Concerns\ResolvesTenant;
    use \App\Http\Controllers\Concerns\Erp\HasAccountingAndTaxActions;
    use \App\Http\Controllers\Concerns\Erp\HasInventoryAndManufacturingActions;
    use \App\Http\Controllers\Concerns\Erp\HasHrAndPayrollActions;
    use \App\Http\Controllers\Concerns\Erp\HasHospitalityAndContactsActions;
    use \App\Http\Controllers\Concerns\Erp\HasProcurementAndOperationsActions;
    use \App\Http\Controllers\Concerns\Erp\HasEnterpriseGapActions;
}

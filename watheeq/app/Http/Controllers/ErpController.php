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
    use \App\Http\Controllers\Concerns\Erp\HasPhase1AccountingActions;
    use \App\Http\Controllers\Concerns\Erp\HasPhase2CommercialActions;
    use \App\Http\Controllers\Concerns\Erp\HasOperationsActions;
    use \App\Http\Controllers\Concerns\Erp\HasPhase4Actions;
}

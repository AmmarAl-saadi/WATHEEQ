<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesTenant;
use App\Services\Procurement\ThreeWayMatchingService;

class ThreeWayMatchingController extends Controller
{
    use ResolvesTenant;

    public function index(ThreeWayMatchingService $matchingService)
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant->id ?? 1);

        $board = $matchingService->buildMatchingBoard($tenantId);

        return view('erp.procurement.three_way_matching', array_merge(
            ['tenant' => $tenant],
            $board
        ));
    }
}

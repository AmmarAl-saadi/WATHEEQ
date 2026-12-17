<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesTenant;
use App\Services\Accounting\Money;
use App\Support\ErrorSanitizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ProjectBoqController extends Controller
{
    use ResolvesTenant;

    private function findTenantProject(int $tenantId, int $id): ?object
    {
        $query = DB::table('projects')->where('id', $id);
        if (Schema::hasColumn('projects', 'tenant_id')) {
            $query->where('tenant_id', $tenantId);
        } else {
            $query->whereIn('customer_id', DB::table('contacts')->where('tenant_id', $tenantId)->select('id'));
        }

        return $query->first();
    }

    public function storeBoq(Request $request, int $id)
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant->id ?? 1);

        $project = $this->findTenantProject($tenantId, $id);
        if (!$project) {
            abort(404);
        }

        $validated = $request->validate([
            'item_code' => 'nullable|string|max:50',
            'description' => 'required|string|max:255',
            'unit' => 'nullable|string|max:50',
            'quantity' => 'required|numeric|min:0.001',
            'estimated_unit_cost' => 'required|numeric|min:0',
            'selling_unit_price' => 'nullable|numeric|min:0',
            'progress_percentage' => 'nullable|integer|min:0|max:100',
        ]);

        if (!Schema::hasTable('project_boq_items')) {
            return back()->withInput()->with('error', t('جدول بنود الكميات غير متاح حالياً.'));
        }

        try {
            $qty = Money::round((float) $validated['quantity']);
            $estUnitCost = Money::round((float) $validated['estimated_unit_cost']);
            $sellUnitPrice = Money::round((float) ($validated['selling_unit_price'] ?? 0));
            $totalEstimated = Money::round($qty * $estUnitCost);
            $totalSelling = Money::round($qty * $sellUnitPrice);

            $itemCode = trim((string) ($validated['item_code'] ?? ''));
            if ($itemCode === '') {
                $nextSeq = (int) DB::table('project_boq_items')
                    ->where('project_id', (int) $project->id)
                    ->count() + 1;
                $itemCode = 'BOQ-' . str_pad((string) $nextSeq, 3, '0', STR_PAD_LEFT);
            }

            $payload = [
                'project_id' => (int) $project->id,
                'item_code' => $itemCode,
                'description' => trim((string) $validated['description']),
                'unit' => trim((string) ($validated['unit'] ?? '')) ?: t('متر'),
                'quantity' => $qty,
                'estimated_unit_cost' => $estUnitCost,
                'selling_unit_price' => $sellUnitPrice,
                'total_estimated_cost' => $totalEstimated,
                'total_selling_price' => $totalSelling,
                'actual_consumed_cost' => 0.000,
                'progress_percentage' => (int) ($validated['progress_percentage'] ?? 0),
                'created_at' => now(),
                'updated_at' => now(),
            ];

            if (Schema::hasColumn('project_boq_items', 'tenant_id')) {
                $payload['tenant_id'] = $tenantId;
            }

            DB::table('project_boq_items')->insert($payload);

            return redirect()
                ->route('erp.projects')
                ->with('success', t('تم إضافة بند جدول الكميات (BOQ) بنجاح!'))
                ->with('open_boq_project', (int) $project->id);
        } catch (\Throwable $e) {
            return back()->withInput()->with('error', ErrorSanitizer::message($e, 'projects.boq.store'));
        }
    }

    public function printProject(int $id)
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant->id ?? 1);

        $project = $this->findTenantProject($tenantId, $id);
        if (!$project) {
            abort(404);
        }

        $customer = null;
        $customerId = $project->customer_id ?? $project->contact_id ?? null;
        if ($customerId) {
            $customer = DB::table('contacts')
                ->where('tenant_id', $tenantId)
                ->where('id', (int) $customerId)
                ->first();
        }

        $boqItems = collect();
        if (Schema::hasTable('project_boq_items')) {
            $boqQuery = DB::table('project_boq_items')->where('project_id', (int) $project->id);
            if (Schema::hasColumn('project_boq_items', 'tenant_id')) {
                $boqQuery->where('tenant_id', $tenantId);
            }
            $boqItems = $boqQuery->orderBy('id')->get();
        }

        $costs = collect();
        if (Schema::hasTable('project_costs')) {
            $costs = DB::table('project_costs')
                ->where('tenant_id', $tenantId)
                ->where('project_id', (int) $project->id)
                ->orderBy('cost_date')
                ->orderBy('id')
                ->get();
        }

        $billings = collect();
        if (Schema::hasTable('progress_billings')) {
            $billings = DB::table('progress_billings')
                ->where('tenant_id', $tenantId)
                ->where('project_id', (int) $project->id)
                ->orderBy('id')
                ->get();
        }

        $boqTotalEstimated = Money::round((float) $boqItems->sum('total_estimated_cost'));
        $boqTotalSelling = Money::round((float) $boqItems->sum('total_selling_price'));
        $postedCostsTotal = Money::round((float) $costs->sum('amount'));
        $actualCost = Money::round(max((float) ($project->actual_cost ?? 0), $postedCostsTotal));
        $boqVariance = Money::round($boqTotalEstimated - $actualCost);
        $expectedVariance = Money::round((float) ($project->expected_cost ?? 0) - $actualCost);

        return view('erp.projects.print', compact(
            'tenant',
            'project',
            'customer',
            'boqItems',
            'costs',
            'billings',
            'boqTotalEstimated',
            'boqTotalSelling',
            'postedCostsTotal',
            'actualCost',
            'boqVariance',
            'expectedVariance'
        ));
    }

    public function printFieldService(int $id)
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant->id ?? 1);

        if (!Schema::hasTable('field_service_orders')) {
            abort(404);
        }

        $order = DB::table('field_service_orders')
            ->where('id', $id)
            ->where('tenant_id', $tenantId)
            ->first();

        if (!$order) {
            abort(404);
        }

        return view('erp.field_service.print', compact('tenant', 'order'));
    }

    public function printBom(int $id)
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant->id ?? 1);

        if (!Schema::hasTable('manufacturing_boms')) {
            abort(404);
        }

        $bom = DB::table('manufacturing_boms')
            ->where('id', $id)
            ->where('tenant_id', $tenantId)
            ->first();

        if (!$bom) {
            abort(404);
        }

        $product = null;
        if (!empty($bom->finished_product_id)) {
            $product = DB::table('products')
                ->where('tenant_id', $tenantId)
                ->where('id', (int) $bom->finished_product_id)
                ->first();
        }

        $totalCost = Money::round((float) $bom->material_cost + (float) $bom->labor_cost);
        $qtyProduced = (float) ($bom->quantity_produced ?? 0);
        $unitCost = $qtyProduced > 0 ? Money::round($totalCost / $qtyProduced) : 0.000;

        return view('erp.manufacturing.print_bom', compact('tenant', 'bom', 'product', 'totalCost', 'unitCost'));
    }
}

<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesTenant;
use App\Services\Accounting\Money;
use App\Support\ErrorSanitizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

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

    public function updateProject(Request $request, int $id)
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant->id ?? 1);

        $project = $this->findTenantProject($tenantId, $id);
        if (!$project) {
            abort(404);
        }

        $codeRule = Rule::unique('projects', 'code')->ignore((int) $project->id);
        if (Schema::hasColumn('projects', 'tenant_id')) {
            $codeRule->where('tenant_id', $tenantId);
        }

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:50', $codeRule],
            'name' => 'required|string|max:200',
            'customer_id' => 'nullable|integer',
            'contract_value' => 'required|numeric|min:0',
            'expected_cost' => 'required|numeric|min:0',
            'retention_rate' => 'nullable|numeric|min:0|max:100',
            'completion_percentage' => 'nullable|integer|min:0|max:100',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date',
            'status' => 'required|in:tender,approved,in_progress,on_hold,completed,cancelled',
            'notes' => 'nullable|string|max:1000',
        ]);

        if (!empty($validated['customer_id'])) {
            $exists = DB::table('contacts')
                ->where('tenant_id', $tenantId)
                ->where('id', (int) $validated['customer_id'])
                ->exists();
            if (!$exists) {
                return back()->withInput()->with('error', t('العميل المحدد غير موجود في هذه المنشأة.'));
            }
        }

        $update = [
            'code' => trim((string) $validated['code']),
            'name' => trim((string) $validated['name']),
            'customer_id' => !empty($validated['customer_id']) ? (int) $validated['customer_id'] : null,
            'contract_value' => Money::round((float) $validated['contract_value']),
            'expected_cost' => Money::round((float) $validated['expected_cost']),
            'retention_rate' => (float) ($validated['retention_rate'] ?? $project->retention_rate ?? 0),
            'status' => (string) $validated['status'],
            'start_date' => $validated['start_date'] ?? null,
            'end_date' => $validated['end_date'] ?? null,
            'notes' => $validated['notes'] ?? null,
            'updated_at' => now(),
        ];
        if (array_key_exists('completion_percentage', $validated) && $validated['completion_percentage'] !== null) {
            $update['completion_percentage'] = (int) $validated['completion_percentage'];
        }

        $q = DB::table('projects')->where('id', (int) $project->id);
        if (Schema::hasColumn('projects', 'tenant_id')) {
            $q->where('tenant_id', $tenantId);
        }
        $q->update($update);

        return redirect()->route('erp.projects')->with('success', t('تم تحديث بيانات المشروع بنجاح.'));
    }

    public function deleteProject(int $id)
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant->id ?? 1);

        $project = $this->findTenantProject($tenantId, $id);
        if (!$project) {
            abort(404);
        }

        $hasCosts = Schema::hasTable('project_costs') && DB::table('project_costs')
            ->where('tenant_id', $tenantId)
            ->where('project_id', (int) $project->id)
            ->exists();
        $hasBillings = Schema::hasTable('progress_billings') && DB::table('progress_billings')
            ->where('tenant_id', $tenantId)
            ->where('project_id', (int) $project->id)
            ->exists();

        if ($hasCosts || $hasBillings) {
            return back()->with('error', t('لا يمكن حذف مشروع له كلف أو مستخلصات مرحّلة. يمكنك تحويل حالته إلى "ملغي" بدلاً من الحذف.'));
        }

        DB::transaction(function () use ($tenantId, $project): void {
            if (Schema::hasTable('project_boq_items')) {
                $bq = DB::table('project_boq_items')->where('project_id', (int) $project->id);
                if (Schema::hasColumn('project_boq_items', 'tenant_id')) {
                    $bq->where('tenant_id', $tenantId);
                }
                $bq->delete();
            }

            $pq = DB::table('projects')->where('id', (int) $project->id);
            if (Schema::hasColumn('projects', 'tenant_id')) {
                $pq->where('tenant_id', $tenantId);
            }
            $pq->delete();
        });

        return redirect()->route('erp.projects')->with('success', t('تم حذف المشروع بنجاح.'));
    }

    public function updateBoqItem(Request $request, int $id, int $boqId)
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant->id ?? 1);

        $project = $this->findTenantProject($tenantId, $id);
        if (!$project || !Schema::hasTable('project_boq_items')) {
            abort(404);
        }

        $bq = DB::table('project_boq_items')
            ->where('id', $boqId)
            ->where('project_id', (int) $project->id);
        if (Schema::hasColumn('project_boq_items', 'tenant_id')) {
            $bq->where('tenant_id', $tenantId);
        }
        $item = $bq->first();
        if (!$item) {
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

        $qty = Money::round((float) $validated['quantity']);
        $estUnitCost = Money::round((float) $validated['estimated_unit_cost']);
        $sellUnitPrice = Money::round((float) ($validated['selling_unit_price'] ?? 0));

        $uq = DB::table('project_boq_items')
            ->where('id', $boqId)
            ->where('project_id', (int) $project->id);
        if (Schema::hasColumn('project_boq_items', 'tenant_id')) {
            $uq->where('tenant_id', $tenantId);
        }
        $uq->update([
            'item_code' => trim((string) ($validated['item_code'] ?? $item->item_code)),
            'description' => trim((string) $validated['description']),
            'unit' => trim((string) ($validated['unit'] ?? $item->unit)) ?: t('متر'),
            'quantity' => $qty,
            'estimated_unit_cost' => $estUnitCost,
            'selling_unit_price' => $sellUnitPrice,
            'total_estimated_cost' => Money::round($qty * $estUnitCost),
            'total_selling_price' => Money::round($qty * $sellUnitPrice),
            'progress_percentage' => (int) ($validated['progress_percentage'] ?? $item->progress_percentage ?? 0),
            'updated_at' => now(),
        ]);

        return redirect()
            ->route('erp.projects')
            ->with('success', t('تم تحديث بند جدول الكميات بنجاح.'))
            ->with('open_boq_project', (int) $project->id);
    }

    public function deleteBoqItem(int $id, int $boqId)
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant->id ?? 1);

        $project = $this->findTenantProject($tenantId, $id);
        if (!$project || !Schema::hasTable('project_boq_items')) {
            abort(404);
        }

        $dq = DB::table('project_boq_items')
            ->where('id', $boqId)
            ->where('project_id', (int) $project->id);
        if (Schema::hasColumn('project_boq_items', 'tenant_id')) {
            $dq->where('tenant_id', $tenantId);
        }
        $deleted = $dq->delete();
        if (!$deleted) {
            abort(404);
        }

        return redirect()
            ->route('erp.projects')
            ->with('success', t('تم حذف بند جدول الكميات بنجاح.'))
            ->with('open_boq_project', (int) $project->id);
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

<?php

namespace App\Services\Accounting;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Stock movement ledger + weighted-average costing (INV-01/02/04).
 * products.quantity is a cached balance written ONLY here, always with a movement row.
 */
class InventoryService
{
    public static function pref(string $key, mixed $default = null, ?int $tenantId = null): mixed
    {
        if (!Schema::hasTable('system_preferences') || !Schema::hasColumn('system_preferences', 'key')) {
            return $default;
        }

        $query = DB::table('system_preferences')->where('key', $key);

        if (Schema::hasColumn('system_preferences', 'tenant_id')) {
            if ($tenantId !== null) {
                $tenantVal = (clone $query)->where('tenant_id', $tenantId)->value('value');
                // Return exact tenant value if configured; otherwise strict default (no cross-tenant leakage)
                return $tenantVal !== null ? $tenantVal : $default;
            }
            // If caller did not provide tenantId, only check rows where tenant_id IS NULL (global defaults)
            $globalVal = (clone $query)->whereNull('tenant_id')->value('value');
            return $globalVal !== null ? $globalVal : $default;
        }

        $v = $query->value('value');

        return $v === null ? $default : $v;
    }

    public static function allowNegativeStock(?int $tenantId = null): bool
    {
        return in_array(strtolower((string) self::pref('allow_negative_stock', '0', $tenantId)), ['1', 'true', 'yes', 'on'], true);
    }

    /** Stock in. Re-computes the weighted-average cost. Returns the movement total cost. */
    public function receive(int $tenantId, int $productId, float $qty, float $unitCost, string $type, ?string $sourceType, ?int $sourceId, string $date, ?string $notes = null): float
    {
        if ($qty <= 0) {
            throw new AccountingException(t('كمية الإدخال يجب أن تكون أكبر من صفر.'));
        }

        return DB::transaction(function () use ($tenantId, $productId, $qty, $unitCost, $type, $sourceType, $sourceId, $date, $notes) {
            $p = $this->lock($tenantId, $productId);
            $onHand = (float) $p->quantity;
            $oldCost = (float) $p->cost_price;
            $newQty = $onHand + $qty;

            $baseQty = max($onHand, 0.0); // negative stock carries no cost value
            $avg = ($baseQty + $qty) > 0
                ? (($baseQty * $oldCost) + ($qty * $unitCost)) / ($baseQty + $qty)
                : $unitCost;

            DB::table('products')->where('id', $productId)->update([
                'quantity' => $newQty, 'cost_price' => Money::round($avg), 'updated_at' => now(),
            ]);

            $total = Money::round($qty * $unitCost);
            $this->movement($tenantId, $p, $type, $qty, $unitCost, $total, $newQty, $sourceType, $sourceId, $date, $notes);

            return $total;
        });
    }

    /** Stock out at current average cost. Blocks negative stock unless allowed. Returns COGS total. */
    public function issue(int $tenantId, int $productId, float $qty, string $type, ?string $sourceType, ?int $sourceId, string $date, ?string $notes = null, ?float $forceUnitCost = null): float
    {
        if ($qty <= 0) {
            throw new AccountingException(t('كمية الإخراج يجب أن تكون أكبر من صفر.'));
        }

        return DB::transaction(function () use ($tenantId, $productId, $qty, $type, $sourceType, $sourceId, $date, $notes, $forceUnitCost) {
            $p = $this->lock($tenantId, $productId);
            $onHand = (float) $p->quantity;

            if ($qty > $onHand + 0.0000001 && !self::allowNegativeStock($tenantId)) {
                throw new InsufficientStockException(t('الكمية المتاحة من الصنف (:product) هي :qty فقط، ولا يسمح بالرصيد السالب.', ['product' => $p->name, 'qty' => rtrim(rtrim(number_format($onHand, 3, '.', ''), '0'), '.')]));
            }

            $unitCost = $forceUnitCost ?? (float) $p->cost_price;
            $newQty = $onHand - $qty;
            DB::table('products')->where('id', $productId)->update(['quantity' => $newQty, 'updated_at' => now()]);

            $total = Money::round($qty * $unitCost);
            $this->movement($tenantId, $p, $type, -$qty, $unitCost, $total, $newQty, $sourceType, $sourceId, $date, $notes);

            return $total;
        });
    }

    /**
     * Resolve a product from product_id, then barcode/code.
     *
     * The comparison is case-insensitive: a code typed as `itm-002` is the same
     * item as `ITM-002`. Without this a lowercase code silently posted the line as
     * a service, so stock never moved and no cost of sales was booked.
     */
    public function findProduct(int $tenantId, array $item): ?object
    {
        $q = DB::table('products')->where('tenant_id', $tenantId);
        if (!empty($item['product_id'])) {
            return (clone $q)->where('id', $item['product_id'])->first();
        }
        $code = mb_strtolower(trim((string) ($item['code'] ?? '')));
        if ($code !== '') {
            return (clone $q)->where(function ($w) use ($code) {
                $w->whereRaw('LOWER(code) = ?', [$code])->orWhereRaw('LOWER(barcode) = ?', [$code]);
            })->first();
        }

        return null;
    }

    private function lock(int $tenantId, int $productId): object
    {
        $p = DB::table('products')->where('id', $productId)->where('tenant_id', $tenantId)->lockForUpdate()->first();
        if (!$p) {
            throw new AccountingException(t('الصنف غير موجود.'));
        }

        return $p;
    }

    private function movement(int $tenantId, object $p, string $type, float $signedQty, float $unitCost, float $total, float $balanceAfter, ?string $sourceType, ?int $sourceId, string $date, ?string $notes): void
    {
        DB::table('stock_movements')->insert([
            'tenant_id' => $tenantId, 'product_id' => $p->id, 'movement_type' => $type,
            'quantity' => $signedQty, 'unit_cost' => $unitCost, 'total_cost' => $total,
            'balance_after' => $balanceAfter, 'warehouse' => $p->warehouse,
            'source_type' => $sourceType, 'source_id' => $sourceId,
            'movement_date' => $date, 'notes' => $notes, 'created_at' => now(),
        ]);
    }
}

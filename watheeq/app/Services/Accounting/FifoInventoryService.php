<?php

namespace App\Services\Accounting;

use Illuminate\Support\Facades\DB;

class FifoInventoryService
{
    public static function addLayer(int $tenantId, int $productId, float $qty, float $unitCost, string $sourceType = 'purchase', ?int $sourceId = null): int
    {
        return DB::table('valuation_layers')->insertGetId([
            'tenant_id' => $tenantId,
            'product_id' => $productId,
            'qty_in' => $qty,
            'qty_remaining' => $qty,
            'unit_cost' => $unitCost,
            'source_type' => $sourceType,
            'source_id' => $sourceId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public static function consumeFifo(int $tenantId, int $productId, float $qtyNeeded): float
    {
        return DB::transaction(function () use ($tenantId, $productId, $qtyNeeded) {
            $layers = DB::table('valuation_layers')
                ->where('tenant_id', $tenantId)
                ->where('product_id', $productId)
                ->where('qty_remaining', '>', 0)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $remainingToConsume = $qtyNeeded;
            $totalCost = 0.0;

            foreach ($layers as $layer) {
                if ($remainingToConsume <= 0) {
                    break;
                }
                $take = min((float) $layer->qty_remaining, $remainingToConsume);
                $totalCost += $take * (float) $layer->unit_cost;
                $remainingToConsume -= $take;

                DB::table('valuation_layers')
                    ->where('id', $layer->id)
                    ->update([
                        'qty_remaining' => round((float) $layer->qty_remaining - $take, 3),
                        'updated_at' => now(),
                    ]);
            }

            if ($remainingToConsume > 0.0001) {
                throw new InsufficientStockException('Insufficient FIFO stock layers available.');
            }

            return round($totalCost, 3);
        });
    }
}

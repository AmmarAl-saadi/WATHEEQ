<?php

namespace App\Services\Integrations;

use Illuminate\Support\Facades\DB;

class EcommerceSyncService
{
    public static function importOrder(int $tenantId, string $externalOrderId, float $totalAmount, string $channel = 'web'): bool
    {
        $exists = DB::table('ecommerce_orders')
            ->where('tenant_id', $tenantId)
            ->where('external_order_id', $externalOrderId)
            ->exists();

        if ($exists) {
            return false; // Duplicate prevented
        }

        DB::table('ecommerce_orders')->insert([
            'tenant_id' => $tenantId,
            'external_order_id' => $externalOrderId,
            'channel' => $channel,
            'total_amount' => $totalAmount,
            'status' => 'imported',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return true;
    }
}

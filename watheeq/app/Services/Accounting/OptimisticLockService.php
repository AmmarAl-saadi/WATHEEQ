<?php

namespace App\Services\Accounting;

use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class OptimisticLockService
{
    public static function updateWithVersion(string $table, int $id, int $tenantId, int $expectedVersion, array $data): void
    {
        $data['version'] = $expectedVersion + 1;
        $data['updated_at'] = now();

        $affected = DB::table($table)
            ->where('id', $id)
            ->where('tenant_id', $tenantId)
            ->where('version', $expectedVersion)
            ->update($data);

        if ($affected === 0) {
            throw new ConflictHttpException('Stale draft version detected (409 Conflict). Please reload and try again.');
        }
    }
}

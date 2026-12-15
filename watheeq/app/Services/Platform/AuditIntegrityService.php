<?php

namespace App\Services\Platform;

use App\Services\Accounting\AuditService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * FR-E3 — recompute the audit hash chain and name the first row that no longer
 * matches. A journal cannot be edited after posting; the audit log now has the
 * same property, because editing a row breaks every hash after it.
 */
class AuditIntegrityService
{
    /**
     * @return array{ok:bool,checked:int,first_bad_id:?int,reason:?string}
     */
    public function verify(): array
    {
        if (! Schema::hasTable('audit_logs') || ! Schema::hasColumn('audit_logs', 'row_hash')) {
            return ['ok' => true, 'checked' => 0, 'first_bad_id' => null, 'reason' => null];
        }

        $checked = 0;
        $prev = null;

        foreach (DB::table('audit_logs')->whereNotNull('row_hash')->orderBy('id')->cursor() as $row) {
            $checked++;

            $expected = hash('sha256', ($row->prev_hash ?? '0') . '|' . AuditService::canonical((array) $row));

            if (! hash_equals((string) $row->row_hash, $expected)) {
                return ['ok' => false, 'checked' => $checked, 'first_bad_id' => (int) $row->id, 'reason' => 'row_hash'];
            }

            if ($prev !== null && (string) $row->prev_hash !== (string) $prev) {
                return ['ok' => false, 'checked' => $checked, 'first_bad_id' => (int) $row->id, 'reason' => 'chain_link'];
            }

            $prev = $row->row_hash;
        }

        return ['ok' => true, 'checked' => $checked, 'first_bad_id' => null, 'reason' => null];
    }
}

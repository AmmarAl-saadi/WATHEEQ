<?php

namespace App\Services\Inventory;

use App\Services\Accounting\AccountingException;
use Illuminate\Support\Facades\DB;

/**
 * §07-01 — serial numbers are stock, not free text.
 *
 * A serial is created when goods arrive (purchase / opening balance) and is
 * consumed exactly once when goods leave (sale). The row keeps the document
 * that moved it, so a reversal can put the very same serial back on the shelf
 * instead of guessing. States: available → reserved → sold, and back to
 * available on release.
 */
class SerialNumberService
{
    public const STATUS_AVAILABLE = 'available';
    public const STATUS_RESERVED = 'reserved';
    public const STATUS_SOLD = 'sold';

    /** Accept an array, a comma list or a newline list and return clean unique serials. */
    public function normalise(array|string|null $raw): array
    {
        if ($raw === null || $raw === '') {
            return [];
        }
        $parts = is_array($raw) ? $raw : preg_split('/[\s,;]+/u', (string) $raw);
        $out = [];
        foreach ($parts as $part) {
            $serial = trim((string) $part);
            if ($serial === '') {
                continue;
            }
            if (mb_strlen($serial) > 100) {
                throw new AccountingException(t('الرقم التسلسلي أطول من 100 حرف: :serial', ['serial' => mb_substr($serial, 0, 40) . '…']));
            }
            $out[$serial] = $serial;
        }

        return array_values($out);
    }

    /**
     * Attach serials to a product for this tenant. Re-sending a serial that is
     * already registered for the same product is a no-op; registering it for a
     * different product is a hard error, because one serial is one piece of stock.
     *
     * @return array<int,string> newly registered serials
     */
    public function register(int $tenantId, int $productId, array|string|null $raw, ?string $referenceType = null, ?int $referenceId = null): array
    {
        $serials = $this->normalise($raw);
        if ($serials === []) {
            return [];
        }

        $existing = DB::table('serial_numbers')
            ->where('tenant_id', $tenantId)
            ->whereIn('serial_no', $serials)
            ->get(['serial_no', 'product_id']);

        $mine = [];
        foreach ($existing as $row) {
            if ((int) $row->product_id !== $productId) {
                throw new AccountingException(t('الرقم التسلسلي (:serial) مسجّل لصنف آخر ولا يمكن إضافته لهذا الصنف.', ['serial' => $row->serial_no]));
            }
            $mine[$row->serial_no] = true;
        }

        $created = [];
        $now = now();
        foreach ($serials as $serial) {
            if (isset($mine[$serial])) {
                continue;
            }
            DB::table('serial_numbers')->insert([
                'tenant_id' => $tenantId,
                'product_id' => $productId,
                'serial_no' => $serial,
                'status' => self::STATUS_AVAILABLE,
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $created[] = $serial;
        }

        return $created;
    }

    /** Does this product carry serial tracking at all? */
    public function tracked(int $tenantId, int $productId): bool
    {
        return DB::table('serial_numbers')
            ->where('tenant_id', $tenantId)
            ->where('product_id', $productId)
            ->exists();
    }

    /**
     * Take serials out of stock for a document. Explicit serials are honoured
     * (the operator scanned them); otherwise the oldest available rows go first.
     *
     * @param array<int,string>|string|null $explicit
     * @return array<int,string> the serials that were issued
     */
    public function issue(int $tenantId, int $productId, float $qty, string $referenceType, int $referenceId, array|string|null $explicit = null): array
    {
        if ($qty <= 0) {
            throw new AccountingException(t('كمية البند يجب أن تكون أكبر من صفر لسحب الأرقام التسلسلية.'));
        }
        if (abs($qty - round($qty)) > 0.0005) {
            throw new AccountingException(t('الأصناف المسلسَلة تُباع بكميات صحيحة فقط؛ الكمية المطلوبة: :qty', ['qty' => number_format($qty, 3)]));
        }
        $needed = (int) round($qty);

        $query = DB::table('serial_numbers')
            ->where('tenant_id', $tenantId)
            ->where('product_id', $productId)
            ->where('status', self::STATUS_AVAILABLE);

        $requested = $this->normalise($explicit);
        if ($requested !== []) {
            $query->whereIn('serial_no', $requested);
        }

        $rows = $query->orderBy('id')->limit($needed)->lockForUpdate()->get();

        if (count($rows) < $needed) {
            $key = $requested !== []
                ? 'لم يتم العثور على كل الأرقام التسلسلية المحددة كمتاحة لهذا الصنف. المطلوب :needed والمتاح :available.'
                : 'لا توجد أرقام تسلسلية متاحة كافية للصنف. المطلوب :needed والمتاح :available.';
            throw new AccountingException(t($key, ['needed' => $needed, 'available' => count($rows)]));
        }

        $issued = [];
        foreach ($rows as $row) {
            DB::table('serial_numbers')->where('id', $row->id)->update([
                'status' => self::STATUS_SOLD,
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'updated_at' => now(),
            ]);
            $issued[] = $row->serial_no;
        }

        return $issued;
    }

    /** Put every serial that a document consumed back into stock. */
    public function release(int $tenantId, string $referenceType, int $referenceId): int
    {
        return DB::table('serial_numbers')
            ->where('tenant_id', $tenantId)
            ->where('reference_type', $referenceType)
            ->where('reference_id', $referenceId)
            ->where('status', self::STATUS_SOLD)
            ->update([
                'status' => self::STATUS_AVAILABLE,
                'reference_type' => null,
                'reference_id' => null,
                'updated_at' => now(),
            ]);
    }

    /** @return array<int,string> */
    public function forReference(int $tenantId, string $referenceType, int $referenceId): array
    {
        return DB::table('serial_numbers')
            ->where('tenant_id', $tenantId)
            ->where('reference_type', $referenceType)
            ->where('reference_id', $referenceId)
            ->orderBy('id')
            ->pluck('serial_no')
            ->all();
    }

    /** @return array{available:int,reserved:int,sold:int} */
    public function summary(int $tenantId, ?int $productId = null): array
    {
        $q = DB::table('serial_numbers')->where('tenant_id', $tenantId);
        if ($productId !== null) {
            $q->where('product_id', $productId);
        }

        $counts = $q->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return [
            'available' => (int) ($counts[self::STATUS_AVAILABLE] ?? 0),
            'reserved' => (int) ($counts[self::STATUS_RESERVED] ?? 0),
            'sold' => (int) ($counts[self::STATUS_SOLD] ?? 0),
        ];
    }
}

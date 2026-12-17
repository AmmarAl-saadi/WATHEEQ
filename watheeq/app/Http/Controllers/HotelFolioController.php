<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesTenant;
use App\Services\Accounting\AccountingException;
use App\Services\Accounting\AuditService;
use App\Services\Accounting\JournalService;
use App\Services\Accounting\Money;
use App\Support\ErrorSanitizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class HotelFolioController extends Controller
{
    use ResolvesTenant;

    protected function getTenant(): ?object
    {
        $sessionTenantId = session('active_tenant_id');
        if ($sessionTenantId) {
            $t = DB::table('tenants')->where('id', (int) $sessionTenantId)->first();
            if ($t) {
                return $t;
            }
        }

        $activeUserId = session('active_user_id');
        if ($activeUserId && Schema::hasTable('users') && Schema::hasColumn('users', 'tenant_id')) {
            $userTenantId = DB::table('users')->where('id', (int) $activeUserId)->value('tenant_id');
            if ($userTenantId) {
                $t = DB::table('tenants')->where('id', (int) $userTenantId)->first();
                if ($t) {
                    return $t;
                }
            }
        }

        if ($activeUserId) {
            abort(403, 'Tenant context missing.');
        }

        return null;
    }

    public function folio(int $id)
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant->id ?? 1);

        $booking = DB::table('hotel_bookings')
            ->join('hotel_rooms', 'hotel_bookings.room_id', '=', 'hotel_rooms.id')
            ->where('hotel_bookings.tenant_id', $tenantId)
            ->where('hotel_bookings.id', $id)
            ->select(
                'hotel_bookings.*',
                'hotel_rooms.room_number',
                'hotel_rooms.room_type',
                'hotel_rooms.floor',
                'hotel_rooms.nightly_rate',
                'hotel_rooms.status as room_status'
            )
            ->first();

        if (!$booking) {
            return redirect()->route('erp.hotels')->with('error', t('المستند غير موجود.'));
        }

        $journalEntries = DB::table('journal_entries')
            ->where('tenant_id', $tenantId)
            ->where('source_id', $booking->id)
            ->whereIn('source_type', ['hotel_booking', 'hotel_charge', 'hotel_checkout'])
            ->orderBy('id')
            ->get();

        $extraCharges = $this->loadExtraCharges($tenantId, (int) $booking->id, $journalEntries);

        $extraFils = 0;
        foreach ($extraCharges as $chg) {
            $extraFils += Money::toFils($chg['amount'] ?? 0);
        }

        $totalFils = Money::toFils($booking->total_amount ?? 0);
        $roomTotalFils = max(0, $totalFils - $extraFils);
        $paidFils = Money::toFils($booking->paid_amount ?? 0);
        $remainingFils = max(0, $totalFils - $paidFils);

        $nights = max(1, (int) ($booking->nights ?? 1));
        $roomTotal = Money::fromFils($roomTotalFils);
        $nightlyRate = Money::round($roomTotal / $nights);
        $extraTotal = Money::fromFils($extraFils);
        $totalAmount = Money::fromFils($totalFils);
        $paidAmount = Money::fromFils($paidFils);
        $remainingBalance = Money::fromFils($remainingFils);

        $guestRecord = null;
        if (Schema::hasTable('hotel_guests')) {
            $hasTenantCol = Schema::hasColumn('hotel_guests', 'tenant_id');
            $guestRecord = DB::table('hotel_guests')
                ->when($hasTenantCol, fn ($q) => $q->where('tenant_id', $tenantId))
                ->where(function ($w) use ($booking) {
                    if (!empty($booking->guest_phone)) {
                        $w->where('phone', $booking->guest_phone)
                            ->orWhere('name', $booking->guest_name);
                    } else {
                        $w->where('name', $booking->guest_name);
                    }
                })
                ->first();
        }

        return view('erp.hotels.folio', compact(
            'tenant',
            'booking',
            'guestRecord',
            'extraCharges',
            'journalEntries',
            'nights',
            'nightlyRate',
            'roomTotal',
            'extraTotal',
            'totalAmount',
            'paidAmount',
            'remainingBalance'
        ));
    }

    public function storeCharge(Request $request, int $id)
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant->id ?? 1);

        $validated = $request->validate([
            'description' => 'required|string|max:200',
            'amount' => 'required|numeric|min:0.001|max:999999.999',
            'charge_date' => 'nullable|date',
        ]);

        $booking = DB::table('hotel_bookings')
            ->where('tenant_id', $tenantId)
            ->where('id', $id)
            ->first();

        if (!$booking) {
            return redirect()->route('erp.hotels')->with('error', t('المستند غير موجود.'));
        }

        if (in_array($booking->status, ['checked_out', 'cancelled'], true)) {
            return back()->withInput()->with('error', t('لا يمكن إضافة رسوم إضافية لحجز مغادر أو ملغى.'));
        }

        try {
            DB::transaction(function () use ($tenantId, $booking, $validated): void {
                $locked = DB::table('hotel_bookings')
                    ->where('tenant_id', $tenantId)
                    ->where('id', $booking->id)
                    ->lockForUpdate()
                    ->first();

                if (!$locked || in_array($locked->status, ['checked_out', 'cancelled'], true)) {
                    throw new AccountingException(t('لا يمكن إضافة رسوم إضافية لحجز مغادر أو ملغى.'));
                }

                $amountFils = Money::toFils($validated['amount']);
                if ($amountFils <= 0) {
                    throw new AccountingException(t('مبلغ الرسوم الإضافية يجب أن يكون أكبر من صفر.'));
                }

                $amount = Money::fromFils($amountFils);
                $chargeDate = !empty($validated['charge_date']) ? (string) $validated['charge_date'] : date('Y-m-d');
                $description = trim((string) $validated['description']);

                $jeId = app(JournalService::class)->post(
                    $tenantId,
                    $chargeDate,
                    'رسوم إضافية نزيل (' . $locked->booking_no . ') - ' . $description,
                    [
                        [
                            'role' => 'receivable',
                            'debit' => $amount,
                            'description' => 'ذمة نزيل رسوم إضافية — ' . $locked->guest_name . ' — ' . $description,
                        ],
                        [
                            'role' => 'revenue',
                            'credit' => $amount,
                            'description' => 'إيراد خدمات ضيافة إضافية — ' . $description,
                        ],
                    ],
                    [
                        'source_type' => 'hotel_charge',
                        'source_id' => (int) $locked->id,
                        'posting_key' => 'hotel_charge:' . $locked->id . ':' . uniqid('', true),
                    ]
                );

                $newTotal = Money::fromFils(Money::toFils($locked->total_amount ?? 0) + $amountFils);
                DB::table('hotel_bookings')
                    ->where('tenant_id', $tenantId)
                    ->where('id', $locked->id)
                    ->update([
                        'total_amount' => $newTotal,
                        'updated_at' => now(),
                    ]);

                $this->appendExtraCharge($tenantId, (int) $locked->id, [
                    'id' => uniqid('chg_', true),
                    'description' => $description,
                    'amount' => $amount,
                    'date' => $chargeDate,
                    'journal_entry_id' => $jeId,
                    'created_at' => now()->toDateTimeString(),
                ]);

                AuditService::log(
                    'hotel.folio_charge',
                    'hotel_booking',
                    (int) $locked->id,
                    ['total_amount' => Money::round((float) $locked->total_amount)],
                    [
                        'total_amount' => $newTotal,
                        'description' => $description,
                        'amount' => $amount,
                        'journal_entry_id' => $jeId,
                    ],
                    null,
                    $tenantId
                );
            });
        } catch (\Throwable $e) {
            return back()->withInput()->with('error', ErrorSanitizer::message($e, 'hotel.folio.charge'));
        }

        return redirect()->route('erp.hotels.bookings.folio', $id)->with('success', t('تمت إضافة الرسوم الإضافية وترحيل القيد المحاسبي بنجاح!'));
    }

    public function checkout(Request $request, int $id)
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant->id ?? 1);

        $validated = $request->validate([
            'payment_amount' => 'nullable|numeric|min:0',
            'payment_method' => 'nullable|in:cash,bank,card',
            'room_status' => 'nullable|in:cleaning,available',
        ]);

        $booking = DB::table('hotel_bookings')
            ->where('tenant_id', $tenantId)
            ->where('id', $id)
            ->first();

        if (!$booking) {
            return redirect()->route('erp.hotels')->with('error', t('المستند غير موجود.'));
        }

        if ($booking->status === 'checked_out') {
            return redirect()->route('erp.hotels.bookings.folio', $id)->with('error', t('تم تسجيل مغادرة هذا الحجز مسبقاً.'));
        }

        if ($booking->status === 'cancelled') {
            return redirect()->route('erp.hotels')->with('error', t('لا يمكن تسجيل مغادرة لحجز ملغى.'));
        }

        try {
            DB::transaction(function () use ($tenantId, $booking, $validated, $request): void {
                $locked = DB::table('hotel_bookings')
                    ->where('tenant_id', $tenantId)
                    ->where('id', $booking->id)
                    ->lockForUpdate()
                    ->first();

                if (!$locked || $locked->status === 'checked_out') {
                    throw new AccountingException(t('تم تسجيل مغادرة هذا الحجز مسبقاً.'));
                }
                if ($locked->status === 'cancelled') {
                    throw new AccountingException(t('لا يمكن تسجيل مغادرة لحجز ملغى.'));
                }

                $totalFils = Money::toFils($locked->total_amount ?? 0);
                $paidFils = Money::toFils($locked->paid_amount ?? 0);
                $remainingFils = max(0, $totalFils - $paidFils);

                if ($request->filled('payment_amount')) {
                    $requestedFils = max(0, Money::toFils($validated['payment_amount']));
                    $collectFils = min($remainingFils, $requestedFils);
                } else {
                    $collectFils = $remainingFils;
                }

                $collect = Money::fromFils($collectFils);

                if ($collectFils > 0) {
                    $method = (string) ($validated['payment_method'] ?? 'cash');
                    $role = in_array($method, ['bank', 'card'], true) ? 'bank' : 'cash';

                    app(JournalService::class)->post(
                        $tenantId,
                        date('Y-m-d'),
                        'تسوية مغادرة فندقية (' . $locked->booking_no . ') - ' . $locked->guest_name,
                        [
                            [
                                'role' => $role,
                                'debit' => $collect,
                                'description' => 'تحصيل تسوية مغادرة نزيل — ' . $locked->booking_no,
                            ],
                            [
                                'role' => 'receivable',
                                'credit' => $collect,
                                'description' => 'تسوية ذمة نزيل عند المغادرة — ' . $locked->guest_name,
                            ],
                        ],
                        [
                            'source_type' => 'hotel_checkout',
                            'source_id' => (int) $locked->id,
                            'posting_key' => 'hotel_checkout:' . $locked->id,
                        ]
                    );
                }

                $newPaid = Money::fromFils($paidFils + $collectFils);
                DB::table('hotel_bookings')
                    ->where('tenant_id', $tenantId)
                    ->where('id', $locked->id)
                    ->update([
                        'paid_amount' => $newPaid,
                        'status' => 'checked_out',
                        'updated_at' => now(),
                    ]);

                $targetRoomStatus = (string) ($validated['room_status'] ?? 'cleaning');
                DB::table('hotel_rooms')
                    ->where('tenant_id', $tenantId)
                    ->where('id', (int) $locked->room_id)
                    ->update([
                        'status' => $targetRoomStatus,
                        'current_guest' => null,
                        'updated_at' => now(),
                    ]);

                AuditService::log(
                    'hotel.checkout',
                    'hotel_booking',
                    (int) $locked->id,
                    [
                        'status' => $locked->status,
                        'paid_amount' => Money::round((float) ($locked->paid_amount ?? 0)),
                    ],
                    [
                        'status' => 'checked_out',
                        'paid_amount' => $newPaid,
                        'collected' => $collect,
                        'room_status' => $targetRoomStatus,
                    ],
                    null,
                    $tenantId
                );
            });
        } catch (\Throwable $e) {
            return back()->withInput()->with('error', ErrorSanitizer::message($e, 'hotel.folio.checkout'));
        }

        return redirect()->route('erp.hotels.bookings.folio', $id)->with('success', t('تم تسجيل المغادرة وتسوية فاتورة النزيل وتحديث حالة الغرفة بنجاح!'));
    }

    /**
     * Load itemized extra charges from system_preferences (with journal_entries fallback).
     *
     * @return array<int, array<string, mixed>>
     */
    private function loadExtraCharges(int $tenantId, int $bookingId, $journalEntries): array
    {
        $prefKey = "hotel_folio_charges_{$tenantId}_{$bookingId}";
        if (Schema::hasTable('system_preferences')) {
            $hasTenantCol = Schema::hasColumn('system_preferences', 'tenant_id');
            $raw = DB::table('system_preferences')
                ->where('key', $prefKey)
                ->when($hasTenantCol, fn ($q) => $q->where('tenant_id', $tenantId))
                ->value('value');

            if (is_string($raw) && $raw !== '') {
                $decoded = json_decode($raw, true);
                if (is_array($decoded)) {
                    return $decoded;
                }
            }
        }

        $fallback = [];
        foreach ($journalEntries as $je) {
            if ($je->source_type === 'hotel_charge' && $je->status === 'posted') {
                $fallback[] = [
                    'id' => 'je_' . $je->id,
                    'description' => $je->narration,
                    'amount' => Money::round((float) ($je->total_debit ?? 0)),
                    'date' => $je->date,
                    'journal_entry_id' => $je->id,
                ];
            }
        }

        return $fallback;
    }

    private function appendExtraCharge(int $tenantId, int $bookingId, array $item): void
    {
        if (!Schema::hasTable('system_preferences')) {
            return;
        }

        $prefKey = "hotel_folio_charges_{$tenantId}_{$bookingId}";
        $hasTenantCol = Schema::hasColumn('system_preferences', 'tenant_id');

        $existingRaw = DB::table('system_preferences')
            ->where('key', $prefKey)
            ->when($hasTenantCol, fn ($q) => $q->where('tenant_id', $tenantId))
            ->value('value');

        $charges = is_string($existingRaw) ? (json_decode($existingRaw, true) ?: []) : [];
        if (!is_array($charges)) {
            $charges = [];
        }
        $charges[] = $item;

        $match = $hasTenantCol
            ? ['tenant_id' => $tenantId, 'key' => $prefKey]
            : ['key' => $prefKey];

        DB::table('system_preferences')->updateOrInsert($match, [
            'value' => json_encode($charges, JSON_UNESCAPED_UNICODE),
            'updated_at' => now(),
            'created_at' => now(),
        ]);
    }
}

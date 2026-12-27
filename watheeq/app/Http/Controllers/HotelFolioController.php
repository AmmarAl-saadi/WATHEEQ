<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesTenant;
use App\Services\Accounting\AccountingException;
use App\Services\Accounting\AuditService;
use App\Services\Accounting\DocumentNumberService;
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
            ->whereIn('source_type', ['hotel_booking', 'hotel_charge', 'hotel_payment', 'hotel_checkout'])
            ->orderBy('id')
            ->get();

        $extraCharges = $this->loadExtraCharges($tenantId, (int) $booking->id, $journalEntries);

        $extraFils = 0;
        foreach ($extraCharges as $chg) {
            if (!empty($chg['reversed_at'])) {
                continue;
            }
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

        $guestRecord = Schema::hasTable('hotel_guests')
            ? DB::table('hotel_guests')
                ->where('tenant_id', $tenantId)
                ->where(function ($w) use ($booking) {
                    if (!empty($booking->guest_phone)) {
                        $w->where('phone', $booking->guest_phone)
                            ->orWhere('name', $booking->guest_name);
                    } else {
                        $w->where('name', $booking->guest_name);
                    }
                })
                ->first()
            : null;

        $corporateContacts = DB::table('contacts')
            ->where('tenant_id', $tenantId)
            ->whereIn('type', ['customer', 'both'])
            ->orderBy('name')
            ->get();

        $linkedInvoice = DB::table('invoices')
            ->where('tenant_id', $tenantId)
            ->where('source', 'hotel_checkout')
            ->where('custom_data', 'like', '%"hotel_booking_id":' . (int) $booking->id . '%')
            ->orderByDesc('id')
            ->first();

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
            'remainingBalance',
            'corporateContacts',
            'linkedInvoice'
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
                        'posting_key' => "hotel_charge:{$tenantId}:{$locked->id}:" . uniqid('', true),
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

                $actorId = session('active_user_id') ? (int) session('active_user_id') : null;
                DB::table('hotel_folio_charges')->insert([
                    'tenant_id' => $tenantId,
                    'booking_id' => (int) $locked->id,
                    'description' => $description,
                    'amount' => $amount,
                    'charge_date' => $chargeDate,
                    'journal_entry_id' => $jeId,
                    'created_by' => $actorId,
                    'created_at' => now(),
                    'updated_at' => now(),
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

    /** Reverse a relational folio extra charge and post its mirror reversal GL (QA-104). */
    public function reverseCharge(Request $request, int $id)
    {
        $tenantId = (int) ($this->getTenant()?->id ?? 1);
        $validated = $request->validate([
            'reason' => 'nullable|string|max:255',
        ]);
        $reason = trim((string) ($validated['reason'] ?? '')) ?: t('عكس رسم إضافي على كشف النزيل');

        $bookingId = null;
        try {
            DB::transaction(function () use ($tenantId, $id, $reason, &$bookingId): void {
                $charge = DB::table('hotel_folio_charges')
                    ->where('tenant_id', $tenantId)
                    ->where('id', $id)
                    ->lockForUpdate()
                    ->first();

                if (!$charge) {
                    throw new AccountingException(t('الرسم الإضافي غير موجود في هذه المنشأة.'));
                }
                if (!empty($charge->reversed_at)) {
                    throw new AccountingException(t('تم عكس هذا الرسم الإضافي مسبقاً.'));
                }

                $bookingId = (int) $charge->booking_id;
                $booking = DB::table('hotel_bookings')
                    ->where('tenant_id', $tenantId)
                    ->where('id', $bookingId)
                    ->lockForUpdate()
                    ->first();

                if (!$booking) {
                    throw new AccountingException(t('الحجز المرتبط غير موجود.'));
                }
                if (in_array($booking->status, ['checked_out', 'cancelled'], true)) {
                    throw new AccountingException(t('لا يمكن عكس رسوم إضافية بعد مغادرة النزيل وإغلاق الحجز.'));
                }

                $revJeId = null;
                if (!empty($charge->journal_entry_id)) {
                    $revJeId = app(JournalService::class)->reverse(
                        (int) $charge->journal_entry_id,
                        $reason,
                        date('Y-m-d'),
                        true
                    );
                }

                DB::table('hotel_folio_charges')
                    ->where('tenant_id', $tenantId)
                    ->where('id', $id)
                    ->update([
                        'reversed_at' => now(),
                        'reversal_journal_entry_id' => $revJeId,
                        'updated_at' => now(),
                    ]);

                $newTotalFils = max(0, Money::toFils($booking->total_amount ?? 0) - Money::toFils($charge->amount ?? 0));
                DB::table('hotel_bookings')
                    ->where('tenant_id', $tenantId)
                    ->where('id', $bookingId)
                    ->update([
                        'total_amount' => Money::fromFils($newTotalFils),
                        'updated_at' => now(),
                    ]);

                AuditService::log(
                    'hotel.folio_charge.reversed',
                    'hotel_folio_charge',
                    $id,
                    ['amount' => Money::round((float) $charge->amount)],
                    ['reversed' => true, 'reversal_journal_entry_id' => $revJeId],
                    $reason,
                    $tenantId
                );
            });
        } catch (\Throwable $e) {
            return back()->with('error', ErrorSanitizer::message($e, 'hotel.folio.charge_reverse'));
        }

        return redirect()->route('erp.hotels.bookings.folio', $bookingId)->with('success', t('تم عكس الرسم الإضافي وترحيل القيد العكسي بنجاح.'));
    }

    /** Record a partial payment while keeping booking checked_in (QA-064). */
    public function recordPartialPayment(Request $request, int $id)
    {
        $tenantId = (int) ($this->getTenant()?->id ?? 1);
        $validated = $request->validate([
            'payment_amount' => 'required|numeric|min:0.001|max:999999.999',
            'payment_method' => 'nullable|in:cash,bank,card',
            'payment_date' => 'nullable|date',
            'notes' => 'nullable|string|max:255',
        ], [
            'payment_amount.required' => t('مبلغ الدفعة الجزئية مطلوب.'),
            'payment_amount.min' => t('مبلغ الدفعة يجب أن يكون أكبر من صفر.'),
        ]);

        try {
            DB::transaction(function () use ($tenantId, $id, $validated): void {
                $locked = DB::table('hotel_bookings')
                    ->where('tenant_id', $tenantId)
                    ->where('id', $id)
                    ->lockForUpdate()
                    ->first();

                if (!$locked) {
                    throw new AccountingException(t('المستند غير موجود.'));
                }
                if (in_array($locked->status, ['checked_out', 'cancelled'], true)) {
                    throw new AccountingException(t('لا يمكن تسجيل دفعة جزئية لحجز مغادر أو ملغى.'));
                }

                $totalFils = Money::toFils($locked->total_amount ?? 0);
                $paidFils = Money::toFils($locked->paid_amount ?? 0);
                $remainingFils = max(0, $totalFils - $paidFils);
                if ($remainingFils <= 0) {
                    throw new AccountingException(t('تم سداد كامل رصيد هذا الحجز مسبقاً.'));
                }

                $collectFils = min($remainingFils, Money::toFils($validated['payment_amount']));
                if ($collectFils <= 0) {
                    throw new AccountingException(t('مبلغ الدفعة يجب أن يكون أكبر من صفر.'));
                }

                $collect = Money::fromFils($collectFils);
                $method = (string) ($validated['payment_method'] ?? 'cash');
                $role = in_array($method, ['bank', 'card'], true) ? 'bank' : 'cash';
                $payDate = !empty($validated['payment_date']) ? (string) $validated['payment_date'] : date('Y-m-d');
                $noteSuffix = !empty($validated['notes']) ? ' — ' . trim((string) $validated['notes']) : '';

                $jeId = app(JournalService::class)->post(
                    $tenantId,
                    $payDate,
                    'دفعة جزئية نزيل (' . $locked->booking_no . ') - ' . $locked->guest_name . $noteSuffix,
                    [
                        [
                            'role' => $role,
                            'debit' => $collect,
                            'description' => 'تحصيل دفعة جزئية نزيل — ' . $locked->booking_no,
                        ],
                        [
                            'role' => 'receivable',
                            'credit' => $collect,
                            'description' => 'تخفيض ذمة نزيل — ' . $locked->guest_name,
                        ],
                    ],
                    [
                        'source_type' => 'hotel_payment',
                        'source_id' => (int) $locked->id,
                        'posting_key' => "hotel_payment:{$tenantId}:{$locked->id}:" . uniqid('', true),
                    ]
                );

                $newPaid = Money::fromFils($paidFils + $collectFils);
                DB::table('hotel_bookings')
                    ->where('tenant_id', $tenantId)
                    ->where('id', $locked->id)
                    ->update([
                        'paid_amount' => $newPaid,
                        'updated_at' => now(),
                    ]);

                AuditService::log(
                    'hotel.partial_payment',
                    'hotel_booking',
                    (int) $locked->id,
                    ['paid_amount' => Money::fromFils($paidFils)],
                    ['paid_amount' => $newPaid, 'collected' => $collect, 'journal_entry_id' => $jeId],
                    $validated['notes'] ?? null,
                    $tenantId
                );
            });
        } catch (\Throwable $e) {
            return back()->withInput()->with('error', ErrorSanitizer::message($e, 'hotel.folio.partial_payment'));
        }

        return redirect()->route('erp.hotels.bookings.folio', $id)->with('success', t('تم تسجيل الدفعة الجزئية وترحيل القيد المحاسبي مع بقاء النزيل مقيماً!'));
    }

    public function checkout(Request $request, int $id)
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant->id ?? 1);

        $validated = $request->validate([
            'payment_amount' => 'nullable|numeric|min:0',
            'payment_method' => 'nullable|in:cash,bank,card',
            'room_status' => 'nullable|in:cleaning,available',
            'corporate_ar_transfer' => 'nullable|boolean',
            'corporate_contact_id' => 'nullable|integer',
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

        $corporateTransfer = $request->boolean('corporate_ar_transfer');
        $corporateContact = null;
        if ($corporateTransfer && !empty($validated['corporate_contact_id'])) {
            $corporateContact = DB::table('contacts')
                ->where('tenant_id', $tenantId)
                ->where('id', (int) $validated['corporate_contact_id'])
                ->first();
            if (!$corporateContact) {
                return back()->withInput()->with('error', t('حساب الشركة المحدد لتحويل الذمة غير موجود في هذه المنشأة.'));
            }
        }

        try {
            $invoiceNo = null;
            DB::transaction(function () use ($tenant, $tenantId, $booking, $validated, $request, $corporateTransfer, $corporateContact, &$invoiceNo): void {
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

                $remainingAfterFils = max(0, $remainingFils - $collectFils);

                // QA-064: Require full settlement at final checkout unless explicitly transferred to Corporate AR
                if ($remainingAfterFils > 0 && !$corporateTransfer) {
                    throw new AccountingException(t('لا يمكن إغلاق الحجز والمغادرة مع وجود رصيد غير مسدد (:rem). استخدم نموذج "تسجيل دفعة جزئية" أو فعّل خيار تحويل المتبقي لحساب ذمة شركة.', [
                        'rem' => number_format(Money::fromFils($remainingAfterFils), 3),
                    ]));
                }

                $collect = Money::fromFils($collectFils);
                $method = (string) ($validated['payment_method'] ?? 'cash');

                if ($collectFils > 0) {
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
                            'posting_key' => "hotel_checkout:{$tenantId}:{$locked->id}",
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

                // If Corporate AR transfer carries remaining balance onto a corporate contact subledger
                if ($corporateTransfer && $corporateContact && $remainingAfterFils > 0) {
                    DB::table('contacts')
                        ->where('tenant_id', $tenantId)
                        ->where('id', (int) $corporateContact->id)
                        ->increment('balance', Money::fromFils($remainingAfterFils));
                }

                // QA-064: Generate linked ISTD Tax Invoice for the finalized folio
                $grandTotal = Money::fromFils($totalFils);
                if ($totalFils > 0 && Schema::hasTable('invoices')) {
                    $taxRate = (float) ($tenant->tax_rate ?? 16.0);
                    $subtotal = $taxRate > 0 ? Money::round($grandTotal / (1 + ($taxRate / 100))) : $grandTotal;
                    $taxTotal = Money::round($grandTotal - $subtotal);
                    $invoiceNo = app(DocumentNumberService::class)->next($tenantId, 'invoice_sale', date('Y-m-d'));

                    $invMethod = $remainingAfterFils > 0
                        ? 'credit'
                        : ($method === 'bank' ? 'bank_transfer' : $method);

                    $invoiceId = DB::table('invoices')->insertGetId([
                        'tenant_id' => $tenantId,
                        'invoice_no' => $invoiceNo,
                        'type' => 'sale',
                        'contact_id' => $corporateContact ? (int) $corporateContact->id : null,
                        'contact_name' => $corporateContact ? (string) $corporateContact->name : (string) $locked->guest_name,
                        'date' => date('Y-m-d'),
                        'due_date' => date('Y-m-d'),
                        'status' => $remainingAfterFils > 0 ? ($paidFils + $collectFils > 0 ? 'partial' : 'unpaid') : 'paid',
                        'document_status' => 'posted',
                        'payment_method' => $invMethod,
                        'subtotal' => $subtotal,
                        'tax_total' => $taxTotal,
                        'discount_total' => 0.000,
                        'grand_total' => $grandTotal,
                        'is_tax_inclusive' => true,
                        'currency_code' => $tenant->currency ?? 'JOD',
                        'exchange_rate' => 1.0,
                        'source' => 'hotel_checkout',
                        'notes' => t('فاتورة إقامة فندقية — حجز :no — النزيل :guest', [
                            'no' => $locked->booking_no,
                            'guest' => $locked->guest_name,
                        ]),
                        'custom_data' => json_encode([
                            'hotel_booking_id' => (int) $locked->id,
                            'booking_no' => $locked->booking_no,
                            'guest_name' => $locked->guest_name,
                            'corporate_ar_transfer' => $corporateTransfer,
                        ], JSON_UNESCAPED_UNICODE),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);

                    if (Schema::hasTable('invoice_items')) {
                        $roomRow = DB::table('hotel_rooms')->where('tenant_id', $tenantId)->where('id', (int) $locked->room_id)->first();
                        $charges = DB::table('hotel_folio_charges')
                            ->where('tenant_id', $tenantId)
                            ->where('booking_id', (int) $locked->id)
                            ->whereNull('reversed_at')
                            ->get();
                        $extraSumFils = 0;
                        foreach ($charges as $ch) {
                            $extraSumFils += Money::toFils($ch->amount);
                        }
                        $roomStayTotal = Money::fromFils(max(0, $totalFils - $extraSumFils));
                        $nights = max(1, (int) ($locked->nights ?? 1));
                        $roomNet = $taxRate > 0 ? Money::round($roomStayTotal / (1 + ($taxRate / 100))) : $roomStayTotal;
                        $roomTax = Money::round($roomStayTotal - $roomNet);

                        DB::table('invoice_items')->insert([
                            'invoice_id' => $invoiceId,
                            'product_id' => null,
                            'item_name' => t('إقامة فندقية — غرفة') . ' ' . ($roomRow->room_number ?? $locked->room_id),
                            'unit' => t('ليلة'),
                            'quantity' => $nights,
                            'unit_price' => Money::round($roomNet / $nights),
                            'discount' => 0.000,
                            'tax' => $roomTax,
                            'tax_rate' => $taxRate,
                            'total' => $roomStayTotal,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);

                        foreach ($charges as $ch) {
                            $chTotal = Money::round((float) $ch->amount);
                            $chNet = $taxRate > 0 ? Money::round($chTotal / (1 + ($taxRate / 100))) : $chTotal;
                            $chTax = Money::round($chTotal - $chNet);
                            DB::table('invoice_items')->insert([
                                'invoice_id' => $invoiceId,
                                'product_id' => null,
                                'item_name' => $ch->description,
                                'unit' => t('خدمة'),
                                'quantity' => 1,
                                'unit_price' => $chNet,
                                'discount' => 0.000,
                                'tax' => $chTax,
                                'tax_rate' => $taxRate,
                                'total' => $chTotal,
                                'created_at' => now(),
                                'updated_at' => now(),
                            ]);
                        }
                    }
                }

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
                        'corporate_ar_transfer' => $corporateTransfer,
                        'invoice_no' => $invoiceNo,
                    ],
                    null,
                    $tenantId
                );
            });
        } catch (\Throwable $e) {
            return back()->withInput()->with('error', ErrorSanitizer::message($e, 'hotel.folio.checkout'));
        }

        $msg = $invoiceNo
            ? t('تم تسجيل المغادرة وتسوية فاتورة النزيل وإصدار الفاتورة الضريبية (:inv) بنجاح!', ['inv' => $invoiceNo])
            : t('تم تسجيل المغادرة وتسوية فاتورة النزيل وتحديث حالة الغرفة بنجاح!');

        return redirect()->route('erp.hotels.bookings.folio', $id)->with('success', $msg);
    }

    /**
     * Load itemized extra charges from relational hotel_folio_charges table
     * (gracefully merging any legacy system_preferences JSON rows).
     *
     * @return array<int, array<string, mixed>>
     */
    private function loadExtraCharges(int $tenantId, int $bookingId, $journalEntries): array
    {
        $items = [];
        $seenJeIds = [];

        if (Schema::hasTable('hotel_folio_charges')) {
            $rows = DB::table('hotel_folio_charges')
                ->where('tenant_id', $tenantId)
                ->where('booking_id', $bookingId)
                ->orderBy('id')
                ->get();

            foreach ($rows as $row) {
                if (!empty($row->journal_entry_id)) {
                    $seenJeIds[(int) $row->journal_entry_id] = true;
                }
                $items[] = [
                    'id' => (int) $row->id,
                    'is_relational' => true,
                    'description' => (string) $row->description,
                    'amount' => Money::round((float) $row->amount),
                    'date' => (string) ($row->charge_date ?? substr((string) ($row->created_at ?? date('Y-m-d')), 0, 10)),
                    'journal_entry_id' => $row->journal_entry_id ? (int) $row->journal_entry_id : null,
                    'reversed_at' => $row->reversed_at,
                    'reversal_journal_entry_id' => $row->reversal_journal_entry_id ? (int) $row->reversal_journal_entry_id : null,
                ];
            }
        }

        // Legacy system_preferences JSON fallback (read-only for pre-v15.0 bookings)
        $prefKey = "hotel_folio_charges_{$tenantId}_{$bookingId}";
        if (Schema::hasTable('system_preferences')) {
            $raw = DB::table('system_preferences')
                ->where('tenant_id', $tenantId)
                ->where('key', $prefKey)
                ->value('value');

            if (is_string($raw) && $raw !== '') {
                $decoded = json_decode($raw, true);
                if (is_array($decoded)) {
                    foreach ($decoded as $chg) {
                        if (!is_array($chg)) {
                            continue;
                        }
                        $jeId = !empty($chg['journal_entry_id']) ? (int) $chg['journal_entry_id'] : null;
                        if ($jeId && isset($seenJeIds[$jeId])) {
                            continue;
                        }
                        if ($jeId) {
                            $seenJeIds[$jeId] = true;
                        }
                        $items[] = [
                            'id' => $chg['id'] ?? ('legacy_' . count($items)),
                            'is_relational' => false,
                            'description' => (string) ($chg['description'] ?? ''),
                            'amount' => Money::round((float) ($chg['amount'] ?? 0)),
                            'date' => (string) ($chg['date'] ?? date('Y-m-d')),
                            'journal_entry_id' => $jeId,
                            'reversed_at' => null,
                            'reversal_journal_entry_id' => null,
                        ];
                    }
                }
            }
        }

        if ($items === []) {
            foreach ($journalEntries as $je) {
                if ($je->source_type === 'hotel_charge' && $je->status === 'posted' && !isset($seenJeIds[(int) $je->id])) {
                    $items[] = [
                        'id' => 'je_' . $je->id,
                        'is_relational' => false,
                        'description' => (string) $je->narration,
                        'amount' => Money::round((float) ($je->total_debit ?? 0)),
                        'date' => (string) $je->date,
                        'journal_entry_id' => (int) $je->id,
                        'reversed_at' => null,
                        'reversal_journal_entry_id' => null,
                    ];
                }
            }
        }

        return $items;
    }
}

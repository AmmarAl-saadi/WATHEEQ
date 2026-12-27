<?php

namespace App\Http\Controllers\Concerns\Erp;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use App\Services\JoFotaraService;
use App\Services\Accounting\PostingService;
use App\Services\Accounting\JournalService;
use App\Services\Accounting\DocumentNumberService;
use App\Services\Accounting\AccountingException;
use App\Services\Accounting\Money;
use App\Support\ErrorSanitizer;

trait HasHospitalityAndContactsActions
{
    public function contacts()
    {
        $tenant = $this->getTenant();
        $contacts = DB::table('contacts')->where('tenant_id', $tenant->id)->orderBy('id', 'desc')
            ->paginate(config('pagination.per_page'))->withQueryString();
        // Totals are query aggregates so pagination cannot understate the balances.
        $contactTotals = [
            'customer' => (float) DB::table('contacts')->where('tenant_id', $tenant->id)->whereIn('type', ['customer', 'both'])->sum('balance'),
            'supplier' => (float) DB::table('contacts')->where('tenant_id', $tenant->id)->whereIn('type', ['supplier', 'both'])->sum('balance'),
        ];
        return view('erp.contacts', compact('tenant', 'contacts', 'contactTotals'));
    }

    // Store Contact

    public function storeContact(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:150',
            'type' => 'required|in:customer,supplier,both',
            'phone' => 'required|string|max:50',
            'email' => 'nullable|email',
            'tax_id' => 'nullable|string|max:50',
            'credit_limit' => 'nullable|numeric|min:0',
            'balance' => 'nullable|numeric',
            'address' => 'nullable|string|max:200'
        ], [
            'credit_limit.min' => t('حد الائتمان يجب أن لا يقل عن صفر.'),
            'credit_limit.numeric' => t('حد الائتمان يجب أن يكون رقماً.'),
        ]);

        $tenant = $this->getTenant();
        $tenantId = (int) $tenant->id;
        $prefix = $validated['type'] === 'customer' ? 'CUST' : ($validated['type'] === 'supplier' ? 'SUPP' : 'CONT');
        $seqDocType = 'contact_' . $validated['type'];

        DB::transaction(function () use ($tenantId, $validated, $prefix, $seqDocType): void {
            $year = 0; // Lifetime sequential counter per tenant + contact type (QA-045)
            $where = ['tenant_id' => $tenantId, 'doc_type' => $seqDocType, 'year' => $year];
            $existingCount = (int) DB::table('contacts')
                ->where('tenant_id', $tenantId)
                ->where('type', $validated['type'])
                ->count();

            DB::table('document_sequences')->insertOrIgnore($where + [
                'next_number' => $existingCount + 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $seqRow = DB::table('document_sequences')->where($where)->lockForUpdate()->first();
            $nextNum = max((int) ($seqRow->next_number ?? 1), $existingCount + 1);
            do {
                $code = $prefix . '-' . sprintf('%04d', $nextNum);
                $nextNum++;
            } while (DB::table('contacts')->where('tenant_id', $tenantId)->where('code', $code)->exists());

            DB::table('document_sequences')->where($where)->update([
                'next_number' => $nextNum,
                'updated_at' => now(),
            ]);

            DB::table('contacts')->insert([
                'tenant_id' => $tenantId,
                'code' => $code,
                'name' => $validated['name'],
                'type' => $validated['type'],
                'phone' => $validated['phone'],
                'email' => $validated['email'] ?? null,
                'tax_id' => $validated['tax_id'] ?? null,
                'credit_limit' => Money::round((float) ($validated['credit_limit'] ?? 0)),
                'balance' => Money::round((float) ($validated['balance'] ?? 0)),
                'address' => $validated['address'] ?? null,
                'created_at' => now(),
                'updated_at' => now()
            ]);
        });

        return redirect()->route('erp.contacts')->with('success', t('تم تسجيل بطاقة العميل / المورد بنجاح!'));
    }

    // Vouchers & Checks

    public function hotels()
    {
        $tenant = $this->getTenant();
        $sessTenantId = session('active_tenant_id');
        if ($sessTenantId && (!$tenant || (int) $tenant->id !== (int) $sessTenantId)) {
            $tenant = DB::table('tenants')->where('id', (int) $sessTenantId)->first() ?: $tenant;
        }
        $tenantId = (int) ($tenant->id ?? 1);
        $rooms = DB::table('hotel_rooms')->where('tenant_id', $tenantId)->orderBy('room_number')->get();
        $bookings = DB::table('hotel_bookings')
            ->join('hotel_rooms', 'hotel_bookings.room_id', '=', 'hotel_rooms.id')
            ->where('hotel_bookings.tenant_id', $tenantId)
            ->select('hotel_bookings.*', 'hotel_rooms.room_number', 'hotel_rooms.room_type')
            ->orderBy('hotel_bookings.id', 'desc')
            ->get();

        $activeBookingsByRoom = $bookings->where('status', 'checked_in')->keyBy('room_id');
        $guests = Schema::hasTable('hotel_guests')
            ? DB::table('hotel_guests')
                ->where('tenant_id', $tenantId)
                ->orderBy('name')
                ->get()
            : collect();

        $occupiedCount = DB::table('hotel_rooms')->where('tenant_id', $tenantId)->where('status', 'occupied')->count();
        $availableCount = DB::table('hotel_rooms')->where('tenant_id', $tenantId)->where('status', 'available')->count();
        $totalRev = \App\Services\Accounting\Money::round((float) DB::table('hotel_bookings')
            ->where('tenant_id', $tenantId)
            ->where('status', 'checked_in')
            ->sum('total_amount'));
        $totalRevenue = $totalRev;
        $openReceivableBalance = \App\Services\Accounting\Money::round((float) $bookings
            ->where('status', 'checked_in')
            ->sum(fn ($b) => max(0.0, (float) ($b->total_amount ?? 0) - (float) ($b->paid_amount ?? 0))));

        return view('erp.hotels', compact(
            'tenant',
            'rooms',
            'bookings',
            'activeBookingsByRoom',
            'guests',
            'occupiedCount',
            'availableCount',
            'totalRev',
            'totalRevenue',
            'openReceivableBalance'
        ));
    }

    public function storeHotelRoom(Request $request)
    {
        $tenantId = (int) ($this->getTenant()->id ?? 1);
        $validated = $request->validate([
            'room_number' => 'required|string|max:30',
            'room_type' => 'required|string|max:80',
            'floor' => 'nullable|integer|min:0|max:200',
            'nightly_rate' => 'required|numeric|min:0.001',
        ]);

        if (DB::table('hotel_rooms')->where('tenant_id', $tenantId)->where('room_number', trim($validated['room_number']))->exists()) {
            return back()->withInput()->with('error', t('رقم الغرفة مسجل مسبقاً في هذا الفندق.'));
        }

        $floor = (isset($validated['floor']) && $validated['floor'] !== '') ? (int) $validated['floor'] : 1;

        DB::table('hotel_rooms')->insert([
            'tenant_id' => $tenantId,
            'room_number' => trim($validated['room_number']),
            'room_type' => trim($validated['room_type']),
            'floor' => $floor,
            'nightly_rate' => \App\Services\Accounting\Money::round((float) $validated['nightly_rate']),
            'status' => 'available',
            'current_guest' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return redirect()->route('erp.hotels')->with('success', t('تمت إضافة الغرفة الفندقية بنجاح إلى مخطط الغرف!'));
    }

    // Store Hotel Booking

    public function storeBooking(Request $request)
    {
        $tenant = $this->getTenant();
        $sessTenantId = session('active_tenant_id');
        if ($sessTenantId && (!$tenant || (int) $tenant->id !== (int) $sessTenantId)) {
            $tenant = DB::table('tenants')->where('id', (int) $sessTenantId)->first() ?: $tenant;
        }
        $tenantId = (int) ($tenant->id ?? 1);
        $validated = $request->validate([
            'room_id' => 'required|numeric',
            'guest_id' => 'nullable|integer',
            'guest_name' => 'required|string|max:150',
            'national_id' => 'nullable|string|max:50',
            'guest_phone' => 'nullable|string|max:50',
            'phone' => 'nullable|string|max:50',
            'check_in' => 'required|date',
            'check_out' => 'required|date|after_or_equal:check_in',
            'paid_amount' => 'nullable|numeric|min:0',
            'rate' => 'nullable|numeric|min:0',
        ]);

        $room = DB::table('hotel_rooms')->where('tenant_id', $tenantId)->where('id', (int) $validated['room_id'])->first();
        if (!$room) {
            return back()->withInput()->withErrors(['room_id' => t('الغرفة غير موجودة')])->with('error', t('الغرفة غير موجودة في هذا الفندق.'));
        }
        // QA-065: Only rooms with status === 'available' can be booked (never occupied, maintenance, or cleaning)
        if ($room->status !== 'available') {
            $statusMsg = $room->status === 'occupied'
                ? t('هذه الغرفة مشغولة حالياً؛ يرجى اختيار غرفة شاغرة.')
                : t('لا يمكن تسكين نزيل في غرفة تحت الصيانة أو التنظيف؛ يرجى تجهيز الغرفة أولاً أو اختيار غرفة شاغرة.');
            return back()->withInput()->with('error', $statusMsg);
        }

        // QA-065: Enforce zero date-overlap against active bookings on the same room
        $overlapExists = DB::table('hotel_bookings')
            ->where('tenant_id', $tenantId)
            ->where('room_id', (int) $room->id)
            ->whereIn('status', ['checked_in', 'confirmed'])
            ->where('check_in', '<', $validated['check_out'])
            ->where('check_out', '>', $validated['check_in'])
            ->exists();
        if ($overlapExists) {
            return back()->withInput()->with('error', t('يوجد حجز نشط متداخل في نفس التواريخ لهذه الغرفة؛ يرجى اختيار تواريخ أو غرفة أخرى.'));
        }

        $guestId = !empty($validated['guest_id']) ? (int) $validated['guest_id'] : null;
        $guestName = trim((string) $validated['guest_name']);
        $guestPhone = trim((string) ($validated['guest_phone'] ?? $validated['phone'] ?? ''));
        $nationalId = trim((string) ($validated['national_id'] ?? ''));

        if (Schema::hasTable('hotel_guests')) {
            $blacklistedGuest = null;

            if ($guestId) {
                $blacklistedGuest = DB::table('hotel_guests')
                    ->where('tenant_id', $tenantId)
                    ->where('id', $guestId)
                    ->where('is_blacklisted', 1)
                    ->first();
            }

            if (!$blacklistedGuest && ($nationalId !== '' || $guestPhone !== '' || $guestName !== '')) {
                $blacklistedGuest = DB::table('hotel_guests')
                    ->where('tenant_id', $tenantId)
                    ->where('is_blacklisted', 1)
                    ->where(function ($w) use ($nationalId, $guestPhone, $guestName) {
                        $started = false;
                        if ($nationalId !== '') {
                            $w->where('national_id', $nationalId);
                            $started = true;
                        }
                        if ($guestPhone !== '') {
                            $started ? $w->orWhere('phone', $guestPhone) : $w->where('phone', $guestPhone);
                            $started = true;
                        }
                        if ($guestName !== '') {
                            $started ? $w->orWhere('name', $guestName) : $w->where('name', $guestName);
                        }
                    })
                    ->first();
            }

            if ($blacklistedGuest) {
                $blacklistMsg = t('عذراً، هذا النزيل مدرج في القائمة السوداء (Blacklist) ولا يمكن تسكينه.');
                return back()->withInput()->withErrors(['guest_name' => $blacklistMsg])->with('error', $blacklistMsg);
            }
        }

        $cin = new \DateTime($validated['check_in']);
        $cout = new \DateTime($validated['check_out']);
        $diff = $cin->diff($cout);
        $nights = max(1, (int) $diff->days);
        $nightlyRate = (isset($validated['rate']) && (float) $validated['rate'] > 0)
            ? (float) $validated['rate']
            : (float) $room->nightly_rate;
        $totalAmount = Money::round($nights * $nightlyRate);
        $paid = Money::round(min($totalAmount, (float) ($validated['paid_amount'] ?? 0)));
        $unpaid = Money::round(max(0.0, $totalAmount - $paid));
        $storedPhone = $guestPhone !== '' ? $guestPhone : null;

        // QA-065: Wrap booking insert, room status update, and GL posting atomically; never swallow AccountingException!
        try {
            DB::transaction(function () use (
                $tenantId, $room, $guestName, $storedPhone, $validated,
                $nights, $totalAmount, $paid, $unpaid
            ): void {
                $lockedRoom = DB::table('hotel_rooms')
                    ->where('tenant_id', $tenantId)
                    ->where('id', (int) $room->id)
                    ->lockForUpdate()
                    ->first();

                if (!$lockedRoom || $lockedRoom->status !== 'available') {
                    throw new AccountingException(t('الغرفة لم تعد شاغرة حالياً؛ يرجى اختيار غرفة أخرى.'));
                }

                $overlapInsideTx = DB::table('hotel_bookings')
                    ->where('tenant_id', $tenantId)
                    ->where('room_id', (int) $room->id)
                    ->whereIn('status', ['checked_in', 'confirmed'])
                    ->where('check_in', '<', $validated['check_out'])
                    ->where('check_out', '>', $validated['check_in'])
                    ->exists();
                if ($overlapInsideTx) {
                    throw new AccountingException(t('يوجد حجز نشط متداخل في نفس التواريخ لهذه الغرفة.'));
                }

                $seqCount = DB::table('hotel_bookings')->where('tenant_id', $tenantId)->count() + 1;
                $bookingNo = 'HTL-' . date('Ymd') . '-' . sprintf('%03d', $seqCount);
                while (DB::table('hotel_bookings')->where('tenant_id', $tenantId)->where('booking_no', $bookingNo)->exists()) {
                    $seqCount++;
                    $bookingNo = 'HTL-' . date('Ymd') . '-' . sprintf('%03d', $seqCount);
                }

                $bookingId = DB::table('hotel_bookings')->insertGetId([
                    'tenant_id' => $tenantId,
                    'room_id' => (int) $room->id,
                    'booking_no' => $bookingNo,
                    'guest_name' => $guestName,
                    'guest_phone' => $storedPhone,
                    'check_in' => $validated['check_in'],
                    'check_out' => $validated['check_out'],
                    'nights' => $nights,
                    'total_amount' => $totalAmount,
                    'paid_amount' => $paid,
                    'status' => 'checked_in',
                    'created_at' => now(),
                    'updated_at' => now()
                ]);

                DB::table('hotel_rooms')
                    ->where('tenant_id', $tenantId)
                    ->where('id', (int) $room->id)
                    ->update([
                        'status' => 'occupied',
                        'current_guest' => $guestName,
                        'updated_at' => now()
                    ]);

                if ($totalAmount >= 0.001) {
                    $lines = [];
                    if ($paid >= 0.001) {
                        $lines[] = ['role' => 'cash', 'debit' => $paid, 'description' => 'دفعة نقدية حجز فندقي ' . $bookingNo];
                    }
                    if ($unpaid >= 0.001) {
                        $lines[] = ['role' => 'receivable', 'debit' => $unpaid, 'description' => 'ذمة نزيل فندقي ' . $guestName];
                    }
                    $lines[] = ['role' => 'revenue', 'credit' => $totalAmount, 'description' => 'إيراد إقامة فندقية — غرفة ' . $room->room_number];

                    app(JournalService::class)->post(
                        $tenantId,
                        $validated['check_in'],
                        'حجز فندقي (' . $bookingNo . ') - ' . $guestName,
                        $lines,
                        [
                            'source_type' => 'hotel_booking',
                            'source_id' => $bookingId,
                            'posting_key' => "hotel_booking:{$tenantId}:{$bookingId}",
                        ]
                    );
                }
            });
        } catch (AccountingException $e) {
            return back()->withInput()->with('error', ErrorSanitizer::message($e, 'hotel.booking.store'));
        }

        return redirect()->route('erp.hotels')->with('success', t('تم تثبيت حجز الغرفة الفندقية وتسكين النزيل بنجاح!'));
    }

    // Customizer

    public function customizer()
    {
        $tenant = $this->getTenant();
        return view('erp.customizer', compact('tenant'));
    }

    // Update Customizer Settings

    public function updateCustomizer(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'name_en' => 'nullable|string|max:100',
            'tax_number' => 'nullable|string|max:50',
            'commercial_record' => 'nullable|string|max:50',
            'currency' => 'required|string|max:10',
            'tax_rate' => 'required|numeric',
            'phone' => 'nullable|string|max:50',
            'address' => 'nullable|string|max:255',
            'print_format' => 'required|in:A4,Thermal80mm,A5',
            'invoice_notes' => 'nullable|string|max:500'
        ]);

        $tenantId = (int) $this->getTenant()->id;
        DB::table('tenants')->where('id', $tenantId)->update($validated);
        return redirect()->route('erp.customizer')->with('success', t('تم حفظ إعدادات المنشأة وتحديث الهوية بنجاح!'));
    }

    // Live SSE Concurrency Stream

    public function stream()
    {
        $tenantId = (int) $this->getTenant()->id;
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        return response()->stream(function () use ($tenantId) {
            $data = [
                'time' => date('H:i:s'),
                'total_sales' => DB::table('invoices')
                    ->where('tenant_id', $tenantId)
                    ->where('type', 'sale')
                    ->whereNull('reversed_at')
                    ->sum('grand_total')
            ];
            echo "data: " . json_encode($data) . "\n\n";
            ob_flush();
            flush();
        }, 200, [
            'Content-Type' => 'text/event-stream',
            'Cache-Control' => 'no-cache',
            'X-Accel-Buffering' => 'no'
        ]);
    }



    // Currencies Management (العملات وأسعار الصرف)

    public function definitions()
    {
        $tenant = $this->getTenant();
        $tenantId = (int) $tenant->id;
        $accountsCount = DB::table("accounts")->where("tenant_id", $tenantId)->count();
        $productsCount = DB::table("products")->where("tenant_id", $tenantId)->count();
        $contactsCount = DB::table("contacts")->where("tenant_id", $tenantId)->count();
        $costCentersCount = DB::table("cost_centers")->where("tenant_id", $tenantId)->count();
        $fiscalYearsCount = DB::table("fiscal_years")->where("tenant_id", $tenantId)->count();
        $assetsCount = DB::table("fixed_assets")->where("tenant_id", $tenantId)->count();

        return view("erp.definitions", compact(
            "tenant", "accountsCount", "productsCount", "contactsCount",
            "costCentersCount", "fiscalYearsCount", "assetsCount"
        ));
    }

    // 2. Phonebook Directory (دليل الهاتف)

    public function phonebook(Request $request)
    {
        $tenant = $this->getTenant();
        $query = DB::table("phonebook")->where("tenant_id", $this->getTenant()->id);
        if ($request->filled("search")) {
            $s = $request->search;
            $query->where(function($q) use ($s) {
                $q->where("name", "like", "%{$s}%")
                  ->orWhere("phone", "like", "%{$s}%")
                  ->orWhere("company", "like", "%{$s}%");
            });
        }
        $contacts = $query->orderBy("id", "desc")->get();
        return view("erp.phonebook", compact("tenant", "contacts"));
    }


    public function storePhonebook(Request $request)
    {
        $validated = $request->validate([
            "name" => "required|string|max:150",
            "category" => "required|string|max:50",
            "phone" => "required|string|max:50",
            "mobile" => "nullable|string|max:50",
            "company" => "nullable|string|max:150",
            "city" => "nullable|string|max:100",
            "notes" => "nullable|string|max:500"
        ]);

        DB::table("phonebook")->insert(array_merge($validated, [
            "tenant_id" => (int) $this->getTenant()->id,
            "created_at" => now(),
            "updated_at" => now()
        ]));

        return redirect()->route("erp.phonebook")->with("success", t("تم حفظ جهة الاتصال في دليل الهاتف بنجاح!"));
    }

    // 3. Notepad / Daily Tasks (المفكرة)

    public function notepad()
    {
        $tenant = $this->getTenant();
        $notes = DB::table("notepad_notes")->where("tenant_id", $this->getTenant()->id)->orderBy("is_completed")->orderBy("id", "desc")->get();
        $pendingCount = DB::table("notepad_notes")->where("tenant_id", $this->getTenant()->id)->where("is_completed", false)->count();
        $completedCount = DB::table("notepad_notes")->where("tenant_id", $this->getTenant()->id)->where("is_completed", true)->count();

        return view("erp.notepad", compact("tenant", "notes", "pendingCount", "completedCount"));
    }


    public function storeNotepad(Request $request)
    {
        $validated = $request->validate([
            "title" => "required|string|max:200",
            "priority" => "required|in:urgent,high,normal,low",
            "due_date" => "nullable|date",
            "content" => "required|string"
        ]);

        DB::table("notepad_notes")->insert(array_merge($validated, [
            "tenant_id" => (int) $this->getTenant()->id,
            "is_completed" => false,
            "created_at" => now(),
            "updated_at" => now()
        ]));

        return redirect()->route("erp.notepad")->with("success", t("تم تدوين الملاحظة بنجاح في المفكرة المحاسبية!"));
    }


    public function toggleNotepad($id)
    {
        $tenantId = (int) $this->getTenant()->id;
        $note = DB::table("notepad_notes")
            ->where("tenant_id", $tenantId)
            ->where("id", (int) $id)
            ->first();
        if (!$note) {
            return redirect()->route("erp.notepad")->with("error", t("الملاحظة غير موجودة."));
        }
        DB::table("notepad_notes")
            ->where("tenant_id", $tenantId)
            ->where("id", (int) $id)
            ->update([
                "is_completed" => !$note->is_completed,
                "updated_at" => now()
            ]);
        return redirect()->route("erp.notepad")->with("success", t("تم تحديث حالة الملاحظة بنجاح!"));
    }

    // 4. Logistics & Dispatches (الإرساليات والطلبيات)

    public function contactEditor(Request $request)
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant ? $tenant->id : 1);
        $type = in_array($request->get("type", "customer"), ['customer', 'supplier', 'both'], true)
            ? (string) $request->get("type", "customer")
            : 'customer';
        $accounts = DB::table("accounts")->where("tenant_id", $tenantId)->whereIn("type", ["asset", "liability"])->get();
        $prefix = $type === "customer" ? "CUST" : ($type === "supplier" ? "SUPP" : "CONT");
        $seqDocType = 'contact_' . $type;
        $existingCount = (int) DB::table("contacts")->where("tenant_id", $tenantId)->where("type", $type)->count();
        $seqNext = (int) (DB::table('document_sequences')
            ->where('tenant_id', $tenantId)
            ->where('doc_type', $seqDocType)
            ->where('year', 0)
            ->value('next_number') ?? ($existingCount + 1));
        $previewNum = max($seqNext, $existingCount + 1);
        while (DB::table('contacts')->where('tenant_id', $tenantId)->where('code', $prefix . '-' . sprintf('%04d', $previewNum))->exists()) {
            $previewNum++;
        }
        $nextCode = $prefix . '-' . sprintf('%04d', $previewNum);

        return view("erp.contact_editor", compact("tenant", "type", "accounts", "nextCode"));
    }

    // 3. Dedicated Full-Screen Product / Inventory Item Card (بطاقة الصنف والمخزون)

    public function hotelGuests()
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant->id ?? 1);
        $guests = DB::table('hotel_guests')
            ->where('tenant_id', $tenantId)
            ->orderBy('id', 'desc')
            ->get();
        $nextNo = $guests->count() + 1;
        while (DB::table('hotel_guests')
            ->where('tenant_id', $tenantId)
            ->where('guest_no', 'GST-' . sprintf('%05d', $nextNo))
            ->exists()) {
            $nextNo++;
        }

        return view('erp.hotels.guests', compact('tenant', 'guests', 'nextNo'));
    }


    public function storeHotelGuest(Request $request)
    {
        $tenantId = (int) ($this->getTenant()->id ?? 1);
        $validated = $request->validate([
            'guest_no' => [
                'required',
                'string',
                'max:50',
                Rule::unique('hotel_guests', 'guest_no')->where('tenant_id', $tenantId),
            ],
            'name' => 'required|string|max:150',
            'national_id' => 'nullable|string|max:50',
            'birth_date' => 'nullable|date',
            'address' => 'nullable|string|max:200',
            'phone' => 'nullable|string|max:50',
            'notes' => 'nullable|string|max:500'
        ], [
            'guest_no.required' => t('كود النزيل مطلوب.'),
            'guest_no.unique' => t('كود النزيل مسجل مسبقاً في هذا الفندق؛ يرجى استخدام كود مختلف.'),
            'name.required' => t('اسم النزيل مطلوب.'),
        ]);

        DB::table('hotel_guests')->insert(array_merge($validated, [
            'tenant_id' => $tenantId,
            'guest_no' => trim((string) $validated['guest_no']),
            'is_blacklisted' => $request->has('is_blacklisted') ? 1 : 0,
            'created_at' => now(),
            'updated_at' => now()
        ]));

        return redirect()->route('erp.hotels.guests')->with('success', t('تم حفظ بيانات النزيل في سجل النزلاء بنجاح!'));
    }

    public function toggleHotelGuestBlacklist(int $id)
    {
        $tenantId = (int) ($this->getTenant()->id ?? 1);
        $guest = DB::table('hotel_guests')
            ->where('tenant_id', $tenantId)
            ->where('id', $id)
            ->first();
        if (!$guest) {
            return redirect()->route('erp.hotels.guests')->with('error', t('النزيل غير موجود.'));
        }
        DB::table('hotel_guests')
            ->where('tenant_id', $tenantId)
            ->where('id', $guest->id)
            ->update([
                'is_blacklisted' => empty($guest->is_blacklisted) ? 1 : 0,
                'updated_at' => now(),
            ]);

        return redirect()->route('erp.hotels.guests')->with('success', t('تم تحديث حالة القائمة السوداء للنزيل بنجاح.'));
    }

    public function deleteHotelGuest(int $id)
    {
        $tenantId = (int) ($this->getTenant()->id ?? 1);
        DB::table('hotel_guests')
            ->where('tenant_id', $tenantId)
            ->where('id', $id)
            ->delete();

        return redirect()->route('erp.hotels.guests')->with('success', t('تم حذف سجل النزيل بنجاح.'));
    }

    // 8. Tax Exemption Voucher (سند الإعفاءات)

}

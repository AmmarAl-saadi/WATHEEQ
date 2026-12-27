<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Exhaustive Section-by-Section Senior QA Audit of Module #5: HOTELS PMS.
 */
class HotelsModuleFullAuditTest extends TestCase
{
    private string $tempDb;

    protected function setUp(): void
    {
        parent::setUp();
        $src = database_path('database.sqlite');
        $this->tempDb = storage_path('app/hotels_full_audit_' . uniqid() . '.sqlite');
        copy($src, $this->tempDb);
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => $this->tempDb]);
        DB::purge('sqlite');
        DB::reconnect('sqlite');
        $this->withSession(['active_user_id' => 1, 'active_tenant_id' => 1, 'watheeq_locale' => 'ar']);
    }

    protected function tearDown(): void
    {
        DB::disconnect('sqlite');
        @unlink($this->tempDb);
        parent::tearDown();
    }

    public function test_module5_hotels_only_company_complete_lifecycle_and_strict_isolation(): void
    {
        $t1Room = DB::table('hotel_rooms')->where('tenant_id', 1)->first();

        // Provision Tenant #2 subscribed ONLY to ['hotels']
        $t2Id = DB::table('tenants')->insertGetId([
            'name' => 'فندق البتراء الملكي QA',
            'currency' => 'JOD',
            'tax_rate' => 16,
            'approval_status' => 'approved',
            'subscribed_modules' => json_encode(['hotels']),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $t2UserId = DB::table('users')->insertGetId([
            'tenant_id' => $t2Id,
            'name' => 'مدير الاستقبال الفندقي',
            'username' => 'hotelonly_' . time(),
            'email' => 'hotelonly_' . time() . '@example.com',
            'password' => bcrypt('Secret123!'),
            'role' => 'admin',
            'role_name_ar' => 'مدير الفندق',
            'is_active' => 1,
            'is_platform_admin' => 0,
            'approval_status' => 'approved',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        app(\App\Services\Platform\TenantProvisioningService::class)->provisionCleanCompany($t2Id, $t2UserId);

        $this->withSession(['active_user_id' => $t2UserId, 'active_tenant_id' => $t2Id, 'watheeq_locale' => 'ar']);

        // 1. Fresh hotel sees 0.000 revenue (NOT fake 1,250.000!) and 0 rooms; non-Hotels routes return 403!
        $this->get('/hotels')->assertOk()->assertSee('0.000')->assertDontSee('1,250.000');
        $this->get('/hotels/guests')->assertOk()->assertDontSee('GST-00101');
        $this->get('/pos')->assertStatus(403);
        $this->get('/hr')->assertStatus(403);

        // 2. Cross-tenant isolation: Hotel #2 CANNOT book Hotel #1's room!
        if ($t1Room) {
            $t1StatusBefore = $t1Room->status;
            $this->post('/hotels/bookings', [
                'room_id' => $t1Room->id,
                'guest_name' => 'Cross Tenant Intruder',
                'check_in' => date('Y-m-d'),
                'check_out' => date('Y-m-d', strtotime('+2 days')),
                'paid_amount' => 100,
            ])->assertRedirect();
            $this->assertEquals($t1StatusBefore, DB::table('hotel_rooms')->where('id', $t1Room->id)->value('status'));
        }

        // 3. Add a brand-new room to Hotel #2
        $this->post('/hotels/rooms', [
            'room_number' => '501',
            'room_type' => 'جناح ملكي',
            'floor' => '5',
            'nightly_rate' => 120.000,
        ])->assertRedirect(route('erp.hotels'));
        $room = DB::table('hotel_rooms')->where('tenant_id', $t2Id)->where('room_number', '501')->first();
        $this->assertNotNull($room);

        // 4. Book room for 2 nights (240.000 total: 100.000 paid cash + 140.000 receivable) -> posts balanced GL!
        $this->post('/hotels/bookings', [
            'room_id' => $room->id,
            'guest_name' => 'طلال منصور الحديدي',
            'phone' => '0795551122',
            'check_in' => date('Y-m-d'),
            'check_out' => date('Y-m-d', strtotime('+2 days')),
            'paid_amount' => 100.000,
        ])->assertRedirect(route('erp.hotels'))->assertSessionHas('success');

        $this->assertEquals('occupied', DB::table('hotel_rooms')->where('id', $room->id)->value('status'));
        $booking = DB::table('hotel_bookings')->where('tenant_id', $t2Id)->orderByDesc('id')->first();
        $this->assertEquals(240.0, round((float) $booking->total_amount, 3));
        $this->assertEquals(100.0, round((float) $booking->paid_amount, 3));
        $this->assertEquals(1, DB::table('journal_entries')->where('tenant_id', $t2Id)->where('source_type', 'hotel_booking')->count());

        // Double-booking occupied room is BLOCKED!
        $this->post('/hotels/bookings', [
            'room_id' => $room->id,
            'guest_name' => 'نزيل ثانٍ',
            'check_in' => date('Y-m-d'),
            'check_out' => date('Y-m-d', strtotime('+1 day')),
        ])->assertRedirect()->assertSessionHas('error');

        // 5. Housekeeping cycle: QA-065 blocks flipping occupied room with unpaid balance (redirects to folio checkout)
        $this->post("/hotels/rooms/{$room->id}/status", ['status' => 'cleaning'])
            ->assertRedirect(url("/hotels/bookings/{$booking->id}/folio"));
        $this->assertEquals('occupied', DB::table('hotel_rooms')->where('id', $room->id)->value('status'));
        $this->post("/hotels/bookings/{$booking->id}/checkout", [
            'payment_amount' => 140.000,
        ])->assertRedirect(url("/hotels/bookings/{$booking->id}/folio"));
        $this->assertEquals('cleaning', DB::table('hotel_rooms')->where('id', $room->id)->value('status'));
        $this->post("/hotels/rooms/{$room->id}/status", ['status' => 'available'])->assertRedirect(route('erp.hotels'));
        $this->assertEquals('available', DB::table('hotel_rooms')->where('id', $room->id)->value('status'));

        // 6. Guests Registry: Add -> Blacklist Toggle -> Delete
        $this->post('/hotels/guests', [
            'guest_no' => 'GST-PETRA-1',
            'name' => 'طلال منصور الحديدي',
            'national_id' => '9901012345',
            'phone' => '0795551122',
        ])->assertRedirect(route('erp.hotels.guests'));
        $gId = (int) DB::table('hotel_guests')->where('guest_no', 'GST-PETRA-1')->value('id');
        $this->post("/hotels/guests/{$gId}/blacklist")->assertRedirect(route('erp.hotels.guests'));
        $this->assertEquals(1, (int) DB::table('hotel_guests')->where('id', $gId)->value('is_blacklisted'));
        $this->delete("/hotels/guests/{$gId}")->assertRedirect(route('erp.hotels.guests'));
        $this->assertNull(DB::table('hotel_guests')->where('id', $gId)->first());

        // 7. Tenant #2 GL Balanced to 0.000
        $tot = DB::table('journal_entry_lines as jl')
            ->join('journal_entries as je', 'je.id', '=', 'jl.journal_entry_id')
            ->where('je.tenant_id', $t2Id)
            ->selectRaw('ROUND(COALESCE(SUM(jl.debit),0),3) as d, ROUND(COALESCE(SUM(jl.credit),0),3) as c')
            ->first();
        $this->assertEquals((float) $tot->d, (float) $tot->c);
    }
}

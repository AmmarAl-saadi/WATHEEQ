<?php

namespace Tests\Unit;

use App\Services\Accounting\AccountingException;
use App\Services\Inventory\SerialNumberService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SerialNumberServiceTest extends TestCase
{
    private SerialNumberService $serials;

    protected function setUp(): void
    {
        parent::setUp();
        $this->serials = new SerialNumberService();

        Schema::create('serial_numbers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id')->default(1);
            $t->unsignedBigInteger('product_id');
            $t->string('serial_no', 100);
            $t->string('status', 30)->default('available');
            $t->string('reference_type', 50)->nullable();
            $t->unsignedBigInteger('reference_id')->nullable();
            $t->timestamps();
        });
    }

    public function test_it_registers_serials_from_a_newline_or_comma_list_without_duplicates(): void
    {
        $created = $this->serials->register(1, 10, "SN-1\nSN-2, SN-3", 'invoice', 55);

        $this->assertSame(['SN-1', 'SN-2', 'SN-3'], $created);
        $this->assertSame(3, DB::table('serial_numbers')->count());
        $this->assertSame(3, $this->serials->summary(1)['available']);
        $this->assertSame(55, (int) DB::table('serial_numbers')->where('serial_no', 'SN-1')->value('reference_id'));
    }

    public function test_re_registering_the_same_serial_for_the_same_product_is_a_no_op(): void
    {
        $this->serials->register(1, 10, 'SN-1');
        $created = $this->serials->register(1, 10, 'SN-1');

        $this->assertSame([], $created);
        $this->assertSame(1, DB::table('serial_numbers')->count());
    }

    public function test_a_serial_belonging_to_another_product_cannot_be_reused(): void
    {
        $this->serials->register(1, 10, 'SN-1');

        $this->expectException(AccountingException::class);
        $this->serials->register(1, 11, 'SN-1');
    }

    public function test_the_same_serial_can_exist_in_two_tenants(): void
    {
        $this->serials->register(1, 10, 'SN-1');
        $this->serials->register(2, 20, 'SN-1');

        $this->assertSame(2, DB::table('serial_numbers')->count());
    }

    public function test_issue_takes_the_oldest_available_serials_and_marks_them_sold(): void
    {
        $this->serials->register(1, 10, 'SN-1,SN-2,SN-3');

        $issued = $this->serials->issue(1, 10, 2, 'invoice', 999);

        $this->assertSame(['SN-1', 'SN-2'], $issued);
        $this->assertSame('sold', DB::table('serial_numbers')->where('serial_no', 'SN-1')->value('status'));
        $this->assertSame('available', DB::table('serial_numbers')->where('serial_no', 'SN-3')->value('status'));
        $this->assertSame(['SN-1', 'SN-2'], $this->serials->forReference(1, 'invoice', 999));
        $this->assertSame(1, $this->serials->summary(1)['available']);
    }

    public function test_issued_serials_cannot_be_issued_twice(): void
    {
        $this->serials->register(1, 10, 'SN-1');
        $this->serials->issue(1, 10, 1, 'invoice', 1);

        $this->expectException(AccountingException::class);
        $this->serials->issue(1, 10, 1, 'invoice', 2);
    }

    public function test_issue_refuses_a_quantity_that_exceeds_available_stock(): void
    {
        $this->serials->register(1, 10, 'SN-1');

        // Exception text is Arabic in the Arabic interface.
        app()->setLocale('ar');

        try {
            $this->serials->issue(1, 10, 3, 'invoice', 1);
            $this->fail('Issuing more serials than exist must fail.');
        } catch (AccountingException $e) {
            $this->assertStringContainsString('المطلوب 3', $e->getMessage());
            $this->assertStringContainsString('المتاح 1', $e->getMessage());
        }

        $this->assertSame('available', DB::table('serial_numbers')->where('serial_no', 'SN-1')->value('status'));
    }

    public function test_explicitly_scanned_serials_win_over_fifo(): void
    {
        $this->serials->register(1, 10, 'SN-1,SN-2,SN-3');

        $issued = $this->serials->issue(1, 10, 1, 'invoice', 7, ['SN-3']);

        $this->assertSame(['SN-3'], $issued);
        $this->assertSame('available', DB::table('serial_numbers')->where('serial_no', 'SN-1')->value('status'));
    }

    public function test_a_reversal_returns_the_exact_serials_to_stock(): void
    {
        $this->serials->register(1, 10, 'SN-1,SN-2');
        $this->serials->issue(1, 10, 2, 'invoice', 42);

        $released = $this->serials->release(1, 'invoice', 42);

        $this->assertSame(2, $released);
        $this->assertSame(2, $this->serials->summary(1)['available']);
        $this->assertNull(DB::table('serial_numbers')->where('serial_no', 'SN-1')->value('reference_type'));
    }

    public function test_fractional_quantities_cannot_be_issued_from_serial_stock(): void
    {
        $this->serials->register(1, 10, 'SN-1');

        $this->expectException(AccountingException::class);
        $this->serials->issue(1, 10, 1.5, 'invoice', 1);
    }

    public function test_tracked_products_are_scoped_to_the_tenant(): void
    {
        $this->serials->register(2, 10, 'SN-X');

        $this->assertFalse($this->serials->tracked(1, 10));
        $this->assertTrue($this->serials->tracked(2, 10));
    }
}

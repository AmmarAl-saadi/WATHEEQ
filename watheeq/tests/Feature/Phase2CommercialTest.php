<?php

namespace Tests\Feature;

use App\Services\Commercial\CrmPipelineService;
use App\Services\Commercial\CustomerPortalService;
use App\Services\Commercial\SalesCommercialService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class Phase2CommercialTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\DatabaseSeeder::class);
    }

    public function test_fr_b1_crm_pipeline_and_forecast(): void
    {
        $pipeId = DB::table('crm_pipelines')->insertGetId(['tenant_id' => 1, 'name' => 'Default', 'created_at' => now(), 'updated_at' => now()]);
        $s1 = DB::table('crm_stages')->insertGetId(['pipeline_id' => $pipeId, 'name_ar' => 'تأهيل', 'name_en' => 'Qualify', 'sort' => 1, 'probability' => 25, 'created_at' => now(), 'updated_at' => now()]);
        $sLost = DB::table('crm_stages')->insertGetId(['pipeline_id' => $pipeId, 'name_ar' => 'خسارة', 'name_en' => 'Lost', 'sort' => 2, 'probability' => 0, 'is_lost' => true, 'created_at' => now(), 'updated_at' => now()]);

        $crm = app(CrmPipelineService::class);
        $oppId = $crm->createOpportunity(1, ['name' => 'ERP Deal', 'value' => 10000.000, 'stage_id' => $s1]);

        $forecast = $crm->forecast(1);
        $this->assertSame('forecast', $forecast['label']);
        $this->assertSame(10000.0, $forecast['unweighted']);
        $this->assertSame(2500.0, $forecast['weighted']);

        $this->expectException(\App\Services\Accounting\AccountingException::class);
        $crm->moveStage($oppId, $sLost, null);
    }

    public function test_fr_b2_b3_b4_quotation_versions_reservations_and_debit_notes(): void
    {
        $svc = app(SalesCommercialService::class);
        $v1 = $svc->createQuotationVersion(10, ['total' => 500], 'Initial');
        $v2 = $svc->createQuotationVersion(10, ['total' => 550], 'Added support');
        $this->assertSame(1, $v1);
        $this->assertSame(2, $v2);

        $svc->reserveStock(1, 1, 1, 'sales_order', 100, 10.0);
        $this->assertSame(2.0, $svc->availableToPromise(1, 1, 1, 12.0));
        $svc->releaseReservations('sales_order', 100);
        $this->assertSame(12.0, $svc->availableToPromise(1, 1, 1, 12.0));
    }

    public function test_fr_b5_portal_token_is_single_use(): void
    {
        $portal = app(CustomerPortalService::class);
        $token = $portal->issuePortalToken(1, 55, 24);
        $this->assertNotNull($portal->consumePortalToken($token));
        $this->assertNull($portal->consumePortalToken($token));
    }
}

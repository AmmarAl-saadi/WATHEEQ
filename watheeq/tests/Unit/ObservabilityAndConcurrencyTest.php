<?php

namespace Tests\Unit;

use App\Services\Accounting\OptimisticLockService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Tests\TestCase;

class ObservabilityAndConcurrencyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('draft_docs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id')->default(1);
            $t->string('title');
            $t->unsignedInteger('version')->default(1);
            $t->timestamps();
        });
    }

    public function test_stale_draft_write_returns_409_conflict(): void
    {
        $id = DB::table('draft_docs')->insertGetId(['tenant_id' => 1, 'title' => 'Draft 1', 'version' => 1]);

        OptimisticLockService::updateWithVersion('draft_docs', $id, 1, 1, ['title' => 'Draft 2']);
        $this->assertSame(2, (int) DB::table('draft_docs')->where('id', $id)->value('version'));

        $this->expectException(ConflictHttpException::class);
        OptimisticLockService::updateWithVersion('draft_docs', $id, 1, 1, ['title' => 'Stale']);
    }
}

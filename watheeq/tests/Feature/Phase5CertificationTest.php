<?php

namespace Tests\Feature;

use App\Services\Platform\DocumentRegister;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * FR-G1 — the thirteen §8 documents exist.
 * FR-G2 — the posting manual and the recomputable score.
 * P5  — the gate register is read, never assumed.
 */
class Phase5CertificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_fr_g1_the_thirteen_documents_exist(): void
    {
        $register = DocumentRegister::make();

        $this->assertSame([], $register->missing(), 'Missing documents: ' . implode(', ', $register->missing()));
        $this->assertSame(13, count(DocumentRegister::DOCUMENTS));
        $this->artisan('docs:verify')->assertExitCode(0);
    }

    public function test_fr_g2_the_posting_manual_documents_every_automatic_entry(): void
    {
        $manual = (string) file_get_contents(base_path('docs/POSTING-MANUAL.md'));

        foreach (['FR-A1', 'FR-A2', 'FR-A3', 'FR-A4', 'FR-A5', 'FR-A6'] as $requirement) {
            $this->assertStringContainsString($requirement, $manual, "Posting manual omits {$requirement}.");
        }

        $this->assertStringContainsString('JournalService::post()', $manual);
    }

    public function test_fr_g2_every_requirement_is_traceable_to_a_test(): void
    {
        $trace = DocumentRegister::make()->traceability();

        $this->assertSame($trace['total'], $trace['verified'], 'Unverified: ' . implode(', ', array_keys(array_filter(
            $trace['rows'], fn ($status) => $status !== 'Verified'
        ))));

        foreach (['FR-A1', 'FR-D1', 'FR-E1', 'FR-G2'] as $id) {
            $this->assertArrayHasKey($id, $trace['rows']);
        }
    }

    public function test_p5_the_register_lists_ten_unsigned_gates_and_withholds_their_points(): void
    {
        $register = DocumentRegister::make();

        $this->assertCount(10, DocumentRegister::GATES);
        $this->assertSame(0, $register->signedGates(), 'A gate cannot be signed by the software.');
        $this->assertSame(0.0, $register->score()['gate_points']);
    }

    public function test_p5_the_score_is_recomputable_and_never_reaches_100_unsigned(): void
    {
        $score = DocumentRegister::make()->score();

        $this->assertLessThan(100, $score['score']);
        $this->assertSame(0.0, $score['gate_points']);
        $this->assertSame(13, $score['documents']);
    }

    public function test_p5_the_score_command_prints_its_arithmetic(): void
    {
        $this->artisan('conformance:score')
            ->expectsOutputToContain('Code points: 90')
            ->expectsOutputToContain('Gate points: 10')
            ->expectsOutputToContain('withheld')
            ->assertExitCode(0);
    }

    public function test_p5_the_register_marks_every_gate_unsigned(): void
    {
        $readme = (string) file_get_contents(base_path('docs/signoffs/README.md'));

        $this->assertSame(10, substr_count($readme, '| UNSIGNED |'));
        $this->assertStringNotContainsString('| SIGNED |', $readme);
    }
}

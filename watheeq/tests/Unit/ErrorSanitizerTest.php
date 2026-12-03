<?php

namespace Tests\Unit;

use App\Services\Accounting\AccountingException;
use App\Support\ErrorSanitizer;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Tests\TestCase;

class ErrorSanitizerTest extends TestCase
{
    public function test_accounting_exception_carries_domain_message(): void
    {
        $e = new AccountingException('القيد غير متوازن.');
        $this->assertSame('القيد غير متوازن.', $e->getMessage());
    }

    public function test_domain_exception_message_is_shown_to_the_user(): void
    {
        $this->assertSame(
            'القيد غير متوازن.',
            ErrorSanitizer::message(new AccountingException('القيد غير متوازن.'), 'journal.store')
        );
    }

    public function test_unexpected_exception_message_is_never_leaked(): void
    {
        Log::spy();

        $leak = 'SQLSTATE[42S02]: Base table or view not found: 1146 Table watheeq.users';
        $message = ErrorSanitizer::message(new RuntimeException($leak), 'invoice.store');

        $this->assertStringNotContainsString('SQLSTATE', $message);
        $this->assertStringNotContainsString('watheeq.users', $message);
        $this->assertSame(__('messages.unexpected_error'), $message);
    }

    public function test_unexpected_exception_is_logged_with_the_correlation_id(): void
    {
        Log::spy();

        ErrorSanitizer::message(new RuntimeException('boom'), 'invoice.store');

        Log::shouldHaveReceived('error')->once()->withArgs(function (string $channel, array $context) {
            return $channel === 'watheeq.controller_error'
                && $context['context'] === 'invoice.store'
                && !empty($context['correlation_id'])
                && $context['message'] === 'boom';
        });
    }

    public function test_expected_failure_can_skip_the_log(): void
    {
        Log::spy();

        ErrorSanitizer::message(new AccountingException('شهر بلا موظفين.'), 'payroll.preview', false);

        Log::shouldNotHaveReceived('error');
    }

    public function test_no_controller_reads_a_raw_exception_message(): void
    {
        $offenders = [];

        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator(app_path('Http/Controllers'))
        );
        foreach ($files as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            if (str_contains((string) file_get_contents($file->getPathname()), 'getMessage()')) {
                $offenders[] = $file->getPathname();
            }
        }

        $this->assertSame([], $offenders, 'Controller still renders a raw exception message: ' . implode(', ', $offenders));
    }
}

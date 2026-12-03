<?php

namespace App\Support;

use App\Services\Accounting\AccountingException;
use App\Services\Accounting\AuditService;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * CT-18 — a controller must never echo a raw exception message to the browser.
 *
 * Domain exceptions (AccountingException and its subclasses) carry bilingual
 * messages written for the user and are safe to render. Anything else (a SQL
 * error, a driver failure, an integration trace) is logged with the request's
 * correlation id and replaced by the generic bilingual message, so the operator
 * can find it in the log and the user never sees internals.
 */
class ErrorSanitizer
{
    /**
     * Exceptions whose message is authored for the end user.
     * Subclasses of AccountingException are covered by the instanceof check.
     */
    private const USER_SAFE = [
        AccountingException::class,
        ValidationException::class,
    ];

    /**
     * Return the message that may be shown in the interface.
     *
     * @param string|null $context short log tag, e.g. "invoice.store"
     * @param bool        $report  false for expected/branchy failures (previews)
     */
    public static function message(Throwable $e, ?string $context = null, bool $report = true): string
    {
        if ($report) {
            self::report($e, $context);
        }

        return self::isUserSafe($e)
            ? $e->getMessage()
            : (string) __('messages.unexpected_error');
    }

    public static function isUserSafe(Throwable $e): bool
    {
        foreach (self::USER_SAFE as $class) {
            if ($e instanceof $class) {
                return true;
            }
        }

        return false;
    }

    /** Log the failure with a correlation id so support can trace it end to end. */
    public static function report(Throwable $e, ?string $context = null): void
    {
        Log::error('watheeq.controller_error', [
            'context' => $context,
            'exception' => $e::class,
            'message' => $e->getMessage(),
            'correlation_id' => AuditService::correlationId(),
            'url' => request()?->fullUrl(),
            'user_id' => session('active_user_id'),
            'tenant_id' => session('active_tenant_id'),
        ]);
    }
}

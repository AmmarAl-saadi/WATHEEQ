<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class GzipAndPerformanceMiddleware
{
    /**
     * Explicit text/markup/JSON MIME allowlist safe for gzip encoding (QA-075).
     * Never compress binary downloads (PDF, XLSX, ZIP, images) or streamed responses.
     *
     * @var array<int,string>
     */
    private const COMPRESSIBLE_CONTENT_TYPES = [
        'text/html',
        'application/json',
        'text/plain',
        'text/css',
        'application/javascript',
        'text/javascript',
        'application/xml',
        'text/xml',
        'image/svg+xml',
    ];

    /**
     * Baseline Content-Security-Policy compatible with Watheeq's self-hosted
     * assets, inline Blade scripts/styles, data:/blob: SVG/QR images and iframe
     * print previews (QA-075).
     */
    private const CONTENT_SECURITY_POLICY = "default-src 'self'; script-src 'self' 'unsafe-inline' 'unsafe-eval'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; font-src 'self' data:; frame-src 'self' blob:; connect-src 'self'; object-src 'none'; base-uri 'self'; frame-ancestors 'self'";

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $isStreamOrBinary = $response instanceof BinaryFileResponse || $response instanceof StreamedResponse;

        // 1. Aggressive Static Asset & Browser Caching Headers
        if ($request->is('assets/*') || $request->is('css/*') || $request->is('js/*') || $request->is('fonts/*')) {
            $response->headers->set('Cache-Control', 'public, max-age=31536000, immutable');
            if (!$isStreamOrBinary) {
                $content = $response->getContent();
                if (is_string($content)) {
                    $response->headers->set('ETag', md5($content));
                }
            }
        } else {
            // HTML & Dynamic views: never cache sensitive financial/auth responses
            $response->headers->set('Cache-Control', 'no-store, no-cache, private, must-revalidate');
            $response->headers->set('Pragma', 'no-cache');
        }

        // 2. Safe GZip Compression Activation (strictly text/JSON/CSS/JS/XML/SVG, never binary/streamed)
        $acceptEncoding = (string) $request->header('Accept-Encoding', '');
        if (
            !$isStreamOrBinary
            && str_contains($acceptEncoding, 'gzip')
            && function_exists('gzencode')
            && !$response->headers->has('Content-Encoding')
            && $this->isCompressibleResponse($response)
        ) {
            $content = $response->getContent();
            if (is_string($content) && strlen($content) > 1024) {
                $compressed = gzencode($content, 6);
                if ($compressed !== false) {
                    $response->setContent($compressed);
                    $response->headers->set('Content-Encoding', 'gzip');
                    $response->headers->set('Content-Length', (string) strlen($compressed));
                    $response->headers->set('Vary', 'Accept-Encoding', false);
                }
            }
        }

        // 3. Security Headers (QA-075 + v15.2 Hardening)
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->remove('X-XSS-Protection');
        $response->headers->remove('X-Powered-By');
        if (function_exists('header_remove')) {
            @header_remove('X-Powered-By');
        }
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(self), microphone=(), geolocation=()');
        $response->headers->set('X-Permitted-Cross-Domain-Policies', 'none');

        if (!$response->headers->has('Content-Security-Policy')) {
            $response->headers->set('Content-Security-Policy', self::CONTENT_SECURITY_POLICY);
        }

        // Gate HSTS strictly on HTTPS requests (never emit over plain HTTP)
        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }

    private function isCompressibleResponse(Response $response): bool
    {
        $disposition = strtolower((string) $response->headers->get('Content-Disposition', ''));
        if (str_contains($disposition, 'attachment')) {
            return false;
        }

        $contentType = strtolower((string) $response->headers->get('Content-Type', ''));
        if ($contentType === '') {
            return false;
        }

        $mime = trim(explode(';', $contentType, 2)[0]);

        return in_array($mime, self::COMPRESSIBLE_CONTENT_TYPES, true);
    }
}

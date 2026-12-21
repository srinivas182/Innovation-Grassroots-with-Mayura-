<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * S10.1 Security headers on every web response. The Content Security Policy allows only our own
 * scripts (each page's scripts carry a fresh nonce), our own connections, and the video and meeting
 * services pages embed. Pages cannot be framed by other sites.
 */
class SecurityHeaders
{
    /** Embeds the pages use: pitch videos and mentoring calls. */
    public const FRAMES = ['https://www.youtube-nocookie.com', 'https://player.vimeo.com', 'https://meet.jit.si'];

    public function handle(Request $request, Closure $next): Response
    {
        $nonce = Vite::useCspNonce();
        $response = $next($request);

        $headers = [
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'geolocation=(self), payment=(), usb=(), interest-cohort=()',
            'Cross-Origin-Opener-Policy' => 'same-origin',
        ];
        if (! $this->viteDevServer()) {
            $headers['Content-Security-Policy'] = implode('; ', [
                "default-src 'self'",
                "script-src 'self' 'nonce-{$nonce}'",
                "style-src 'self' 'unsafe-inline'",
                "img-src 'self' data: blob: https:",
                "font-src 'self' data:",
                "connect-src 'self'",
                "media-src 'self' https:",
                'frame-src '.implode(' ', self::FRAMES),
                "frame-ancestors 'none'",
                "base-uri 'self'",
                "object-src 'none'",
            ]);
        }
        if (! config('app.search_indexing')) {
            $headers['X-Robots-Tag'] = 'noindex, nofollow';
        }
        if ($request->isSecure()) {
            $headers['Strict-Transport-Security'] = 'max-age=31536000; includeSubDomains';
        }
        foreach ($headers as $name => $value) {
            if (! $response->headers->has($name)) {
                $response->headers->set($name, $value);
            }
        }

        return $response;
    }

    private function viteDevServer(): bool
    {
        return is_file(public_path('hot'));
    }
}

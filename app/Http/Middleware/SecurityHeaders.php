<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/** The browser rules sent with every answer: what a page may load, and who may frame it. */
class SecurityHeaders
{
    /* The two small scripts written into the website's <head>, allowed by their fingerprints.
       Change either script and its line here must change too (SecurityTest checks this). */
    private const SITE_SCRIPTS = [
        "'sha256-/x7W7R75k8Roq0WaVRQX9blP4OufE5xbAdzklGxsgpw='",
        "'sha256-zTpvsMlFxXowj2LZkh/rD/jF08/oP7f8/UhwzqxqErA='",
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $cms = $request->is('admin', 'admin/*');
        // The sign-in page has one inline script, allowed by a number that is new every time.
        $nonce = $request->is('admin/login') ? Vite::useCspNonce() : null;

        $response = $next($request);
        $headers = $response->headers;

        // An uploaded picture arrives with its own, stricter rule: keep that one.
        if (! $headers->has('Content-Security-Policy')) {
            $headers->set('Content-Security-Policy', $cms ? $this->cmsRules($nonce) : $this->siteRules());
        }
        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('X-Frame-Options', 'DENY');
        $headers->set('Referrer-Policy', $cms ? 'same-origin' : 'strict-origin-when-cross-origin');
        if (app()->isProduction()) {
            $headers->set('Strict-Transport-Security', 'max-age=31536000');
        }
        if ($cms) {
            $headers->set('X-Robots-Tag', 'noindex, nofollow');
            if (! $request->is('admin/img/*', 'admin/assets/*')) {
                $headers->set('Cache-Control', 'private, no-store');
            }
        }

        return $response;
    }

    private function siteRules(): string
    {
        return $this->rules([
            'default-src' => "'self'",
            'script-src' => "'self' ".implode(' ', self::SITE_SCRIPTS),
            'style-src' => "'self' 'unsafe-inline' https://fonts.googleapis.com",
            'font-src' => "'self' https://fonts.gstatic.com",
            'img-src' => "'self' data:",
            'base-uri' => "'self'",
        ]);
    }

    private function cmsRules(?string $nonce): string
    {
        return $this->rules([
            'default-src' => "'self'",
            'script-src' => $nonce ? "'nonce-$nonce'" : "'self'",
            'style-src' => "'self' 'unsafe-inline'",
            'img-src' => "'self' data: blob:",
            'base-uri' => "'none'",
        ]);
    }

    private function rules(array $rules): string
    {
        $rules += ['object-src' => "'none'", 'form-action' => "'self'", 'frame-ancestors' => "'none'"];

        return implode('; ', array_map(fn ($name, $value) => "$name $value", array_keys($rules), $rules));
    }
}

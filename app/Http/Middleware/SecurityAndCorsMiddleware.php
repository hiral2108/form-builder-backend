<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecurityAndCorsMiddleware
{
    private const STOREFRONT_PUBLIC_PATHS = [
        'api/get_forms_data',
        'api/submit_form',
        'api/visitors',
        'api/view_widget',
        'api/click_widget',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $isStorefrontRoute = $request->is(self::STOREFRONT_PUBLIC_PATHS);
        $origin = $request->headers->get('Origin');

        $frontendUrl = rtrim((string) config('app.frontend_url', 'https://forms.idaxon.app'), '/');
        $allowedOrigins = array_filter([$frontendUrl]);

        $corsOrigin = null;
        if ($isStorefrontRoute) {
            $corsOrigin = '*';
        } elseif ($origin && in_array($origin, $allowedOrigins, true)) {
            $corsOrigin = $origin;
        }

        if ($request->isMethod('OPTIONS')) {
            $response = response('', 204);
        } else {
            $response = $next($request);
        }

        if ($corsOrigin !== null) {
            $response->headers->set('Access-Control-Allow-Origin', $corsOrigin);
            $response->headers->set(
                'Access-Control-Allow-Methods',
                $isStorefrontRoute ? 'POST, OPTIONS' : 'GET, POST, PUT, PATCH, DELETE, OPTIONS'
            );
            $response->headers->set('Access-Control-Allow-Headers', 'Content-Type, Authorization, X-Requested-With, Accept');
            $response->headers->set('Access-Control-Max-Age', '86400');
        } else {
            $response->headers->remove('Access-Control-Allow-Origin');
        }

        if (! $isStorefrontRoute) {
            $response->headers->set('Vary', 'Origin');
        }

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
        $response->headers->set('Content-Security-Policy', "default-src 'none'; frame-ancestors 'none'");

        if ($request->isSecure() || app()->environment('production')) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }
}
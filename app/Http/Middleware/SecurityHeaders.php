<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cabeceras de seguridad. CSP con nonce por petición para los scripts (el
 * script en línea de la plantilla y los de Vite lo llevan); los estilos
 * admiten 'unsafe-inline' porque React usa atributos style y el componente
 * de gráficos inyecta un <style>.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $nonce = Vite::useCspNonce();

        /** @var Response $response */
        $response = $next($request);
        $headers = $response->headers;

        $headers->set('X-Content-Type-Options', 'nosniff');
        if (! $headers->has('X-Frame-Options')) {
            $headers->set('X-Frame-Options', 'DENY');
        }
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(), usb=()');
        $headers->set('Cross-Origin-Opener-Policy', 'same-origin');

        if ($request->isSecure() && ($maxAge = (int) config('security.hsts_max_age')) > 0) {
            $headers->set('Strict-Transport-Security', "max-age={$maxAge}; includeSubDomains");
        }

        $mode = (string) config('security.csp');
        // Con `npm run dev` la CSP solo informa: el origen del servidor de Vite
        // (p. ej. http://[::1]:5173) no siempre es expresable en una CSP y
        // bloquearía la sesión de desarrollo.
        if ($mode === 'enforce' && Vite::isRunningHot()) {
            $mode = 'report-only';
        }
        if ($mode !== 'off' && ! $headers->has('Content-Security-Policy')) {
            $headers->set($mode === 'report-only' ? 'Content-Security-Policy-Report-Only' : 'Content-Security-Policy', $this->policy($nonce));
        }

        return $response;
    }

    private function policy(string $nonce): string
    {
        // Servidor de desarrollo de Vite (npm run dev): sus scripts y su websocket.
        $dev = '';
        if (Vite::isRunningHot()) {
            $hot = trim((string) file_get_contents(public_path('hot')));
            $dev = ' '.$hot.' '.preg_replace('#^http#', 'ws', $hot);
        }

        return implode('; ', [
            "default-src 'self'",
            "script-src 'self' 'nonce-{$nonce}'{$dev}",
            "style-src 'self' 'unsafe-inline'{$dev}",
            "img-src 'self' data: blob:",
            "font-src 'self' data:",
            "connect-src 'self'{$dev}",
            "frame-ancestors 'none'",
            "form-action 'self'",
            "base-uri 'self'",
            "object-src 'none'",
        ]);
    }
}

<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolves real client IP behind Nginx + Cloudflare Tunnel (CF-Connecting-IP)
 * while preventing header spoofing from untrusted direct connections.
 */
class ResolveClientIp
{
    /** @var array<int, string> */
    protected array $trustedProxies = [
        '127.0.0.1',
        '::1',
        '10.0.0.0/8',
        '172.16.0.0/12',
        '192.168.0.0/16',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $remoteAddr = (string) $request->server->get('REMOTE_ADDR', '');

        if ($remoteAddr !== '' && IpUtils::checkIp($remoteAddr, $this->trustedProxies)) {
            $cfIp = trim((string) $request->headers->get('CF-Connecting-IP', ''));
            if ($cfIp !== '' && filter_var($cfIp, FILTER_VALIDATE_IP)) {
                $request->headers->set('X-Forwarded-For', $cfIp);
                $request->server->set('HTTP_X_FORWARDED_FOR', $cfIp);
            }

            // Honor Cloudflare HTTPS visitor scheme for secure cookies & HSTS
            $cfVisitor = (string) $request->headers->get('CF-Visitor', '');
            if (str_contains($cfVisitor, '"https"')) {
                $request->headers->set('X-Forwarded-Proto', 'https');
                $request->server->set('HTTP_X_FORWARDED_PROTO', 'https');
            }
        }

        // Enforce Secure flag on session cookies dynamically whenever accessed via HTTPS
        if ($request->isSecure() || strtolower((string) $request->headers->get('X-Forwarded-Proto')) === 'https') {
            config(['session.secure' => true]);
        }

        return $next($request);
    }
}

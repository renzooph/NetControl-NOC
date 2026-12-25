<?php

namespace App\Http\Middleware;

use App\Services\Security\AuditLogger;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequirePermission
{
    public function __construct(protected AuditLogger $auditLogger) {}

    public function handle(Request $request, Closure $next, string $permission): Response
    {
        $user = $request->user();

        if (! $user || ! $user->hasPermission($permission)) {
            $this->auditLogger->log(
                action: 'authorization.denied',
                module: 'security',
                description: "Denied access to route [{$request->path()}] — missing permission [{$permission}].",
                status: 'denied',
                actor: $user
            );

            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Forbidden: insufficient permissions.',
                    'required_permission' => $permission,
                ], 403);
            }

            abort(403, 'You do not have permission to access this resource.');
        }

        return $next($request);
    }
}

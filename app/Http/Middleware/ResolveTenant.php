<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\DefaultTenant;
use App\Support\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolve the single workspace context for the Community Edition.
 *
 * The Community Edition runs as one workspace with one project. Every
 * authenticated user has full access, so there are no roles or memberships to
 * resolve; we simply make the active project available to the request.
 */
class ResolveTenant
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::user();

        if (! $user instanceof User) {
            return $next($request);
        }

        [$organization, $project] = DefaultTenant::ensure();

        app(TenantContext::class)->set($organization, $project);

        view()->share('tenantProject', $project);

        return $next($request);
    }
}

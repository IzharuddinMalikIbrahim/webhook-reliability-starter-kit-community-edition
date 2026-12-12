<?php

namespace App\Http\Middleware;

use App\Enums\Permission;
use App\Support\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePermission
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next, string $permission): Response
    {
        $ability = Permission::tryFrom($permission);

        if ($ability === null) {
            abort(500, "Unknown permission [{$permission}].");
        }

        if (! app(TenantContext::class)->can($ability)) {
            abort(403, 'Your role does not allow this action.');
        }

        return $next($request);
    }
}

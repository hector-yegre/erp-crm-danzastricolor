<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Protege el panel /portal: solo roles externos (student, representative).
 * Inverso de RestrictPanelAccess: el personal es redirigido al panel admin.
 */
class EnsurePortalRole
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && ! collect($user->effectiveRoleNames())->intersect(\App\Suport\Roles::externalRoleValues())->isNotEmpty()) {
            abort(403, 'El portal familiar es para representantes y estudiantes. El personal debe usar el panel administrativo.');
        }

        return $next($request);
    }
}

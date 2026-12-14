<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Protege el panel /tbprofesor: solo los usuarios con rol docente (teacher).
 * El resto del personal sigue usando el panel administrativo /admin.
 */
class EnsureTeacherRole
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && ! in_array('teacher', $user->effectiveRoleNames(), true)) {
            abort(403, 'El panel docente es exclusivo para los docentes de la academia.');
        }

        return $next($request);
    }
}
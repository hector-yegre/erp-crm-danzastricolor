<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Control de acceso por defecto al panel administrativo.
 *
 * Fase 1: solo el personal (staff) puede navegar el panel. Los roles externos
 * (student / representative) pueden autenticarse, pero reciben 403 hasta que
 * se definan las vistas restringidas de su rol (backlog Fase 3).
 */
class RestrictPanelAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && ! $user->isStaff()) {
            if ($user->isTeacher()) {
                abort(403, 'Los docentes deben acceder exclusivamente al panel docente (/tbprofesor).');
            }

            auth()->logout();

            abort(403, 'Tu cuenta no tiene acceso al panel administrativo. Usa el portal familiar (/portal) o comunícate con la academia.');
        }

        return $next($request);
    }
}

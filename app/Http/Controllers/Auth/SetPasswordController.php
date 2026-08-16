<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Auth;

class SetPasswordController extends Controller
{
    public function show(Request $request, User $user)
    {
        // Verifica que la firma del enlace sea válida y no haya expirado
        if (! $request->hasValidSignature()) {
            abort(401, 'El enlace de activación es inválido o ha expirado.');
        }

        return view('auth.set-password', compact('user'));
    }

    public function store(Request $request, User $user)
    {
        if (! $request->hasValidSignature()) {
            abort(401, 'El enlace de activación es inválido o ha expirado.');
        }

        $request->validate([
            'password' => ['required', 'confirmed', 'min:8'],
            'accept_manifest' => ['required', 'accepted'],
        ], [
            'password.required' => 'La contraseña es obligatoria.',
            'password.confirmed' => 'Las contraseñas no coinciden.',
            'password.min' => 'La contraseña debe tener al menos 8 caracteres.',
            'accept_manifest.accepted' => 'Debes aceptar el Manifiesto de Normativa Interna para continuar.',
        ]);

        $user->update([
            'password' => Hash::make($request->password),
            'manifest_accepted_at' => now(),
        ]);

        Auth::login($user);

        return redirect()->route('filament.admin.pages.dashboard')
            ->with('status', '¡Contraseña establecida y manifiesto firmado exitosamente!');
    }
}
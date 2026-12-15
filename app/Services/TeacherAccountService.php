<?php

namespace App\Services;

use App\Models\Teacher;
use App\Models\User;
use App\Notifications\TeacherNotification;
use Illuminate\Support\Str;

class TeacherAccountService
{
    /**
     * Crea (o reutiliza) la cuenta de acceso de rol "teacher" para el docente.
     *
     * - Si el docente aún no tiene correo, devuelve null (no se puede crear).
     * - Si ya existe un usuario con ese correo, lo vincula y garantiza el rol.
     * - Si se crea una cuenta nueva, se notifican las credenciales de acceso.
     */
    public static function ensure(Teacher $teacher, ?string $password = null): ?User
    {
        if (! $teacher->email) {
            return null;
        }

        $user = User::where('email', $teacher->email)->first();

        if ($user) {
            if ((int) $user->teacher_id !== (int) $teacher->id) {
                $user->teacher_id = $teacher->id;
                $user->save();
            }

            if (! in_array('teacher', $user->effectiveRoleNames(), true)) {
                $user->update(['role' => 'teacher']);
            }

            if (! $user->is_active) {
                $user->update(['is_active' => true]);
            }

            return $user;
        }

        $user = User::create([
            'name' => $teacher->full_name,
            'email' => $teacher->email,
            'password' => $password ?: Str::random(16),
            'role' => 'teacher',
            'is_active' => true,
            'teacher_id' => $teacher->id,
        ]);

        try {
            $user->notify(new TeacherNotification('account', $teacher));
        } catch (\Throwable $e) {
            report($e);
        }

        return $user;
    }
}
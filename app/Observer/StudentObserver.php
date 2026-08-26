<?php

namespace App\Observers;

use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class StudentObserver
{
    public function created(Student $student): void
    {
        // 1. Si el estudiante es MENOR DE EDAD y tiene un Representante vinculado
        if (! $student->is_adult && $student->representative_id) {
            
            $representative = $student->representative;

            if ( $representative ) {
                // Si el representante ya tiene usuario, reutiliza su user_id
                if ($representative->user_id) {
                    $student->updateQuietly(['user_id' => $representative->user_id]);
                    return;
                }

                // Si el representante no tiene usuario pero sí correo, lo crea/busca
                if ($representative->email) {
                    $user = User::firstOrCreate(
                        ['email' => $representative->email],
                        [
                            'name' => "{$representative->first_name} {$representative->last_name}",
                            'password' => Hash::make(Str::random(12)),
                        ]
                    );

                    // Vincula el mismo usuario al representante y al estudiante
                    $representative->updateQuietly(['user_id' => $user->id]);
                    $student->updateQuietly(['user_id' => $user->id]);
                    return;
                }
            }
        }

        // 2. Si el estudiante es MAYOR DE EDAD (se le crea/asigna su propio usuario)
        if ($student->is_adult && $student->email) {
            $user = User::firstOrCreate(
                ['email' => $student->email],
                [
                    'name' => $student->full_name,
                    'password' => Hash::make(Str::random(12)),
                ]
            );

            $student->updateQuietly(['user_id' => $user->id]);
        }
    }
}
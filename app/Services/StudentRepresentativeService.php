<?php

namespace App\Services;

use App\Models\Payment;
use App\Models\Representative;
use App\Models\Student;
use App\Models\User;
use App\Notifications\StudentAssignedNotification;
use App\Notifications\StudentRegisteredNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Gestión centralizada de vínculos Estudiante <-> Representantes (N:M),
 * representante principal y autorización granular de acceso a `/portal`.
 */
class StudentRepresentativeService
{
    /**
     * Opciones estándar de parentesco para selectores.
     *
     * @return array<string, string>
     */
    public static function relationshipOptions(): array
    {
        return [
            'Madre' => 'Madre',
            'Padre' => 'Padre',
            'Tutor Legal' => 'Tutor Legal',
            'Abuelo/a' => 'Abuelo/a',
            'Hermano/a' => 'Hermano/a',
            'Tío/a' => 'Tío/a',
            'Otro' => 'Otro',
        ];
    }

    /**
     * Crea o reutiliza un representante y garantiza su cuenta de acceso `/portal`
     * únicamente cuando `$portalAuthorized === true`.
     *
     * @param  array<string, mixed>  $data
     * @return array{representative: Representative, user: ?User, was_new_user: bool, portal_authorized: bool}
     */
    public static function resolveAndLink(
        Student $student,
        array $data,
        bool $isPrimary = false,
        bool $portalAuthorized = false,
    ): array {
        $existingId = (int) ($data['existing_representative_id'] ?? 0);

        if ($existingId > 0) {
            $rep = Representative::findOrFail($existingId);

            // Actualiza campos opcionales de contacto adicional si se completaron en el formulario.
            $updates = [];
            foreach (['phone', 'secondary_phone', 'email', 'address', 'emergency_contact_name', 'emergency_contact_phone', 'occupation'] as $field) {
                if (array_key_exists($field, $data) && filled($data[$field])) {
                    $updates[$field] = $data[$field];
                }
            }
            if ($updates !== []) {
                $rep->update($updates);
            }
        } else {
            $idDoc = trim((string) ($data['id_document'] ?? ''));

            // Si la cédula ya existe en BD (p. ej. el usuario la escribió sin usar el selector),
            // reutiliza el representante en lugar de duplicar.
            $rep = $idDoc !== ''
                ? Representative::where('id_document', $idDoc)->first()
                : null;

            if (! $rep) {
                $rep = Representative::create([
                    'first_name' => trim((string) ($data['first_name'] ?? '')),
                    'last_name' => trim((string) ($data['last_name'] ?? '')),
                    'id_document' => $idDoc,
                    'phone' => trim((string) ($data['phone'] ?? '')),
                    'secondary_phone' => filled($data['secondary_phone'] ?? null) ? trim((string) $data['secondary_phone']) : null,
                    'email' => filled($data['email'] ?? null) ? trim((string) $data['email']) : null,
                    'address' => filled($data['address'] ?? null) ? trim((string) $data['address']) : null,
                    'emergency_contact_name' => filled($data['emergency_contact_name'] ?? null) ? trim((string) $data['emergency_contact_name']) : null,
                    'emergency_contact_phone' => filled($data['emergency_contact_phone'] ?? null) ? trim((string) $data['emergency_contact_phone']) : null,
                    'occupation' => filled($data['occupation'] ?? null) ? trim((string) $data['occupation']) : null,
                    'docs_submitted' => $data['docs_submitted'] ?? $data['docs'] ?? [],
                ]);
            }
        }

        $user = $rep->user;
        $wasNewUser = false;

        if ($portalAuthorized) {
            if (! $user) {
                $email = trim((string) ($rep->email ?? $data['email'] ?? ''));

                if ($email === '') {
                    throw ValidationException::withMessages([
                        'data.representatives' => "El representante {$rep->full_name} tiene acceso al portal autorizado pero no posee correo electrónico.",
                    ]);
                }

                $user = User::firstOrCreate(
                    ['email' => $email],
                    [
                        'name' => $rep->full_name,
                        'password' => Hash::make(Str::password(16)),
                        'role' => 'representative',
                        'is_active' => true,
                    ],
                );

                $wasNewUser = (bool) $user->wasRecentlyCreated;

                if (! $rep->user_id) {
                    $rep->user_id = $user->id;
                    $rep->save();
                }
            }
        }

        // Vincula o actualiza pivote sin duplicar
        $student->representatives()->syncWithoutDetaching([
            $rep->id => [
                'relationship' => filled($data['relationship'] ?? null) ? (string) $data['relationship'] : null,
                'is_primary' => $isPrimary,
                'portal_authorized' => $portalAuthorized,
            ],
        ]);

        // Asegura que los atributos del pivote queden actualizados si ya existía el vínculo
        DB::table('representative_student')
            ->where('student_id', $student->id)
            ->where('representative_id', $rep->id)
            ->update([
                'relationship' => filled($data['relationship'] ?? null) ? (string) $data['relationship'] : null,
                'is_primary' => $isPrimary,
                'portal_authorized' => $portalAuthorized,
                'updated_at' => now(),
            ]);

        if ($isPrimary) {
            self::setPrimary($student, $rep);
        }

        return [
            'representative' => $rep->fresh(),
            'user' => $user,
            'was_new_user' => $wasNewUser,
            'portal_authorized' => $portalAuthorized,
        ];
    }

    /**
     * Marca un representante como el principal del estudiante y sincroniza
     * la columna de compatibilidad `students.representative_id`.
     */
    public static function setPrimary(Student $student, Representative $representative): void
    {
        DB::transaction(function () use ($student, $representative): void {
            DB::table('representative_student')
                ->where('student_id', $student->id)
                ->update(['is_primary' => false, 'updated_at' => now()]);

            DB::table('representative_student')
                ->where('student_id', $student->id)
                ->where('representative_id', $representative->id)
                ->update(['is_primary' => true, 'updated_at' => now()]);

            if ((int) $student->representative_id !== (int) $representative->id) {
                $student->update(['representative_id' => $representative->id]);
            }
        });
    }

    /**
     * Activa o revoca el acceso al portal de un representante para un estudiante.
     * Si se autoriza y el representante aún no tiene cuenta de usuario, la crea
     * y envía bienvenida (o aviso de estudiante asignado si ya tenía cuenta).
     *
     * @return array{user: ?User, created: bool, mail_failed: bool}
     */
    public static function setPortalAuthorization(
        Student $student,
        Representative $representative,
        bool $authorized,
        ?Payment $welcomePayment = null,
    ): array {
        $user = $representative->user;
        $created = false;
        $mailFailed = false;

        if ($authorized && ! $user) {
            $email = trim((string) ($representative->email ?? ''));
            if ($email === '') {
                throw ValidationException::withMessages([
                    'email' => "Agrega primero un correo electrónico a {$representative->full_name} para poder autorizarle acceso al portal.",
                ]);
            }

            $user = User::firstOrCreate(
                ['email' => $email],
                [
                    'name' => $representative->full_name,
                    'password' => Hash::make(Str::password(16)),
                    'role' => 'representative',
                    'is_active' => true,
                ],
            );

            $created = (bool) $user->wasRecentlyCreated;
            $representative->update(['user_id' => $user->id]);
        }

        DB::table('representative_student')
            ->where('student_id', $student->id)
            ->where('representative_id', $representative->id)
            ->update([
                'portal_authorized' => $authorized,
                'updated_at' => now(),
            ]);

        if ($authorized && $user) {
            try {
                if ($created) {
                    $payment = $welcomePayment
                        ?? $student->payments()->where('status', 'approved')->latest('id')->first();

                    if ($payment) {
                        $user->notify(new StudentRegisteredNotification($student, $payment));
                    } else {
                        $user->notify(new StudentAssignedNotification($student));
                    }
                } else {
                    $user->notify(new StudentAssignedNotification($student));
                }
            } catch (\Throwable $e) {
                $mailFailed = true;
                report($e);
            }
        }

        return [
            'user' => $user,
            'created' => $created,
            'mail_failed' => $mailFailed,
        ];
    }
}

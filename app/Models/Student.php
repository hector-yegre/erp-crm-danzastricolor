<?php

namespace App\Models;

use App\Notifications\StudentClassNotification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Student extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'user_id',
        'teacher_id',
        'representative_id',
        'first_name',
        'last_name',
        'id_document',
        'email',
        'phone',
        'gender',
        'birth_date',
        'payment_due_day',
        'monthly_amount',
        'status',
        'is_adult',
        'is_studying',
        'school_level',
        'institution_name',
        'institution_address',
        'occupation',
        'work_address',
        'career',
        'registration_date',
        'docs_submitted',
    ];

    protected $casts = [
        'birth_date' => 'date',
        'registration_date' => 'date',
        'is_adult' => 'boolean',
        'is_studying' => 'boolean',
        'docs_submitted' => 'array',
        'monthly_amount' => 'float',
    ];

    public function getFullNameAttribute(): string
    {
        return trim("{$this->first_name} {$this->last_name}");
    }

    /**
     * Mensualidad acordada para este estudiante (USD) o null si usa la
     * mensualidad por defecto de Configuración.
     */
    public function monthlyFeeAmount(): ?float
    {
        return $this->monthly_amount ? (float) $this->monthly_amount : null;
    }

    public function representative(): BelongsTo
    {
        return $this->belongsTo(Representative::class);
    }

    /**
     * Todos los representantes vinculados a este estudiante (N:M).
     */
    public function representatives(): BelongsToMany
    {
        return $this->belongsToMany(Representative::class, 'representative_student', 'student_id', 'representative_id')
            ->withPivot(['id', 'relationship', 'is_primary', 'portal_authorized'])
            ->withTimestamps();
    }

    /**
     * Solo los representantes con acceso autorizado al portal (/portal).
     */
    public function authorizedRepresentatives(): BelongsToMany
    {
        return $this->representatives()->wherePivot('portal_authorized', true);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class, 'teacher_id');
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(CourseClassStudent::class, 'student_id');
    }

    public function fees(): HasMany
    {
        return $this->hasMany(StudentFee::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function courseClasses(): BelongsToMany
    {
        return $this->belongsToMany(CourseClass::class, 'course_class_students', 'student_id', 'course_class_id')
            ->withPivot([
                'id',
                'academic_level',
                'user_id',
                'payment_id',
                'status',
                'is_active',
                'exonerated',
                'exoneration_reason',
                'enrolled_at',
                'finished_at',
            ])
            ->withTimestamps();
    }

    // Historial completo de niveles académicos (Tabla pivote academic_student)
    public function academicLevels(): BelongsToMany
    {
        return $this->belongsToMany(AcademicLevel::class, 'academic_student')
            ->using(\App\Models\Pivots\AcademicStudentPivot::class)
            ->withPivot(['id', 'user_id', 'status', 'started_at', 'finished_at'])
            ->withTimestamps();
    }

    // Nivel académico activo actualmente (útil para autocompletar en las clases)
    public function currentAcademicLevel(): BelongsToMany
    {
        return $this->belongsToMany(AcademicLevel::class, 'academic_student')
            ->using(\App\Models\Pivots\AcademicStudentPivot::class)
            ->wherePivot('status', 'active')
            ->withPivot(['id', 'user_id', 'status', 'started_at', 'finished_at'])
            ->latest('academic_student.created_at');
    }
    public function getNotificationEmail(): ?string
    {
        return $this->is_adult 
            ? $this->email 
            : $this->representative?->email;
    }

    /**
     * Todas las cuentas del portal que deben recibir notificaciones de este estudiante.
     * - Mayor de edad: su propia cuenta.
     * - Menor de edad: todas las cuentas de representantes con `portal_authorized = true`
     *   (con fallback a `representative->user` para compatibilidad).
     *
     * @return \Illuminate\Support\Collection<int, User>
     */
    public function notificationUsers(): \Illuminate\Support\Collection
    {
        if ($this->is_adult) {
            return collect([$this->user])->filter()->unique('id')->values();
        }

        $users = $this->authorizedRepresentatives()
            ->with('user')
            ->get()
            ->sortByDesc(fn (Representative $r): int => (int) ($r->pivot->is_primary ?? 0))
            ->pluck('user')
            ->filter();

        if ($users->isEmpty()) {
            $fallback = $this->user ?? $this->representative?->user;
            if ($fallback) {
                $users = collect([$fallback]);
            }
        }

        return $users->unique('id')->values();
    }

    /**
     * Cuenta principal del portal que recibe notificaciones de este estudiante.
     */
    public function notificationUser(): ?User
    {
        return $this->notificationUsers()->first();
    }

    /**
     * Envía una notificación a todos los destinatarios autorizados de este
     * estudiante (correo + campana). Si no hay cuentas asociadas, intenta
     * correo directo al email disponible; nunca bloquea la operación.
     *
     * @param  array<string, mixed>  $data
     */
    public function notifyUser(string $type, array $data = []): void
    {
        $notification = new StudentClassNotification($type, $this, $data);
        $recipients = $this->notificationUsers()->filter(fn (User $u): bool => filled($u->email));

        if ($recipients->isNotEmpty()) {
            foreach ($recipients as $recipient) {
                try {
                    $recipient->notify($notification);
                } catch (\Throwable $e) {
                    report($e);
                }
            }

            return;
        }

        // Sin cuenta: correo directo al email del destino si existe.
        $email = $this->getNotificationEmail();

        if (! $email) {
            return;
        }

        try {
            \Illuminate\Support\Facades\Notification::route('mail', $email)->notify($notification);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /**
     * Indica si el estudiante tiene al menos una inscripción vigente en una clase
     * marcada como beca/exoneración (sin cargo de mensualidad).
     */
    public function hasActiveExoneratedEnrollment(): bool
    {
        return $this->courseClasses()
            ->wherePivot('is_active', true)
            ->wherePivot('exonerated', true)
            ->exists();
    }
    /**
     * Alias de compatibilidad hacia courseClasses().
     */
    public function classes(): BelongsToMany
    {
        return $this->courseClasses();
    }
}
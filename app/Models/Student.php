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
        'registration_date',
        'docs_submitted',
    ];

    protected $casts = [
        'birth_date' => 'date',
        'registration_date' => 'date',
        'is_adult' => 'boolean',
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
     * Cuenta del portal que recibe las notificaciones de este estudiante.
     * Regla única de destino: si el estudiante es mayor de edad es su propio
     * representante (usa su propia cuenta); si es menor, la del representante.
     * Preferencia: estudiante > representante, para no perder un aviso si una de
     * las fichas carece de cuenta (ej: adultos antiguos sin usuario creado).
     */
    public function notificationUser(): ?User
    {
        return $this->user ?? $this->representative?->user;
    }

    /**
     * Envía una notificación al destinatario de este estudiante (correo + campana).
     * Si no hay cuenta asociada en el portal, intenta el correo directo; si
     * tampoco hay correo, no hace nada (nunca bloquea la operación).
     *
     * @param  array<string, mixed>  $data
     */
    public function notifyUser(string $type, array $data = []): void
    {
        $notification = new StudentClassNotification($type, $this, $data);
        $recipient = $this->notificationUser();

        if ($recipient?->email) {
            try {
                $recipient->notify($notification);

                return;
            } catch (\Throwable $e) {
                report($e);
            }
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
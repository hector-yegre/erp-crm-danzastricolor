<?php

namespace App\Models;

use App\Notifications\TeacherNotification;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Teacher extends Model
{
    use HasFactory;

    protected $table = 'teachers';

    protected $fillable = [
        'first_name',
        'last_name',
        'id_document',
        'birth_date',
        'gender',
        'email',
        'phone',
        'address',
        'bank_name',
        'bank_account_type',
        'bank_account_number',
        'bank_account_holder',
        'bank_holder_document',
        'monthly_amount',
        'is_active',
        'notes',
    ];

    protected $casts = [
        'birth_date' => 'date',
        'monthly_amount' => 'float',
        'is_active' => 'boolean',
    ];

    // Cuenta de acceso del docente (rol teacher, panel /tbprofesor)
    public function user(): HasOne
    {
        return $this->hasOne(User::class, 'teacher_id');
    }

    // Ficha como estudiante (el docente puede participar como alumno en clases)
    public function student(): HasOne
    {
        return $this->hasOne(Student::class, 'teacher_id');
    }

    // Pagos de mensualidad del docente por la academia
    public function teacherPayments(): HasMany
    {
        return $this->hasMany(TeacherPayment::class);
    }

    /**
     * Envía una notificación al docente (correo + campana del panel).
     * Si el docente no tiene cuenta de acceso, no hace nada.
     *
     * @param  array<string, mixed>  $data
     */
    public function notifyUser(string $type, array $data = []): void
    {
        $user = $this->user;

        if (! $user) {
            return;
        }

        try {
            $user->notify(new TeacherNotification($type, $this, $data));
        } catch (\Throwable $e) {
            // Nunca debe bloquear la operación administrativa si el canal de
            // notificación falla (SMTP caído, etc). Se registra y se continúa.
            report($e);
        }
    }

    public function getFullNameAttribute(): string
    {
        return "{$this->first_name} {$this->last_name}";
    }

    /**
     * Todas las asignaciones a clases (activas e históricas).
     */
    public function classes(): BelongsToMany
    {
        return $this->belongsToMany(CourseClass::class, 'course_class_teachers', 'teacher_id', 'course_class_id')
            ->withPivot([
                'role',
                'is_active',
                'assigned_at',
                'finished_at',
            ])
            ->withTimestamps();
    }

    /**
     * Solo las asignaciones de clases vigentes del docente.
     */
    public function activeClasses(): BelongsToMany
    {
        return $this->classes()
            ->wherePivot('is_active', true)
            ->orderBy('assigned_at');
    }
}
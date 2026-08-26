<?php

namespace App\Models;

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
        'representative_id',
        'first_name',
        'last_name',
        'id_document',
        'email',
        'phone',
        'gender',
        'birth_date',
        'payment_due_day',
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
    ];

    public function getFullNameAttribute(): string
    {
        return trim("{$this->first_name} {$this->last_name}");
    }

    public function representative(): BelongsTo
    {
        return $this->belongsTo(Representative::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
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
                'academic_level',
                'user_id',
                'payment_id',
                'status',
                'is_active',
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
            ->withPivot(['user_id', 'status', 'started_at', 'finished_at'])
            ->withTimestamps();
    }

    // Nivel académico activo actualmente (útil para autocompletar en las clases)
    public function currentAcademicLevel(): BelongsToMany
    {
        return $this->belongsToMany(AcademicLevel::class, 'academic_student')
            ->using(\App\Models\Pivots\AcademicStudentPivot::class)
            ->wherePivot('status', 'active')
            ->withPivot(['user_id', 'status', 'started_at', 'finished_at'])
            ->latest('academic_student.created_at');
    }
    public function getNotificationEmail(): ?string
    {
        return $this->is_adult 
            ? $this->email 
            : $this->representative?->email;
    }
}
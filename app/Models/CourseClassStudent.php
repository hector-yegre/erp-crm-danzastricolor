<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Modelo ligero para consultar la tabla pivote course_class_students sin
 * interferir con las relaciones BelongsToMany existentes. Se usa en el portal
 * para asociar un Payment por "costo adicional de clase" con su inscripción.
 */
class CourseClassStudent extends Model
{
    protected $table = 'course_class_students';

    protected $fillable = [
        'course_class_id',
        'student_id',
        'academic_level',
        'user_id',
        'payment_id',
        'status',
        'is_active',
        'exonerated',
        'exoneration_reason',
        'enrolled_at',
        'finished_at',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'exonerated' => 'boolean',
        'enrolled_at' => 'date',
        'finished_at' => 'date',
    ];

    public function courseClass(): BelongsTo
    {
        return $this->belongsTo(CourseClass::class, 'course_class_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class, 'student_id');
    }

    public function academicLevel(): BelongsTo
    {
        return $this->belongsTo(AcademicLevel::class, 'academic_level');
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class, 'payment_id');
    }

    public function registeredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
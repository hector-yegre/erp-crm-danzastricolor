<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
 
class CourseClass extends Model
{
    //
    use HasFactory;
    protected $table = 'course_classes';

    // Define los campos que tienen permitido el uso de asignación masiva
    protected $fillable = [
        'name',
        'type',
        'location',
        'start_date',
        'end_date',
        'schedule', // Si guardas el repeater como JSON
        'description',
        'capacity',
        'is_active',
        'has_extra_cost',
        'extra_cost_amount',
        'extra_cost_label',
    ];

    protected $casts = [
        'schedule' => 'array',
        'is_active' => 'boolean', // <-- Crucial para que convierta 1/0 a true/false correctamente
        'has_extra_cost' => 'boolean',
        'extra_cost_amount' => 'decimal:2',
    ];

    public function enrollments(): HasMany
    {
        return $this->hasMany(CourseClassStudent::class, 'course_class_id');
    }

    public function students(): BelongsToMany
    {
        return $this->belongsToMany(Student::class, 'course_class_students', 'course_class_id', 'student_id')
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

    /**
     * Docentes asignados a la clase (titular/acompañante) con historial.
     * Una clase puede estar representada por hasta 2 docentes.
     */
    public function teachers(): BelongsToMany
    {
        return $this->belongsToMany(Teacher::class, 'course_class_teachers', 'course_class_id', 'teacher_id')
            ->withPivot([
                'role',
                'is_active',
                'assigned_at',
                'finished_at',
            ])
            ->withTimestamps();
    }

    /**
     * Solo los docentes con asignación vigente en la clase.
     */
    public function activeTeachers(): BelongsToMany
    {
        return $this->teachers()
            ->wherePivot('is_active', true)
            ->orderByPivot('assigned_at');
    }
   
}

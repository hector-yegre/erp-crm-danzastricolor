<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
 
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
    ];
   
    protected $guarded = [];
    protected $casts = [
        'schedule' => 'array',
        'is_active' => 'boolean', // <-- Crucial para que convierta 1/0 a true/false correctamente
    ];

    public function students(): BelongsToMany
    {
        return $this->belongsToMany(Student::class, 'course_class_students', 'course_class_id', 'student_id')
            ->withPivot([
                'academic_level', 
                'user_id', 
                'payment_id', 
                'status', 
                'is_active', 
                'enrolled_at', 
                'finished_at'
            ])
            ->withTimestamps();
    }
   
}

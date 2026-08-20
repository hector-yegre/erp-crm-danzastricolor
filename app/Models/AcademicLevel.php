<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany; // <-- AGREGAR ESTA LÍNEA

class AcademicLevel extends Model
{
    protected $fillable = [
        'name',
        'description',
        'is_active',
    ];

    protected $guarded = [];

    public function students(): BelongsToMany
    {
        return $this->belongsToMany(Student::class, 'academic_student')
            ->withPivot(['user_id', 'status', 'started_at', 'finished_at'])
            ->withTimestamps();
    }
}
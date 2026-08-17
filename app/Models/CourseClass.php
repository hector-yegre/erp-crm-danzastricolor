<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
 
class CourseClass extends Model
{
    //
    use HasFactory;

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
    ];

    protected $casts = [
        'schedule' => 'array',
    ];
}

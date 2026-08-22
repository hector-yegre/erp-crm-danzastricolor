<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Se dispara cuando un estudiante es asignado a un nuevo nivel académico
 * (nueva fila 'active' en la pivote academic_student).
 */
class StudentPromoted
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public int $studentId,
        public int $academicLevelId,
    ) {}
}

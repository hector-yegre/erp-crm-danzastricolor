<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany; // <-- AGREGAR ESTA LÍNEA
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Relations\HasMany;
class AcademicLevel extends Model
{
    protected $fillable = [
        'name',
        'description',
        'hierarchy',
        'is_active',
    ];

    protected $casts = [
        'hierarchy' => 'integer',
        'is_active' => 'boolean',
    ];

    public function students(): BelongsToMany
    {
        return $this->belongsToMany(Student::class, 'academic_student')
            ->using(\App\Models\Pivots\AcademicStudentPivot::class)
            ->withPivot(['user_id', 'status', 'started_at', 'finished_at'])
            ->withTimestamps();
    }
    protected static function booted(): void
    {
        static::deleting(function (AcademicLevel $academicLevel) {
            // Verificar si tiene estudiantes vinculados
            if ($academicLevel->students()->exists()) {
                
                // Mostrar notificación en Filament
                Notification::make()
                    ->danger()
                    ->title('No se puede eliminar')
                    ->body('El nivel académico "' . $academicLevel->name . '" tiene estudiantes en su historial y no se puede borrar.')
                    ->persistent()
                    ->send();

                // CANCELA la eliminación en Eloquent automáticamente para TODOS los lugares
                return false; 
            }
        });
    }
}
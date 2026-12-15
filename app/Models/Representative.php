<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Representative extends Model
{
    protected $fillable = [
        'user_id',
        'first_name',
        'last_name',
        'id_document',
        'phone',
        'secondary_phone',
        'email',
        'address',
        'emergency_contact_name',
        'emergency_contact_phone',
        'occupation',
        'docs_submitted',
    ];

    protected $casts = [
        'docs_submitted' => 'array',
    ];

    public function getFullNameAttribute(): string
    {
        return trim("{$this->first_name} {$this->last_name}");
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Todos los estudiantes vinculados a este representante (N:M vía representative_student).
     */
    public function students(): BelongsToMany
    {
        return $this->belongsToMany(Student::class, 'representative_student', 'representative_id', 'student_id')
            ->withPivot(['id', 'relationship', 'is_primary', 'portal_authorized'])
            ->withTimestamps();
    }

    /**
     * Solo los estudiantes para los que este representante tiene acceso autorizado en `/portal`.
     */
    public function authorizedStudents(): BelongsToMany
    {
        return $this->students()->wherePivot('portal_authorized', true);
    }

    /**
     * Relación 1:N heredada donde este representante figura como principal (students.representative_id).
     */
    public function primaryStudents(): HasMany
    {
        return $this->hasMany(Student::class, 'representative_id');
    }
}

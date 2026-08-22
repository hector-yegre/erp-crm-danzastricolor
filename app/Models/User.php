<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['name', 'email', 'password', 'role'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;
    use HasRoles;

    /**
     * Se ejecuta automáticamente en eventos del modelo
     */
    protected static function booted(): void
    {
        // Al crear un usuario, le asigna automáticamente el rol de Spatie
        static::saved(function (User $user) {
        if ($user->role && $user->wasChanged('role')) {
            Role::firstOrCreate(['name' => $user->role, 'guard_name' => 'web']);
            $user->syncRoles([$user->role]);
        }
        });
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'name' => 'string',
            'email' => 'string',
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            
        ];
    }

    // --- Relaciones ---

    public function representative(): HasOne
    {
        return $this->hasOne(Representative::class);
    }

    public function manifestoAcceptances(): HasMany
    {
        return $this->hasMany(ManifestoAcceptance::class);
    }

    public function student(): HasOne
    {
        return $this->hasOne(Student::class);
    }

    // --- Métodos Auxiliares ---

    /**
     * Nombres de rol efectivos del usuario combinando Spatie y la columna users.role.
     *
     * @return array<int, string>
     */
    public function effectiveRoleNames(): array
    {
        return $this->roles->pluck('name')
            ->push($this->role)
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Indica si el usuario pertenece al personal con acceso pleno al panel.
     */
    public function isStaff(): bool
    {
        return collect($this->effectiveRoleNames())
            ->intersect(\App\Suport\Roles::staffRoleValues())
            ->isNotEmpty();
    }

    /**
     * Retorna los IDs de los estudiantes accesibles según el rol del usuario
     */
    public function getAccessibleStudentIds(): array
    {
        // Si es personal de la academia, no filtra nada
        if ($this->isStaff()) {
            return [];
        }

        // Si el usuario es un representante, obtiene los IDs de sus alumnos
        if ($this->representative) {
            return $this->representative->students()->pluck('students.id')->toArray();
        }

        // Si el usuario es el propio estudiante
        if ($this->student) {
            return [$this->student->id];
        }

        return [];
    }

    /**
     * Indica si un estudiante pertenece al alcance de esta cuenta (portal).
     */
    public function ownsStudent(int $studentId): bool
    {
        return in_array($studentId, $this->getAccessibleStudentIds(), true);
    }
}

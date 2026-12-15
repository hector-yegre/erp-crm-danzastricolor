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
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;

#[Fillable(['name', 'email', 'password', 'role', 'is_active', 'teacher_id'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;
    use HasRoles;

    /**
     * Determina si el usuario puede acceder a un panel de Filament.
     * Las cuentas desvinculadas (is_active = false) quedan sin acceso.
     */
    public function canAccessPanel(Panel $panel): bool
    {
        return (bool) $this->is_active;
    }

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
            'is_active' => 'boolean',
            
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

    // Docente vinculado a esta cuenta de acceso (panel /tbprofesor)
    public function teacher(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Teacher::class, 'teacher_id');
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
     * Indica si el usuario posee al menos uno de los nombres de rol indicados.
     *
     * @param  array<int, string>  $roles
     */
    public function hasAnyRoleName(array $roles): bool
    {
        return collect($this->effectiveRoleNames())
            ->intersect($roles)
            ->isNotEmpty();
    }

    /**
     * Indica si el usuario pertenece al personal administrativo con acceso a /admin
     * (root, admin, secretary, staff legacy; excluye teacher).
     */
    public function isStaff(): bool
    {
        return $this->hasAnyRoleName(\App\Suport\Roles::adminPanelRoleValues());
    }

    /**
     * Indica si el usuario es administrador o root (acceso a Usuarios,
     * Configuración, Canales de Pago, Nómina Docente y sobre-cupos).
     */
    public function isAdminOrRoot(): bool
    {
        return $this->hasAnyRoleName(\App\Suport\Roles::adminManagementRoleValues());
    }

    /**
     * Indica si el usuario tiene el rol máximo root (borrado definitivo / corrección histórica).
     */
    public function isRoot(): bool
    {
        return $this->hasAnyRoleName([\App\Suport\Roles::ROOT->value]);
    }

    /**
     * Indica si el usuario tiene rol docente (panel /tbprofesor).
     */
    public function isTeacher(): bool
    {
        return $this->hasAnyRoleName([\App\Suport\Roles::TEACHER->value]);
    }

    /**
     * Ruta base del panel correspondiente al rol del usuario.
     */
    public function homePanelUrl(): string
    {
        if ($this->isStaff()) {
            return config('filament.home_url', '/admin');
        }

        if ($this->isTeacher()) {
            return '/tbprofesor';
        }

        return '/portal';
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

        // Si el usuario es un representante, obtiene SOLO los estudiantes donde
        // tiene autorizado el acceso al portal (representative_student.portal_authorized = true).
        // Si aún no tiene filas en el pivote (compatibilidad legada), revisa primaryStudents.
        if ($this->representative) {
            $hasPivotRows = \Illuminate\Support\Facades\DB::table('representative_student')
                ->where('representative_id', $this->representative->id)
                ->exists();

            if ($hasPivotRows) {
                return $this->representative->authorizedStudents()->pluck('students.id')->toArray();
            }

            return $this->representative->primaryStudents()->pluck('students.id')->toArray();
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

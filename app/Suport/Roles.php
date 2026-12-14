<?php

namespace App\Suport;

use Filament\Support\Contracts\HasLabel;

enum Roles: string implements HasLabel
{
    case ROOT = 'root';
    case ADMIN = 'admin';
    case SECRETARY = 'secretary';
    case TEACHER = 'teacher';
    case REPRESENTATIVE = 'representative';
    case STUDENT = 'student';

    // Rol legacy creado por el seeder original
    case LEGACY_STAFF = 'staff';

    /**
     * Roles administrativos con acceso pleno al panel /admin (excluye teacher,
     * cuyo panel dedicado es /tbprofesor).
     *
     * @return array<int, string>
     */
    public static function adminPanelRoleValues(): array
    {
        return [
            self::ROOT->value,
            self::ADMIN->value,
            self::SECRETARY->value,
            self::LEGACY_STAFF->value,
        ];
    }

    /**
     * Roles de dirección con acceso a configuración, usuarios, canales y nómina docente.
     *
     * @return array<int, string>
     */
    public static function adminManagementRoleValues(): array
    {
        return [
            self::ROOT->value,
            self::ADMIN->value,
        ];
    }

    /**
     * Roles con acceso al panel administrativo (alias de adminPanelRoleValues).
     *
     * @return array<int, string>
     */
    public static function staffRoleValues(): array
    {
        return self::adminPanelRoleValues();
    }

    /**
     * Roles externos (clientes de la academia) que usan el panel restringido.
     *
     * @return array<int, string>
     */
    public static function externalRoleValues(): array
    {
        return [
            self::REPRESENTATIVE->value,
            self::STUDENT->value,
        ];
    }

    // obtenemos los valores de los roles en un array
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function getLabel(): ?string
    {
        return match ($this) {
            self::ROOT => 'Root',
            self::ADMIN => 'Administrador',
            self::SECRETARY => 'Secretario',
            self::TEACHER => 'Docente',
            self::REPRESENTATIVE => 'Representante',
            self::STUDENT => 'Estudiante',
            self::LEGACY_STAFF => 'Personal',
        };
    }

    public function isAdmin(): bool
    {
        return $this === self::ADMIN;
    }

    public function isSecretary(): bool
    {
        return $this === self::SECRETARY;
    }

    public function isTeacher(): bool
    {
        return $this === self::TEACHER;
    }

    public function isRepresentative(): bool
    {
        return $this === self::REPRESENTATIVE;
    }

    public function isStudent(): bool
    {
        return $this === self::STUDENT;
    }

    // Un método para verificar si es parte del personal administrativo/gestión (Admin o Secretary)
    public function isStaff(): bool
    {
        return in_array($this, [self::ADMIN, self::SECRETARY]);
    }
}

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
     * Roles con acceso pleno al panel administrativo (personal de la academia).
     *
     * @return array<int, string>
     */
    public static function staffRoleValues(): array
    {
        return [
            self::ROOT->value,
            self::ADMIN->value,
            self::SECRETARY->value,
            self::TEACHER->value,
            self::LEGACY_STAFF->value,
        ];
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

<?php

    namespace App\Support;

    class Roles {


        case ADMIN = 'admin';
        case SECRETARY = 'secretary';
        case TEACHER = 'teacher';
        case REPRESENTATIVE = 'representative';
        case STUDENT = 'student';

        // obtene,os los valores de los roles en un array
        public static function values(): array
        {
            return array_column(self::cases(),'value')
        }

        public static function label(): string
        {
            return match($this){
                self::ADMIN => 'Administrador',
                self::SECRETARY => 'Secretario',
                self::TEACHER => 'Docente',
                self::REPRESENTATIVE => 'Representante',
                self::STUDENT => 'Estudiante',
            }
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

        // Opcional: Un método para verificar si es parte del personal administrativo/gestión (Admin o Secretary)
        public function isStaff(): bool
        {
            return in_array($this, [self::ADMIN, self::SECRETARY]);
        } 
    }


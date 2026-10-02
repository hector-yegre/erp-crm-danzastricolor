<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;

class DatabaseSeeder extends Seeder
{
   public function run(): void
    {
        // 1. Crear Roles de Spatie
        $roles = ['root', 'admin', 'teacher', 'secretary', 'representative', 'student', 'staff'];
        
        foreach ($roles as $roleName) {
            Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
        }

        // 2. Crear Administrador Principal
        $admin = User::firstOrCreate(
            ['email' => 'admin@gmail.com'],
            [
                'name' => 'Administrador',
                'password' => 123456, // Cambia 'password' por tu clave
                'role' => 'admin',
            ]
        );

         $admin = User::firstOrCreate(
            ['email' => 'yexcelina@danzastricolor.com'],
            [
                'name' => 'Yexcelina',
                'password' => 123456, // Cambia 'password' por tu clave
                'role' => 'admin',
            ]
        );

        // Asignar rol en Spatie explícitamente
        $admin->syncRoles(['admin']);
    }
}

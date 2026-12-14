<?php

use App\Filament\Resources\CourseClasses\CourseClassResource;
use App\Filament\Resources\CourseClasses\RelationManagers\TeachersRelationManager;
use App\Models\CourseClass;
use App\Models\Representative;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('todos los formularios y vistas con relaciones muestran submenú de pestañas y Docentes Asignados en clases', function () {
    $admin = User::create([
        'name' => 'Admin Tabs',
        'email' => 'admin_tabs@test.com',
        'password' => 'secret123',
        'role' => 'admin',
        'is_active' => true,
    ]);

    $teacher = Teacher::create([
        'first_name' => 'Elena',
        'last_name' => 'Profe',
        'email' => 'elena_tabs@test.com',
        'is_active' => true,
    ]);

    $class = CourseClass::create([
        'name' => 'Ballet Tabs',
        'type' => 'recurrent',
        'capacity' => 15,
        'is_active' => true,
    ]);

    $rep = Representative::create([
        'first_name' => 'Pedro',
        'last_name' => 'Rep',
        'id_document' => '33445566',
        'phone' => '04141112233',
        'email' => 'pedro_rep@test.com',
    ]);

    $student = Student::create([
        'representative_id' => $rep->id,
        'first_name' => 'Ana',
        'last_name' => 'Tabs',
        'birth_date' => '2012-01-01',
        'payment_due_day' => 10,
        'status' => 'active',
        'is_adult' => false,
    ]);

    expect(CourseClassResource::getRelations())->toContain(TeachersRelationManager::class);

    $this->actingAs($admin);

    // Docentes: Ver y Editar muestran pestañas arriba
    $this->get("/admin/teachers/{$teacher->id}")
        ->assertOk()
        ->assertSee('Información del Docente')
        ->assertSee('Clases del Docente')
        ->assertSee('Pagos del Docente');

    $this->get("/admin/teachers/{$teacher->id}/edit")
        ->assertOk()
        ->assertSee('Información del Docente')
        ->assertSee('Clases del Docente')
        ->assertSee('Pagos del Docente');

    // Formaciones Académicas: Ver y Editar muestran pestañas con Estudiantes + Docentes Asignados
    $this->get("/admin/course-classes/{$class->id}")
        ->assertOk()
        ->assertSee('Información de la Clase')
        ->assertSee('Estudiantes Inscritos')
        ->assertSee('Docentes Asignados');

    $this->get("/admin/course-classes/{$class->id}/edit")
        ->assertOk()
        ->assertSee('Información de la Clase')
        ->assertSee('Estudiantes Inscritos')
        ->assertSee('Docentes Asignados');

    // Estudiantes: Ver y Editar muestran pestañas con Historial Académico + Historial de Clases
    $this->get("/admin/students/{$student->id}")
        ->assertOk()
        ->assertSee('Información Personal')
        ->assertSee('Historial Académico')
        ->assertSee('Historial de Clases');

    $this->get("/admin/students/{$student->id}/edit")
        ->assertOk()
        ->assertSee('Información Personal')
        ->assertSee('Historial Académico')
        ->assertSee('Historial de Clases');

    // Representantes: Editar muestra pestaña Estudiantes vinculados
    $this->get("/admin/representatives/{$rep->id}/edit")
        ->assertOk()
        ->assertSee('Información del Representante')
        ->assertSee('Estudiantes vinculados');
});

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

test('una clase asignada a un docente aparece visible en Clases del Docente, Docentes Asignados y /tbprofesor', function () {
    $admin = User::create([
        'name' => 'Admin',
        'email' => 'admin_tclass@test.com',
        'password' => 'secret123',
        'role' => 'admin',
        'is_active' => true,
    ]);

    $teacher = Teacher::create([
        'first_name' => 'Hector',
        'last_name' => 'Yegre',
        'email' => 'hector_tclass@test.com',
        'is_active' => true,
    ]);

    $teacherUser = User::create([
        'name' => 'Hector Yegre',
        'email' => $teacher->email,
        'password' => 'secret123',
        'role' => 'teacher',
        'is_active' => true,
        'teacher_id' => $teacher->id,
    ]);

    $class = CourseClass::create([
        'name' => 'Salsa Casino',
        'type' => 'recurrent',
        'capacity' => 20,
        'is_active' => true,
    ]);

    $teacher->classes()->attach($class->id, [
        'role' => 'main',
        'is_active' => true,
        'assigned_at' => now()->toDateString(),
        'finished_at' => null,
    ]);

    // 1. En /tbprofesor el widget MyClassesWidget lista la clase asignada (sin wherePivot roto)
    $this->actingAs($teacherUser);
    $this->get('/tbprofesor')->assertOk();
    \Livewire\Livewire::test(\App\Filament\Teachers\Widgets\MyClassesWidget::class)
        ->assertCanSeeTableRecords([$class])
        ->assertSee('Salsa Casino');

    // 2. En Clases del Docente (Teacher -> ClassesRelationManager) se lista la clase vigente
    $this->actingAs($admin);
    \Livewire\Livewire::test(
        \App\Filament\Resources\Teachers\RelationManagers\ClassesRelationManager::class,
        [
            'ownerRecord' => $teacher,
            'pageClass' => \App\Filament\Resources\Teachers\Pages\ViewTeacher::class,
        ],
    )
        ->assertCanSeeTableRecords([$class])
        ->assertSee('Salsa Casino');

    // 3. En Docentes Asignados (CourseClass -> TeachersRelationManager) se lista el docente vigente
    \Livewire\Livewire::test(
        \App\Filament\Resources\CourseClasses\RelationManagers\TeachersRelationManager::class,
        [
            'ownerRecord' => $class,
            'pageClass' => \App\Filament\Resources\CourseClasses\Pages\ViewCourseClass::class,
        ],
    )
        ->assertCanSeeTableRecords([$teacher])
        ->assertSee('Hector Yegre');
});

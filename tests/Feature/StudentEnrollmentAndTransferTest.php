<?php

use App\Enums\EnrollmentStatus;
use App\Enums\PaymentStatus;
use App\Models\AcademicLevel;
use App\Models\CourseClass;
use App\Models\CourseClassStudent;
use App\Models\Payment;
use App\Models\Student;
use App\Models\User;
use App\Services\StudentEnrollmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function makeStudentForEnrollment(string $name = 'Lucia'): Student
{
    return Student::create([
        'first_name' => $name,
        'last_name' => 'Danza',
        'birth_date' => '2010-01-15',
        'payment_due_day' => 10,
        'monthly_amount' => 50,
        'status' => 'active',
        'is_adult' => false,
    ]);
}

function makeCourseClass(string $name, int $capacity = 10, string $type = 'recurrent', bool $extraCost = false, float $extraAmount = 0): CourseClass
{
    return CourseClass::create([
        'name' => $name,
        'type' => $type,
        'capacity' => $capacity,
        'is_active' => true,
        'has_extra_cost' => $extraCost,
        'extra_cost_label' => $extraCost ? 'Taller especial' : null,
        'extra_cost_amount' => $extraCost ? $extraAmount : null,
    ]);
}

test('un estudiante puede tener multiples clases activas en paralelo y transferir solo una preservando historial', function () {
    $admin = User::create([
        'name' => 'Admin',
        'email' => 'admin_enroll@test.com',
        'password' => 'secret123',
        'role' => 'admin',
        'is_active' => true,
    ]);
    $this->actingAs($admin);

    $level = AcademicLevel::create(['name' => 'Nivel 1', 'hierarchy' => 1, 'is_active' => true]);
    $student = makeStudentForEnrollment();
    $student->academicLevels()->attach($level->id, [
        'user_id' => $admin->id,
        'status' => 'active',
        'started_at' => now()->toDateString(),
    ]);

    $ballet = makeCourseClass('Ballet Clasico', 10);
    $jazz = makeCourseClass('Jazz Moderno', 10);
    $contemp = makeCourseClass('Contemporaneo', 10);

    // 1. Inscribe en dos clases activas simultáneas
    $enrBallet = StudentEnrollmentService::enroll($student, $ballet, ['exonerated' => true, 'exoneration_reason' => 'Beca merito'], notify: false);
    $enrJazz = StudentEnrollmentService::enroll($student, $jazz, [], notify: false);

    expect($student->enrollments()->where('is_active', true)->count())->toBe(2)
        ->and($enrBallet->academic_level)->toBe($level->id);

    // 2. Cambia Ballet → Contemporáneo; Jazz debe quedar intacta y activa
    $enrContemp = StudentEnrollmentService::transfer($enrBallet, $contemp, [
        'transfer_date' => '2026-10-15',
    ]);

    $enrBallet->refresh();
    $enrJazz->refresh();

    expect($enrBallet->status)->toBe(EnrollmentStatus::Transferred->value)
        ->and($enrBallet->is_active)->toBeFalse()
        ->and($enrBallet->finished_at->toDateString())->toBe('2026-10-15')
        ->and($enrContemp->status)->toBe(EnrollmentStatus::Active->value)
        ->and($enrContemp->is_active)->toBeTrue()
        ->and($enrContemp->exonerated)->toBeTrue() // heredó la beca
        ->and($enrJazz->is_active)->toBeTrue() // clase paralela intacta
        ->and($student->enrollments()->count())->toBe(3); // historial completo preservado
});

test('el control de cupos bloquea clases llenas y solo root o admin puede autorizar sobre-cupo', function () {
    $admin = User::create([
        'name' => 'Admin',
        'email' => 'admin_cap@test.com',
        'password' => 'secret123',
        'role' => 'admin',
        'is_active' => true,
    ]);
    $secretary = User::create([
        'name' => 'Sec',
        'email' => 'sec_cap@test.com',
        'password' => 'secret123',
        'role' => 'secretary',
        'is_active' => true,
    ]);

    $class = makeCourseClass('Sala Pequena', capacity: 1);
    $s1 = makeStudentForEnrollment('Uno');
    $s2 = makeStudentForEnrollment('Dos');

    $this->actingAs($secretary);
    StudentEnrollmentService::enroll($s1, $class, [], notify: false);

    // Bloqueo normal
    expect(fn () => StudentEnrollmentService::enroll($s2, $class, [], allowOvercapacity: false, notify: false))
        ->toThrow(DomainException::class, 'capacidad máxima');

    // Secretary no puede forzar sobre-cupo
    expect(fn () => StudentEnrollmentService::enroll($s2, $class, [], allowOvercapacity: true, notify: false))
        ->toThrow(DomainException::class, 'Solo un administrador o root');

    // Admin sí puede forzar sobre-cupo
    $this->actingAs($admin);
    $enr2 = StudentEnrollmentService::enroll($s2, $class, [], allowOvercapacity: true, notify: false);
    expect($enr2->is_active)->toBeTrue()
        ->and(StudentEnrollmentService::activeEnrollmentCount($class))->toBe(2);
});

test('finalizar y retirar sincronizan status con is_active y conservan historial y pagos aprobados', function () {
    $admin = User::create([
        'name' => 'Admin',
        'email' => 'admin_close@test.com',
        'password' => 'secret123',
        'role' => 'admin',
        'is_active' => true,
    ]);
    $this->actingAs($admin);

    $student = makeStudentForEnrollment('Mateo');
    $eventual = makeCourseClass('Taller Intensivo', 10, 'temporary', true, 30.0);

    $enrollment = StudentEnrollmentService::enroll($student, $eventual, [], notify: false);
    $enrollment->refresh();

    expect($enrollment->payment_id)->not->toBeNull();
    $payment = Payment::find($enrollment->payment_id);
    $payment->update([
        'status' => PaymentStatus::Approved->value,
        'approved_by' => $admin->id,
        'approved_at' => now(),
    ]);

    // Cerrar como finalizado: conserva fila y conserva payment_id aprobado
    StudentEnrollmentService::close($enrollment, EnrollmentStatus::Finished, '2026-11-01', notify: false);
    $enrollment->refresh();

    expect($enrollment->status)->toBe(EnrollmentStatus::Finished->value)
        ->and($enrollment->is_active)->toBeFalse()
        ->and($enrollment->finished_at->toDateString())->toBe('2026-11-01')
        ->and($enrollment->payment_id)->toBe($payment->id)
        ->and(CourseClassStudent::whereKey($enrollment->id)->exists())->toBeTrue();
});

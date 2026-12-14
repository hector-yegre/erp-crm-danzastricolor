<?php

use App\Enums\EnrollmentStatus;
use App\Models\AcademicLevel;
use App\Models\CourseClass;
use App\Models\Representative;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use App\Services\AcademicRecordService;
use App\Services\StudentEnrollmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('AcademicRecordService consolida niveles, clases activas e historial y genera PDF valido en admin y portal', function () {
    $admin = User::create([
        'name' => 'Admin',
        'email' => 'admin_rec@test.com',
        'password' => 'secret123',
        'role' => 'admin',
        'is_active' => true,
    ]);

    $repUser = User::create([
        'name' => 'Mama',
        'email' => 'mama_rec@test.com',
        'password' => 'secret123',
        'role' => 'representative',
        'is_active' => true,
    ]);

    $otherRepUser = User::create([
        'name' => 'Otra Mama',
        'email' => 'otramama@test.com',
        'password' => 'secret123',
        'role' => 'representative',
        'is_active' => true,
    ]);

    $rep = Representative::create([
        'user_id' => $repUser->id,
        'first_name' => 'Maria',
        'last_name' => 'Lopez',
        'id_document' => '22334455',
        'phone' => '04129876543',
        'email' => $repUser->email,
    ]);

    $student = Student::create([
        'representative_id' => $rep->id,
        'first_name' => 'Valeria',
        'last_name' => 'Lopez',
        'birth_date' => '2014-06-20',
        'payment_due_day' => 10,
        'monthly_amount' => 45,
        'status' => 'active',
        'is_adult' => false,
    ]);

    $l1 = AcademicLevel::create(['name' => 'Preparatorio', 'hierarchy' => 1, 'is_active' => true]);
    $l2 = AcademicLevel::create(['name' => 'Basico I', 'hierarchy' => 2, 'is_active' => true]);

    $student->academicLevels()->attach($l1->id, [
        'user_id' => $admin->id,
        'status' => 'promoted',
        'started_at' => '2025-09-01',
        'finished_at' => '2026-07-01',
    ]);
    $student->academicLevels()->attach($l2->id, [
        'user_id' => $admin->id,
        'status' => 'active',
        'started_at' => '2026-09-01',
        'finished_at' => null,
    ]);

    $teacher = Teacher::create(['first_name' => 'Ana', 'last_name' => 'Mendoza', 'is_active' => true]);
    $c1 = CourseClass::create(['name' => 'Ballet A', 'type' => 'recurrent', 'capacity' => 15, 'is_active' => true]);
    $c2 = CourseClass::create(['name' => 'Ballet B', 'type' => 'recurrent', 'capacity' => 15, 'is_active' => true]);
    $c2->teachers()->attach($teacher->id, ['role' => 'main', 'is_active' => true, 'assigned_at' => '2026-09-01']);

    $this->actingAs($admin);
    $enr1 = StudentEnrollmentService::enroll($student, $c1, ['enrolled_at' => '2026-09-01'], notify: false);
    StudentEnrollmentService::transfer($enr1, $c2, ['transfer_date' => '2026-10-01']);

    $record = AcademicRecordService::build($student);

    expect($record['current_level'])->toBe('Basico I')
        ->and($record['stats']['levels_count'])->toBe(2)
        ->and($record['stats']['active_classes_count'])->toBe(1)
        ->and($record['stats']['transferred_classes_count'])->toBe(1)
        ->and($record['enrollments']->firstWhere('is_active', true)['teachers'])->toContain('Ana Mendoza');

    // PDF en /admin
    $adminPdf = $this->actingAs($admin)
        ->get(route('admin.students.academic-record', ['student' => $student->id]))
        ->assertOk();
    expect($adminPdf->headers->get('content-type'))->toContain('application/pdf')
        ->and(str_starts_with($adminPdf->getContent(), '%PDF'))->toBeTrue();

    // PDF en /portal para el representante dueño
    $portalPdf = $this->actingAs($repUser)
        ->get(route('portal.students.academic-record', ['student' => $student->id]))
        ->assertOk();
    expect(str_starts_with($portalPdf->getContent(), '%PDF'))->toBeTrue();

    // 403 para representante ajeno
    $this->actingAs($otherRepUser)
        ->get(route('portal.students.academic-record', ['student' => $student->id]))
        ->assertForbidden();
});

<?php

use App\Filament\Pages\SettingsPage;
use App\Filament\Resources\PaymentChannels\PaymentChannelResource;
use App\Filament\Resources\Payments\PaymentResource;
use App\Filament\Resources\StudentFees\StudentFeeResource;
use App\Filament\Resources\Students\StudentResource;
use App\Filament\Resources\Teachers\TeacherResource;
use App\Filament\Resources\Users\UserResource;
use App\Models\Representative;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function makeRoleUser(string $role, ?string $email = null): User
{
    return User::create([
        'name' => ucfirst($role).' User',
        'email' => $email ?? "{$role}_".uniqid().'@danzastricolor.test',
        'password' => 'password123',
        'role' => $role,
        'is_active' => true,
    ]);
}

test('teacher solo puede acceder a /tbprofesor y recibe 403 en /admin y reportes', function () {
    $teacher = Teacher::create([
        'first_name' => 'Elena',
        'last_name' => 'Danza',
        'email' => 'elena@danzastricolor.test',
        'is_active' => true,
    ]);

    $user = User::create([
        'name' => 'Elena Danza',
        'email' => 'elena@danzastricolor.test',
        'password' => 'password123',
        'role' => 'teacher',
        'is_active' => true,
        'teacher_id' => $teacher->id,
    ]);

    expect($user->isStaff())->toBeFalse()
        ->and($user->isTeacher())->toBeTrue()
        ->and($user->homePanelUrl())->toBe('/tbprofesor');

    $this->actingAs($user)->get('/admin')->assertForbidden();
    $this->actingAs($user)->get('/admin/users')->assertForbidden();
    $this->actingAs($user)->get('/admin/reportes/mensualidades')->assertForbidden();
    $this->actingAs($user)->get('/tbprofesor')->assertOk();
});

test('secretary tiene acceso operativo en /admin pero bloqueado Usuarios, Configuracion, Canales y Docentes', function () {
    $secretary = makeRoleUser('secretary');

    $this->actingAs($secretary);

    expect(StudentResource::canAccess())->toBeTrue()
        ->and(StudentFeeResource::canAccess())->toBeTrue()
        ->and(PaymentResource::canAccess())->toBeTrue()
        ->and(UserResource::canAccess())->toBeFalse()
        ->and(SettingsPage::canAccess())->toBeFalse()
        ->and(PaymentChannelResource::canAccess())->toBeFalse()
        ->and(TeacherResource::canAccess())->toBeFalse();

    $this->get('/admin/users')->assertForbidden();
    $this->get('/admin/settings')->assertForbidden();
    $this->get('/admin/payment-channels')->assertForbidden();
    $this->get('/admin/teachers')->assertForbidden();
    $this->get('/admin/students')->assertOk();
    $this->get('/admin/student-fees')->assertOk();
});

test('root y admin acceden a todos los recursos y solo root puede forceDelete estudiantes', function () {
    $admin = makeRoleUser('admin');
    $root = makeRoleUser('root');

    $student = Student::create([
        'first_name' => 'Sofia',
        'last_name' => 'Perez',
        'birth_date' => '2012-05-01',
        'payment_due_day' => 10,
        'status' => 'active',
        'is_adult' => false,
    ]);

    $this->actingAs($admin);
    expect(UserResource::canAccess())->toBeTrue()
        ->and(SettingsPage::canAccess())->toBeTrue()
        ->and(PaymentChannelResource::canAccess())->toBeTrue()
        ->and(TeacherResource::canAccess())->toBeTrue()
        ->and(StudentResource::canForceDelete($student))->toBeFalse();

    $this->actingAs($root);
    expect(StudentResource::canForceDelete($student))->toBeTrue()
        ->and(StudentResource::canForceDeleteAny())->toBeTrue();
});

test('representante accede a /portal y solo a sus estudiantes propios', function () {
    $repUser = makeRoleUser('representative');
    $rep = Representative::create([
        'user_id' => $repUser->id,
        'first_name' => 'Carlos',
        'last_name' => 'Gomez',
        'id_document' => '12345678',
        'phone' => '04141234567',
        'email' => $repUser->email,
    ]);

    $ownStudent = Student::create([
        'representative_id' => $rep->id,
        'first_name' => 'Hija',
        'last_name' => 'Gomez',
        'birth_date' => '2015-03-10',
        'payment_due_day' => 10,
        'status' => 'active',
        'is_adult' => false,
    ]);

    $otherStudent = Student::create([
        'first_name' => 'Ajeno',
        'last_name' => 'Alumno',
        'birth_date' => '2015-03-10',
        'payment_due_day' => 10,
        'status' => 'active',
        'is_adult' => false,
    ]);

    expect($repUser->ownsStudent($ownStudent->id))->toBeTrue()
        ->and($repUser->ownsStudent($otherStudent->id))->toBeFalse();

    $this->actingAs($repUser)->get('/portal')->assertOk();
    $this->actingAs($repUser)->get('/admin')->assertForbidden();
});

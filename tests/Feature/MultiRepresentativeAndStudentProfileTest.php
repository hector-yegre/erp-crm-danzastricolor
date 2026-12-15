<?php

use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Models\Representative;
use App\Models\Student;
use App\Models\User;
use App\Notifications\PaymentStatusNotification;
use App\Services\AcademicRecordService;
use App\Services\StudentRepresentativeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

test('un menor puede vincular multiples representantes con autorizacion granular de portal y notificaciones', function () {
    Notification::fake();

    $student = Student::create([
        'first_name' => 'Valentina',
        'last_name' => 'Rojas',
        'birth_date' => '2014-05-10',
        'payment_due_day' => 10,
        'monthly_amount' => 50,
        'status' => 'active',
        'is_adult' => false,
        'is_studying' => true,
        'school_level' => '5to Grado',
        'institution_name' => 'U.E. Colegio Bolivar',
        'institution_address' => 'Av. Principal #10',
    ]);

    // Representante 1 (nuevo, principal, CON acceso al portal)
    $r1 = StudentRepresentativeService::resolveAndLink($student, [
        'first_name' => 'Maria',
        'last_name' => 'Rojas',
        'id_document' => 'V-14555666',
        'phone' => '04141234567',
        'secondary_phone' => '04129998877',
        'email' => 'maria.rojas@test.com',
        'relationship' => 'Madre',
        'emergency_contact_name' => 'Abuela Rosa',
        'emergency_contact_phone' => '04161112233',
    ], isPrimary: true, portalAuthorized: true);

    // Representante 2 (nuevo, adicional, SIN acceso al portal inicialmente)
    $r2 = StudentRepresentativeService::resolveAndLink($student, [
        'first_name' => 'Jose',
        'last_name' => 'Rojas',
        'id_document' => 'V-13222333',
        'phone' => '04241234567',
        'email' => 'jose.rojas@test.com',
        'relationship' => 'Padre',
    ], isPrimary: false, portalAuthorized: false);

    $student->refresh();

    expect($student->representative_id)->toBe($r1['representative']->id)
        ->and($student->representatives()->count())->toBe(2)
        ->and($r1['user'])->not->toBeNull()
        ->and($r1['user']->role)->toBe('representative')
        ->and($r1['user']->ownsStudent($student->id))->toBeTrue()
        ->and($r2['user'])->toBeNull()
        ->and($r1['representative']->secondary_phone)->toBe('04129998877')
        ->and($r1['representative']->emergency_contact_name)->toBe('Abuela Rosa');

    // Autorizar ahora el portal también al Padre (Representante 2)
    $authResult = StudentRepresentativeService::setPortalAuthorization($student, $r2['representative'], true);
    $fatherUser = $authResult['user'];

    expect($fatherUser)->not->toBeNull()
        ->and($fatherUser->ownsStudent($student->id))->toBeTrue()
        ->and($student->notificationUsers()->pluck('id')->all())->toContain($r1['user']->id, $fatherUser->id);

    // Ambos representantes autorizados pueden descargar el Récord Académico PDF
    $this->actingAs($r1['user'])->get(route('portal.students.academic-record', ['student' => $student->id]))->assertOk();
    $this->actingAs($fatherUser)->get(route('portal.students.academic-record', ['student' => $student->id]))->assertOk();

    // Un pago aprobado notifica a AMBOS representantes autorizados
    Payment::create([
        'student_id' => $student->id,
        'payment_method' => 'efectivo_usd',
        'amount' => 50,
        'currency' => 'USD',
        'exchange_rate' => 1,
        'amount_in_usd' => 50,
        'status' => PaymentStatus::Approved->value,
    ]);
    Notification::assertSentTo($r1['user'], PaymentStatusNotification::class);
    Notification::assertSentTo($fatherUser, PaymentStatusNotification::class);

    // Revocar portal al Padre: conserva el vínculo familiar pero pierde acceso en /portal
    StudentRepresentativeService::setPortalAuthorization($student, $r2['representative'], false);
    expect($fatherUser->fresh()->ownsStudent($student->id))->toBeFalse()
        ->and($student->representatives()->count())->toBe(2);

    $this->actingAs($fatherUser)
        ->get(route('portal.students.academic-record', ['student' => $student->id]))
        ->assertForbidden();
});

test('perfil escolar de menor y perfil ocupacional/carrera de adulto se persisten y renderizan en wizard y fichas', function () {
    $admin = User::create([
        'name' => 'Admin Perfil',
        'email' => 'admin_perfil@test.com',
        'password' => 'secret123',
        'role' => 'admin',
        'is_active' => true,
    ]);

    $minor = Student::create([
        'first_name' => 'Camila',
        'last_name' => 'Escolar',
        'birth_date' => '2015-08-01',
        'payment_due_day' => 10,
        'status' => 'active',
        'is_adult' => false,
        'is_studying' => true,
        'school_level' => '3er Grado',
        'institution_name' => 'Colegio San Jose',
        'institution_address' => 'Calle 5',
    ]);

    $adult = Student::create([
        'first_name' => 'Alejandro',
        'last_name' => 'Adulto',
        'birth_date' => '1996-02-20',
        'email' => 'alejandro@gmail.com',
        'phone' => '04140001122',
        'payment_due_day' => 10,
        'status' => 'active',
        'is_adult' => true,
        'occupation' => 'Disenador Grafico',
        'work_address' => 'Torre Empresarial Piso 4',
        'is_studying' => true,
        'career' => 'Comunicacion Social',
        'institution_name' => 'UCV',
        'institution_address' => 'Ciudad Universitaria',
    ]);

    $this->actingAs($admin);

    // Wizard de inscripción carga sin errores
    $this->get('/admin/register-student')->assertOk();

    // Ficha de menor muestra perfil escolar y pestaña Representantes
    $this->get("/admin/students/{$minor->id}")
        ->assertOk()
        ->assertSee('3er Grado')
        ->assertSee('Colegio San Jose')
        ->assertSee('Representantes');

    // Ficha de adulto muestra ocupación y carrera (sin pestaña Representantes)
    $this->get("/admin/students/{$adult->id}")
        ->assertOk()
        ->assertSee('Disenador Grafico')
        ->assertSee('Comunicacion Social');

    // Récord Académico incluye datos escolares y ocupacionales
    $recAdult = AcademicRecordService::build($adult);
    expect($recAdult['student']->occupation)->toBe('Disenador Grafico')
        ->and($recAdult['student']->career)->toBe('Comunicacion Social');
});

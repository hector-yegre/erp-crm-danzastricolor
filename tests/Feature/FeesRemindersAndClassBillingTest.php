<?php

use App\Enums\EnrollmentStatus;
use App\Enums\FeeStatus;
use App\Enums\PaymentStatus;
use App\Models\CourseClass;
use App\Models\Payment;
use App\Models\Settings;
use App\Models\Student;
use App\Models\StudentFee;
use App\Models\User;
use App\Notifications\FeeStatusNotification;
use App\Services\CourseClassPaymentService;
use App\Services\PaymentReminderService;
use App\Services\StudentEnrollmentService;
use App\Services\StudentFeesService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

test('generateForPeriod incluye activos sin nivel y dry-run no modifica base de datos', function () {
    Settings::instance()->update([
        'default_monthly_fee' => 60,
        'default_fee_due_day' => 10,
        'grace_days' => 3,
        'late_fee_percent' => 10,
    ]);

    $student = Student::create([
        'first_name' => 'Diego',
        'last_name' => 'SinNivel',
        'birth_date' => '2000-01-01',
        'payment_due_day' => 10,
        'status' => 'active',
        'is_adult' => true,
    ]);

    $dry = StudentFeesService::generateForPeriod('2026-11', dryRun: true);
    expect($dry['created'])->toBe(1)
        ->and(StudentFee::count())->toBe(0);

    $real = StudentFeesService::generateForPeriod('2026-11', dryRun: false);
    expect($real['created'])->toBe(1)
        ->and(StudentFee::where('student_id', $student->id)->where('period', '2026-11')->exists())->toBeTrue();

    // Idempotente
    $second = StudentFeesService::generateForPeriod('2026-11', dryRun: false);
    expect($second['created'])->toBe(0)
        ->and($second['existing'])->toBe(1);
});

test('des-exonerar al retirar beca protege meses historicos pasados y solo afecta desde el mes vigente', function () {
    $admin = User::create([
        'name' => 'Admin',
        'email' => 'admin_exo@test.com',
        'password' => 'secret123',
        'role' => 'admin',
        'is_active' => true,
    ]);
    $this->actingAs($admin);

    $student = Student::create([
        'first_name' => 'Camila',
        'last_name' => 'Becada',
        'birth_date' => '2012-04-01',
        'payment_due_day' => 10,
        'monthly_amount' => 50,
        'status' => 'active',
        'is_adult' => false,
    ]);

    $pastPeriod = now()->subMonths(2)->format('Y-m');
    $currentPeriod = now()->format('Y-m');
    $futurePeriod = now()->addMonth()->format('Y-m');

    $pastFee = StudentFee::create([
        'student_id' => $student->id,
        'period' => $pastPeriod,
        'amount' => 50,
        'due_date' => now()->subMonths(2)->day(10),
        'status' => 'pending',
        'exonerated' => true,
        'exoneration_reason' => 'Beca semestre',
    ]);

    $currentFee = StudentFee::create([
        'student_id' => $student->id,
        'period' => $currentPeriod,
        'amount' => 50,
        'due_date' => now()->day(10),
        'status' => 'pending',
        'exonerated' => true,
        'exoneration_reason' => 'Beca semestre',
    ]);

    $futureFee = StudentFee::create([
        'student_id' => $student->id,
        'period' => $futurePeriod,
        'amount' => 50,
        'due_date' => now()->addMonth()->day(10),
        'status' => 'pending',
        'exonerated' => true,
        'exoneration_reason' => 'Beca semestre',
    ]);

    // Ya no tiene inscripción becada -> syncExoneration revierte solo vigente y futuras
    StudentFeesService::syncExoneration($student);

    expect($pastFee->fresh()->exonerated)->toBeTrue()
        ->and($currentFee->fresh()->exonerated)->toBeFalse()
        ->and($futureFee->fresh()->exonerated)->toBeFalse();
});

test('CourseClassPaymentService no duplica pago cuando ya existe uno aprobado', function () {
    $admin = User::create([
        'name' => 'Admin',
        'email' => 'admin_cc@test.com',
        'password' => 'secret123',
        'role' => 'admin',
        'is_active' => true,
    ]);
    $this->actingAs($admin);

    $student = Student::create([
        'first_name' => 'Luis',
        'last_name' => 'Evento',
        'birth_date' => '2001-02-02',
        'payment_due_day' => 10,
        'status' => 'active',
        'is_adult' => true,
    ]);

    $class = CourseClass::create([
        'name' => 'Masterclass',
        'type' => 'temporary',
        'capacity' => 20,
        'is_active' => true,
        'has_extra_cost' => true,
        'extra_cost_label' => 'Certificado',
        'extra_cost_amount' => 25,
    ]);

    $enrollment = StudentEnrollmentService::enroll($student, $class, [], notify: false);
    $enrollment->refresh();
    $payment = Payment::findOrFail($enrollment->payment_id);
    $payment->update(['status' => PaymentStatus::Approved->value, 'approved_by' => $admin->id, 'approved_at' => now()]);

    // Volver a sincronizar no debe crear un segundo pago
    CourseClassPaymentService::sync($student, $class);

    expect(Payment::where('student_id', $student->id)->count())->toBe(1)
        ->and($enrollment->fresh()->payment_id)->toBe($payment->id);
});

test('PaymentReminderService marca vencidas, envia recordatorios preventivos y mora recurrente con formato filament y /portal', function () {
    Notification::fake();

    Settings::instance()->update([
        'reminder_days_before' => 3,
        'overdue_reminder_interval_days' => 7,
        'grace_days' => 0,
        'late_fee_percent' => 10,
    ]);

    $user = User::create([
        'name' => 'Adulto',
        'email' => 'adulto_rem@test.com',
        'password' => 'secret123',
        'role' => 'student',
        'is_active' => true,
    ]);

    $student = Student::create([
        'user_id' => $user->id,
        'first_name' => 'Andrea',
        'last_name' => 'Mora',
        'email' => $user->email,
        'birth_date' => '1999-05-05',
        'payment_due_day' => 10,
        'monthly_amount' => 100,
        'status' => 'active',
        'is_adult' => true,
    ]);

    $today = Carbon::parse('2026-12-14');

    // Cuota por vencer exactamente en 3 días
    $upcomingFee = StudentFee::create([
        'student_id' => $student->id,
        'period' => '2026-12',
        'amount' => 100,
        'due_date' => $today->copy()->addDays(3),
        'status' => FeeStatus::Pending->value,
        'grace_days' => 0,
        'late_fee_percent' => 10,
    ]);

    // Cuota vencida hace 2 días (debe pasar a overdue y avisar)
    $newlyOverdueFee = StudentFee::create([
        'student_id' => $student->id,
        'period' => '2026-11',
        'amount' => 100,
        'due_date' => $today->copy()->subDays(2),
        'status' => FeeStatus::Pending->value,
        'grace_days' => 0,
        'late_fee_percent' => 10,
    ]);

    // Cuota ya vencida cuyo último recordatorio fue hace 8 días (mora recurrente)
    $recurringOverdueFee = StudentFee::create([
        'student_id' => $student->id,
        'period' => '2026-10',
        'amount' => 100,
        'due_date' => $today->copy()->subDays(20),
        'status' => FeeStatus::Overdue->value,
        'grace_days' => 0,
        'late_fee_percent' => 10,
        'last_reminder_sent_at' => $today->copy()->subDays(8),
    ]);

    // Abono parcial de $40 sobre la cuota de 2026-10 (totalDue = $110 -> saldo = $70)
    Payment::create([
        'student_id' => $student->id,
        'student_fee_id' => $recurringOverdueFee->id,
        'payment_method' => 'efectivo_usd',
        'amount' => 40,
        'currency' => 'USD',
        'exchange_rate' => 1,
        'amount_in_usd' => 40,
        'status' => PaymentStatus::Approved->value,
    ]);
    // Refrescar para que Eloquent detecte el cambio a overdue tras la reconciliación
    $recurringOverdueFee->refresh()->update(['status' => FeeStatus::Overdue->value]);

    expect($recurringOverdueFee->fresh()->remainingBalance())->toBe(70.0);

    $stats = PaymentReminderService::checkAndNotifyOverdueAndUpcoming($today);

    expect($stats['marked_overdue'])->toBe(1)
        ->and($stats['overdue_notified'])->toBe(1)
        ->and($stats['recurring_overdue_notified'])->toBe(1)
        ->and($stats['upcoming_notified'])->toBe(1)
        ->and($newlyOverdueFee->fresh()->status)->toBe(FeeStatus::Overdue->value)
        ->and($upcomingFee->fresh()->last_reminder_sent_at)->not->toBeNull();

    // Segunda corrida el mismo día NO debe spamear
    $secondStats = PaymentReminderService::checkAndNotifyOverdueAndUpcoming($today);
    expect($secondStats['overdue_notified'])->toBe(0)
        ->and($secondStats['recurring_overdue_notified'])->toBe(0)
        ->and($secondStats['upcoming_notified'])->toBe(0);

    // Verificar formato Filament + link /portal y ausencia de ShouldQueue
    Notification::assertSentTo($user, FeeStatusNotification::class, function (FeeStatusNotification $n) use ($user): bool {
        $array = $n->toArray($user);
        $mail = $n->toMail($user);

        return ! ($n instanceof \Illuminate\Contracts\Queue\ShouldQueue)
            && ($array['format'] ?? null) === 'filament'
            && str_contains((string) $mail->actionUrl, '/portal');
    });
});

test('PaymentReminderService envia recordatorio de costo adicional de clase eventual con anti-spam diario', function () {
    Notification::fake();

    $admin = User::create([
        'name' => 'Admin',
        'email' => 'admin_costrem@test.com',
        'password' => 'secret123',
        'role' => 'admin',
        'is_active' => true,
    ]);
    $this->actingAs($admin);

    $studentUser = User::create([
        'name' => 'Alumno Taller',
        'email' => 'alumno_taller@test.com',
        'password' => 'secret123',
        'role' => 'student',
        'is_active' => true,
    ]);

    $student = Student::create([
        'user_id' => $studentUser->id,
        'first_name' => 'Elena',
        'last_name' => 'Taller',
        'email' => $studentUser->email,
        'birth_date' => '2001-01-01',
        'payment_due_day' => 10,
        'status' => 'active',
        'is_adult' => true,
    ]);

    $class = CourseClass::create([
        'name' => 'Taller Sabatino',
        'type' => 'temporary',
        'capacity' => 15,
        'is_active' => true,
        'has_extra_cost' => true,
        'extra_cost_label' => 'Materiales',
        'extra_cost_amount' => 18,
    ]);

    $enrollment = StudentEnrollmentService::enroll($student, $class, [], notify: false);
    $payment = Payment::findOrFail($enrollment->fresh()->payment_id);

    expect(PaymentReminderService::sendClassCostReminder($payment, force: false))->toBeTrue()
        ->and($payment->fresh()->last_reminder_sent_at)->not->toBeNull()
        // Anti-spam mismo día con force=false
        ->and(PaymentReminderService::sendClassCostReminder($payment->fresh(), force: false))->toBeFalse();

    Notification::assertSentTo($studentUser, \App\Notifications\StudentClassNotification::class);
});

test('un fallo SMTP al crear o aprobar un pago no revierte la transacción y conserva la campana en portal', function () {
    // Simula fallo instantáneo del canal de correo (ej. 535 BadCredentials de Gmail)
    app()->bind(\Illuminate\Notifications\Channels\MailChannel::class, fn () => new class
    {
        public function send(object $notifiable, \Illuminate\Notifications\Notification $notification): void
        {
            throw new \Symfony\Component\Mailer\Exception\TransportException('535 5.7.8 Username and Password not accepted', 535);
        }
    });

    $studentUser = User::create([
        'name' => 'Adulto SMTP',
        'email' => 'adulto_smtp@test.com',
        'password' => 'secret123',
        'role' => 'student',
        'is_active' => true,
    ]);

    $student = Student::create([
        'user_id' => $studentUser->id,
        'first_name' => 'Jorge',
        'last_name' => 'Prueba',
        'email' => $studentUser->email,
        'birth_date' => '1998-01-01',
        'payment_due_day' => 10,
        'monthly_amount' => 50,
        'status' => 'active',
        'is_adult' => true,
    ]);

    $payment = \Illuminate\Support\Facades\DB::transaction(fn () => Payment::create([
        'student_id' => $student->id,
        'payment_method' => 'efectivo_usd',
        'amount' => 50,
        'currency' => 'USD',
        'exchange_rate' => 1,
        'amount_in_usd' => 50,
        'reference_number' => 'REF-SMTP-01',
        'status' => PaymentStatus::Approved->value,
    ]));

    // La transacción se confirmó sin lanzar excepción y la notificación database se guardó
    expect(Payment::whereKey($payment->id)->exists())->toBeTrue()
        ->and($studentUser->notifications()->count())->toBe(1);
});

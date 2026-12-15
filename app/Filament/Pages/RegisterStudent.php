<?php

namespace App\Filament\Pages;

use App\Filament\Resources\Payments\Schemas\PaymentForm;
use App\Filament\Resources\Representatives\Schemas\RepresentativeForm;
use App\Filament\Resources\Students\Schemas\StudentForm;
use App\Filament\Resources\Students\StudentResource;
use App\Models\AcademicLevel;
use App\Models\CourseClass;
use App\Models\Payment;
use App\Models\Settings;
use App\Models\Student;
use App\Models\StudentFee;
use App\Models\User;
use App\Notifications\StudentAssignedNotification;
use App\Notifications\StudentRegisteredNotification;
use App\Services\StudentEnrollmentService;
use App\Services\StudentFeesService;
use App\Services\StudentRepresentativeService;
use BackedEnum;
use Carbon\Carbon;
use DomainException;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Wizard;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use UnitEnum;

class RegisterStudent extends Page implements HasSchemas
{
    use InteractsWithSchemas;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserPlus;

    protected static ?string $navigationLabel = 'Proceso de Inscripción';

    protected static ?string $title = 'Inscripcion';

    protected static ?int $navigationSort = 2;

    protected string $view = 'filament.pages.register-student';

    protected static string|UnitEnum|null $navigationGroup = 'Control de estudio';

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->isStaff();
    }

    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill([
            'student' => [
                'registration_date' => now()->format('Y-m-d'),
                'is_adult' => false,
                'has_id_document' => false,
                'is_studying' => false,
            ],
            'representatives' => [
                'items' => [
                    [
                        'is_primary' => true,
                        'portal_authorized' => true,
                    ],
                ],
            ],
            'payment' => [
                'currency' => 'VES',
                'exchange_rate' => Settings::instance()->default_exchange_rate,
                'payment_status' => 'approved',
            ],
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->schema([
                Wizard::make([
                    // PASO 1: ESTUDIANTE
                    Wizard\Step::make('Estudiante')
                        ->description('Información personal, escolar o laboral del estudiante')
                        ->icon('heroicon-o-user')
                        ->schema(StudentForm::getFormStudent(isWizard: true))
                        ->statePath('student')
                        ->columns(2),

                    // PASO 2: REPRESENTANTE(S) — solo menores
                    Wizard\Step::make('Representante(s)')
                        ->description('Asocia uno o más representantes y define quién tiene acceso al portal')
                        ->icon('heroicon-o-users')
                        ->schema(RepresentativeForm::getWizardRepeaterSchema())
                        ->statePath('representatives')
                        ->columns(1)
                        ->visible(fn ($get): bool => ! (bool) $get('student.is_adult')),

                    // PASO 3: PAGO DE INSCRIPCIÓN
                    Wizard\Step::make('Proceso de pagos de inscripción')
                        ->description('Registrar pago inicial de inscripción')
                        ->icon('heroicon-o-banknotes')
                        ->schema(PaymentForm::getFormPayment(isWizard: true))
                        ->statePath('payment')
                        ->columns(2),
                ])
                    ->submitAction(
                        Action::make('register')
                            ->label('Completar Inscripción')
                            ->color('primary')
                            ->action('register')
                    ),
            ])->statePath('data');
    }

    public function register(): void
    {
        $data = $this->form->getState();

        // 1. Desestructurar los grupos según las statePath del Wizard
        $studentData = $data['student'] ?? [];
        $repItems = array_values($data['representatives']['items'] ?? []);
        $paymentData = $data['payment'] ?? [];

        $isAdult = (bool) ($studentData['is_adult'] ?? false);
        $isStudying = (bool) ($studentData['is_studying'] ?? false);

        // 2. Validar parámetros de inscripción (formulario > Configuración)
        $settings = Settings::instance();
        $dueDayInput = (int) ($studentData['payment_due_day'] ?? 0);
        $monthlyInput = (float) ($studentData['monthly_amount'] ?? 0);
        $dueDay = $dueDayInput > 0 ? $dueDayInput : (int) $settings->default_fee_due_day;
        $monthly = $monthlyInput > 0 ? $monthlyInput : (float) $settings->default_monthly_fee;

        $paramErrors = [];
        if ($dueDay < 1 || $dueDay > 28) {
            $paramErrors['data.student.payment_due_day'] = 'No se encontraron parámetros de configuración de «día de cobro mensual». Completa el campo o define el valor por defecto en Configuración.';
        }
        if ($monthly <= 0) {
            $paramErrors['data.student.monthly_amount'] = 'No se encontraron parámetros de configuración de «mensualidad». Completa el campo o define el valor por defecto en Configuración.';
        }

        if (! $isAdult) {
            if ($repItems === []) {
                $paramErrors['data.representatives.items'] = 'Debes registrar o seleccionar al menos un representante legal para un estudiante menor de edad.';
            } else {
                // Evitar duplicados por cédula o ID dentro del mismo Repeater
                $seenDocs = [];
                $seenIds = [];
                foreach ($repItems as $idx => $item) {
                    $existingId = (int) ($item['existing_representative_id'] ?? 0);
                    $doc = mb_strtolower(trim((string) ($item['id_document'] ?? '')));

                    if ($existingId > 0) {
                        if (in_array($existingId, $seenIds, true)) {
                            $paramErrors['data.representatives.items'] = 'Seleccionaste al mismo representante más de una vez.';
                        }
                        $seenIds[] = $existingId;
                    }
                    if ($doc !== '') {
                        if (in_array($doc, $seenDocs, true)) {
                            $paramErrors['data.representatives.items'] = "La cédula {$item['id_document']} está repetida entre los representantes agregados.";
                        }
                        $seenDocs[] = $doc;
                    }

                    if ((bool) ($item['portal_authorized'] ?? false) && blank($item['email'] ?? null)) {
                        $paramErrors['data.representatives.items'] = 'Todo representante con acceso autorizado al portal debe tener un correo electrónico.';
                    }
                }
            }
        }

        if ($paramErrors !== []) {
            throw ValidationException::withMessages($paramErrors);
        }

        $registrationDate = Carbon::parse($studentData['registration_date'] ?? now());

        // 3. Transacción atómica
        [$student, $payment, $portalAccounts] = DB::transaction(function () use (
            $studentData,
            $repItems,
            $paymentData,
            $isAdult,
            $isStudying,
            $dueDay,
            $monthly,
            $registrationDate
        ): array {
            $portalAccounts = []; // lista de ['user' => User, 'was_new_user' => bool, 'is_adult' => bool]
            $adultUserId = null;

            if ($isAdult) {
                $name = trim("{$studentData['first_name']} {$studentData['last_name']}");
                $rawEmail = $studentData['email'] ?? null;
                $email = filled($rawEmail) ? trim((string) $rawEmail) : 'temp_'.time().'_'.Str::random(5).'@danzastricolor.com';

                $adultUser = User::firstOrCreate(
                    ['email' => $email],
                    [
                        'name' => $name,
                        'password' => Hash::make(Str::password(16)),
                        'role' => 'student',
                        'is_active' => true,
                    ],
                );

                $adultUserId = $adultUser->id;
                $portalAccounts[] = [
                    'user' => $adultUser,
                    'was_new_user' => (bool) $adultUser->wasRecentlyCreated,
                    'is_adult' => true,
                ];
            }

            // Registrar el Estudiante con perfil escolar (menores) o laboral/carrera (adultos)
            $student = Student::create([
                'user_id' => $adultUserId,
                'representative_id' => null,
                'first_name' => $studentData['first_name'],
                'last_name' => $studentData['last_name'],
                'birth_date' => $studentData['birth_date'],
                'gender' => $studentData['gender'],
                'id_document' => $studentData['id_document'] ?? null,
                'email' => $studentData['email'] ?? null,
                'phone' => $studentData['phone'] ?? null,
                'is_adult' => $isAdult,
                'is_studying' => $isStudying,
                'school_level' => (! $isAdult && $isStudying) ? ($studentData['school_level'] ?? null) : null,
                'institution_name' => $isStudying ? ($studentData['institution_name'] ?? null) : null,
                'institution_address' => $isStudying ? ($studentData['institution_address'] ?? null) : null,
                'occupation' => $isAdult ? ($studentData['occupation'] ?? null) : null,
                'work_address' => $isAdult ? ($studentData['work_address'] ?? null) : null,
                'career' => ($isAdult && $isStudying) ? ($studentData['career'] ?? null) : null,
                'payment_due_day' => $dueDay,
                'monthly_amount' => $monthly,
                'registration_date' => $registrationDate,
                'docs_submitted' => $studentData['docs_submitted'] ?? [],
                'status' => 'active',
            ]);

            // Vincular 1..N representantes con autorización individual de portal (menores)
            if (! $isAdult && $repItems !== []) {
                // Determinar cuál será el principal (el primero marcado como is_primary, o índice 0)
                $primaryIndex = 0;
                foreach ($repItems as $idx => $item) {
                    if ((bool) ($item['is_primary'] ?? false)) {
                        $primaryIndex = $idx;
                        break;
                    }
                }

                foreach ($repItems as $idx => $item) {
                    $isPrimary = $idx === $primaryIndex;
                    $portalAuthorized = (bool) ($item['portal_authorized'] ?? ($idx === 0));

                    $linked = StudentRepresentativeService::resolveAndLink(
                        student: $student,
                        data: $item,
                        isPrimary: $isPrimary,
                        portalAuthorized: $portalAuthorized,
                    );

                    if ($linked['portal_authorized'] && $linked['user']) {
                        $portalAccounts[] = [
                            'user' => $linked['user'],
                            'was_new_user' => $linked['was_new_user'],
                            'is_adult' => false,
                        ];
                    }
                }
            }

            // Asignación académica inicial opcional (nivel + clases)
            $initialLevelId = ! empty($studentData['academic_level_id'])
                ? (int) $studentData['academic_level_id']
                : null;

            $actorId = auth()->id() ?? ($portalAccounts[0]['user']->id ?? User::query()->value('id'));

            if ($initialLevelId && AcademicLevel::whereKey($initialLevelId)->exists()) {
                $student->academicLevels()->attach($initialLevelId, [
                    'user_id' => $actorId,
                    'status' => 'active',
                    'started_at' => $registrationDate->toDateString(),
                    'finished_at' => null,
                ]);
            } else {
                $initialLevelId = null;
            }

            // Generar Calendario de Cuotas (12 meses)
            $monthlyAmount = StudentFeesService::monthlyAmount($student);
            $fees = collect();
            $calendarStart = $registrationDate->copy()->firstOfMonth();
            $graceDays = StudentFeesService::graceDays();
            $lateFeePercent = StudentFeesService::lateFeePercent();

            for ($i = 0; $i < 12; $i++) {
                $periodDate = $calendarStart->copy()->addMonths($i);
                $period = $periodDate->format('Y-m');

                $fees->push(StudentFee::create([
                    'student_id' => $student->id,
                    'academic_level_id' => $initialLevelId,
                    'period' => $period,
                    'amount' => $monthlyAmount,
                    'due_date' => StudentFeesService::resolveDueDate($student, $period),
                    'grace_days' => $graceDays,
                    'late_fee_percent' => $lateFeePercent,
                    'exonerated' => false,
                    'status' => $i === 0 ? 'paid' : 'pending',
                ]));
            }

            // Inscripción opcional a clase(s) inicial(es)
            $initialClassIds = array_values(array_filter((array) ($studentData['initial_class_ids'] ?? [])));
            foreach ($initialClassIds as $classId) {
                $courseClass = CourseClass::find((int) $classId);
                if (! $courseClass) {
                    continue;
                }

                try {
                    StudentEnrollmentService::enroll(
                        student: $student,
                        class: $courseClass,
                        attrs: [
                            'academic_level' => $initialLevelId,
                            'enrolled_at' => $registrationDate->toDateString(),
                        ],
                        allowOvercapacity: false,
                        notify: false,
                    );
                } catch (DomainException $e) {
                    throw ValidationException::withMessages([
                        'data.student.initial_class_ids' => $e->getMessage(),
                    ]);
                }
            }

            // Registrar Pago Inicial
            $defaultMonthly = (float) Settings::instance()->default_monthly_fee;
            $inscriptionAmount = (float) ($paymentData['amount'] ?? 0);

            $isPrefillUnedited = $defaultMonthly > 0
                && abs($inscriptionAmount - $defaultMonthly) < 0.005
                && abs($monthly - $defaultMonthly) > 0.005;

            if ($inscriptionAmount <= 0 || $isPrefillUnedited) {
                $inscriptionAmount = $monthly;
            }

            $currency = $paymentData['currency'] ?? 'VES';
            $exchangeRate = max(0.0001, (float) ($paymentData['exchange_rate'] ?? 1));
            $amountInUsd = $currency === 'USD'
                ? round($inscriptionAmount, 2)
                : round($inscriptionAmount / $exchangeRate, 2);

            $payment = Payment::create([
                'student_id' => $student->id,
                'student_fee_id' => $fees->first()?->id,
                'payment_method' => $paymentData['payment_method'],
                'currency' => $currency,
                'amount' => $inscriptionAmount,
                'exchange_rate' => $exchangeRate,
                'amount_in_usd' => $amountInUsd,
                'reference_number' => $paymentData['reference_number'] ?? null,
                'receipt_path' => $paymentData['receipt_path'] ?? null,
                'status' => 'approved',
            ]);

            return [$student->fresh(), $payment, $portalAccounts];
        });

        // 4. Notificaciones a TODAS las cuentas autorizadas (con try/catch por destinatario)
        $mailFailed = false;

        foreach ($portalAccounts as $account) {
            /** @var User $targetUser */
            $targetUser = $account['user'];

            try {
                if ($account['was_new_user']) {
                    $targetUser->notify(new StudentRegisteredNotification($student, $payment));
                } elseif (! $account['is_adult']) {
                    $targetUser->notify(new StudentAssignedNotification($student));
                }
            } catch (\Throwable $e) {
                $mailFailed = true;
                report($e);
            }

            Notification::make()
                ->title('¡Bienvenido a Danzas Tricolor!')
                ->body('Recuerda completar la firma del Manifiesto de Normativa Interna.')
                ->warning()
                ->icon('heroicon-o-document-text')
                ->sendToDatabase($targetUser);
        }

        Notification::make()
            ->title('Inscripción Exitosa')
            ->body($mailFailed
                ? "{$student->full_name} fue registrado correctamente, pero uno o más correos de bienvenida no pudieron enviarse (revisa credenciales SMTP; luego puedes usar Reenviar Bienvenida)."
                : "{$student->full_name} fue registrado correctamente.")
            ->icon($mailFailed ? 'heroicon-o-exclamation-triangle' : 'heroicon-o-check-circle')
            ->color($mailFailed ? 'warning' : 'success')
            ->actions([
                Action::make('ver')
                    ->label('Ver Estudiante')
                    ->button()
                    ->url(StudentResource::getUrl('view', ['record' => $student])),
            ])
            ->sendToDatabase(auth()->user())
            ->send();

        $this->redirect(StudentResource::getUrl('index'));
    }
}

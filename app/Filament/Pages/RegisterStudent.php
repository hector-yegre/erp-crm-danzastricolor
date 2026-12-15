<?php

namespace App\Filament\Pages;

use App\Filament\Resources\Payments\Schemas\PaymentForm;
use App\Filament\Resources\Representatives\Schemas\RepresentativeForm;
use App\Filament\Resources\Students\Schemas\StudentForm;
use App\Filament\Resources\Students\StudentResource;
use App\Models\AcademicLevel;
use App\Models\CourseClass;
use App\Models\Payment;
use App\Models\Representative;
use App\Models\Settings;
use App\Models\Student;
use App\Models\StudentFee;
use App\Models\User;
use App\Notifications\StudentAssignedNotification;
use App\Notifications\StudentRegisteredNotification;
use App\Services\StudentEnrollmentService;
use App\Services\StudentFeesService;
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
// recursos de formularios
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
            ],
            'payment' => [
                'currency' => 'VES',
                'exchange_rate' => \App\Models\Settings::instance()->default_exchange_rate,
                'payment_status' => 'approved',
            ],
        ]);
        /*   $this->form->fill([
              'registration_date' => now()->format('Y-m-d'),
              'currency' => 'VES',
              'exchange_rate' => 1.0000,
              'payment_status' => 'approved',
              'is_adult' => false,
              'has_id_document' => false,
          ]); */
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->schema([
                Wizard::make([

                    // PASO 1: ESTUDIANTE
                    Wizard\Step::make('Estudiante')
                        ->description('Información básica del estudiante')
                        ->icon('heroicon-o-user')
                        ->schema(StudentForm::getFormStudent(isWizard: true))
                        ->statePath('student')
                        ->columns(2),

                    // PASO 2 REGISTRO DE REPRESENTANTE
                    Wizard\Step::make('Representante')
                        ->description('Información del Representante legal')
                        ->icon('heroicon-o-user')
                        ->schema(RepresentativeForm::getFormRepresentantive(isWizard: true))
                        ->statePath('representative')
                        ->columns(2)
                        ->visible(fn ($get) => ! $get('student.is_adult')),

                    // PASO 3: PAGO DE INSCRIPCIÓN
                    Wizard\Step::make('Proceso de pagos de inscripcion')
                        ->description('Ralizar pago de inscripcion ')
                        ->icon('heroicon-o-user')
                        ->schema(PaymentForm::getFormPayment(isWizard: true))
                        ->statePath('payment')
                        ->columns(2),
                ])
                ->submitAction(
                    Action::make('register')
                        ->label('Completar Inscripción')
                        ->color('primary')
                        ->action('register')
                    )
            ])->statePath('data');
    }

    public function register(): void
    {
        $data = $this->form->getState();

        // 1. Desestructurar los grupos según las statePath del Wizard
        $studentData = $data['student'] ?? [];
        $representantiveData = $data['representative'] ?? []; // Corregido: 'representative' sin 'n' extra
        $paymentData = $data['payment'] ?? [];

        $isAdult = (bool) ($studentData['is_adult'] ?? false);

        // El representante se resuelve en el paso 2 del wizard
        // (existing_representative_id) o, por compatibilidad, en los datos
        // del estudiante fuera del wizard.
        $repId = (int) ($representantiveData['existing_representative_id']
            ?? $studentData['existing_representative_id']
            ?? 0);

        // 2. Parámetros de inscripción: el formulario manda; si el campo quedó
        // vacío se toma la Configuración; si tampoco hay configuración, error.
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

        if ($paramErrors !== []) {
            throw ValidationException::withMessages($paramErrors);
        }

        $registrationDate = Carbon::parse($studentData['registration_date'] ?? now());

        // 3. Transacción atómica
        [$user, $student, $payment, $wasNewUser] = DB::transaction(function () use (
            $studentData,
            $representantiveData,
            $paymentData,
            $isAdult,
            $repId,
            $dueDay,
            $monthly,
            $dueDayInput,
            $monthlyInput,
            $registrationDate
        ): array {

            // Gestión de Usuario y Representante
            $user = null;
            $responsable = null;

            if (! $isAdult && $repId) {
                // Representante ya registrado: se reutiliza.
                $responsable = Representative::findOrFail($repId);
                $user = $responsable->user;

                // Si el representante aún no tiene cuenta de acceso, el sistema
                // se la crea y la vincula (avisaremos por correo al final).
                if (! $user) {
                    $repEmail = $responsable->email
                        ?: 'temp_'.time().'_'.Str::random(5).'@danzastricolor.com';

                    $user = User::create([
                        'name' => trim("{$responsable->first_name} {$responsable->last_name}"),
                        'email' => trim($repEmail),
                        'password' => Hash::make(Str::password(16)),
                        'role' => 'representative',
                        'is_active' => true,
                    ]);

                    $responsable->user_id = $user->id;
                    $responsable->save();
                }
            } else {
                // Nombre y correo de la cuenta (estudiante adulto o representante nuevo)
                $name = $isAdult
                    ? "{$studentData['first_name']} {$studentData['last_name']}"
                    : "{$representantiveData['first_name']} {$representantiveData['last_name']}";

                $rawEmail = $isAdult
                    ? ($studentData['email'] ?? null)
                    : ($representantiveData['email'] ?? null);

                $email = $rawEmail ?: 'temp_'.time().'_'.Str::random(5).'@danzastricolor.com';

                $user = User::firstOrCreate(
                    ['email' => $email],
                    [
                        'name' => trim($name),
                        'email' => trim($email),
                        'password' => Hash::make(Str::password(16)),
                        'role' => $isAdult ? 'student' : 'representative',
                        'is_active' => true,
                    ]
                );

                if (! $isAdult) {
                    $responsable = Representative::firstOrCreate(
                        ['user_id' => $user->id],
                        [
                            'first_name' => $representantiveData['first_name'],
                            'last_name' => $representantiveData['last_name'],
                            'email' => $email,
                            'id_document' => $representantiveData['id_document'],
                            'phone' => $representantiveData['phone'] ?? null,
                            'address' => $representantiveData['address'] ?? null,
                            'docs_submitted' => $representantiveData['docs'] ?? [],
                        ]
                    );
                }
            }

            $wasNewUser = (bool) $user->wasRecentlyCreated;

            // Registrar el Estudiante
            $student = Student::create([
                'user_id' => $isAdult ? $user->id : null,
                'representative_id' => $isAdult ? null : ($responsable?->id ?? ($repId ?: null)),
                'first_name' => $studentData['first_name'],
                'last_name' => $studentData['last_name'],
                'birth_date' => $studentData['birth_date'],
                'gender' => $studentData['gender'],
                'id_document' => $studentData['id_document'] ?? null,
                'email' => $studentData['email'] ?? null,
                'phone' => $studentData['phone'] ?? null,
                'is_adult' => $isAdult,
                // Valores RESUELTOS: lo que el usuario ingresó, o el parámetro
                // de Configuración si dejó el campo vacío (columna NOT NULL).
                'payment_due_day' => $dueDay,
                'monthly_amount' => $monthly,
                'registration_date' => $registrationDate,
                'docs_submitted' => $studentData['docs_submitted'] ?? [],
                'status' => 'active',
            ]);

            // Asignación académica inicial opcional (nivel + clases) dentro de la transacción.
            $initialLevelId = ! empty($studentData['academic_level_id'])
                ? (int) $studentData['academic_level_id']
                : null;

            if ($initialLevelId && AcademicLevel::whereKey($initialLevelId)->exists()) {
                $student->academicLevels()->attach($initialLevelId, [
                    'user_id' => auth()->id() ?? $user->id,
                    'status' => 'active',
                    'started_at' => $registrationDate->toDateString(),
                    'finished_at' => null,
                ]);
            } else {
                $initialLevelId = null;
            }

            // Generar el Calendario de Cuotas de Colegiatura (12 meses).
            // Monto: acuerdo del estudiante (monthly_amount) > mensualidad por
            // defecto de Configuración.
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

            // Inscripción opcional a clase(s) inicial(es) respetando cupos.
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

            // Registrar Pago Inicial.
            // Cuota inicial = primer mes de inscripción: si el monto quedó en
            // blanco (o aún muestra el prefill de Configuración sin editar) se
            // toma la mensualidad resuelta del estudiante.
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

            return [$user, $student, $payment, $wasNewUser];
        });

        // 4. Notificaciones (síncronas; si SMTP falla NO debe abortar la inscripción)
        $targetUser = $student->notificationUser();
        $mailFailed = false;

        try {
            if ($targetUser && $wasNewUser) {
                // Cuenta recién creada: bienvenida + establecer contraseña + PDFs.
                $targetUser->notify(new StudentRegisteredNotification($student, $payment));
            } elseif ($targetUser && ! $isAdult) {
                // Representante con cuenta previa: se le asigna un nuevo estudiante
                // y puede ver sus cuotas/mensualidades/clases desde el portal.
                $targetUser->notify(new StudentAssignedNotification($student));
            }
        } catch (\Throwable $e) {
            $mailFailed = true;
            report($e);
        }

        Notification::make()
            ->title('Inscripción Exitosa')
            ->body($mailFailed
                ? "{$student->first_name} {$student->last_name} fue registrado correctamente, pero el correo de bienvenida no pudo enviarse (revisa credenciales SMTP; luego puedes usar Reenviar Bienvenida)."
                : "{$student->first_name} {$student->last_name} fue registrado correctamente.")
            ->icon($mailFailed ? 'heroicon-o-exclamation-triangle' : 'heroicon-o-check-circle')
            ->color($mailFailed ? 'warning' : 'success')
            ->actions([
                Action::make('ver')
                    ->label('Ver Estudiante')
                    ->button()
                    ->url(StudentResource::getUrl('index')),
            ])
            ->sendToDatabase(auth()->user())
            ->send();

        if ($targetUser) {
            Notification::make()
                ->title('¡Bienvenido a Danzas Tricolor!')
                ->body('Recuerda completar la firma del Manifiesto de Normativa Interna.')
                ->warning()
                ->icon('heroicon-o-document-text')
                ->sendToDatabase($targetUser);
        }

        $this->redirect(StudentResource::getUrl('index'));
    }
}

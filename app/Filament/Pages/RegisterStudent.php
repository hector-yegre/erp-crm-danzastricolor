<?php

namespace App\Filament\Pages;

use App\Filament\Resources\Payments\Schemas\PaymentForm;
use App\Filament\Resources\Representatives\Schemas\RepresentativeForm;
use App\Filament\Resources\Students\Schemas\StudentForm;
use App\Filament\Resources\Students\StudentResource;
use App\Models\Payment;
use App\Models\Representative;
use App\Models\Student;
use App\Models\StudentFee;
use App\Models\User;
use App\Notifications\StudentRegisteredNotification;
use BackedEnum;
use Carbon\Carbon;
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
                'exchange_rate' => 1.0000,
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
                        ->schema(StudentForm::getFormStudent())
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

        $isAdult = $studentData['is_adult'] ?? false;
        $repId = $studentData['existing_representative_id'] ?? null;

        // 2. Determinar Nombre y Correo del Usuario del Panel
        $name = $isAdult
            ? "{$studentData['first_name']} {$studentData['last_name']}" // Corregido: $studentData['last_name']
            : ($repId
                ? 'Representante Existente'
                : "{$representantiveData['first_name']} {$representantiveData['last_name']}");

        $rawEmail = $isAdult
            ? ($studentData['email'] ?? null)
            : ($representantiveData['email'] ?? null);

        $email = $rawEmail ?: 'temp_'.time().'_'.Str::random(5).'@danzastricolor.com';

        $registrationDate = Carbon::parse($studentData['registration_date'] ?? now());

        // 3. Transacción atómica
        [$user, $student, $payment] = DB::transaction(function () use (
            $studentData,
            $representantiveData,
            $paymentData,
            $isAdult,
            $repId,
            $name,
            $email,
            $registrationDate
        ): array {

            // Gestión de Usuario y Representante
            if (! $isAdult && $repId) {
                $responsable = Representative::findOrFail($repId);
                $user = $responsable->user;
            } else {
                $user = User::firstOrCreate(
                    ['email' => $email],
                    [
                        'name' => trim($name),
                        'email' => trim($email),
                        'password' => Hash::make(Str::password(16)),
                        'role' => 'student',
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
                    $repId = $responsable->id;
                }
            }

            // Registrar el Estudiante
            $student = Student::create([
                'user_id' => $isAdult ? $user->id : null,
                'representative_id' => $isAdult ? null : $repId,
                'first_name' => $studentData['first_name'],
                'last_name' => $studentData['last_name'],
                'birth_date' => $studentData['birth_date'],
                'gender' => $studentData['gender'],
                'id_document' => $studentData['id_document'] ?? null,
                'email' => $studentData['email'] ?? null,
                'phone' => $studentData['phone'] ?? null,
                'is_adult' => $isAdult,
                'payment_due_day' => $registrationDate->day,
                'registration_date' => $registrationDate,
                'docs_submitted' => $studentData['docs_submitted'] ?? [],
                'status' => 'active',
            ]);

            // Generar Cuotas de Colegiatura
            $fees = collect();
            $monthlyAmount = $paymentData['amount_in_usd'] ?? 0; // Corregido: $paymentData

            for ($i = 0; $i < 12; $i++) {
                $dueDate = $registrationDate->copy()->addMonths($i);
                $fees->push(StudentFee::create([
                    'student_id' => $student->id,
                    'period' => $dueDate->format('Y-m'),
                    'amount' => $monthlyAmount,
                    'due_date' => $dueDate,
                    'status' => $i === 0 ? 'paid' : 'pending',
                ]));
            }

            // Registrar Pago Inicial
            $payment = Payment::create([
                'student_id' => $student->id,
                'student_fee_id' => $fees->first()?->id,
                'payment_method' => $paymentData['payment_method'], // Corregido: $paymentData
                'currency' => $paymentData['currency'] ?? 'VES',
                'amount' => $paymentData['amount'],
                'exchange_rate' => max(0.0001, (float) ($paymentData['exchange_rate'] ?? 1)),
                'amount_in_usd' => $paymentData['amount_in_usd'] ?? $paymentData['amount'],
                'reference_number' => $paymentData['reference_number'] ?? null,
                'receipt_path' => $paymentData['receipt_path'] ?? null,
                'status' => 'approved',
            ]);

            return [$user, $student, $payment];
        });

        // 4. Notificaciones
        if ($user && class_exists('\App\Notifications\StudentRegisteredNotification')) {
            $user->notify(new StudentRegisteredNotification($student, $payment));
        }

        Notification::make()
            ->title('Inscripción Exitosa')
            ->body("{$student->first_name} {$student->last_name} fue registrado correctamente.")
            ->icon('heroicon-o-check-circle')
            ->color('success')
            ->actions([
                Action::make('ver')
                    ->label('Ver Estudiante')
                    ->button()
                    ->url(StudentResource::getUrl('index')),
            ])
            ->sendToDatabase(auth()->user())
            ->send();

        Notification::make()
            ->title('¡Bienvenido a Danzas Tricolor!')
            ->body('Recuerda completar la firma del Manifiesto de Normativa Interna.')
            ->warning()
            ->icon('heroicon-o-document-text')
            ->sendToDatabase($user);

        $this->redirect(StudentResource::getUrl('index'));
    }
}

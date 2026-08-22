<?php

namespace App\Filament\Pages;

use App\Filament\Resources\Students\StudentResource;
use App\Models\Payment;
use App\Models\Representative;
use App\Models\Student;
use App\Models\StudentFee;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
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
use UnitEnum;
class RegisterStudent extends Page implements HasSchemas
{
    use InteractsWithSchemas;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserPlus;
    protected static ?string $navigationLabel = 'Proceso de Inscripción';
    protected static ?string $title = 'Inscripcion';
    protected static ?int $navigationSort = 2;

    protected string $view = 'filament.pages.register-student';
    protected static string | UnitEnum | null $navigationGroup = 'Control de estudio';


    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill([
            'registration_date' => now()->format('Y-m-d'),
            'currency' => 'VES',
            'exchange_rate' => 1.0000,
            'payment_status' => 'approved',
            'is_adult' => false,
            'has_id_document' => false,
        ]);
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
                        ->schema([
                            TextInput::make('student_first_name')
                                ->label('Nombres del Alumno')
                                ->required()
                                ->maxLength(255),

                            TextInput::make('student_last_name')
                                ->label('Apellidos del Alumno')
                                ->required()
                                ->maxLength(255),

                            DatePicker::make('birth_date')
                                ->label('Fecha de Nacimiento')
                                ->required()
                                ->native(false)
                                ->live()
                                ->afterStateUpdated(function ($state, callable $set) {
                                    if ($state) {
                                        $age = \Carbon\Carbon::parse($state)->age;
                                        $isAdult = $age >= 18;

                                        $set('is_adult', $isAdult);

                                        if ($isAdult) {
                                            $set('has_id_document', true);
                                        }
                                    }
                                }),

                            Toggle::make('is_adult')
                                ->label('¿Es Mayor de Edad?')
                                ->disabled()
                                ->dehydrated(),
                                
                            Toggle::make('has_id_document')
                                ->label('¿Tiene Cédula de Identidad?')
                                ->live()
                                ->default(false)
                                ->visible(fn ($get) => ! $get('is_adult'))
                                ->dehydrated(),

                            Radio::make('gender')
                                ->label('Género')
                                ->options([
                                    'female' => 'Femenino',
                                    'male' => 'Masculino',
                                ])
                                ->required(),

                            TextInput::make('student_id_document')
                                ->label('Cédula del Alumno')
                                ->required(fn ($get) => $get('is_adult') || $get('has_id_document'))
                                ->visible(fn ($get) => $get('is_adult') || $get('has_id_document'))
                                ->live(onBlur: true)
                                ->unique(table: Student::class, column: 'id_document')
                                ->validationMessages([
                                    'unique' => 'Esta cédula ya se encuentra registrada en el sistema.',
                                    'required' => 'La cédula es requerida para alumnos mayores de edad o declarados con documento.',
                                    'digits' => 'La cédula debe contener exactamente 8 dígitos.',
                                ])
                                ->rules([
                                    'digits:8',
                                    'not_in:00000000',
                                ])
                                ->nullable(),

                            TextInput::make('student_email')
                                ->label('Correo del Alumno')
                                ->email()
                                ->endsWith(['@gmail.com', '@yahoo.com', '@hotmail.com', '@outlook.com','.es'])
                                ->required(fn ($get) => $get('is_adult'))
                                ->unique(table: Student::class, column: 'email')
                                ->validationMessages([
                                    'unique' => 'Este correo electrónico ya pertenece a otro estudiante.',
                                    'required' => 'El correo es obligatorio si el alumno es mayor de edad.',
                                    'ends_with' => 'Por favor ingrese un dominio de correo válido (Gmail, Yahoo, Hotmail, Outlook).',
                                ]),

                            TextInput::make('student_phone')
                                ->label('Teléfono del Alumno')
                                ->tel()
                                ->required(fn ($get) => $get('is_adult'))
                                ->nullable(),

                            DatePicker::make('registration_date')
                                ->label('Fecha de Inscripción')
                                ->default(now())
                                ->required(),

                            CheckboxList::make('student_docs')
                                ->label('Recaudos Entregados (Alumno)')
                                ->options([
                                    'photo' => 'Foto Carnet',
                                    'id_copy' => 'Copia de Cédula',
                                    'birth_certificate' => 'Partida de Nacimiento',
                                ])
                                ->columns(3),
                        ])->columns(2),

                    // PASO 2: REPRESENTANTE
                    Wizard\Step::make('Representante')
                        ->description('Datos del tutor o responsable')
                        ->icon('heroicon-o-users')
                        ->schema([
                            Select::make('existing_representative_id')
                                ->label('Seleccionar Representante Existente (Opcional)')
                                ->options(Representative::query()->get()->mapWithKeys(fn ($rep) => [
                                    $rep->id => "{$rep->first_name} {$rep->last_name} (C.I: {$rep->id_document})"
                                ]))
                                ->searchable()
                                ->preload()
                                ->live(),

                            TextInput::make('rep_first_name')
                                ->label('Nombres del Representante')
                                ->required(fn ($get) => ! $get('is_adult') && ! $get('existing_representative_id')),

                            TextInput::make('rep_last_name')
                                ->label('Apellidos del Representante')
                                ->required(fn ($get) => ! $get('is_adult') && ! $get('existing_representative_id')),

                            TextInput::make('rep_id_document')
                                ->label('Cédula del Representante')
                                ->required(fn ($get) => ! $get('is_adult') && ! $get('existing_representative_id'))
                                ->unique(table: Representative::class, column: 'id_document', ignoreRecord: true)
                                ->validationMessages([
                                    'unique'   => 'Esta cédula ya pertenece a un representante registrado.',
                                    'required' => 'La cédula del representante es obligatoria.',
                                ]),

                            TextInput::make('rep_email')
                                ->label('Correo Electrónico')
                                ->email()
                                ->required(fn ($get) => ! $get('is_adult') && ! $get('existing_representative_id')),

                            TextInput::make('rep_phone')
                                ->label('Teléfono de Contacto')
                                ->tel()
                                ->required(fn ($get) => ! $get('is_adult') && ! $get('existing_representative_id')),

                            TextInput::make('rep_address')
                                ->label('Dirección de Habitación')
                                ->nullable(),

                            CheckboxList::make('rep_docs')
                                ->label('Recaudos Entregados (Representante)')
                                ->options([
                                    'id_copy' => 'Copia de Cédula',
                                    'photo' => 'Foto Carnet',
                                ])
                                ->columns(2),
                        ])->columns(2)
                        ->visible(fn ($get) => ! $get('is_adult')),

                    // PASO 3: PAGO DE INSCRIPCIÓN
                    Wizard\Step::make('Inscripción & Pago')
                        ->description('Registro del primer pago')
                        ->icon('heroicon-o-banknotes')
                        ->schema([
                            Select::make('payment_method')
                                ->label('Método de Pago')
                                ->options([
                                    'pago_movil' => 'Pago Móvil',
                                    'transferencia_bs' => 'Transferencia Bs.',
                                    'efectivo_bs' => 'Efectivo Bs.',
                                    'efectivo_usd' => 'Efectivo USD',
                                    'zelle' => 'Zelle',
                                    'binance' => 'Binance',
                                    'punto_de_venta' => 'Punto de Venta',
                                ])
                                ->required(),

                            Select::make('currency')
                                ->label('Moneda')
                                ->options(['VES' => 'VES', 'USD' => 'USD'])
                                ->default('VES')
                                ->required()
                                ->live(),

                            TextInput::make('amount')
                                ->label('Monto Pagado')
                                ->numeric()
                                ->required()
                                ->live(onBlur: true)
                                ->afterStateUpdated(function ($get, $set) {
                                    $amount = floatval($get('amount') ?? 0);
                                    $rate = floatval($get('exchange_rate') ?? 1);
                                    $currency = $get('currency');

                                    if ($currency === 'VES' && $rate > 0) {
                                        $set('amount_in_usd', round($amount / $rate, 2));
                                    } elseif ($currency === 'USD') {
                                        $set('amount_in_usd', $amount);
                                    }
                                }),

                            TextInput::make('exchange_rate')
                                ->label('Tasa BCV')
                                ->numeric()
                                ->default(1.0000)
                                ->required()
                                ->live(onBlur: true)
                                ->afterStateUpdated(function ($get, $set) {
                                    $amount = floatval($get('amount') ?? 0);
                                    $rate = floatval($get('exchange_rate') ?? 1);
                                    $currency = $get('currency');

                                    if ($currency === 'VES' && $rate > 0) {
                                        $set('amount_in_usd', round($amount / $rate, 2));
                                    }
                                }),

                            TextInput::make('amount_in_usd')
                                ->label('Monto Equiparable ($)')
                                ->numeric()
                                ->prefix('$')
                                ->required(),

                            TextInput::make('reference_number')
                                ->label('Nro. de Referencia')
                                ->nullable(),

                            FileUpload::make('receipt_path')
    ->label('Comprobante (Capture / Foto)')
    ->image()
    ->directory('registration-receipts')
    ->columnSpanFull()
    // Define explícitamente los MIME types aceptados:
    ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'application/pdf'])
    // Agrega mensajes de validación personalizados si falla:
    ->validationMessages([
        'mimetypes' => 'El comprobante debe ser un archivo válido (JPG, PNG, WEBP o PDF).',
        'image' => 'El archivo debe ser una imagen válida.',
    ]),
                                
                        ])->columns(2),
                ])
                ->submitAction(
                    Action::make('register')
                        ->label('Finalizar Registro')
                        ->color('success')
                        ->submit('register')
                )
            ])
            ->statePath('data');
    }

    public function register(): void
    {
        $data = $this->form->getState();

        $isAdult = $data['is_adult'] ?? false;
        $repId   = $data['existing_representative_id'] ?? null;
        
        // 1. Determinar Nombre y Correo del Usuario del Panel
        $name = $isAdult 
            ? "{$data['student_first_name']} {$data['student_last_name']}" 
            : ($repId 
                ? "Representante Existente" 
                : "{$data['rep_first_name']} {$data['rep_last_name']}");

        $rawEmail = $isAdult 
            ? ($data['student_email'] ?? null) 
            : ($data['rep_email'] ?? null);

        $email = $rawEmail ?: 'temp_' . time() . '_' . Str::random(5) . '@danzastricolor.com';

        $registrationDate = \Carbon\Carbon::parse($data['registration_date']);

        // 2. Gestionar Usuario, Representante, Estudiante, Cuotas y Pago de forma atómica
        [$user, $student, $payment] = DB::transaction(function () use ($data, $isAdult, $repId, $name, $email, $registrationDate): array {
            if (! $isAdult && $repId) {
                $responsable = Representative::findOrFail($repId);
                $user = $responsable->user;
            } else {
                $user = User::firstOrCreate(
                    ['email' => $email],
                    [
                        'name' => trim($name),
                        'email' => trim($email),
                        // Contraseña aleatoria: el acceso real se define vía enlace firmado
                        'password' => Hash::make(Str::password(16)),
                        'role' => 'student'
                    ]
                );

                if (! $isAdult) {
                    $responsable = Representative::firstOrCreate(
                        ['user_id' => $user->id],
                        [
                            'first_name' => $data['rep_first_name'],
                            'last_name' => $data['rep_last_name'],
                            'email' => $email,
                            'id_document'    => $data['rep_id_document'],
                            'phone' => $data['rep_phone'] ?? null,
                            'address' => $data['rep_address'] ?? null,
                            'docs_submitted' => $data['rep_docs'] ?? [],
                        ]
                    );
                    $repId = $responsable->id;
                }
            }

            // 3. Registrar el Estudiante
            $student = Student::create([
                'user_id' => $isAdult ? $user->id : null,
                'representative_id' => $isAdult ? null : $repId,
                'first_name' => $data['student_first_name'],
                'last_name' => $data['student_last_name'],
                'birth_date' => $data['birth_date'],
                'gender' => $data['gender'],
                'id_document' => $data['student_id_document'] ?? null,
                'email' => $data['student_email'] ?? null,
                'phone' => $data['student_phone'] ?? null,
                'is_adult' => $isAdult,
                'payment_due_day' => $registrationDate->day,
                'registration_date' => $registrationDate,
                'docs_submitted' => $data['student_docs'] ?? [],
                'status' => 'active',
            ]);

            // 4. Generar Cuotas de Colegiatura
            $fees = collect();
            for ($i = 0; $i < 12; $i++) {
                $dueDate = $registrationDate->copy()->addMonths($i);
                $fees->push(StudentFee::create([
                    'student_id' => $student->id,
                    'period' => $dueDate->format('Y-m'),
                    'amount' => $data['amount_in_usd'],
                    'due_date' => $dueDate,
                    'status' => $i === 0 ? 'paid' : 'pending',
                ]));
            }

            // 5. Registrar Pago Inicial (vinculado a la primera cuota)
            $payment = Payment::create([
                'student_id' => $student->id,
                'student_fee_id' => $fees->first()?->id,
                'payment_method' => $data['payment_method'],
                'currency' => $data['currency'],
                'amount' => $data['amount'],
                'exchange_rate' => $data['exchange_rate'],
                'amount_in_usd' => $data['amount_in_usd'],
                'reference_number' => $data['reference_number'] ?? null,
                'receipt_path' => $data['receipt_path'] ?? null,
                'status' => 'approved',
            ]);

            return [$user, $student, $payment];
        });

        // 6. Notificaciones (solo si la transacción confirmó los cambios)
        if ($user && class_exists('\App\Notifications\StudentRegisteredNotification')) {
            $user->notify(new \App\Notifications\StudentRegisteredNotification($student, $payment));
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
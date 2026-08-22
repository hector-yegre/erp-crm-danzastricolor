<?php

namespace App\Filament\Portal\Widgets;

use App\Enums\FeeStatus;
use App\Enums\PaymentMethod;
use App\Models\Payment;
use App\Models\Student;
use App\Models\StudentFee;
use App\Models\User;
use App\Suport\Roles;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;

class MyFeesTable extends TableWidget
{
    protected static ?int $sort = 2;

    public function table(Table $table): Table
    {
        $ids = auth()->user()->getAccessibleStudentIds();

        return $table
            ->heading('Mis cuotas mensuales')
            ->query(fn (): Builder => StudentFee::query()
                ->whereIn('student_id', $ids)
                ->with(['student', 'academicLevel'])
                ->orderByDesc('period'))
            ->columns([
                TextColumn::make('student.first_name')
                    ->label('Estudiante')
                    ->formatStateUsing(fn ($record) => "{$record->student?->first_name} {$record->student?->last_name}")
                    ->visible(fn (): bool => count($ids) > 1),

                TextColumn::make('period')
                    ->label('Período')
                    ->badge()
                    ->weight(FontWeight::Bold),

                TextColumn::make('academicLevel.name')
                    ->label('Nivel')
                    ->placeholder('—'),

                TextColumn::make('amount')
                    ->label('Monto')
                    ->money('USD'),

                TextColumn::make('due_date')
                    ->label('Vence')
                    ->date('d/m/Y'),

                TextColumn::make('status')
                    ->label('Estado')
                    ->badge()
                    ->color(fn (string $state): string => FeeStatus::tryFrom($state)?->getColor() ?? 'gray')
                    ->formatStateUsing(fn (string $state): string => FeeStatus::tryFrom($state)?->getLabel() ?? $state),
            ])
            ->recordActions([
                $this->submitProofAction(),
            ]);
    }

    /**
     * Acción del portal: el representante/alumno sube su comprobante de pago
     * y queda como Payment 'pending' para aprobación del personal.
     */
    private function submitProofAction(): Action
    {
        $user = auth()->user();
        $students = Student::query()->whereIn('id', $user->getAccessibleStudentIds())->get();

        return Action::make('submitProof')
            ->label('Subir Comprobante')
            ->icon('heroicon-m-arrow-up-tray')
            ->color('primary')
            ->button()
            ->visible(fn (StudentFee $record): bool => in_array(
                $record->status,
                [FeeStatus::Pending->value, FeeStatus::PartiallyPaid->value, FeeStatus::Overdue->value],
            ))
            ->form($this->proofFormSchema($user, $students))
            ->action(function (array $data) use ($user): void {
                // Validación de propiedad en servidor: nunca confiar en IDs del cliente.
                if (! $user->ownsStudent((int) $data['student_id'])) {
                    abort(403);
                }

                // El campo exchange_rate solo es visible con VES; al pagar en
                // USD Filament lo omite de $data.
                $exchangeRate = $data['currency'] === 'VES'
                    ? max(0.0001, (float) ($data['exchange_rate'] ?? 1))
                    : 1;

                $payment = Payment::create([
                    'student_id' => $data['student_id'],
                    'student_fee_id' => $data['student_fee_id'] ?? null,
                    'payment_method' => $data['payment_method'],
                    'amount' => $data['amount'],
                    'currency' => $data['currency'],
                    'exchange_rate' => $exchangeRate,
                    'amount_in_usd' => $data['currency'] === 'USD'
                        ? (float) $data['amount']
                        : round(((float) $data['amount']) / $exchangeRate, 2),
                    'reference_number' => $data['reference_number'] ?? null,
                    'receipt_path' => $data['receipt_path'],
                    'status' => 'pending',
                ]);

                // Aviso al personal en su campana del panel admin. Se refleja
                // la misma logica de isStaff(): columna users.role O roles de
                // Spatie. (whereIntegerInRaw rompia la busqueda: convertia
                // 'admin' a 0 y nadie era notificado.)
                $staff = User::query()
                    ->where(function ($query) {
                        $query->whereIn('role', Roles::staffRoleValues())
                            ->orWhereHas('roles', fn ($r) => $r->whereIn('name', Roles::staffRoleValues()));
                    })
                    ->get();

                $student = Student::find($data['student_id']);
                $studentName = $student ? "{$student->first_name} {$student->last_name}" : 'Estudiante';

                Notification::make()
                    ->warning()
                    ->icon('heroicon-m-banknotes')
                    ->title('Nuevo comprobante de pago')
                    ->body("{$studentName} · $ ".number_format((float) $payment->amount_in_usd, 2)." USD · espera aprobación.")
                    ->actions([
                        \Filament\Actions\Action::make('revisar')
                            ->label('Revisar pagos')
                            ->url('/admin/payments')
                            ->button(),
                    ])
                    ->sendToDatabase($staff);

                Notification::make()
                    ->success()
                    ->title('Comprobante enviado')
                    ->body('El personal de la academia lo revisará y aprobará en breve.')
                    ->send();
            });
    }

    /** @return array<int, \Filament\Forms\Components\Component> */
    private function proofFormSchema(User $user, object $students): array
    {
        return [
            Select::make('student_id')
                ->label('Estudiante')
                ->options($students->mapWithKeys(fn (Student $s) => [$s->id => "{$s->first_name} {$s->last_name}"]))
                ->live()
                ->required(),

            Select::make('student_fee_id')
                ->label('Cuota a pagar')
                ->options(function ($get): array {
                    $studentId = $get('student_id');

                    if (! $studentId || ! auth()->user()->ownsStudent((int) $studentId)) {
                        return [];
                    }

                    return StudentFee::query()
                        ->where('student_id', $studentId)
                        ->whereIn('status', [FeeStatus::Pending->value, FeeStatus::PartiallyPaid->value, FeeStatus::Overdue->value])
                        ->orderBy('period')
                        ->get()
                        ->mapWithKeys(fn (StudentFee $fee) => [
                            $fee->id => "{$fee->period} · \$".number_format((float) $fee->amount, 2).' · '.(FeeStatus::tryFrom($fee->status)?->getLabel() ?? $fee->status),
                        ])
                        ->all();
                })
                ->live()
                ->required(),

            Select::make('payment_method')
                ->label('Método de pago')
                ->options(PaymentMethod::class)
                ->required(),

            Select::make('currency')
                ->label('Moneda')
                ->options(['VES' => 'Bolívares (VES)', 'USD' => 'Dólares (USD)'])
                ->default('VES')
                ->live()
                ->required(),

            TextInput::make('amount')
                ->label('Monto pagado')
                ->numeric()
                ->minValue(0.01)
                ->live(onBlur: true)
                ->required(),

            TextInput::make('exchange_rate')
                ->label('Tasa BCV del día')
                ->numeric()
                ->default(1)
                ->minValue(0.0001)
                ->visible(fn ($get): bool => $get('currency') === 'VES')
                ->required(fn ($get): bool => $get('currency') === 'VES'),

            Placeholder::make('equivale')
                ->label('Equivalente')
                ->content(function ($get): string {
                    $amount = (float) ($get('amount') ?? 0);

                    if ($amount <= 0) {
                        return '$ 0.00';
                    }

                    return $get('currency') === 'USD'
                        ? '$ '.number_format($amount, 2)
                        : '$ '.number_format(round($amount / max(0.0001, (float) ($get('exchange_rate') ?: 1)), 2), 2).' USD';
                }),

            TextInput::make('reference_number')
                ->label('Referencia / Hash')
                ->maxLength(255)
                ->placeholder('N° de transferencia, Zelle, etc.'),

            FileUpload::make('receipt_path')
                ->label('Comprobante (foto, capture o PDF)')
                ->disk('public')
                ->directory('payment-receipts')
                ->maxSize(4096)
                ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'application/pdf'])
                ->validationMessages([
                    'mimetypes' => 'El comprobante debe ser JPG, PNG, WEBP o PDF.',
                ])
                ->required()
                ->columnSpanFull(),
        ];
    }
}

<?php

namespace App\Filament\Portal\Widgets;

use App\Enums\FeeStatus;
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
                ->with(['student', 'academicLevel', 'payments'])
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

                TextColumn::make('recargo')
                    ->label('Recargo')
                    ->color(fn (?StudentFee $record = null): string => ($record?->surchargeAmount() ?? 0) > 0 ? 'danger' : 'gray')
                    ->state(fn (?StudentFee $record = null): ?string => ($record?->surchargeAmount() ?? 0) > 0
                        ? '$'.number_format($record->surchargeAmount(), 2)
                        : null)
                    ->placeholder('—'),

                TextColumn::make('remaining_balance')
                    ->label('Saldo Pendiente')
                    ->color(fn (?StudentFee $record = null): string => ($record?->remainingBalance() ?? 0) > 0 ? 'primary' : 'success')
                    ->state(fn (?StudentFee $record = null): string => $record?->exonerated
                        ? 'Exonerada'
                        : '$'.number_format($record?->remainingBalance() ?? 0.0, 2)),

                TextColumn::make('due_date')
                    ->label('Vence')
                    ->date('d/m/Y'),

                TextColumn::make('status')
                    ->label('Estado')
                    ->badge()
                    ->icon(fn (?StudentFee $record = null): ?string => $record?->exonerated ? 'heroicon-m-academic-cap' : null)
                    ->color(fn (?StudentFee $record = null): ?string => $record?->exonerated
                        ? 'success'
                        : (FeeStatus::tryFrom($record?->status ?? '')?->getColor() ?? 'gray'))
                    ->formatStateUsing(fn (?StudentFee $record = null): string => $record?->exonerated
                        ? 'Exonerada'
                        : (FeeStatus::tryFrom($record?->status ?? '')?->getLabel() ?? ($record?->status ?? '—'))),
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
            ->visible(fn (StudentFee $record): bool => ! $record->exonerated && in_array(
                $record->status,
                [FeeStatus::Pending->value, FeeStatus::PartiallyPaid->value, FeeStatus::Overdue->value],
            ))
            ->fillForm(function (StudentFee $record): array {
                $rate = max(0.0001, (float) (\App\Models\Settings::instance()->default_exchange_rate ?? 1));
                $balance = $record->remainingBalance();

                return [
                    'student_id' => (string) $record->student_id,
                    'student_fee_id' => (string) $record->id,
                    'currency' => 'VES',
                    'exchange_rate' => $rate,
                    'amount' => number_format(round($balance * $rate, 2), 2, '.', ''),
                ];
            })
            ->form($this->proofFormSchema($user, $students))
            ->action(function (array $data) use ($user): void {
                $studentId = (int) $data['student_id'];
                $feeId = $data['student_fee_id'] ?? null;

                // Validación de propiedad en servidor: nunca confiar en IDs del cliente.
                if (! $user->ownsStudent($studentId)) {
                    abort(403);
                }

                $fee = $feeId ? StudentFee::find($feeId) : null;

                if ($feeId && (! $fee || $fee->exonerated || ! in_array($fee->status, [FeeStatus::Pending->value, FeeStatus::PartiallyPaid->value, FeeStatus::Overdue->value], true))) {
                    abort(422, 'La mensualidad seleccionada ya no está disponible para pago.');
                }

                if ($fee && (int) $fee->student_id !== $studentId) {
                    abort(422, 'La mensualidad no corresponde al estudiante seleccionado.');
                }

                // El campo exchange_rate solo es visible con VES; al pagar en
                // USD Filament lo omite de $data.
                $exchangeRate = $data['currency'] === 'VES'
                    ? max(0.0001, (float) ($data['exchange_rate'] ?? 1))
                    : 1;

                if ($fee) {
                    // Mensualidad: el saldo pendiente real se deriva SIEMPRE en el
                    // servidor (incluye recargo fijo menos abonos ya aprobados).
                    $baseUsd = $fee->remainingBalance();
                    $amount = $data['currency'] === 'VES'
                        ? round($baseUsd * $exchangeRate, 2)
                        : round($baseUsd, 2);
                    $amountInUsd = round($baseUsd, 2);
                } else {
                    // Pago suelto: se conserva el comportamiento previo.
                    $amount = (float) $data['amount'];
                    $amountInUsd = $data['currency'] === 'USD'
                        ? $amount
                        : round($amount / $exchangeRate, 2);
                }

                $payment = Payment::create([
                    'student_id' => $studentId,
                    'student_fee_id' => $feeId,
                    'payment_method' => $data['payment_method'],
                    'amount' => $amount,
                    'currency' => $data['currency'],
                    'exchange_rate' => $exchangeRate,
                    'amount_in_usd' => $amountInUsd,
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
                        $query->whereIn('role', Roles::adminPanelRoleValues())
                            ->orWhereHas('roles', fn ($r) => $r->whereIn('name', Roles::adminPanelRoleValues()));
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
                ->disabled(fn ($get): bool => filled($get('student_fee_id')))
                ->dehydrated()
                ->afterStateUpdated(function ($get, $set): void {
                    $set('student_fee_id', null);
                    $set('amount', null);
                })
                ->required(),

            Select::make('student_fee_id')
                ->label('Mensualidad a pagar')
                ->helperText('Selecciona la cuota para fijar el estudiante y el monto automáticamente.')
                ->options(function ($get): array {
                    $studentId = $get('student_id');

                    if (! $studentId || ! auth()->user()->ownsStudent((int) $studentId)) {
                        return [];
                    }

                    return StudentFee::query()
                        ->where('student_id', $studentId)
                        ->where('exonerated', false)
                        ->whereIn('status', [FeeStatus::Pending->value, FeeStatus::PartiallyPaid->value, FeeStatus::Overdue->value])
                        ->orderBy('period')
                        ->get()
                        ->mapWithKeys(fn (StudentFee $fee) => [
                            $fee->id => "{$fee->period} · vence {$fee->due_date->format('d/m/Y')} · \$".number_format((float) $fee->amount, 2)
                                .($fee->surchargeAmount() > 0 ? ' · + Recargo \$'.number_format($fee->surchargeAmount(), 2) : '')
                                .' · '.(FeeStatus::tryFrom($fee->status)?->getLabel() ?? $fee->status),
                        ])
                        ->all();
                })
                ->live()
                ->afterStateUpdated(function ($get, $set): void {
                    $feeId = $get('student_fee_id');

                    if (! filled($feeId)) {
                        $set('student_id', null);
                        $set('amount', null);

                        return;
                    }

                    $fee = StudentFee::find($feeId);

                    if (! $fee || ! auth()->user()->ownsStudent((int) $fee->student_id)) {
                        $set('student_fee_id', null);

                        return;
                    }

                    $this->syncAmountFromFee($get, $set);
                })
                ->required(),

            Select::make('payment_method')
                ->label('Método de pago')
                ->options(fn () => \App\Models\PaymentChannel::formOptions())
                ->searchable()
                ->live()
                ->required(),

            Placeholder::make('payment_channel_details')
                ->label('Datos para realizar el pago')
                ->content(fn ($get): ?\Illuminate\Support\HtmlString => \App\Models\PaymentChannel::paymentDetailsHtml($get('payment_method')))
                ->visible(fn ($get): bool => filled($get('payment_method')))
                ->columnSpanFull(),

            Select::make('currency')
                ->label('Moneda')
                ->options(['VES' => 'Bolívares (VES)', 'USD' => 'Dólares (USD)'])
                ->default('VES')
                ->live()
                ->afterStateUpdated(function ($get, $set): void {
                    if (filled($get('student_fee_id'))) {
                        $this->syncAmountFromFee($get, $set);
                    }
                })
                ->required(),

            TextInput::make('amount')
                ->label('Monto a pagar')
                ->numeric()
                ->minValue(0.01)
                ->live(onBlur: true)
                ->disabled(fn ($get): bool => filled($get('student_fee_id')))
                ->dehydrated()
                ->helperText(fn ($get): ?string => filled($get('student_fee_id'))
                    ? 'Fijado por la mensualidad seleccionada.'
                    : null)
                ->required(),

            TextInput::make('exchange_rate')
                ->label('Tasa BCV del día')
                ->numeric()
                ->default(fn () => \App\Models\Settings::instance()->default_exchange_rate)
                ->minValue(0.0001)
                ->live(onBlur: true)
                ->afterStateUpdated(function ($get, $set): void {
                    if (filled($get('student_fee_id'))) {
                        $this->syncAmountFromFee($get, $set);
                    }
                })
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

    /**
     * Precarga el estudiante y el monto a partir de la mensualidad seleccionada.
     * El monto se deriva del valor de la cuota según la moneda elegida (VES/USD).
     *
     * @param  callable  $get  Resolvedor de estado del formulario.
     * @param  callable  $set  Manejador de estado del formulario.
     */
    private function syncAmountFromFee(callable $get, callable $set): void
    {
        $feeId = $get('student_fee_id');

        if (! filled($feeId)) {
            return;
        }

        $fee = StudentFee::find($feeId);

        if (! $fee) {
            return;
        }

        $currency = $get('currency') ?: 'USD';
        $rate = $currency === 'VES'
            ? max(0.0001, (float) ($get('exchange_rate') ?: 1))
            : 1;

        // Base en USD: saldo pendiente real (monto + recargo - abonado).
        $baseUsd = $fee->exonerated ? (float) $fee->amount : $fee->remainingBalance();
        $amount = $currency === 'VES'
            ? round($baseUsd * $rate, 2)
            : round($baseUsd, 2);

        $set('student_id', (string) $fee->student_id);
        $set('amount', number_format($amount, 2, '.', ''));
    }
}

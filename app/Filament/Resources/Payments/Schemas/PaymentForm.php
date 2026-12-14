<?php

namespace App\Filament\Resources\Payments\Schemas;

use App\Enums\FeeStatus;
use App\Enums\PaymentStatus;
use App\Models\CourseClass;
use App\Models\Payment;
use App\Models\StudentFee;
use App\Services\CourseClassPaymentService;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PaymentForm
{
    public static function getFormPayment(bool $isWizard = false): array
    {
        $fields = [];

        if ($isWizard) {
            $fields[] = Placeholder::make('cuota_inicial')
                ->label('Cuota inicial de inscripción')
                ->content(function (): string {
                    $monthly = (float) \App\Models\Settings::instance()->default_monthly_fee;

                    return filled($monthly) && $monthly > 0
                        ? 'El monto de inscripción corresponde al primer mes: <strong>$ '.number_format($monthly, 2).' USD</strong>.'
                        : 'No hay mensualidad parametrizada: define la mensualidad en el paso 1 o en Configuración.';
                })
                ->columnSpanFull();
        }

        if (! $isWizard) {
            $fields[] = Select::make('student_id')
                ->label('Estudiante')
                ->options(fn () => \App\Models\Student::query()
                    ->get()
                    ->mapWithKeys(fn ($student) => [
                        $student->id => "{$student->first_name} {$student->last_name} (C.I: " . ($student->id_document ?? 'Sin CI') . ")"
                    ])
                )
                ->searchable()
                ->preload()
                ->live()
                ->disabled(fn ($get): bool => filled($get('reason_id')) && $get('reason_id') !== 'other')
                ->dehydrated()
                ->afterStateUpdated(function ($get, $set): void {
                    $set('reason_id', null);
                    $set('concept', null);
                    $set('amount', null);
                    $set('amount_in_usd', null);
                })
                ->required();

            $fields[] = Select::make('reason_id')
                ->label('Razón / Cuota a Pagar')
                ->placeholder('Selecciona la razón a cobrar')
                ->options(fn ($get): array => self::reasonOptions($get('student_id')))
                ->searchable()
                ->preload()
                ->live()
                ->nullable()
                ->helperText('Lista todo lo pendiente del estudiante: mensualidades, costos de clases eventuales y otras razones. Al elegir una razón se carga su costo automáticamente.')
                ->afterStateUpdated(function ($get, $set): void {
                    $reason = $get('reason_id');

                    if (! filled($reason) || $reason === 'other') {
                        $set('concept', null);
                        $set('amount', null);
                        $set('amount_in_usd', null);
                    }

                    static::recalculateAmount($get, $set);
                });

            $fields[] = TextInput::make('concept')
                ->label('Concepto / Razón del Pago')
                ->placeholder('Ej: Costo de evento, inscripción, venta, etc.')
                ->required(fn ($get): bool => $get('reason_id') === 'other')
                ->disabled(fn ($get): bool => filled($get('reason_id')) && $get('reason_id') !== 'other')
                ->dehydrated()
                ->columnSpanFull();
        }

        $fields = array_merge($fields, [
            Select::make('payment_method')
                ->label('Método de Pago')
                ->options(fn () => \App\Models\PaymentChannel::formOptions())
                ->searchable()
                ->live()
                ->helperText('Canal parametrizado en Canales de Pago (Cuentas por Cobrar).')
                ->required(),

            Placeholder::make('payment_channel_details')
                ->label('Datos para el Depósito')
                ->content(fn ($get): ?\Illuminate\Support\HtmlString => \App\Models\PaymentChannel::paymentDetailsHtml($get('payment_method')))
                ->visible(fn ($get): bool => filled($get('payment_method')))
                ->columnSpanFull(),

            Select::make('currency')
                ->label('Moneda de Pago')
                ->options([
                    'VES' => 'Bolívares (VES)',
                    'USD' => 'Dólares (USD)',
                    'EUR' => 'Euros (EUR)',
                ])
                ->default('VES')
                ->live()
                ->afterStateUpdated(fn ($get, $set) => static::recalculateAmount($get, $set))
                ->required(),

            TextInput::make('amount')
                ->label('Monto a Cobrar')
                ->numeric()
                ->live(onBlur: true)
                ->default(fn () => $isWizard
                    ? ((float) \App\Models\Settings::instance()->default_monthly_fee ?: null)
                    : null)
                ->disabled(fn ($get): bool => filled($get('reason_id')) && $get('reason_id') !== 'other')
                ->dehydrated()
                ->helperText(fn ($get): ?string => filled($get('reason_id')) && $get('reason_id') !== 'other'
                    ? 'Fijado por la razón seleccionada.'
                    : ($isWizard ? 'Cuota inicial = primer mes. Si lo dejas así se usa la mensualidad del paso 1.' : 'Ingresa el monto si no proviene de una razón.'))
                ->afterStateUpdated(fn ($get, $set) => static::recalculateAmount($get, $set))
                ->required(),

            TextInput::make('exchange_rate')
                ->label('Tasa de Cambio (BCV)')
                ->numeric()
                ->default(fn () => \App\Models\Settings::instance()->default_exchange_rate)
                ->live(onBlur: true)
                ->afterStateUpdated(fn ($get, $set) => static::recalculateAmount($get, $set))
                ->required(),

            TextInput::make('amount_in_usd')
                ->label('Monto Equivalente en USD')
                ->numeric()
                ->prefix('$')
                ->readOnly()
                ->dehydrated()
                ->required(),

            TextInput::make('reference_number')
                ->label('Número de Referencia / Hash')
                ->placeholder('Ref. Pago Móvil, Zelle o Binance')
                ->required(),

            Select::make('status')
                ->label('Decisión de Caja (Pendiente o Pagado)')
                ->options(PaymentStatus::class)
                ->default(PaymentStatus::Pending)
                ->helperText('Pendiente = queda en revisión. Pagado (Aprobado) = se notifica al representante/estudiante y se envía el recibo/factura por correo.')
                ->required(),

            FileUpload::make('receipt_path')
                ->label('Comprobante (Capture / Foto / PDF)')
                ->disk('public')
                ->directory('payment-receipts')
                ->maxSize(4096)
                ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'application/pdf'])
                ->validationMessages([
                    'mimetypes' => 'El comprobante debe ser JPG, PNG, WEBP o PDF.',
                ])
                ->nullable()
                ->columnSpanFull(),

            Textarea::make('rejection_reason')
                ->label('Motivo de Rechazo (Opcional)')
                ->required(fn ($get): bool => static::statusValue($get) === 'rejected')
                ->visible(fn ($get): bool => static::statusValue($get) === 'rejected')
                ->nullable()
                ->columnSpanFull(),
        ]);

        return $fields;
    }

    public static function configure(Schema $schema): Schema
    {
        return $schema->components(self::getFormPayment());
    }

    /**
     * Opciones cobrables del estudiante: mensualidades pendientes, costos por
     * costo adicional de clases eventuales y una opción libre de concepto.
     */
    private static function reasonOptions(?string $studentId): array
    {
        if (! $studentId) {
            return [];
        }

        $options = [];

        foreach (StudentFee::query()
            ->with('payments')
            ->where('student_id', $studentId)
            ->whereIn('status', [FeeStatus::Pending->value, FeeStatus::PartiallyPaid->value, FeeStatus::Overdue->value])
            ->where('exonerated', false)
            ->orderBy('period')
            ->get() as $fee) {
            $remaining = $fee->remainingBalance();
            $label = "Mensualidad {$fee->period} · vence {$fee->due_date->format('d/m/Y')} · Saldo \$".number_format($remaining, 2)
                .($fee->surchargeAmount() > 0 ? ' (incl. recargo $'.number_format($fee->surchargeAmount(), 2).')' : '')
                .' · '.(FeeStatus::tryFrom($fee->status)?->getLabel() ?? $fee->status);

            $options['fee:'.$fee->id] = $label;
        }

        $rows = DB::table('course_class_students as ccs')
            ->join('course_classes as cc', 'cc.id', '=', 'ccs.course_class_id')
            ->where('ccs.student_id', $studentId)
            ->where('ccs.is_active', true)
            ->where('ccs.exonerated', false)
            ->where('cc.type', 'temporary')
            ->where('cc.has_extra_cost', true)
            ->where('cc.extra_cost_amount', '>', 0)
            ->select('ccs.id as enrollment_id', 'cc.name', 'cc.extra_cost_label', 'cc.extra_cost_amount', 'ccs.payment_id')
            ->get();

        foreach ($rows as $row) {
            $covered = $row->payment_id
                && Payment::find($row->payment_id)?->status === PaymentStatus::Approved->value;

            if ($covered) {
                continue;
            }

            $label = "Clase {$row->name} · Costo adicional · \$".number_format((float) $row->extra_cost_amount, 2);

            if ($row->payment_id) {
                $label .= ' · Pendiente de cobro';
            }

            $options['class_cost:'.$row->enrollment_id] = $label;
        }

        $options['other'] = 'Otra razón (monto libre)';

        return $options;
    }

    protected static function calculateUsdEquivalent($get, $set): void
    {
        $amount = (float) $get('amount');
        $rate = (float) $get('exchange_rate');
        $currency = $get('currency');

        if (! $amount) {
            $set('amount_in_usd', null);

            return;
        }

        if ($currency === 'USD') {
            $set('amount_in_usd', number_format($amount, 2, '.', ''));

            return;
        }

        if ($rate > 0) {
            $usdAmount = round($amount / $rate, 2);
            $set('amount_in_usd', number_format($usdAmount, 2, '.', ''));
        } else {
            $set('amount_in_usd', null);
        }
    }

    /**
     * Resuelve la razón seleccionada a estudiante, concepto y monto base en USD.
     */
    private static function resolveReasonRow(string $reason): ?array
    {
        if (str_starts_with($reason, 'fee:')) {
            $fee = StudentFee::query()->with('payments')->find((int) substr($reason, 4));

            if (! $fee || $fee->exonerated || $fee->status === FeeStatus::Paid->value) {
                return null;
            }

            return [
                'student_id' => $fee->student_id,
                'concept' => "Mensualidad · {$fee->period}",
                'baseUsd' => $fee->remainingBalance(),
            ];
        }

        if (str_starts_with($reason, 'class_cost:')) {
            $enrollment = DB::table('course_class_students')
                ->where('id', (int) substr($reason, 11))
                ->first();

            $class = $enrollment ? CourseClass::find($enrollment->course_class_id) : null;

            if (! $enrollment || ! $class || ! $class->has_extra_cost
                || $class->type !== 'temporary' || (float) ($class->extra_cost_amount ?? 0) <= 0
                || (bool) $enrollment->exonerated || ! $enrollment->is_active) {
                return null;
            }

            return [
                'student_id' => $enrollment->student_id,
                'concept' => CourseClassPaymentService::conceptFor($class),
                'baseUsd' => (float) $class->extra_cost_amount,
            ];
        }

        return null;
    }

    protected static function recalculateAmount($get, $set): void
    {
        $reason = $get('reason_id');
        $row = filled($reason) && $reason !== 'other' ? static::resolveReasonRow($reason) : null;

        if (! $row) {
            static::calculateUsdEquivalent($get, $set);

            return;
        }

        $currency = $get('currency') ?: 'USD';
        $rate = $currency === 'VES'
            ? max(0.0001, (float) ($get('exchange_rate') ?: 1))
            : 1;

        $baseUsd = (float) $row['baseUsd'];

        $set('student_id', (string) $row['student_id']);
        $set('concept', $row['concept']);
        $set('amount', number_format(
            $currency === 'VES' ? round($baseUsd * $rate, 2) : round($baseUsd, 2),
            2,
            '.',
            '',
        ));
        $set('amount_in_usd', number_format(round($baseUsd, 2), 2, '.', ''));
    }

    /**
     * Valor de la decisión como string (el Select de estado entrega BackedEnum).
     */
    private static function statusValue($get): ?string
    {
        $status = $get('status');

        return $status instanceof \BackedEnum ? $status->value : $status;
    }

    /**
     * Reforzamiento en servidor: todo pago vinculado a una razón (mensualidad o
     * costo de clase) deriva su estudiante, concepto y monto SIEMPRE de esa
     * razón. La decisión de caja 'approved' fija el usuario y la fecha.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function enforceReason(array $data): array
    {
        $reason = $data['reason_id'] ?? null;
        $currency = $data['currency'] ?? 'USD';
        $rate = $currency === 'VES'
            ? max(0.0001, (float) ($data['exchange_rate'] ?? 1))
            : 1;

        $status = $data['status'] ?? null;

        if ($status instanceof \BackedEnum) {
            $status = $status->value;
            $data['status'] = $status;
        }

        $data['exchange_rate'] = $rate;
        $data['student_fee_id'] = null;
        $data['course_class_students_id'] = null;

        if ($reason === 'other') {
            if (blank($data['concept'] ?? null)) {
                throw ValidationException::withMessages(['data.concept' => 'Indica el concepto de la razón a cobrar.']);
            }
        } elseif (filled($reason)) {
            $row = static::resolveReasonRow($reason);

            if (! $row) {
                throw ValidationException::withMessages(['data.reason_id' => 'La razón seleccionada ya no es cobrable.']);
            }

            $data['student_id'] = $row['student_id'];

            if (str_starts_with($reason, 'fee:')) {
                $data['student_fee_id'] = (int) substr($reason, 4);
            } else {
                $data['student_fee_id'] = null;
                $data['course_class_students_id'] = (int) substr($reason, 11);
            }

            $data['concept'] = $row['concept'];
            $data['amount_in_usd'] = round((float) $row['baseUsd'], 2);
            $data['amount'] = $currency === 'VES'
                ? round((float) $row['baseUsd'] * $rate, 2)
                : round((float) $row['baseUsd'], 2);
        }

        if ($status === PaymentStatus::Approved->value) {
            $data['rejection_reason'] = null;
            $data['approved_by'] = $data['approved_by'] ?? auth()->id();
            $data['approved_at'] = $data['approved_at'] ?? now();
        }

        if ($status === PaymentStatus::Rejected->value && blank($data['rejection_reason'] ?? null)) {
            throw ValidationException::withMessages(['data.rejection_reason' => 'Indica el motivo del rechazo.']);
        }

        return $data;
    }

    /**
     * Enlaza el pago a su inscripción de clase eventual (course_class_students).
     * Si la inscripción ya tenía un cargo pendiente auto-generado, lo sustituye
     * por este pago de caja (el pendiente se descarta). Sin razón de clase,
     * desvincula cualquier pivote que apunte al pago.
     */
    public static function linkClassCostEnrollment(Payment $payment, ?string $enrollmentId): void
    {
        DB::table('course_class_students')
            ->where('payment_id', $payment->id)
            ->update(['payment_id' => null]);

        if (! $enrollmentId) {
            return;
        }

        $enrollment = DB::table('course_class_students')
            ->where('id', (int) $enrollmentId)
            ->first();

        if (! $enrollment) {
            return;
        }

        DB::table('course_class_students')
            ->where('id', (int) $enrollmentId)
            ->update(['payment_id' => $payment->id]);

        if ($enrollment->payment_id && (int) $enrollment->payment_id !== $payment->id) {
            $previous = Payment::find($enrollment->payment_id);

            if ($previous && $previous->status === PaymentStatus::Pending->value) {
                $previous->delete();
            }
        }
    }
}
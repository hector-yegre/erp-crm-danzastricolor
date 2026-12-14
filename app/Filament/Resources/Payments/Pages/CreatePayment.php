<?php

namespace App\Filament\Resources\Payments\Pages;

use App\Enums\PaymentStatus;
use App\Filament\Resources\Payments\PaymentResource;
use App\Filament\Resources\Payments\Schemas\PaymentForm;
use App\Models\Settings;
use App\Models\StudentFee;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreatePayment extends CreateRecord
{
    protected static string $resource = PaymentResource::class;

    public function mount(): void
    {
        parent::mount();

        $studentId = request()->integer('student_id') ?: null;
        $feeId = request()->integer('student_fee_id') ?: null;

        if (! $studentId && ! $feeId) {
            return;
        }

        $prefill = [
            'currency' => 'VES',
            'exchange_rate' => Settings::instance()->default_exchange_rate,
            'status' => PaymentStatus::Approved->value,
        ];

        if ($feeId) {
            $fee = StudentFee::find($feeId);
            if ($fee && ! $fee->exonerated && $fee->status !== 'paid') {
                $balance = $fee->remainingBalance();
                $rate = max(0.0001, (float) $prefill['exchange_rate']);
                $prefill['student_id'] = (string) $fee->student_id;
                $prefill['reason_id'] = 'fee:'.$fee->id;
                $prefill['concept'] = "Mensualidad · {$fee->period}";
                $prefill['amount_in_usd'] = number_format($balance, 2, '.', '');
                $prefill['amount'] = number_format(round($balance * $rate, 2), 2, '.', '');
            }
        } elseif ($studentId) {
            $prefill['student_id'] = (string) $studentId;
        }

        $this->form->fill($prefill);
    }

    /**
     * Reforzamiento en servidor: estudiante, concepto y monto se derivan de la
     * razón seleccionada (mensualidad o costo de clase), sin confiar en el
     * estado del frontend.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return PaymentForm::enforceReason($data);
    }

    protected function handleRecordCreation(array $data): Model
    {
        $enrollmentId = $data['course_class_students_id'] ?? null;

        $record = parent::handleRecordCreation($data);

        PaymentForm::linkClassCostEnrollment($record, $enrollmentId !== null ? (string) $enrollmentId : null);

        return $record;
    }
}

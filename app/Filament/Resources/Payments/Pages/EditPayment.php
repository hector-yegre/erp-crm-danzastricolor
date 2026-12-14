<?php

namespace App\Filament\Resources\Payments\Pages;

use App\Filament\Resources\Payments\PaymentResource;
use App\Filament\Resources\Payments\Schemas\PaymentForm;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditPayment extends EditRecord
{
    protected static string $resource = PaymentResource::class;

    /**
     * Rehidrata la razón a partir del pago guardado para que el selector
     * muestre la relación actual (mensualidad, costo de clase u otra razón).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $record = $this->getRecord();

        if ($record->student_fee_id) {
            $data['reason_id'] = 'fee:'.$record->student_fee_id;
        } elseif ($record->courseClassEnrollments()->exists()) {
            $data['reason_id'] = 'class_cost:'.$record->courseClassEnrollments()->first()->id;
        } elseif (filled($record->concept)) {
            $data['reason_id'] = 'other';
        }

        return $data;
    }

    /**
     * Reforzamiento en servidor: igual que en creación, la razón manda sobre
     * estudiante, concepto y monto.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        return PaymentForm::enforceReason($data);
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $enrollmentId = $data['course_class_students_id'] ?? null;

        $record = parent::handleRecordUpdate($record, $data);

        PaymentForm::linkClassCostEnrollment($record, $enrollmentId !== null ? (string) $enrollmentId : null);

        return $record;
    }

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
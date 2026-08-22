<?php

namespace App\Models;

use App\Events\PaymentApproved;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    protected $fillable = [
        'student_id',
        'student_fee_id',
        'payment_method',
        'amount',
        'currency',
        'exchange_rate',
        'amount_in_usd',
        'reference_number',
        'receipt_path',
        'status',
        'approved_by',
        'approved_at',
        'rejection_reason',
    ];

    protected static function booted(): void
    {
        // Dispara PaymentApproved cuando cambia el estado de aprobación de forma
        // relevante para la conciliación: creación aprobada, transición hacia
        // 'approved', o salida de 'approved' (rechazo/reapertura revierte la cuota).
        static::saved(function (Payment $payment): void {
            if (! ($payment->wasRecentlyCreated || $payment->wasChanged('status'))) {
                return;
            }

            $isApproved = $payment->status === 'approved';
            $leftApproved = ! $isApproved && $payment->getOriginal('status') === 'approved';

            if ($isApproved || $leftApproved) {
                event(new PaymentApproved($payment));
            }
        });
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function studentFee(): BelongsTo
    {
        return $this->belongsTo(StudentFee::class, 'student_fee_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}

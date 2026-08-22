<?php

namespace App\Models;

use App\Events\PaymentApproved;
use App\Events\PaymentStatusChanged;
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
        static::saved(function (Payment $payment): void {
            if (! ($payment->wasRecentlyCreated || $payment->wasChanged('status'))) {
                return;
            }

            $to = $payment->status;
            $from = $payment->wasRecentlyCreated ? null : $payment->getOriginal('status');

            // Conciliación de cuota: entrada a 'approved' o salida de 'approved'.
            $reconcile = $to === 'approved' || ($from === 'approved' && $to !== 'approved');
            if ($reconcile) {
                event(new PaymentApproved($payment));
            }

            // Notificación a la familia cuando hay decisión sobre su comprobante.
            event(new PaymentStatusChanged($payment, $from, $to));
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

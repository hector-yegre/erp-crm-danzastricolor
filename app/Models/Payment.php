<?php

namespace App\Models;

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

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
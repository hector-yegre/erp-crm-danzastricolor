<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Student extends Model
{
    protected $fillable = [
        'first_name',
        'last_name',
        'birth_date',
        'id_document',
        'email',
        'phone',
        'payment_due_day',
        'status',
        'representative_id',
        'user_id',
    ];

    public function representative(): BelongsTo
    {
        return $this->belongsTo(Representative::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }
}
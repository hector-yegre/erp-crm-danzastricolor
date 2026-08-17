<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes; 
class Student extends Model
{
    use SoftDeletes;
    protected $guarded = [];
    protected $fillable = [
        'user_id',
        'representative_id',
        'first_name',
        'last_name',
        'id_document',
        'email',
        'phone',
        'gender',
        'birth_date',
        'payment_due_day',
        'status',
        'is_adult',
        'registration_date',
        'docs_submitted',
    ];

    protected $casts = [
        'birth_date' => 'date',
        'registration_date' => 'date',
        'is_adult' => 'boolean',
        'docs_submitted' => 'array',
    ];

    public function representative(): BelongsTo
    {
        return $this->belongsTo(Representative::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function fees(): HasMany
    {
        return $this->hasMany(StudentFee::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }
}
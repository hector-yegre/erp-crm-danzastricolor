<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
class Representative extends Model
{
    
    protected $fillable = [
        'first_name',
        'last_name',
        'id_document',
        'phone',
        'email',
        'address',
    ];

    public function students(): HasMany
    {
        return $this->hasMany(Student::class);
    }
}

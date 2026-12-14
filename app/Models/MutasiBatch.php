<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MutasiBatch extends Model
{
    protected $fillable = [
        'original_name',
        'bank_code',
        'bank_account_id',
        'account_number',
        'account_name',
        'period',
        'imported_count',
        'skipped_duplicate_count',
    ];

    public function transactions(): HasMany
    {
        return $this->hasMany(MutasiTransaction::class);
    }

    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class);
    }
}

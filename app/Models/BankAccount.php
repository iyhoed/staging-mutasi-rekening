<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BankAccount extends Model
{
    protected $fillable = ['bank_code', 'account_number', 'account_name', 'coa_code'];

    public function mutasiBatches(): HasMany
    {
        return $this->hasMany(MutasiBatch::class);
    }

    public function coaAccount(): BelongsTo
    {
        return $this->belongsTo(ChartOfAccount::class, 'coa_code', 'code');
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MutasiTransaction extends Model
{
    protected $fillable = [
        'mutasi_batch_id',
        'dedup_key',
        'trx_date',
        'trx_no',
        'dc',
        'branch',
        'nominal_display',
        'nominal_dot',
        'nominal_comma',
        'description',
        'balance',
        'is_inputted',
        'inputted_at',
    ];

    protected function casts(): array
    {
        return [
            'is_inputted' => 'boolean',
            'inputted_at' => 'datetime',
        ];
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(MutasiBatch::class, 'mutasi_batch_id');
    }
}
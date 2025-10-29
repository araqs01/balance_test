<?php

namespace App\Models;

use App\Enums\TransactionType;
use Illuminate\Database\Eloquent\Model;

class Transaction extends Model
{
    protected $fillable = [
        'group_id','user_id','type','amount','counterparty_user_id','comment'
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'type'   => TransactionType::class,
    ];

    public function user(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

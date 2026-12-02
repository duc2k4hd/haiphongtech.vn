<?php

namespace App\Models\StaffTracking;

use Illuminate\Database\Eloquent\Model;

class StaffWalletTransaction extends Model
{
    protected $table = 'st_wallet_transactions';

    protected $fillable = [
        'wallet_id',
        'emp_code',
        'transaction_type',
        'amount',
        'available_balance_after',
        'held_balance_after',
        'reference_type',
        'reference_id',
        'description',
    ];

    protected $casts = [
        'wallet_id'               => 'integer',
        'amount'                  => 'decimal:2',
        'available_balance_after' => 'decimal:2',
        'held_balance_after'      => 'decimal:2',
    ];
}

<?php

namespace App\Models\StaffTracking;

use Illuminate\Database\Eloquent\Model;

class StaffWithdrawal extends Model
{
    protected $table = 'st_withdrawals';

    protected $fillable = [
        'withdrawal_code',
        'emp_code',
        'wallet_id',
        'bank_account_id',
        'amount',
        'bank_code',
        'bank_name',
        'account_number',
        'account_name',
        'status',
        'requested_at',
        'approved_at',
        'approved_by',
        'processed_at',
        'paid_at',
        'rejected_at',
        'rejected_by',
        'rejection_reason',
        'cancelled_at',
        'failed_at',
        'failure_reason',
        'sepay_transaction_id',
        'version',
    ];

    protected $casts = [
        'wallet_id'       => 'integer',
        'bank_account_id' => 'integer',
        'amount'          => 'decimal:2',
        'requested_at'    => 'datetime',
        'approved_at'     => 'datetime',
        'processed_at'    => 'datetime',
        'paid_at'         => 'datetime',
        'rejected_at'     => 'datetime',
        'cancelled_at'    => 'datetime',
        'failed_at'       => 'datetime',
        'version'         => 'integer',
    ];
}

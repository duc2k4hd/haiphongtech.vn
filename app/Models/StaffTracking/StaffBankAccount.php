<?php

namespace App\Models\StaffTracking;

use Illuminate\Database\Eloquent\Model;

class StaffBankAccount extends Model
{
    protected $table = 'st_bank_accounts';

    protected $fillable = [
        'emp_code',
        'phone',
        'bank_code',
        'bank_name',
        'account_number',
        'account_name',
        'is_default',
    ];

    protected $casts = [
        'is_default' => 'boolean',
    ];
}

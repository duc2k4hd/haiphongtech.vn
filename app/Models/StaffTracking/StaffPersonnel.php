<?php

namespace App\Models\StaffTracking;

use Illuminate\Database\Eloquent\Model;

class StaffPersonnel extends Model
{
    protected $table = 'st_personnel';

    protected $fillable = [
        'user_name',
        'emp_code',
        'class_code',
        'team',
        'phone',
        'custom_rate',
        'custom_daily_limit',
        'bank_code',
        'account_number',
        'account_name',
    ];

    protected $casts = [
        'custom_rate'        => 'decimal:2',
        'custom_daily_limit' => 'integer',
    ];

    public function trafficLogs()
    {
        return $this->hasMany(StaffTrafficLog::class, 'emp_code', 'emp_code');
    }

    public function wallet()
    {
        return $this->hasOne(StaffWallet::class, 'emp_code', 'emp_code');
    }
}

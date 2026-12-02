<?php

namespace App\Models\StaffTracking;

use Illuminate\Database\Eloquent\Model;

class StaffPayout extends Model
{
    protected $table = 'st_payouts';

    protected $fillable = [
        'emp_code',
        'user_name',
        'phone',
        'assignment_id',
        'period_type',
        'period_value',
        'kpi_target',
        'kpi_achieved',
        'payout_rate',
        'paid_achieved',
        'amount',
        'paid_amount',
        'status',
        'paid_at',
        'last_paid_at',
        'sepay_transaction_id',
        'qr_code',
        'qr_expires_at',
        'bidv_order_id',
    ];

    protected $casts = [
        'assignment_id' => 'integer',
        'kpi_target'    => 'integer',
        'kpi_achieved'  => 'integer',
        'paid_achieved' => 'integer',
        'payout_rate'   => 'decimal:2',
        'amount'        => 'decimal:2',
        'paid_amount'   => 'decimal:2',
        'paid_at'       => 'datetime',
        'last_paid_at'  => 'datetime',
        'qr_expires_at' => 'datetime',
    ];

    public function assignment()
    {
        return $this->belongsTo(StaffAssignment::class, 'assignment_id');
    }
}

<?php

namespace App\Models\StaffTracking;

use Illuminate\Database\Eloquent\Model;

class StaffBehaviorLog extends Model
{
    public $timestamps = false;

    protected $table = 'st_behavior_logs';

    protected $fillable = [
        'traffic_log_id',
        'emp_code',
        'event_type',
        'event_data',
        'offset_seconds',
        'event_time',
    ];

    protected $casts = [
        'event_data'     => 'array',
        'offset_seconds' => 'integer',
        'event_time'     => 'datetime',
    ];
}

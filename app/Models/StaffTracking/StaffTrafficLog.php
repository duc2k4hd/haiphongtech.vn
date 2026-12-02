<?php

namespace App\Models\StaffTracking;

use Illuminate\Database\Eloquent\Model;

class StaffTrafficLog extends Model
{
    protected $table = 'st_traffic_logs';

    protected $fillable = [
        'session_id',
        'device_id',
        'assignment_id',
        'user_name',
        'emp_code',
        'class_code',
        'team',
        'ip',
        'user_agent',
        'device_type',
        'browser',
        'url',
        'page_path',
        'referrer',
        'initial_referrer',
        'duration',
        'max_scroll',
        'is_valid',
        'invalid_reason',
    ];

    protected $casts = [
        'assignment_id' => 'integer',
        'duration'      => 'integer',
        'max_scroll'    => 'integer',
        'is_valid'      => 'boolean',
    ];

    public function behaviors()
    {
        return $this->hasMany(StaffBehaviorLog::class, 'traffic_log_id')->orderBy('offset_seconds');
    }

    public function assignment()
    {
        return $this->belongsTo(StaffAssignment::class, 'assignment_id');
    }
}

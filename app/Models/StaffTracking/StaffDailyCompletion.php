<?php

namespace App\Models\StaffTracking;

use Illuminate\Database\Eloquent\Model;

class StaffDailyCompletion extends Model
{
    protected $table = 'st_daily_completions';

    protected $fillable = [
        'assignment_id',
        'emp_code',
        'date',
        'status',
        'locked_target',
        'achieved',
        'created_by',
    ];

    protected $casts = [
        'assignment_id' => 'integer',
        'locked_target' => 'integer',
        'achieved'      => 'integer',
        'date'          => 'date:Y-m-d',
    ];
}

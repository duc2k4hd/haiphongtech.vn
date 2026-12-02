<?php

namespace App\Models\StaffTracking;

use Illuminate\Database\Eloquent\Model;

class StaffRoundRobinAllocation extends Model
{
    protected $table = 'st_round_robin_allocations';

    protected $fillable = [
        'assignment_id',
        'date',
        'emp_code',
        'allocated_paths',
    ];

    protected $casts = [
        'assignment_id'   => 'integer',
        'date'            => 'date:Y-m-d',
        'allocated_paths' => 'array',
    ];
}

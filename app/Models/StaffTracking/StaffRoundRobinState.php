<?php

namespace App\Models\StaffTracking;

use Illuminate\Database\Eloquent\Model;

class StaffRoundRobinState extends Model
{
    protected $table = 'st_round_robin_state';

    protected $fillable = [
        'assignment_id',
        'current_cursor',
        'last_item_id',
        'cycle_count',
        'round_number',
        'version',
    ];

    protected $casts = [
        'assignment_id'  => 'integer',
        'current_cursor' => 'integer',
        'cycle_count'    => 'integer',
        'round_number'   => 'integer',
        'version'        => 'integer',
    ];
}

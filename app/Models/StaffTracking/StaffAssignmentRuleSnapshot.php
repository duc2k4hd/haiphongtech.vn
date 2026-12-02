<?php

namespace App\Models\StaffTracking;

use Illuminate\Database\Eloquent\Model;

class StaffAssignmentRuleSnapshot extends Model
{
    protected $table = 'st_assignment_rule_snapshots';

    protected $fillable = [
        'assignment_id',
        'effective_until',
        'rule_payload',
    ];

    protected $casts = [
        'effective_until' => 'datetime',
        'rule_payload'    => 'array',
    ];
}

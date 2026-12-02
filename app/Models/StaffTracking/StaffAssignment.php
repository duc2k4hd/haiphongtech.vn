<?php

namespace App\Models\StaffTracking;

use Illuminate\Database\Eloquent\Model;

class StaffAssignment extends Model
{
    protected $table = 'st_assignments';

    protected $fillable = [
        'title',
        'created_by',
        'status',
        'period_type',
        'period_value',
        'assign_scope',
        'target_type',
        'target_value',
        'product_selection',
        'product_ids',
        'category_ids',
        'allowed_paths',
        'all_historical_paths',
        'phases_data',
        'holidays',
        'allow_sunday',
        'allow_holiday',
        'payout_rate',
        'daily_links_limit',
        'staff_limits',
        'staff_rates',
        'kpi_target',
        'version',
    ];

    protected $casts = [
        'phases_data'       => 'array',
        'holidays'          => 'array',
        'allow_sunday'      => 'boolean',
        'allow_holiday'     => 'boolean',
        'payout_rate'       => 'decimal:2',
        'daily_links_limit' => 'integer',
        'staff_limits'      => 'array',
        'staff_rates'       => 'array',
        'kpi_target'        => 'integer',
        'version'           => 'integer',
    ];

    public function snapshots()
    {
        return $this->hasMany(StaffAssignmentRuleSnapshot::class, 'assignment_id')->orderBy('effective_until');
    }

    public function dailyCompletions()
    {
        return $this->hasMany(StaffDailyCompletion::class, 'assignment_id');
    }

    public function roundRobinState()
    {
        return $this->hasOne(StaffRoundRobinState::class, 'assignment_id');
    }

    public function roundRobinAllocations()
    {
        return $this->hasMany(StaffRoundRobinAllocation::class, 'assignment_id');
    }

    public function payouts()
    {
        return $this->hasMany(StaffPayout::class, 'assignment_id');
    }
}

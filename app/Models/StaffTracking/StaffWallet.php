<?php

namespace App\Models\StaffTracking;

use Illuminate\Database\Eloquent\Model;

class StaffWallet extends Model
{
    protected $table = 'st_wallets';

    protected $fillable = [
        'emp_code',
        'available_balance',
        'held_balance',
        'version',
    ];

    protected $casts = [
        'available_balance' => 'decimal:2',
        'held_balance'      => 'decimal:2',
        'version'           => 'integer',
    ];

    public function transactions()
    {
        return $this->hasMany(StaffWalletTransaction::class, 'wallet_id')->orderByDesc('id');
    }
}

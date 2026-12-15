<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Booking extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['ip'];

    protected function casts(): array
    {
        return [
            'ticket_numbers' => 'array', 'amount' => 'decimal:2',
            'paid_claimed_at' => 'datetime', 'expires_at' => 'datetime', 'decided_at' => 'datetime',
        ];
    }

    public function lottery()
    {
        return $this->belongsTo(Lottery::class);
    }

    public function agent()
    {
        return $this->belongsTo(User::class, 'agent_id');
    }
}

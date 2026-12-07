<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Ticket extends Model
{
    public const CREATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['reserved_at' => 'datetime', 'paid_at' => 'datetime'];
    }

    public function lottery()
    {
        return $this->belongsTo(Lottery::class);
    }
}

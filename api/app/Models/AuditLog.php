<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AuditLog extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['changes' => 'array'];
    }

    public static function record(string $action, ?Lottery $lottery = null, ?int $ticketNumber = null, array $changes = []): void
    {
        static::create([
            'user_id' => auth()->id(),
            'agent_id' => $lottery?->agent_id,
            'lottery_id' => $lottery?->id,
            'ticket_number' => $ticketNumber,
            'action' => $action,
            'changes' => $changes ?: null,
            'ip' => request()->ip(),
        ]);
    }
}

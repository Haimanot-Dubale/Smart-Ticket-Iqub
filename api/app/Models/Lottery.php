<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Lottery extends Model
{
    /** Largest number of tickets one lottery can have. */
    public const MAX_TICKETS = 100000;

    protected $guarded = ['id'];

    protected $hidden = ['logo_data'];

    protected $appends = ['has_logo'];

    public function getHasLogoAttribute(): bool
    {
        return ! empty($this->attributes['logo_data'] ?? null);
    }

    protected function casts(): array
    {
        return ['draw_date' => 'date:Y-m-d', 'drawn_at' => 'datetime'];
    }

    /** Agents only ever see their own rows. Every lottery query starts here. */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $user->isAdmin() ? $query : $query->where('lotteries.agent_id', $user->id);
    }

    /** Count of tickets per status plus overdue holds, for lists and the dashboard. */
    public function scopeWithTicketStats(Builder $query): Builder
    {
        return $query->withCount([
            'tickets as paid_count' => fn ($q) => $q->where('status', 'paid'),
            'tickets as reserved_count' => fn ($q) => $q->where('status', 'reserved'),
            'tickets as overdue_count' => fn ($q) => $q->where('status', 'reserved')
                ->whereRaw('tickets.reserved_at < now() - make_interval(hours => lotteries.hold_hours)'),
        ]);
    }

    public function agent()
    {
        return $this->belongsTo(User::class, 'agent_id');
    }

    public function tickets()
    {
        return $this->hasMany(Ticket::class)->orderBy('number');
    }

    public function prizes()
    {
        return $this->hasMany(LotteryPrize::class)->orderBy('rank');
    }

    public function winners()
    {
        return $this->hasMany(Winner::class)->orderBy('rank');
    }
}

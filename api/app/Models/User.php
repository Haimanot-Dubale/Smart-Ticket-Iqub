<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, Notifiable;

    protected $fillable = ['name', 'username', 'email', 'phone', 'password', 'role', 'is_active', 'must_change_password', 'created_by',
        'agent_code', 'telebirr_phone', 'cbe_account', 'account_holder', 'other_bank_name', 'other_bank_account',
        'shop_logo', 'shop_enabled', 'shop_message', 'booking_hold_minutes', 'notify_sms'];

    protected $hidden = ['password', 'remember_token', 'shop_logo'];

    protected function casts(): array
    {
        return ['password' => 'hashed', 'is_active' => 'boolean', 'must_change_password' => 'boolean',
            'shop_enabled' => 'boolean', 'notify_sms' => 'boolean', 'booking_hold_minutes' => 'integer'];
    }

    /** A short public code for an agent's customer page, e.g. AG4821. Letters and digits only. */
    public static function newAgentCode(): string
    {
        do {
            $code = 'AG'.random_int(1000, 9999);
        } while (static::whereRaw('upper(agent_code) = ?', [$code])->exists());

        return $code;
    }

    public static function findShop(string $code): ?self
    {
        return static::where('role', 'agent')->where('is_active', true)->where('shop_enabled', true)
            ->whereRaw('upper(agent_code) = ?', [mb_strtoupper(trim($code))])->first();
    }

    public function isAgent(): bool
    {
        return $this->role === 'agent';
    }

    public function isAdmin(): bool
    {
        return in_array($this->role, ['admin', 'super_admin'], true);
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SmsProvider extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['secrets'];

    protected function casts(): array
    {
        return ['config' => 'array', 'enabled' => 'boolean', 'secrets' => 'encrypted:array'];
    }

    /** Safe for the browser: says which secrets exist, never their value. */
    public function toApi(): array
    {
        $secrets = $this->secrets ?? [];

        return [
            'id' => $this->id, 'key' => $this->key, 'label' => $this->label, 'enabled' => $this->enabled,
            'priority' => $this->priority, 'config' => $this->config,
            'has' => [
                'token' => ! empty($secrets['token']),
                'username' => ! empty($secrets['username']),
                'password' => ! empty($secrets['password']),
            ],
        ];
    }
}

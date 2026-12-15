<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TelegramBoard extends Model
{
    public const CREATED_AT = null;

    protected $primaryKey = 'lottery_id';

    public $incrementing = false;

    protected $guarded = [];
}

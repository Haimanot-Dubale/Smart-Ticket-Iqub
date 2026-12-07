<?php

namespace App\Providers;

use App\Services\Sms\AfroMessageGateway;
use App\Services\Sms\LogGateway;
use App\Services\Sms\SmsGateway;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Keep PostgreSQL and Laravel agreeing on timestamps.
        config(['database.connections.pgsql.timezone' => 'UTC']);

        $this->app->bind(SmsGateway::class, fn () => config('iqub.sms.driver') === 'afromessage'
            ? new AfroMessageGateway
            : new LogGateway);
    }
}

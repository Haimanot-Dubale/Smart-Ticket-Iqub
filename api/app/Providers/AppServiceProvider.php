<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Keep PostgreSQL and Laravel agreeing on timestamps.
        config(['database.connections.pgsql.timezone' => 'UTC']);
    }
}

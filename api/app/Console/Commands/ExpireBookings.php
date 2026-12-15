<?php

namespace App\Console\Commands;

use App\Services\BookingService;
use Illuminate\Console\Command;

class ExpireBookings extends Command
{
    protected $signature = 'bookings:expire';

    protected $description = 'Release tickets of online bookings that were not paid in time';

    public function handle(BookingService $bookings): int
    {
        $n = $bookings->expireDue();
        if ($n) {
            $this->info("Released {$n} expired booking(s).");
        }

        return self::SUCCESS;
    }
}

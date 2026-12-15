<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Lottery;
use App\Models\Winner;
use Illuminate\Support\Facades\DB;

class DrawService
{
    public function __construct(private SmsService $sms) {}

    /**
     * Check the winning numbers (index 0 = rank 1) without saving anything.
     * Returns the rows the agent must look at and the list of blocking problems.
     */
    public function preview(Lottery $lottery, array $numbers): array
    {
        $prizes = $lottery->prizes()->get();
        $tickets = $lottery->tickets()->whereIn('number', $numbers)->get()->keyBy('number');
        $errors = [];

        if (count($numbers) !== $prizes->count()) {
            $errors[] = "Enter exactly {$prizes->count()} winning number(s), one for each prize.";
        }
        if (count($numbers) !== count(array_unique($numbers))) {
            $errors[] = 'The same ticket number is entered twice.';
        }

        $rows = [];
        foreach (array_values($numbers) as $i => $number) {
            $ticket = $tickets->get($number);
            if (! $ticket) {
                $errors[] = "Ticket #{$number} does not exist.";
            } elseif ($ticket->status === 'available') {
                $errors[] = "Ticket #{$number} was never sold.";
            } elseif ($ticket->status === 'reserved') {
                $errors[] = "Ticket #{$number} is booked but not paid.";
            }
            $rows[] = [
                'rank' => $i + 1,
                'number' => $number,
                'prize' => $prizes->get($i)?->description,
                'status' => $ticket?->status,
                'buyer_name' => $ticket?->buyer_name,
                'buyer_phone' => $ticket?->buyer_phone,
            ];
        }

        $waiting = Booking::where('lottery_id', $lottery->id)->where('status', 'pending')->count();
        if ($waiting) {
            $errors[] = "{$waiting} customer booking(s) are waiting for your decision. Open Bookings and accept or reject them first.";
        }

        $unpaid = $lottery->tickets()->where('status', 'reserved')->count();

        return ['rows' => $rows, 'errors' => $errors, 'unpaid_bookings' => $unpaid];
    }

    public function complete(Lottery $lottery, array $numbers, ?string $link = null): void
    {
        DB::transaction(function () use ($lottery, $numbers, $link) {
            $lottery = Lottery::whereKey($lottery->id)->lockForUpdate()->firstOrFail();
            abort_if($lottery->status !== 'active', 423, 'This draw is already completed.');

            $check = $this->preview($lottery, $numbers);
            abort_if($check['errors'] !== [], 422, implode(' ', $check['errors']));

            $tickets = $lottery->tickets()->whereIn('number', $numbers)->get()->keyBy('number');
            foreach ($check['rows'] as $row) {
                $ticket = $tickets[$row['number']];
                Winner::create(['lottery_id' => $lottery->id, 'ticket_id' => $ticket->id, 'rank' => $row['rank']]);
                $this->sms->winner($lottery, $ticket, $row['rank'], $row['prize']);
            }

            // Last write: after this the database refuses every change.
            $lottery->update(['status' => 'drawn', 'drawn_at' => now()]);
            AuditLog::record('draw.completed', $lottery, null, ['winners' => array_values($numbers)]);
            \App\Services\TelegramFeed::board($lottery);
            if ($link) {
                \App\Jobs\PostAnnouncement::dispatch($lottery->id, $link)->afterCommit();
            }
        });
    }
}

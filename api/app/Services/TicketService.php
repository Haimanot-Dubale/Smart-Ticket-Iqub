<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Lottery;
use App\Models\Ticket;
use Illuminate\Support\Facades\DB;

class TicketService
{
    public function __construct(private SmsService $sms) {}

    /** Book, pay or edit one ticket. $data: status, buyer_name, buyer_phone (normalized), version */
    public function save(Lottery $lottery, int $number, array $data): Ticket
    {
        return $this->locked($lottery, $number, $data['version'], function (Lottery $lottery, Ticket $ticket) use ($data) {
            $before = $ticket->only(['status', 'buyer_name', 'buyer_phone']);
            $after = [
                'status' => $data['status'],
                'buyer_name' => $data['buyer_name'],
                'buyer_phone' => $data['buyer_phone'],
            ];
            if ($before === $after) {
                return $ticket;
            }

            $ticket->fill($after + [
                'reserved_at' => $ticket->reserved_at ?? now(),
                'paid_at' => $data['status'] === 'paid' ? ($ticket->paid_at ?? now()) : null,
                'version' => $ticket->version + 1,
            ])->save();

            AuditLog::record($before['status'] === 'available' ? 'ticket.sold' : 'ticket.edited',
                $lottery, $ticket->number, ['before' => $before, 'after' => $after]);

            if ($before['status'] !== $after['status']) {
                TelegramFeed::ticketsChanged($lottery, [$ticket->number], $ticket->status, $ticket->buyer_name);
            }

            // A name-only correction does not cost the agent another SMS.
            if ($before['status'] !== $after['status'] || $before['buyer_phone'] !== $after['buyer_phone']) {
                $this->sms->ticket($lottery, $ticket, $ticket->status);
            }

            return $ticket;
        });
    }

    public function release(Lottery $lottery, int $number, int $version, string $reason): Ticket
    {
        return $this->locked($lottery, $number, $version, function (Lottery $lottery, Ticket $ticket) use ($reason) {
            abort_if($ticket->status === 'available', 422, 'This ticket is already available.');
            $before = $ticket->only(['status', 'buyer_name', 'buyer_phone']);

            $this->sms->ticket($lottery, $ticket, 'released');
            $ticket->fill([
                'status' => 'available', 'buyer_name' => null, 'buyer_phone' => null,
                'reserved_at' => null, 'paid_at' => null, 'version' => $ticket->version + 1,
            ])->save();
            AuditLog::record('ticket.released', $lottery, $ticket->number, ['before' => $before, 'reason' => $reason]);
            TelegramFeed::ticketsChanged($lottery, [$ticket->number], 'released');

            return $ticket;
        });
    }

    /**
     * Lock the lottery (shared) then the ticket, so a sale cannot race a draw completion,
     * and reject stale screens (two phones editing the same ticket).
     */
    private function locked(Lottery $lottery, int $number, int $version, callable $work): Ticket
    {
        return DB::transaction(function () use ($lottery, $number, $version, $work) {
            $lottery = Lottery::whereKey($lottery->id)->sharedLock()->firstOrFail();
            abort_if($lottery->status !== 'active', 423, 'The draw is completed. Tickets are locked.');

            $ticket = Ticket::where('lottery_id', $lottery->id)->where('number', $number)->lockForUpdate()->firstOrFail();
            abort_if($ticket->version !== $version, 409, 'This ticket changed since you opened it. Reload and check again.');

            return $work($lottery, $ticket);
        });
    }
}

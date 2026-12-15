<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Lottery;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Online customer bookings. A booking holds tickets as "reserved" (yellow) until the agent
 * confirms the payment (red) or rejects it / it expires (green again).
 */
class BookingService
{
    public const MAX_TICKETS = 10;
    public const MAX_PENDING_PER_PHONE = 3;
    /** After a customer says "I have paid", the agent gets this long to check the money arrived. */
    public const CLAIM_GRACE_HOURS = 6;
    private const ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public function __construct(private SmsService $sms) {}

    public function create(User $agent, Lottery $lottery, string $name, string $phone, array $numbers): Booking
    {
        $numbers = array_values(array_unique(array_map('intval', $numbers)));
        sort($numbers);
        abort_if($numbers === [] || count($numbers) > self::MAX_TICKETS, 422, 'Choose 1 to '.self::MAX_TICKETS.' tickets.');

        $booking = DB::transaction(function () use ($agent, $lottery, $name, $phone, $numbers) {
            // Shared lock on the lottery: a draw cannot complete while we are booking.
            $lottery = Lottery::whereKey($lottery->id)->where('agent_id', $agent->id)->sharedLock()->firstOrFail();
            abort_if($lottery->status !== 'active', 423, 'This lottery is closed. The draw is completed.');

            $pending = Booking::where('agent_id', $agent->id)->where('customer_phone', $phone)->where('status', 'pending')->count();
            abort_if($pending >= self::MAX_PENDING_PER_PHONE, 429, 'You already have '.self::MAX_PENDING_PER_PHONE.' bookings waiting for payment. Pay or cancel one first.');

            $tickets = Ticket::where('lottery_id', $lottery->id)->whereIn('number', $numbers)->orderBy('number')->lockForUpdate()->get();
            abort_if($tickets->count() !== count($numbers), 422, 'Some of these ticket numbers do not exist.');
            $taken = $tickets->where('status', '!=', 'available')->pluck('number')->all();
            abort_if($taken !== [], 409, 'Ticket #'.implode(', #', $taken).' was just taken by someone else. Please pick another.');

            foreach ($tickets as $ticket) {
                $ticket->fill([
                    'status' => 'reserved', 'buyer_name' => $name, 'buyer_phone' => $phone,
                    'reserved_at' => now(), 'paid_at' => null, 'version' => $ticket->version + 1,
                ])->save();
                AuditLog::record('ticket.online_booked', $lottery, $ticket->number, ['name' => $name, 'phone' => $phone]);
            }

            $booking = Booking::create([
                'reference' => $this->newReference(),
                'agent_id' => $agent->id,
                'lottery_id' => $lottery->id,
                'customer_name' => $name,
                'customer_phone' => $phone,
                'ticket_numbers' => $numbers,
                'ticket_count' => count($numbers),
                'amount' => $lottery->ticket_price * count($numbers),
                'expires_at' => now()->addMinutes($agent->booking_hold_minutes),
                'ip' => request()->ip(),
            ]);
            AuditLog::record('booking.created', $lottery, null, ['reference' => $booking->reference, 'tickets' => $numbers]);
            TelegramFeed::ticketsChanged($lottery, $numbers, 'reserved', $name);

            return $booking;
        });

        $this->sms->booking($booking, 'booked');
        if ($agent->notify_sms) {
            $this->sms->booking($booking, 'agentnew');
        }

        return $booking;
    }

    /** Customer pressed "I have paid": remember how, and give the agent time to verify. */
    public function claimPaid(Booking $booking, string $method, ?string $reference): Booking
    {
        return DB::transaction(function () use ($booking, $method, $reference) {
            $booking = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();
            abort_if($booking->status !== 'pending', 422, 'This booking is already '.$booking->status.'.');
            $booking->update([
                'payment_method' => $method,
                'payment_ref' => $reference ? mb_substr(trim($reference), 0, 60) : null,
                'paid_claimed_at' => now(),
                'expires_at' => max($booking->expires_at, now()->addHours(self::CLAIM_GRACE_HOURS)),
            ]);

            return $booking;
        });
    }

    /** The agent saw the money: tickets turn red and the customer gets the confirmation SMS. */
    public function confirm(Booking $booking, User $by): Booking
    {
        return DB::transaction(function () use ($booking, $by) {
            $booking = Booking::whereKey($booking->id)->where('agent_id', $by->id)->lockForUpdate()->firstOrFail();
            abort_if($booking->status !== 'pending', 422, 'This booking is already '.$booking->status.'.');

            $lottery = Lottery::whereKey($booking->lottery_id)->sharedLock()->firstOrFail();
            abort_if($lottery->status !== 'active', 423, 'This lottery is drawn and locked.');

            $tickets = Ticket::where('lottery_id', $lottery->id)->whereIn('number', $booking->ticket_numbers)->orderBy('number')->lockForUpdate()->get();
            $intact = $tickets->count() === $booking->ticket_count
                && $tickets->every(fn ($t) => in_array($t->status, ['reserved', 'paid'], true) && $t->buyer_phone === $booking->customer_phone);
            abort_unless($intact, 409, 'One of these tickets was changed in the ticket grid. Reject this booking and sell the tickets again.');

            foreach ($tickets->where('status', 'reserved') as $ticket) {
                $ticket->fill(['status' => 'paid', 'paid_at' => now(), 'version' => $ticket->version + 1])->save();
                AuditLog::record('ticket.sold', $lottery, $ticket->number, ['after' => ['status' => 'paid', 'via' => 'booking '.$booking->reference]]);
            }
            $booking->update(['status' => 'confirmed', 'decided_at' => now(), 'decided_by' => $by->id]);
            AuditLog::record('booking.confirmed', $lottery, null, ['reference' => $booking->reference]);
            TelegramFeed::ticketsChanged($lottery, $booking->ticket_numbers, 'paid', $booking->customer_name);
            $this->sms->booking($booking, 'paid');

            return $booking;
        });
    }

    public function reject(Booking $booking, User $by, ?string $note): Booking
    {
        return $this->release($booking->id, 'rejected', $by, $note, true, $by->id) ?? abort(422, 'This booking is not waiting any more.');
    }

    public function cancelByCustomer(Booking $booking): Booking
    {
        return $this->release($booking->id, 'cancelled', null, 'Cancelled by customer', false) ?? abort(422, 'This booking cannot be cancelled any more.');
    }

    /** Free the tickets of bookings nobody paid in time. Called by a timer and on every inbox load. */
    public function expireDue(?int $agentId = null): int
    {
        $ids = Booking::where('status', 'pending')->where('expires_at', '<', now())
            ->when($agentId, fn ($q) => $q->where('agent_id', $agentId))->limit(200)->pluck('id');
        $done = 0;
        foreach ($ids as $id) {
            $done += $this->release($id, 'expired', null, 'Not paid in time', true) ? 1 : 0;
        }

        return $done;
    }

    private function release(int $id, string $status, ?User $by, ?string $note, bool $sendSms, ?int $decidedBy = null): ?Booking
    {
        return DB::transaction(function () use ($id, $status, $note, $sendSms, $decidedBy) {
            $booking = Booking::whereKey($id)->lockForUpdate()->first();
            if (! $booking || $booking->status !== 'pending') {
                return null;
            }
            $lottery = Lottery::whereKey($booking->lottery_id)->sharedLock()->first();

            // Once the draw is completed the database freezes the tickets; only the booking record changes.
            if ($lottery && $lottery->status === 'active') {
                $tickets = Ticket::where('lottery_id', $lottery->id)->whereIn('number', $booking->ticket_numbers)
                    ->where('status', 'reserved')->where('buyer_phone', $booking->customer_phone)->orderBy('number')->lockForUpdate()->get();
                foreach ($tickets as $ticket) {
                    $ticket->fill([
                        'status' => 'available', 'buyer_name' => null, 'buyer_phone' => null,
                        'reserved_at' => null, 'paid_at' => null, 'version' => $ticket->version + 1,
                    ])->save();
                    AuditLog::record('ticket.released', $lottery, $ticket->number, ['reason' => "booking {$booking->reference} {$status}"]);
                }
                TelegramFeed::ticketsChanged($lottery, $tickets->pluck('number')->all(), 'released');
            }
            $booking->update(['status' => $status, 'decided_at' => now(), 'decided_by' => $decidedBy, 'note' => $note ? mb_substr($note, 0, 200) : null]);
            if ($lottery) {
                AuditLog::record('booking.'.$status, $lottery, null, ['reference' => $booking->reference]);
            }
            if ($sendSms) {
                $this->sms->booking($booking, 'released');
            }

            return $booking;
        });
    }

    private function newReference(): string
    {
        do {
            $ref = '';
            for ($i = 0; $i < 8; $i++) {
                $ref .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }
        } while (Booking::where('reference', $ref)->exists());

        return $ref;
    }
}

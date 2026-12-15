<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Lottery;
use App\Models\Ticket;
use App\Models\User;
use App\Services\BookingService;
use App\Support\Phone;
use Illuminate\Http\Request;

/**
 * The public customer page of ONE agent (/#/a/AG1234). Everything here is scoped to that
 * agent's code: customers never see another agent's lotteries, tickets or winners.
 * No customer name or phone is ever returned unmasked.
 */
class ShopController extends Controller
{
    public function home(string $code, BookingService $bookings)
    {
        $agent = $this->shop($code);
        $bookings->expireDue($agent->id);

        $active = Lottery::where('agent_id', $agent->id)->where('status', 'active')
            ->withTicketStats()->with('prizes')->orderBy('id')->get();
        $drawn = Lottery::where('agent_id', $agent->id)->where('status', 'drawn')
            ->with(['winners.ticket', 'prizes'])->orderByDesc('drawn_at')->limit(10)->get();

        return [
            'agent' => ['name' => $agent->name, 'code' => $agent->agent_code, 'phone' => $agent->phone, 'message' => $agent->shop_message],
            'accepting' => $this->hasPayment($agent),
            'hold_minutes' => $agent->booking_hold_minutes,
            'max_tickets' => BookingService::MAX_TICKETS,
            'active' => $active->map(fn ($l) => [
                'name' => $l->name, 'round_no' => $l->round_no, 'code' => $l->public_code,
                'price' => $l->ticket_price, 'draw_date' => $l->draw_date?->toDateString(),
                'ticket_count' => $l->ticket_count, 'paid' => (int) $l->paid_count, 'reserved' => (int) $l->reserved_count,
                'available' => $l->ticket_count - $l->paid_count - $l->reserved_count,
                'prizes' => $l->prizes->map(fn ($p) => ['rank' => $p->rank, 'description' => $p->description]),
            ]),
            'drawn' => $drawn->map(fn ($l) => [
                'name' => $l->name, 'round_no' => $l->round_no, 'code' => $l->public_code, 'drawn_at' => $l->drawn_at,
                'winners' => $l->winners->map(fn ($w) => [
                    'rank' => $w->rank, 'number' => $w->ticket->number,
                    'prize' => $l->prizes->firstWhere('rank', $w->rank)?->description,
                    'name' => $this->maskName($w->ticket->buyer_name), 'phone' => Phone::mask($w->ticket->buyer_phone),
                ]),
            ]),
        ];
    }

    /** The ticket grid: one letter per ticket. A = available (green), R = booked, not paid (yellow), P = paid (red). */
    public function lottery(string $code, string $lcode)
    {
        $agent = $this->shop($code);
        $lottery = $this->lotteryOf($agent, $lcode);
        $statuses = Ticket::where('lottery_id', $lottery->id)->pluck('status', 'number');

        $map = '';
        for ($n = 1; $n <= $lottery->ticket_count; $n++) {
            $map .= match ($statuses[$n] ?? 'available') {
                'paid' => 'P', 'reserved' => 'R', default => 'A',
            };
        }

        return [
            'lottery' => [
                'name' => $lottery->name, 'round_no' => $lottery->round_no, 'code' => $lottery->public_code,
                'price' => $lottery->ticket_price, 'draw_date' => $lottery->draw_date?->toDateString(),
                'status' => $lottery->status, 'ticket_count' => $lottery->ticket_count,
                'prizes' => $lottery->prizes->map(fn ($p) => ['rank' => $p->rank, 'description' => $p->description]),
            ],
            'accepting' => $lottery->status === 'active' && $this->hasPayment($agent),
            'max_tickets' => BookingService::MAX_TICKETS,
            'map' => $lottery->status === 'active' ? $map : null,
        ];
    }

    public function book(Request $request, string $code, string $lcode, BookingService $service)
    {
        $agent = $this->shop($code);
        $data = $request->validate([
            'name' => 'required|string|min:2|max:100',
            'phone' => 'required|string',
            'tickets' => 'required|array|min:1|max:'.BookingService::MAX_TICKETS,
            'tickets.*' => 'required|integer|min:1|max:5000',
            'website' => 'nullable|max:0', // hidden field: only bots fill it
        ]);
        $phone = Phone::normalize($data['phone']);
        abort_unless($phone, 422, 'Phone must be 9 digits starting with 9 or 7.');
        abort_unless($this->hasPayment($agent), 422, 'This agent has not added payment details yet. Please call the agent.');

        $booking = $service->create($agent, $this->lotteryOf($agent, $lcode), trim($data['name']), $phone, $data['tickets']);

        return response()->json($this->present($booking, $agent), 201);
    }

    public function status(string $code, string $ref, BookingService $bookings)
    {
        $agent = $this->shop($code);
        $bookings->expireDue($agent->id);

        return $this->present($this->bookingOf($agent, $ref), $agent);
    }

    public function paid(Request $request, string $code, string $ref, BookingService $service)
    {
        $agent = $this->shop($code);
        $data = $request->validate([
            'method' => 'required|in:telebirr,cbe,other',
            'reference' => ['nullable', 'string', 'max:60', 'regex:/^[A-Za-z0-9\-_ ]*$/'],
        ]);

        return $this->present($service->claimPaid($this->bookingOf($agent, $ref), $data['method'], $data['reference'] ?? null), $agent);
    }

    public function cancel(string $code, string $ref, BookingService $service)
    {
        $agent = $this->shop($code);

        return $this->present($service->cancelByCustomer($this->bookingOf($agent, $ref)), $agent);
    }

    private function present(Booking $b, User $agent): array
    {
        $b->loadMissing('lottery');
        $pending = $b->status === 'pending';
        $first = $b->ticket_numbers[0] ?? null;

        return [
            'reference' => $b->reference,
            'status' => $b->status,
            'tickets' => $b->ticket_numbers,
            'amount' => $b->amount,
            'name' => $this->maskName($b->customer_name),
            'phone' => Phone::mask($b->customer_phone),
            'expires_at' => $b->expires_at,
            'server_time' => now(),
            'paid_claimed' => $b->paid_claimed_at !== null,
            'note' => in_array($b->status, ['rejected'], true) ? $b->note : null,
            'lottery' => ['name' => $b->lottery->name, 'round_no' => $b->lottery->round_no, 'code' => $b->lottery->public_code],
            'agent' => ['name' => $agent->name, 'phone' => $agent->phone],
            // Payment details are only shown to someone who holds a booking reference.
            'payment' => $pending ? [
                'telebirr' => $agent->telebirr_phone, 'cbe' => $agent->cbe_account, 'account_holder' => $agent->account_holder,
                'other_bank_name' => $agent->other_bank_name, 'other_bank_account' => $agent->other_bank_account,
            ] : null,
            'check_ref' => $b->status === 'confirmed' && $first ? "{$b->lottery->public_code}-{$first}" : null,
        ];
    }

    private function shop(string $code): User
    {
        $agent = User::findShop($code);
        abort_unless($agent, 404, 'This page is not available.');

        return $agent;
    }

    private function lotteryOf(User $agent, string $lcode): Lottery
    {
        return Lottery::where('agent_id', $agent->id)->where('public_code', strtoupper($lcode))->with('prizes')->firstOrFail();
    }

    private function bookingOf(User $agent, string $ref): Booking
    {
        abort_unless(preg_match('/^[A-Za-z0-9]{8}$/D', $ref), 404, 'Booking not found.');

        return Booking::where('agent_id', $agent->id)->where('reference', strtoupper($ref))->firstOrFail();
    }

    private function hasPayment(User $agent): bool
    {
        return (bool) ($agent->telebirr_phone || $agent->cbe_account || $agent->other_bank_account);
    }

    private function maskName(?string $name): string
    {
        return mb_substr((string) $name, 0, 2).'***';
    }
}

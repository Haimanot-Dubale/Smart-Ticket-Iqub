<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Lottery;
use App\Models\Ticket;
use App\Models\User;
use App\Services\BookingService;
use App\Support\Logo;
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
        $drawn = Lottery::where('agent_id', $agent->id)->where('status', 'drawn')->withTicketStats()
            ->with(['winners.ticket', 'prizes'])->orderByDesc('drawn_at')->limit(12)->get();

        $maps = $this->maps($active->pluck('id')->all());
        $totals = ['paid' => 0, 'reserved' => 0, 'available' => 0, 'prize_value' => 0];
        $activeRows = $active->map(function ($l) use ($maps, &$totals) {
            $available = $l->ticket_count - $l->paid_count - $l->reserved_count;
            $totals['paid'] += $l->paid_count;
            $totals['reserved'] += $l->reserved_count;
            $totals['available'] += $available;
            $totals['prize_value'] += (float) $l->prizes->sum('amount');

            return [
                'name' => $l->name, 'round_no' => $l->round_no, 'code' => $l->public_code,
                'logo_url' => $this->lotteryLogo($l),
                'price' => $l->ticket_price, 'draw_date' => $l->draw_date?->toDateString(),
                'ticket_count' => $l->ticket_count, 'paid' => (int) $l->paid_count, 'reserved' => (int) $l->reserved_count,
                'available' => $available,
                'map' => $maps[$l->id] ?? '',
                'prizes' => $l->prizes->map(fn ($p) => ['rank' => $p->rank, 'description' => $p->description, 'amount' => $p->amount]),
            ];
        });

        return [
            'agent' => [
                'name' => $agent->name, 'code' => $agent->agent_code, 'phone' => $agent->phone, 'message' => $agent->shop_message,
                'logo_url' => $agent->shop_logo ? '/api/public/shop/'.$agent->agent_code.'/logo?v='.substr(md5($agent->shop_logo), 0, 10) : null,
            ],
            'accepting' => $this->hasPayment($agent),
            'hold_minutes' => $agent->booking_hold_minutes,
            'max_tickets' => BookingService::MAX_TICKETS,
            'totals' => $totals + ['active' => $active->count(), 'drawn' => $drawn->count(), 'winners' => $drawn->sum(fn ($l) => $l->winners->count())],
            'active' => $activeRows,
            'drawn' => $drawn->map(fn ($l) => [
                'name' => $l->name, 'round_no' => $l->round_no, 'code' => $l->public_code, 'drawn_at' => $l->drawn_at,
                'logo_url' => $this->lotteryLogo($l),
                'ticket_count' => $l->ticket_count, 'paid' => (int) $l->paid_count,
                'winners' => $l->winners->map(fn ($w) => [
                    'rank' => $w->rank, 'number' => $w->ticket->number,
                    'prize' => $l->prizes->firstWhere('rank', $w->rank)?->description,
                    'name' => $this->maskName($w->ticket->buyer_name), 'phone' => Phone::mask($w->ticket->buyer_phone),
                ]),
            ]),
        ];
    }

    public function shopLogo(string $code)
    {
        $agent = User::where('role', 'agent')->whereRaw('upper(agent_code) = ?', [mb_strtoupper($code)])->firstOrFail();

        return Logo::response($agent->shop_logo);
    }

    public function lotteryLogoImage(string $lcode)
    {
        return Logo::response(Lottery::where('public_code', strtoupper($lcode))->value('logo_data'));
    }

    /** One letter per ticket, for every given lottery (A available, R booked, P paid). */
    private function maps(array $lotteryIds): array
    {
        if ($lotteryIds === []) {
            return [];
        }
        $counts = Lottery::whereIn('id', $lotteryIds)->pluck('ticket_count', 'id');
        $rows = Ticket::whereIn('lottery_id', $lotteryIds)->where('status', '!=', 'available')->get(['lottery_id', 'number', 'status']);
        $maps = [];
        foreach ($counts as $id => $count) {
            $maps[$id] = str_repeat('A', (int) $count);
        }
        foreach ($rows as $t) {
            if ($t->number >= 1 && $t->number <= strlen($maps[$t->lottery_id])) {
                $maps[$t->lottery_id][$t->number - 1] = $t->status === 'paid' ? 'P' : 'R';
            }
        }

        return $maps;
    }

    private function lotteryLogo(Lottery $l): ?string
    {
        return $l->has_logo ? '/api/public/logo/'.$l->public_code.'?v='.($l->updated_at?->timestamp ?? 0) : null;
    }

    /** The ticket grid: one letter per ticket. A = available (green), R = booked, not paid (yellow), P = paid (red). */
    public function lottery(string $code, string $lcode)
    {
        $agent = $this->shop($code);
        $lottery = $this->lotteryOf($agent, $lcode);
        // Only booked and paid tickets are read; everything else is available (fast even with 100,000 tickets).
        $map = $this->maps([$lottery->id])[$lottery->id] ?? '';

        return [
            'lottery' => [
                'name' => $lottery->name, 'round_no' => $lottery->round_no, 'code' => $lottery->public_code,
                'logo_url' => $this->lotteryLogo($lottery),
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
            'tickets.*' => 'required|integer|min:1|max:'.Lottery::MAX_TICKETS,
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

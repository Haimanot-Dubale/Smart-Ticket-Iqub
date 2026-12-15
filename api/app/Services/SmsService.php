<?php

namespace App\Services;

use App\Support\Site;
use App\Jobs\SendSms;
use App\Models\Booking;
use App\Models\Lottery;
use App\Models\SmsMessage;
use App\Models\SmsTemplate;
use App\Models\Ticket;

class SmsService
{
    /** Queue a message for a ticket. Returns null when the super admin switched this template off. */
    public function ticket(Lottery $lottery, Ticket $ticket, string $type, array $extra = []): ?SmsMessage
    {
        $template = SmsTemplate::where('key', $type)->first();
        if (! $template || ! $template->enabled) {
            return null;
        }

        $lottery->loadMissing('agent:id,name');
        $values = [
            'buyer_name' => $ticket->buyer_name,
            'ticket_number' => $ticket->number,
            'lottery_name' => $lottery->name,
            'round_no' => $lottery->round_no,
            'price' => number_format((float) $lottery->ticket_price, 2).' ETB',
            'reference' => "{$lottery->public_code}-{$ticket->number}",
            'agent_name' => $lottery->agent->name ?? '',
            'check_link' => Site::agentUrl($lottery->agent, '/#/check/'.$lottery->public_code.'-'.$ticket->number),
            'prize' => '', 'rank' => '',
        ];
        $values = array_merge($values, $extra);

        $body = preg_replace_callback('/\{(\w+)\}/', fn ($m) => (string) ($values[$m[1]] ?? $m[0]), $template->body);

        $sms = SmsMessage::create([
            'agent_id' => $lottery->agent_id,
            'lottery_id' => $lottery->id,
            'ticket_id' => $ticket->id,
            'type' => $type,
            'phone' => $ticket->buyer_phone,
            'body' => $body,
        ]);
        SendSms::dispatch($sms->id)->afterCommit();

        return $sms;
    }

    /**
     * One message for a whole online booking (several tickets). $type: booked, paid, released, agentnew.
     * 'agentnew' goes to the agent's own phone, everything else to the customer.
     */
    public function booking(Booking $booking, string $type): ?SmsMessage
    {
        $template = SmsTemplate::where('key', $type)->first();
        if (! $template || ! $template->enabled) {
            return null;
        }
        $booking->loadMissing('lottery', 'agent');
        $lottery = $booking->lottery;
        $agent = $booking->agent;
        $numbers = implode(', ', $booking->ticket_numbers);
        $first = $booking->ticket_numbers[0] ?? 0;

        $values = [
            'buyer_name' => $booking->customer_name,
            'ticket_number' => $numbers,
            'lottery_name' => $lottery->name,
            'round_no' => $lottery->round_no,
            'price' => number_format((float) $booking->amount, 2).' ETB',
            'reference' => $type === 'paid' ? "{$lottery->public_code}-{$first}" : $booking->reference,
            'agent_name' => $agent->name,
            'agent_phone' => $agent->phone,
            'telebirr' => $agent->telebirr_phone ?: '-',
            'cbe' => $agent->cbe_account ?: '-',
            'hold_minutes' => $agent->booking_hold_minutes,
            'check_link' => $type === 'paid'
                ? Site::agentUrl($agent, '/#/check/'.$lottery->public_code.'-'.$first)
                : Site::shopUrl($agent, '/booking/'.$booking->reference),
            'prize' => '', 'rank' => '',
        ];
        $body = preg_replace_callback('/\{(\w+)\}/', fn ($m) => (string) ($values[$m[1]] ?? $m[0]), $template->body);

        $sms = SmsMessage::create([
            'agent_id' => $booking->agent_id,
            'lottery_id' => $booking->lottery_id,
            'ticket_id' => null,
            'type' => $type,
            'phone' => $type === 'agentnew' ? $agent->phone : $booking->customer_phone,
            'body' => $body,
        ]);
        SendSms::dispatch($sms->id)->afterCommit();

        return $sms;
    }

    public function winner(Lottery $lottery, Ticket $ticket, int $rank, string $prize): ?SmsMessage
    {
        return $this->ticket($lottery, $ticket, 'winner', ['rank' => $rank, 'prize' => $prize]);
    }
}

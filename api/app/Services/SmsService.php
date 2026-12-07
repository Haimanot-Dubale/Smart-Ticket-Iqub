<?php

namespace App\Services;

use App\Jobs\SendSms;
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

    public function winner(Lottery $lottery, Ticket $ticket, int $rank, string $prize): ?SmsMessage
    {
        return $this->ticket($lottery, $ticket, 'winner', ['rank' => $rank, 'prize' => $prize]);
    }
}

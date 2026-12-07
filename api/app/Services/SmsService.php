<?php

namespace App\Services;

use App\Jobs\SendSms;
use App\Models\Lottery;
use App\Models\SmsMessage;
use App\Models\Ticket;

class SmsService
{
    public function ticket(Lottery $lottery, Ticket $ticket, string $type): SmsMessage
    {
        $head = "Smart Ticket Iqub: {$ticket->buyer_name}, ";
        $what = "ticket #{$ticket->number} of {$lottery->name} Round {$lottery->round_no}";
        $price = number_format((float) $lottery->ticket_price, 2).' ETB';

        $text = match ($type) {
            'paid' => "{$what} is sold to you and PAID ({$price}).",
            'reserved' => "{$what} is booked for you, NOT PAID. Please pay {$price}.",
            'reminder' => "reminder: please pay {$price} for {$what}.",
            'released' => "your booking of {$what} has been cancelled.",
        };

        return $this->queue($lottery, $ticket, $type, "{$head}{$text} Ref {$lottery->public_code}-{$ticket->number}");
    }

    public function winner(Lottery $lottery, Ticket $ticket, int $rank, string $prize): SmsMessage
    {
        return $this->queue($lottery, $ticket, 'winner',
            "Smart Ticket Iqub: Congratulations {$ticket->buyer_name}! Ticket #{$ticket->number} of {$lottery->name} "
            ."Round {$lottery->round_no} won prize rank {$rank}: {$prize}.");
    }

    private function queue(Lottery $lottery, Ticket $ticket, string $type, string $body): SmsMessage
    {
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
}

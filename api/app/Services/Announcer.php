<?php

namespace App\Services;

use App\Support\Site;
use App\Models\Lottery;
use App\Models\Setting;
use App\Support\Phone;
use Illuminate\Support\Facades\Http;
use Throwable;

/** Builds the public winners text and posts it to the Telegram channel of the agent who owns the lottery (each agent has their own bot and channel). */
class Announcer
{
    public const PLACEHOLDERS = ['lottery_name', 'round_no', 'winners', 'link', 'check_link'];

    public const DEFAULT_TEMPLATE = "🏆 {lottery_name} Round {round_no}: draw result\n\n{winners}\n\nSee the full result: {link}\nCheck your ticket with the reference from your SMS: {check_link}";

    public static function telegram(int $agentId): array
    {
        return Setting::read('telegram.'.$agentId) + [
            'enabled' => false, 'chat_id' => '', 'bot_token' => '', 'template' => self::DEFAULT_TEMPLATE,
            'post_new' => true, 'board' => true, 'post_changes' => false,
        ];
    }

    /** Names and phones are masked, like the public results page. */
    public function text(Lottery $lottery, string $link, ?string $template = null): string
    {
        $lottery->loadMissing(['winners.ticket', 'prizes']);
        $lines = $lottery->winners->map(function ($w) use ($lottery) {
            $prize = $lottery->prizes->firstWhere('rank', $w->rank)?->description;

            return "{$w->rank}. Ticket #{$w->ticket->number}, ".mb_substr($w->ticket->buyer_name, 0, 2).'*** ('
                .Phone::mask($w->ticket->buyer_phone).')'.($prize ? ", {$prize}" : '');
        })->implode("\n");

        $values = ['lottery_name' => $lottery->name, 'round_no' => $lottery->round_no, 'winners' => $lines, 'link' => $link,
            'check_link' => preg_replace('~#/results/.*$~', '#/check', $link)];

        return preg_replace_callback('/\{(\w+)\}/', fn ($m) => (string) ($values[$m[1]] ?? $m[0]), $template ?? self::telegram($lottery->agent_id)['template']);
    }

    /** @return array{ok:bool, error:?string, message_id:?int} */
    public function sendTelegram(int $agentId, string $text, bool $force = false): array
    {
        return $this->call($agentId, 'sendMessage', ['text' => $text, 'disable_web_page_preview' => true], $force);
    }

    /** Edit a message the bot posted earlier (the live board). */
    public function editTelegram(int $agentId, int $messageId, string $text): array
    {
        return $this->call($agentId, 'editMessageText', ['message_id' => $messageId, 'text' => $text, 'disable_web_page_preview' => true]);
    }

    /** @return array{ok:bool, error:?string, message_id:?int, gone?:bool} */
    private function call(int $agentId, string $method, array $payload, bool $force = false): array
    {
        $cfg = self::telegram($agentId);
        if (! $force && ! $cfg['enabled']) {
            return ['ok' => false, 'error' => 'Telegram posting is switched off.', 'message_id' => null];
        }
        if (blank($cfg['bot_token']) || blank($cfg['chat_id'])) {
            return ['ok' => false, 'error' => 'Telegram bot token or channel is not set.', 'message_id' => null];
        }

        try {
            $response = Http::timeout(15)->withoutRedirecting()
                ->post("https://api.telegram.org/bot{$cfg['bot_token']}/{$method}", ['chat_id' => $cfg['chat_id']] + $payload);
            if ($response->json('ok') === true) {
                return ['ok' => true, 'error' => null, 'message_id' => $response->json('result.message_id')];
            }
            $description = (string) ($response->json('description') ?? $response->body());
            // Editing to identical text is not an error for us.
            if (str_contains($description, 'message is not modified')) {
                return ['ok' => true, 'error' => null, 'message_id' => $payload['message_id'] ?? null];
            }

            return [
                'ok' => false, 'message_id' => null,
                'gone' => str_contains($description, 'message to edit not found') || str_contains($description, "can't be edited"),
                'error' => $this->redact('Telegram said: '.$description, $cfg),
            ];
        } catch (Throwable $e) {
            return ['ok' => false, 'error' => $this->redact($e->getMessage(), $cfg), 'message_id' => null];
        }
    }

    private function redact(string $text, array $cfg): string
    {
        return mb_substr(str_replace($cfg['bot_token'], '***', $text), 0, 400);
    }

    private function bookLink(Lottery $lottery): string
    {
        $lottery->loadMissing('agent:id,agent_code');

        return Site::shopUrl($lottery->agent);
    }

    /** "1-5, 9, 12-14": consecutive numbers collapsed, cut off before Telegram's size limit. */
    public static function ranges(array $numbers, int $max = 900): string
    {
        sort($numbers);
        $parts = [];
        for ($i = 0, $n = count($numbers); $i < $n; $i++) {
            $from = $numbers[$i];
            while ($i + 1 < $n && $numbers[$i + 1] === $numbers[$i] + 1) {
                $i++;
            }
            $parts[] = $from === $numbers[$i] ? (string) $from : $from.'-'.$numbers[$i];
        }
        $text = implode(', ', $parts);

        return mb_strlen($text) > $max ? mb_substr($text, 0, $max).' ...' : ($text ?: '-');
    }

    public function newLotteryText(Lottery $lottery): string
    {
        $lottery->loadMissing('prizes');
        $prizes = $lottery->prizes->map(fn ($p) => "{$p->rank}. {$p->description}")->implode("\n");

        return "🎟 New lottery is open: {$lottery->name}, Round {$lottery->round_no}\n"
            .'Price: '.number_format((float) $lottery->ticket_price, 2)." ETB per ticket · {$lottery->ticket_count} tickets\n"
            .($lottery->draw_date ? "Draw date: {$lottery->draw_date->toDateString()}\n" : '')
            ."\n🏆 Prizes\n{$prizes}\n\nChoose your ticket and book online (customer page):\n".$this->bookLink($lottery);
    }

    /** The live board: one message per lottery, edited whenever a ticket changes. */
    public function boardText(Lottery $lottery): string
    {
        $lottery->loadMissing('agent:id,agent_code');
        $head = "🎟 {$lottery->name}, Round {$lottery->round_no}\n";
        if ($lottery->status === 'drawn') {
            return $head."🔒 The draw is completed. No more tickets.\nResults: ".Site::agentUrl($lottery->agent, '/#/results/'.$lottery->public_code);
        }

        $status = $lottery->tickets()->pluck('status', 'number');
        $by = ['available' => [], 'reserved' => [], 'paid' => []];
        foreach ($status as $number => $st) {
            $by[$st][] = (int) $number;
        }

        return $head
            .'Price: '.number_format((float) $lottery->ticket_price, 2)." ETB\n\n"
            .'🟢 Available ('.count($by['available'])."): ".self::ranges($by['available'])."\n\n"
            .'🟡 Booked, waiting for payment ('.count($by['reserved'])."): ".self::ranges($by['reserved'])."\n\n"
            .'🔴 Paid ('.count($by['paid'])."): ".self::ranges($by['paid'])."\n\n"
            ."Book online: ".$this->bookLink($lottery)."\n"
            .'Updated: '.now('Africa/Addis_Ababa')->format('d M H:i');
    }

    public function changeText(Lottery $lottery, array $numbers, string $kind, ?string $name): string
    {
        $tickets = '#'.implode(', #', $numbers);
        $who = $name ? ' ('.mb_substr($name, 0, 2).'***)' : '';
        $line = match ($kind) {
            'paid' => "🔴 Ticket {$tickets} PAID{$who}",
            'reserved' => "🟡 Ticket {$tickets} booked, waiting for payment{$who}",
            default => "🟢 Ticket {$tickets} is available again",
        };

        return "{$line}\n{$lottery->name}, Round {$lottery->round_no}";
    }
}

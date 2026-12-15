<?php

namespace App\Services;

use App\Models\Lottery;
use App\Models\Setting;
use App\Support\Phone;
use Illuminate\Support\Facades\Http;
use Throwable;

/** Builds the public winners text and posts it to the Telegram channel the super admin configured. */
class Announcer
{
    public const PLACEHOLDERS = ['lottery_name', 'round_no', 'winners', 'link', 'check_link'];

    public const DEFAULT_TEMPLATE = "🏆 {lottery_name} Round {round_no}: draw result\n\n{winners}\n\nSee the full result: {link}\nCheck your ticket with the reference from your SMS: {check_link}";

    public static function telegram(): array
    {
        return Setting::read('telegram') + ['enabled' => false, 'chat_id' => '', 'bot_token' => '', 'template' => self::DEFAULT_TEMPLATE];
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

        return preg_replace_callback('/\{(\w+)\}/', fn ($m) => (string) ($values[$m[1]] ?? $m[0]), $template ?? self::telegram()['template']);
    }

    /** @return array{ok:bool, error:?string} */
    public function sendTelegram(string $text, bool $force = false): array
    {
        $cfg = self::telegram();
        if (! $force && ! $cfg['enabled']) {
            return ['ok' => false, 'error' => 'Telegram posting is switched off.'];
        }
        if (blank($cfg['bot_token']) || blank($cfg['chat_id'])) {
            return ['ok' => false, 'error' => 'Telegram bot token or channel is not set.'];
        }

        try {
            $response = Http::timeout(15)->withoutRedirecting()
                ->post("https://api.telegram.org/bot{$cfg['bot_token']}/sendMessage", [
                    'chat_id' => $cfg['chat_id'], 'text' => $text, 'disable_web_page_preview' => false,
                ]);
            if ($response->json('ok') === true) {
                return ['ok' => true, 'error' => null];
            }

            return ['ok' => false, 'error' => $this->redact('Telegram said: '.($response->json('description') ?? $response->body()), $cfg)];
        } catch (Throwable $e) {
            return ['ok' => false, 'error' => $this->redact($e->getMessage(), $cfg)];
        }
    }

    private function redact(string $text, array $cfg): string
    {
        return mb_substr(str_replace($cfg['bot_token'], '***', $text), 0, 400);
    }
}

<?php

namespace App\Services;

use App\Jobs\SendTelegramUpdate;
use App\Models\Lottery;
use Illuminate\Support\Facades\Cache;

/**
 * Entry points for "something changed, tell the agent's Telegram channel". Cheap when the agent has
 * not set Telegram up. Several changes within a few seconds produce ONE board edit (Telegram allows
 * only about 20 posts a minute per channel).
 */
class TelegramFeed
{
    public static function lotteryOpened(Lottery $lottery): void
    {
        if (! self::on($lottery->agent_id)) {
            return;
        }
        SendTelegramUpdate::dispatch($lottery->id, 'new')->afterCommit();
        self::board($lottery);
    }

    /** $kind: reserved (yellow), paid (red) or released (green). $name is masked before posting. */
    public static function ticketsChanged(Lottery $lottery, array $numbers, string $kind, ?string $name = null): void
    {
        if (! self::on($lottery->agent_id) || $numbers === []) {
            return;
        }
        if (Announcer::telegram($lottery->agent_id)['post_changes']) {
            SendTelegramUpdate::dispatch($lottery->id, 'change', ['numbers' => array_values($numbers), 'kind' => $kind, 'name' => $name])->afterCommit();
        }
        self::board($lottery);
    }

    public static function board(Lottery $lottery): void
    {
        if (! self::on($lottery->agent_id)) {
            return;
        }
        if (Cache::add('tgboard:'.$lottery->id, 1, 30)) {
            SendTelegramUpdate::dispatch($lottery->id, 'board')->delay(now()->addSeconds(8))->afterCommit();
        }
    }

    private static function on(int $agentId): bool
    {
        return Announcer::telegram($agentId)['enabled'];
    }
}

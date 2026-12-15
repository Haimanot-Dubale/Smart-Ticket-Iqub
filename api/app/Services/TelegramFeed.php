<?php

namespace App\Services;

use App\Jobs\SendTelegramUpdate;
use App\Models\Lottery;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Entry points for "something changed, tell the agent's Telegram channel". Cheap when the agent has
 * not set Telegram up. Several changes within a few seconds produce ONE board edit (Telegram allows
 * only about 20 posts a minute per channel).
 */
class TelegramFeed
{
    public static function lotteryOpened(Lottery $lottery): void
    {
        self::safely(fn () => self::openedNow($lottery));
    }

    private static function openedNow(Lottery $lottery): void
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
        self::safely(fn () => self::changedNow($lottery, $numbers, $kind, $name));
    }

    private static function changedNow(Lottery $lottery, array $numbers, string $kind, ?string $name): void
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
        self::safely(fn () => self::boardNow($lottery));
    }

    /** Telegram is a bonus: a problem here must never stop a ticket sale or a draw. */
    private static function safely(callable $work): void
    {
        try {
            $work();
        } catch (\Throwable $e) {
            report($e);
        }
    }

    private static function boardNow(Lottery $lottery): void
    {
        if (! self::on($lottery->agent_id)) {
            return;
        }
        $lotteryId = $lottery->id;
        $schedule = function () use ($lotteryId) {
            if (Cache::add('tgboard:'.$lotteryId, 1, 30)) {
                SendTelegramUpdate::dispatch($lotteryId, 'board')->delay(now()->addSeconds(8));
            }
        };
        // Never touch the cache inside a database transaction: on PostgreSQL a duplicate-key
        // failure there would poison the whole sale or draw. Run it once the transaction is saved.
        if (DB::transactionLevel() > 0) {
            DB::afterCommit($schedule);
        } else {
            $schedule();
        }
    }

    private static function on(int $agentId): bool
    {
        return Announcer::telegram($agentId)['enabled'];
    }
}

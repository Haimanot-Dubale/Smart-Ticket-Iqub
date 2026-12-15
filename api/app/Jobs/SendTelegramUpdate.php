<?php

namespace App\Jobs;

use App\Models\AuditLog;
use App\Models\Lottery;
use App\Models\TelegramBoard;
use App\Services\Announcer;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

/** kind: new (lottery opened), board (live ticket board), change (one ticket event). */
class SendTelegramUpdate implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public int $lotteryId, public string $kind, public array $data = []) {}

    public function handle(Announcer $announcer): void
    {
        if ($this->kind === 'board') {
            Cache::forget('tgboard:'.$this->lotteryId); // changes after this moment schedule a new refresh
        }
        $lottery = Lottery::with('agent:id,agent_code')->find($this->lotteryId);
        if (! $lottery) {
            return;
        }
        $agentId = $lottery->agent_id;
        $cfg = Announcer::telegram($agentId);
        if (! $cfg['enabled']) {
            return;
        }

        $result = match ($this->kind) {
            'new' => $cfg['post_new'] ? $announcer->sendTelegram($agentId, $announcer->newLotteryText($lottery)) : null,
            'change' => $cfg['post_changes']
                ? $announcer->sendTelegram($agentId, $announcer->changeText($lottery, $this->data['numbers'], $this->data['kind'], $this->data['name'] ?? null))
                : null,
            'board' => $cfg['board'] ? $this->board($announcer, $lottery, $cfg) : null,
            default => null,
        };

        if ($result && ! $result['ok']) {
            AuditLog::create([
                'agent_id' => $agentId, 'lottery_id' => $lottery->id, 'action' => 'telegram.failed',
                'changes' => ['kind' => $this->kind, 'error' => $result['error']], 'created_at' => now(),
            ]);
        }
    }

    private function board(Announcer $announcer, Lottery $lottery, array $cfg): array
    {
        $text = $announcer->boardText($lottery);
        $board = TelegramBoard::where('lottery_id', $lottery->id)->first();

        if ($board && $board->chat_id === $cfg['chat_id']) {
            $result = $announcer->editTelegram($lottery->agent_id, (int) $board->message_id, $text);
            if ($result['ok']) {
                $board->touch();

                return $result;
            }
            if (empty($result['gone'])) {
                return $result;
            }
        }

        // First post, a changed channel, or the old message was deleted: post a fresh board.
        $result = $announcer->sendTelegram($lottery->agent_id, $text);
        if ($result['ok'] && $result['message_id']) {
            TelegramBoard::updateOrCreate(['lottery_id' => $lottery->id], ['chat_id' => $cfg['chat_id'], 'message_id' => $result['message_id']]);
        }

        return $result;
    }
}

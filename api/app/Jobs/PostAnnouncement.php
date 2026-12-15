<?php

namespace App\Jobs;

use App\Models\AuditLog;
use App\Models\Lottery;
use App\Services\Announcer;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class PostAnnouncement implements ShouldQueue
{
    use Queueable;

    public int $tries = 1; // a retry could post the same result twice

    public function __construct(public int $lotteryId, public string $link, public bool $force = false) {}

    public function handle(Announcer $announcer): void
    {
        $lottery = Lottery::where('status', 'drawn')->find($this->lotteryId);
        if (! $lottery || (! $this->force && ! Announcer::telegram()['enabled'])) {
            return;
        }
        $result = $announcer->sendTelegram($announcer->text($lottery, $this->link));
        AuditLog::create([
            'agent_id' => $lottery->agent_id, 'lottery_id' => $lottery->id, 'action' => 'announce.telegram',
            'changes' => $result, 'created_at' => now(),
        ]);
    }
}

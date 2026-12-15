<?php

namespace App\Http\Controllers;

use App\Jobs\PostAnnouncement;
use App\Models\AuditLog;
use App\Models\Lottery;
use App\Models\Setting;
use App\Services\Announcer;
use Illuminate\Http\Request;

class AnnounceController extends Controller
{
    public function show()
    {
        $c = Announcer::telegram();

        return [
            'enabled' => (bool) $c['enabled'], 'chat_id' => $c['chat_id'], 'template' => $c['template'],
            'has_token' => filled($c['bot_token']), 'placeholders' => Announcer::PLACEHOLDERS,
        ];
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'enabled' => 'required|boolean',
            'chat_id' => ['nullable', 'string', 'max:80', 'regex:/^(@[A-Za-z0-9_]{4,}|-?\d+)$/'],
            'bot_token' => 'nullable|string|max:200',
            'clear_token' => 'nullable|boolean',
            'template' => 'required|string|min:5|max:1500',
        ]);
        preg_match_all('/\{(\w+)\}/', $data['template'], $found);
        $unknown = array_diff($found[1], Announcer::PLACEHOLDERS);
        abort_if($unknown, 422, 'Unknown placeholder: {'.implode('}, {', $unknown).'}');

        $current = Announcer::telegram();
        $token = ! empty($data['clear_token']) ? '' : (filled($data['bot_token'] ?? null) ? $data['bot_token'] : $current['bot_token']);
        abort_if($data['enabled'] && (blank($token) || blank($data['chat_id'] ?? null)), 422, 'Enter the bot token and the channel before switching it on.');

        Setting::write('telegram', [
            'enabled' => $data['enabled'], 'chat_id' => $data['chat_id'] ?? '', 'bot_token' => $token, 'template' => $data['template'],
        ]);
        AuditLog::record('announce.settings.updated', null, null, ['enabled' => $data['enabled']]);

        return $this->show();
    }

    public function test()
    {
        return app(Announcer::class)->sendTelegram('Smart Ticket Iqub: test message. Posting to this channel works.', true);
    }

    /** Owner agent or an admin re-posts a finished draw to the Telegram channel. */
    public function post(Request $request, int $id)
    {
        $lottery = Lottery::visibleTo($request->user())->where('status', 'drawn')->findOrFail($id);
        abort_unless(Announcer::telegram()['enabled'], 422, 'Telegram posting is not switched on. Ask the super admin.');
        PostAnnouncement::dispatch($lottery->id, url('/#/results/'.$lottery->public_code), true);

        return ['queued' => true];
    }
}

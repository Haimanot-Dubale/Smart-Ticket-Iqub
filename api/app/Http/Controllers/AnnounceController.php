<?php

namespace App\Http\Controllers;

use App\Support\Site;
use App\Jobs\PostAnnouncement;
use App\Models\AuditLog;
use App\Models\Lottery;
use App\Models\Setting;
use App\Services\Announcer;
use App\Services\TelegramFeed;
use Illuminate\Http\Request;

class AnnounceController extends Controller
{
    /** Each agent configures their OWN bot and channel. */
    public function show(Request $request)
    {
        $c = Announcer::telegram($request->user()->id);

        return [
            'enabled' => (bool) $c['enabled'], 'post_new' => (bool) $c['post_new'], 'board' => (bool) $c['board'],
            'post_changes' => (bool) $c['post_changes'], 'chat_id' => $c['chat_id'], 'template' => $c['template'],
            'has_token' => filled($c['bot_token']), 'placeholders' => Announcer::PLACEHOLDERS,
        ];
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'enabled' => 'required|boolean',
            'post_new' => 'required|boolean',
            'board' => 'required|boolean',
            'post_changes' => 'required|boolean',
            'chat_id' => ['nullable', 'string', 'max:80', 'regex:/^(@[A-Za-z0-9_]{4,}|-?\d+)$/'],
            'bot_token' => 'nullable|string|max:200',
            'clear_token' => 'nullable|boolean',
            'template' => 'required|string|min:5|max:1500',
        ]);
        preg_match_all('/\{(\w+)\}/', $data['template'], $found);
        $unknown = array_diff($found[1], Announcer::PLACEHOLDERS);
        abort_if($unknown, 422, 'Unknown placeholder: {'.implode('}, {', $unknown).'}');

        $agentId = $request->user()->id;
        $current = Announcer::telegram($agentId);
        $token = ! empty($data['clear_token']) ? '' : (filled($data['bot_token'] ?? null) ? $data['bot_token'] : $current['bot_token']);
        abort_if($data['enabled'] && (blank($token) || blank($data['chat_id'] ?? null)), 422, 'Enter the bot token and the channel before switching it on.');

        Setting::write('telegram.'.$agentId, [
            'enabled' => $data['enabled'], 'post_new' => $data['post_new'], 'board' => $data['board'], 'post_changes' => $data['post_changes'],
            'chat_id' => $data['chat_id'] ?? '', 'bot_token' => $token, 'template' => $data['template'],
        ]);
        AuditLog::record('announce.settings.updated', null, null, ['enabled' => $data['enabled']]);

        // Switching on (or changing the channel): put a live board for every open lottery.
        if ($data['enabled']) {
            Lottery::where('agent_id', $agentId)->where('status', 'active')->get()->each(fn ($l) => TelegramFeed::board($l));
        }

        return $this->show($request);
    }

    public function test(Request $request)
    {
        return app(Announcer::class)->sendTelegram($request->user()->id, 'Smart Ticket Iqub: test message. Posting to this channel works.', true);
    }

    /** Re-post a finished draw to the lottery owner's own Telegram channel. */
    public function post(Request $request, int $id)
    {
        $lottery = Lottery::visibleTo($request->user())->where('status', 'drawn')->with('agent:id,agent_code')->findOrFail($id);
        abort_unless(Announcer::telegram($lottery->agent_id)['enabled'], 422, $request->user()->isAgent()
            ? 'Telegram posting is not switched on. Open My customer page and set up your Telegram channel.'
            : 'This agent has not set up a Telegram channel.');
        PostAnnouncement::dispatch($lottery->id, Site::agentUrl($lottery->agent ?? $request->user(), '/#/results/'.$lottery->public_code), true);

        return ['queued' => true];
    }
}

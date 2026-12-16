<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Lottery;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class LotteryController extends Controller
{
    public function index(Request $request)
    {
        $status = $request->query('status') === 'drawn' ? 'drawn' : 'active';

        return Lottery::visibleTo($request->user())->where('status', $status)
            ->withTicketStats()->with(['prizes', 'winners.ticket', 'agent:id,name'])
            ->orderByDesc($status === 'drawn' ? 'drawn_at' : 'created_at')->get();
    }

    public function show(Request $request, int $id)
    {
        return Lottery::visibleTo($request->user())->withTicketStats()
            // Only tickets that have a story are sent (sold, booked, or released once). The page fills in the untouched
            // available ones itself, so a lottery with 100,000 tickets stays light. Untouched tickets have version 0.
            ->with(['prizes', 'winners.ticket', 'agent:id,name',
                'tickets' => fn ($q) => $q->where(fn ($w) => $w->where('status', '<>', 'available')->orWhere('version', '>', 0))])
            ->findOrFail($id);
    }

    public function nextRound(Request $request)
    {
        $data = $request->validate(['name' => 'required|string', 'agent_id' => 'nullable|integer']);
        $agentId = $request->user()->isAgent() ? $request->user()->id : ($data['agent_id'] ?? 0);
        $last = Lottery::where('agent_id', $agentId)
            ->whereRaw('lower(name) = ?', [mb_strtolower(trim($data['name']))])->max('round_no');

        return ['round_no' => (int) $last + 1];
    }

    public function store(Request $request)
    {
        $user = $request->user();
        $data = $this->validated($request);
        $agentId = $user->isAgent()
            ? $user->id
            : $request->validate(['agent_id' => ['required', Rule::exists('users', 'id')->where('role', 'agent')->where('is_active', true)]])['agent_id'];
        $this->assertRoundFree($agentId, $data);

        $lottery = DB::transaction(function () use ($data, $agentId, $user) {
            $lottery = Lottery::create(collect($data)->except('prizes')->all() + [
                'agent_id' => $agentId,
                'created_by' => $user->id,
                'public_code' => Str::upper(Str::random(8)),
            ]);
            $this->savePrizes($lottery, $data['prizes']);
            $this->addTickets($lottery, 1, $lottery->ticket_count);
            AuditLog::record('lottery.created', $lottery);

            return $lottery;
        });

        \App\Services\TelegramFeed::lotteryOpened($lottery->load('prizes'));

        return response()->json($lottery, 201);
    }

    public function update(Request $request, int $id)
    {
        $data = $this->validated($request);

        return DB::transaction(function () use ($request, $id, $data) {
            $lottery = $this->editable($request, $id);
            $this->assertRoundFree($lottery->agent_id, $data, $lottery->id);
            $sold = $lottery->tickets()->where('status', '<>', 'available');

            abort_if((clone $sold)->exists() && (float) $data['ticket_price'] !== (float) $lottery->ticket_price,
                422, 'The price cannot change after tickets are booked.');
            abort_if((clone $sold)->where('number', '>', $data['ticket_count'])->exists(),
                422, 'Booked tickets exist above the new ticket count.');

            $old = $lottery->ticket_count;
            $before = $lottery->only(['name', 'round_no', 'ticket_count', 'ticket_price']);
            $lottery->update(collect($data)->except('prizes')->all());

            if ($data['ticket_count'] > $old) {
                $this->addTickets($lottery, $old + 1, $data['ticket_count']);
            } elseif ($data['ticket_count'] < $old) {
                Ticket::where('lottery_id', $lottery->id)->where('number', '>', $data['ticket_count'])->delete();
            }
            $lottery->prizes()->delete();
            $this->savePrizes($lottery, $data['prizes']);
            AuditLog::record('lottery.edited', $lottery, null, ['before' => $before]);
            \App\Services\TelegramFeed::board($lottery);

            return $lottery->load('prizes');
        });
    }

    public function destroy(Request $request, int $id)
    {
        DB::transaction(function () use ($request, $id) {
            $lottery = $this->editable($request, $id);
            abort_if($lottery->tickets()->where('status', '<>', 'available')->exists(),
                422, 'A lottery with booked tickets cannot be deleted.');
            AuditLog::record('lottery.deleted', $lottery, null, $lottery->only(['name', 'round_no']));
            $lottery->delete();
        });

        return response()->noContent();
    }

    /** Owner agent or an admin may change an active lottery's setup. */
    private function editable(Request $request, int $id): Lottery
    {
        $lottery = Lottery::visibleTo($request->user())->lockForUpdate()->findOrFail($id);
        abort_if($lottery->status !== 'active', 423, 'This lottery is drawn and locked.');

        return $lottery;
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => 'required|string|max:100',
            'round_no' => 'required|integer|min:1',
            'ticket_count' => 'required|integer|min:1|max:'.Lottery::MAX_TICKETS,
            'ticket_price' => 'required|numeric|min:1|max:10000000',
            'hold_hours' => 'required|integer|min:1|max:720',
            'draw_date' => 'nullable|date_format:Y-m-d',
            'logo' => 'nullable|string',
            'prizes' => 'required|array|min:1|max:5',
            'prizes.*.description' => 'required|string|max:150',
            'prizes.*.amount' => 'nullable|numeric|min:0',
        ]);
        $data['name'] = trim($data['name']);
        // 'logo' absent = keep the current one; empty string = remove it; a data URL = replace it.
        if ($request->exists('logo')) {
            $data['logo_data'] = \App\Support\Logo::clean($data['logo'] ?? null);
        }
        unset($data['logo']);
        abort_if(count($data['prizes']) > $data['ticket_count'], 422, 'There are more prizes than tickets.');

        return $data;
    }

    private function assertRoundFree(int $agentId, array $data, ?int $ignore = null): void
    {
        $exists = Lottery::where('agent_id', $agentId)->where('round_no', $data['round_no'])
            ->whereRaw('lower(name) = ?', [mb_strtolower($data['name'])])
            ->when($ignore, fn ($q) => $q->whereKeyNot($ignore))->exists();
        abort_if($exists, 422, 'This lottery name and round number already exist.');
    }

    private function savePrizes(Lottery $lottery, array $prizes): void
    {
        foreach (array_values($prizes) as $i => $prize) {
            $lottery->prizes()->create([
                'rank' => $i + 1,
                'description' => $prize['description'],
                'amount' => $prize['amount'] ?? null,
            ]);
        }
    }

    private function addTickets(Lottery $lottery, int $from, int $to): void
    {
        foreach (array_chunk(range($from, $to), 1000) as $chunk) {
            Ticket::insert(array_map(fn ($n) => ['lottery_id' => $lottery->id, 'number' => $n], $chunk));
        }
    }
}

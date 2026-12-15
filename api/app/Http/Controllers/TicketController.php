<?php

namespace App\Http\Controllers;

use App\Support\Site;
use App\Models\AuditLog;
use App\Models\Lottery;
use App\Models\SmsMessage;
use App\Models\Ticket;
use App\Services\DrawService;
use App\Services\SmsService;
use App\Services\TicketService;
use App\Support\Phone;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Selling and drawing: only the owning agent. Anyone else gets 404. */
class TicketController extends Controller
{
    public function save(Request $request, int $id, int $number, TicketService $service)
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(['reserved', 'paid'])],
            'buyer_name' => 'required|string|min:2|max:100',
            'buyer_phone' => 'required|string',
            'version' => 'required|integer',
        ]);
        $data['buyer_phone'] = Phone::normalize($data['buyer_phone']);
        abort_unless($data['buyer_phone'], 422, 'Phone must be 9 digits starting with 9 or 7.');
        $data['buyer_name'] = trim($data['buyer_name']);
        $data['version'] = (int) $data['version'];

        return $service->save($this->own($request, $id), $number, $data);
    }

    public function release(Request $request, int $id, int $number, TicketService $service)
    {
        $data = $request->validate(['version' => 'required|integer', 'reason' => 'required|string|min:3|max:200']);

        return $service->release($this->own($request, $id), $number, (int) $data['version'], $data['reason']);
    }

    public function remind(Request $request, int $id, int $number, SmsService $sms)
    {
        $lottery = $this->own($request, $id);
        abort_if($lottery->status !== 'active', 423, 'This lottery is drawn and locked.');
        $ticket = $lottery->tickets()->where('number', $number)->firstOrFail();
        abort_if($ticket->status !== 'reserved', 422, 'Only unpaid bookings get reminders.');
        $recent = SmsMessage::where('ticket_id', $ticket->id)->where('type', 'reminder')
            ->where('phone', $ticket->buyer_phone)->where('created_at', '>', now()->subHours(6))->exists();
        abort_if($recent, 429, 'A reminder was already sent in the last 6 hours.');

        $message = $sms->ticket($lottery, $ticket, 'reminder');
        abort_unless($message, 422, 'Payment reminders are switched off in SMS settings.');

        return $message;
    }

    /** Autofill and mistake warnings, limited to the signed-in agent's own buyers. */
    public function buyer(Request $request, int $id)
    {
        $lottery = $this->own($request, $id);
        $phone = Phone::normalize($request->query('phone'));
        if (! $phone) {
            return ['names' => [], 'numbers' => []];
        }
        $mine = Ticket::where('buyer_phone', $phone)
            ->whereHas('lottery', fn ($q) => $q->where('agent_id', $lottery->agent_id));

        return [
            'names' => (clone $mine)->distinct()->orderBy('buyer_name')->limit(5)->pluck('buyer_name'),
            'numbers' => (clone $mine)->where('lottery_id', $lottery->id)->orderBy('number')->pluck('number'),
        ];
    }

    public function history(Request $request, int $id, int $number)
    {
        $lottery = Lottery::visibleTo($request->user())->findOrFail($id);

        return AuditLog::where('lottery_id', $lottery->id)->where('ticket_number', $number)->orderByDesc('id')->get();
    }

    public function preview(Request $request, int $id, DrawService $draw)
    {
        return $draw->preview($this->own($request, $id), $this->winners($request));
    }

    public function complete(Request $request, int $id, DrawService $draw)
    {
        $lottery = $this->own($request, $id);
        $numbers = $this->winners($request);
        $request->validate(['confirm_round' => 'required|integer']);
        abort_if((int) $request->input('confirm_round') !== (int) $lottery->round_no,
            422, 'The round number you typed does not match.');
        $draw->complete($lottery, $numbers, Site::agentUrl($request->user(), '/#/results/'.$lottery->public_code));

        return ['completed' => true];
    }

    private function winners(Request $request): array
    {
        $data = $request->validate(['winners' => 'required|array|min:1|max:5', 'winners.*' => 'required|integer|min:1']);

        return array_map('intval', array_values($data['winners']));
    }

    private function own(Request $request, int $id): Lottery
    {
        return Lottery::where('agent_id', $request->user()->id)->findOrFail($id);
    }
}

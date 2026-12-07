<?php

namespace App\Http\Controllers;

use App\Jobs\SendSms;
use App\Models\Lottery;
use App\Models\SmsMessage;
use App\Models\SmsProvider;
use App\Support\Phone;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    public function dashboard(Request $request)
    {
        $user = $request->user();
        $active = Lottery::visibleTo($user)->where('status', 'active')->withTicketStats()->get();
        $alerts = [];

        foreach ($active as $l) {
            $label = "{$l->name} Round {$l->round_no}";
            if ($l->overdue_count > 0) {
                $alerts[] = ['type' => 'warning', 'lottery_id' => $l->id, 'text' => "{$label}: {$l->overdue_count} unpaid booking(s) older than {$l->hold_hours} hours."];
            }
            if ($l->paid_count == $l->ticket_count) {
                $alerts[] = ['type' => 'success', 'lottery_id' => $l->id, 'text' => "{$label}: sold out and fully paid. Ready to draw."];
            }
            if ($l->draw_date && $l->draw_date->lt(today('Africa/Addis_Ababa')->toDateString())) {
                $alerts[] = ['type' => 'error', 'lottery_id' => $l->id, 'text' => "{$label}: the draw date has passed but the draw is not completed."];
            }
        }

        if (! SmsProvider::where('enabled', true)->exists()) {
            $alerts[] = ['type' => 'error', 'lottery_id' => null, 'text' => 'SMS is not set up: customers are NOT receiving messages. '.($user->role === 'super_admin' ? 'Open SMS settings and enable a provider.' : 'Ask the super admin to enable an SMS provider.')];
        }

        $failed = $this->smsQuery($request)->where('status', 'failed')->count();
        if ($failed) {
            $alerts[] = ['type' => 'error', 'lottery_id' => null, 'text' => "{$failed} SMS message(s) failed. Open SMS log to retry."];
        }
        $stuck = $this->smsQuery($request)->where('status', 'queued')->where('created_at', '<', now()->subMinutes(10))->count();
        if ($stuck) {
            $alerts[] = ['type' => 'error', 'lottery_id' => null, 'text' => "{$stuck} SMS message(s) waiting over 10 minutes. Is the queue worker running?"];
        }

        return [
            'active_lotteries' => $active->count(),
            'paid_tickets' => $active->sum('paid_count'),
            'unpaid_tickets' => $active->sum('reserved_count'),
            'collected' => $active->sum(fn ($l) => $l->paid_count * $l->ticket_price),
            'outstanding' => $active->sum(fn ($l) => $l->reserved_count * $l->ticket_price),
            'alerts' => $alerts,
        ];
    }

    public function sms(Request $request)
    {
        return $this->smsQuery($request)
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->orderByDesc('id')->paginate(30);
    }

    public function retrySms(Request $request, int $id)
    {
        $sms = $this->smsQuery($request)->findOrFail($id);
        // Conditional update so a double click cannot queue two sends.
        $claimed = SmsMessage::whereKey($sms->id)->where('status', 'failed')->update(['status' => 'queued']);
        abort_unless($claimed, 422, 'Only failed messages can be retried.');
        SendSms::dispatch($sms->id);

        return $sms->refresh();
    }

    public function export(Request $request, int $id)
    {
        $lottery = Lottery::visibleTo($request->user())->findOrFail($id);

        return response()->streamDownload(function () use ($lottery) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // so Excel reads Amharic names correctly
            fputcsv($out, ['Ticket', 'Status', 'Name', 'Phone', 'Paid at'], ',', '"', '');
            foreach ($lottery->tickets()->get() as $t) {
                // Stop spreadsheet formula injection through buyer names.
                $name = preg_match('/^[=+\-@\t\r]/', (string) $t->buyer_name) ? "'".$t->buyer_name : $t->buyer_name;
                fputcsv($out, [$t->number, $t->status, $name, $t->buyer_phone, $t->paid_at], ',', '"', '');
            }
            fclose($out);
        }, "lottery-{$lottery->public_code}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Public results page: drawn lotteries only, buyer details masked. */
    public function publicResults(string $code)
    {
        $lottery = Lottery::where('public_code', strtoupper($code))->where('status', 'drawn')
            ->with(['winners.ticket', 'prizes'])->firstOrFail();

        return [
            'name' => $lottery->name,
            'round_no' => $lottery->round_no,
            'drawn_at' => $lottery->drawn_at,
            'winners' => $lottery->winners->map(fn ($w) => [
                'rank' => $w->rank,
                'number' => $w->ticket->number,
                'prize' => $lottery->prizes->firstWhere('rank', $w->rank)?->description,
                'name' => mb_substr($w->ticket->buyer_name, 0, 2).'***',
                'phone' => Phone::mask($w->ticket->buyer_phone),
            ]),
        ];
    }

    private function smsQuery(Request $request)
    {
        $user = $request->user();

        return SmsMessage::query()->when(! $user->isAdmin(), fn ($q) => $q->where('agent_id', $user->id));
    }
}

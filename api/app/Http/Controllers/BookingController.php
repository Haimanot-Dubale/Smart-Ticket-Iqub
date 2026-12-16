<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\User;
use App\Services\BookingService;
use App\Support\Logo;
use App\Support\Phone;
use App\Support\Site;
use Illuminate\Http\Request;

/** The agent's own inbox of online bookings, and the agent's customer page settings. */
class BookingController extends Controller
{
    public function index(Request $request, BookingService $service)
    {
        $agent = $request->user();
        $service->expireDue($agent->id);

        return Booking::where('agent_id', $agent->id)
            ->when($request->query('status') === 'pending', fn ($q) => $q->where('status', 'pending'))
            ->with('lottery:id,name,round_no,public_code')
            ->orderByRaw("case when status = 'pending' then 0 else 1 end")
            ->orderByDesc('id')->paginate(30);
    }

    /** Polled by the bell in the top bar. */
    public function summary(Request $request)
    {
        $pending = Booking::where('agent_id', $request->user()->id)->where('status', 'pending');

        return [
            'pending' => (clone $pending)->count(),
            'claimed' => (clone $pending)->whereNotNull('paid_claimed_at')->count(),
            'latest_id' => (int) Booking::where('agent_id', $request->user()->id)->max('id'),
        ];
    }

    public function accept(Request $request, int $id, BookingService $service)
    {
        return $service->confirm($this->own($request, $id), $request->user())->load('lottery:id,name,round_no,public_code');
    }

    public function reject(Request $request, int $id, BookingService $service)
    {
        $data = $request->validate(['note' => 'nullable|string|max:200']);

        return $service->reject($this->own($request, $id), $request->user(), $data['note'] ?? null)->load('lottery:id,name,round_no,public_code');
    }

    public function settings(Request $request)
    {
        // The address in this browser is the customer page address: remember it for Telegram and SMS links.
        Site::rememberAgentBase($request->user(), $request);

        return $this->settingsOf($request->user());
    }

    public function updateSettings(Request $request)
    {
        $agent = $request->user();
        $data = $request->validate([
            'agent_code' => ['required', 'alpha_num:ascii', 'min:3', 'max:10',
                fn ($attr, $value, $fail) => User::whereRaw('upper(agent_code) = ?', [mb_strtoupper($value)])->where('id', '!=', $agent->id)->exists()
                    ? $fail('This shop code is taken. Choose another.') : null],
            'telebirr_phone' => 'nullable|string|max:20',
            'cbe_account' => ['nullable', 'regex:/^[0-9]{6,20}$/'],
            'account_holder' => 'nullable|string|max:100',
            'other_bank_name' => 'nullable|string|max:60',
            'other_bank_account' => ['nullable', 'regex:/^[0-9A-Za-z\- ]{4,30}$/'],
            'shop_message' => 'nullable|string|max:300',
            'booking_hold_minutes' => 'required|integer|min:10|max:1440',
            'shop_logo' => 'nullable|string',
            'shop_enabled' => 'required|boolean',
            'notify_sms' => 'required|boolean',
        ]);

        if (filled($data['telebirr_phone'] ?? null)) {
            $data['telebirr_phone'] = Phone::normalize($data['telebirr_phone']);
            abort_unless($data['telebirr_phone'], 422, 'Telebirr number must be 9 digits starting with 9 or 7.');
        } else {
            $data['telebirr_phone'] = null;
        }
        $data['agent_code'] = mb_strtoupper($data['agent_code']);
        // absent = keep the current logo, empty = remove it, data URL = replace it
        if ($request->exists('shop_logo')) {
            $data['shop_logo'] = Logo::clean($data['shop_logo'] ?? null);
        } else {
            unset($data['shop_logo']);
        }

        abort_if($data['shop_enabled'] && ! ($data['telebirr_phone'] || filled($data['cbe_account'] ?? null) || filled($data['other_bank_account'] ?? null)),
            422, 'Add at least one payment method (Telebirr, CBE or another bank) before opening your page.');

        $agent->update($data);
        Site::rememberAgentBase($agent, $request);

        return $this->settingsOf($agent->refresh());
    }

    private function settingsOf(User $agent): array
    {
        return $agent->only([
            'agent_code', 'telebirr_phone', 'cbe_account', 'account_holder', 'other_bank_name', 'other_bank_account',
            'shop_enabled', 'shop_message', 'booking_hold_minutes', 'notify_sms',
        ]) + ['shop_url' => url('/#/a/'.$agent->agent_code), 'has_logo' => ! empty($agent->shop_logo)];
    }

    private function own(Request $request, int $id): Booking
    {
        return Booking::where('agent_id', $request->user()->id)->findOrFail($id);
    }
}

<?php

namespace App\Jobs;

use App\Models\SmsMessage;
use App\Services\Sms\SmsGateway;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class SendSms implements ShouldQueue
{
    use Queueable;

    /** No automatic retry: a timeout may still have delivered. The agent retries by hand. */
    public int $tries = 1;

    public function __construct(public int $smsId) {}

    public function handle(SmsGateway $gateway): void
    {
        $sms = SmsMessage::find($this->smsId);
        if (! $sms || $sms->status !== 'queued') {
            return;
        }
        $sms->increment('attempts');

        try {
            $gateway->send($sms->phone, $sms->body);
            $sms->update(['status' => 'sent', 'sent_at' => now(), 'error' => null]);
        } catch (Throwable $e) {
            $sms->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 500)]);
        }
    }
}

<?php

namespace App\Jobs;

use App\Models\SmsMessage;
use App\Services\Sms\SmsSender;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class SendSms implements ShouldQueue
{
    use Queueable;

    /** No automatic retry: a timeout may still have delivered. The agent retries by hand. */
    public int $tries = 1;

    public function __construct(public int $smsId) {}

    public function handle(SmsSender $sender): void
    {
        $sms = SmsMessage::find($this->smsId);
        if (! $sms || $sms->status !== 'queued') {
            return;
        }
        $sms->increment('attempts');

        try {
            $result = $sender->send($sms->phone, $sms->body);
        } catch (Throwable $e) {
            $result = ['ok' => false, 'provider' => null, 'error' => mb_substr($e->getMessage(), 0, 400)];
        }

        $sms->update([
            'status' => $result['ok'] ? 'sent' : 'failed',
            'provider' => $result['provider'],
            'sent_at' => $result['ok'] ? now() : null,
            'error' => $result['ok'] ? null : mb_substr((string) $result['error'], 0, 900),
        ]);
    }
}

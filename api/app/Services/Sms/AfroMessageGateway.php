<?php

namespace App\Services\Sms;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Check the field names against the API documentation in your AfroMessage account. */
class AfroMessageGateway implements SmsGateway
{
    public function send(string $phone, string $message): void
    {
        $response = Http::withToken(config('iqub.sms.token'))
            ->acceptJson()
            ->timeout(15)
            ->post(config('iqub.sms.url'), array_filter([
                'from' => config('iqub.sms.identifier'),
                'sender' => config('iqub.sms.sender'),
                'to' => $phone,
                'message' => $message,
            ]));

        if ($response->failed() || $response->json('acknowledge') !== 'success') {
            throw new RuntimeException('SMS gateway rejected the message: '.mb_substr($response->body(), 0, 300));
        }
    }
}

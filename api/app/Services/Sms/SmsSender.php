<?php

namespace App\Services\Sms;

use App\Models\SmsProvider;

class SmsSender
{
    /** Tries the enabled providers in priority order. @return array{ok:bool, provider:?string, error:?string} */
    public function send(string $phone, string $message): array
    {
        $providers = SmsProvider::where('enabled', true)->orderBy('priority')->orderBy('id')->get();
        if ($providers->isEmpty()) {
            return ['ok' => false, 'provider' => null,
                'error' => 'No SMS provider is enabled. The super admin must set one up in SMS settings.'];
        }

        $errors = [];
        foreach ($providers as $provider) {
            $result = (new HttpGateway($provider))->send($phone, $message);
            if ($result['ok']) {
                return ['ok' => true, 'provider' => $provider->label, 'error' => null];
            }
            $errors[] = "{$provider->label}: {$result['error']}";
            if ($result['ambiguous']) {
                $errors[] = 'Stopped: the provider may still have delivered it, so no other provider was tried.';
                break;
            }
        }

        return ['ok' => false, 'provider' => $provider->label, 'error' => implode(' | ', $errors)];
    }
}

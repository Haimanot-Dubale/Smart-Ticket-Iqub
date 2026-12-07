<?php

namespace App\Services\Sms;

use App\Models\SmsProvider;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/** Sends one SMS through any HTTP provider, driven entirely by the settings the super admin saved. */
class HttpGateway
{
    public function __construct(private SmsProvider $provider) {}

    /** @return array{ok:bool, error:?string, ambiguous:bool, status:?int, body:?string} */
    public function send(string $phone, string $message): array
    {
        $config = $this->provider->config;
        $secrets = $this->provider->secrets ?? [];

        try {
            $url = $this->safeUrl((string) ($config['url'] ?? ''));
            $vars = [
                'phone' => $this->formatPhone($phone, $config['phone_format'] ?? 'e164plus'),
                'message' => $message,
                'sender' => (string) ($config['sender'] ?? ''),
                'identifier' => (string) ($config['identifier'] ?? ''),
                'token' => (string) ($secrets['token'] ?? ''),
                'username' => (string) ($secrets['username'] ?? ''),
                'password' => (string) ($secrets['password'] ?? ''),
            ];
            $params = $this->params($config['params'] ?? [], $vars);

            $http = Http::timeout(15)->withoutRedirecting()->acceptJson();
            $http = match ($config['auth'] ?? 'none') {
                'bearer' => $http->withToken($vars['token']),
                'basic' => $http->withBasicAuth($vars['username'], $vars['password']),
                'header' => $http->withHeaders([($config['auth_header'] ?: 'X-API-Key') => $vars['token']]),
                default => $http,
            };

            if (($config['method'] ?? 'POST') === 'GET') {
                $response = $http->get($url, $params);
            } else {
                $response = match ($config['body_format'] ?? 'json') {
                    'form' => $http->asForm()->post($url, $params),
                    'query' => $http->send('POST', $url, ['query' => $params]),
                    default => $http->asJson()->post($url, $params),
                };
            }
        } catch (ConnectionException $e) {
            // A timeout may still have delivered the message, so the caller must not try another provider.
            $timeout = str_contains($e->getMessage(), 'timed out') || str_contains($e->getMessage(), 'cURL error 28');

            return $this->result(false, $this->redact('Connection failed: '.$e->getMessage(), $secrets), $timeout);
        } catch (Throwable $e) {
            return $this->result(false, $this->redact($e->getMessage(), $secrets));
        }

        $body = $this->redact(mb_substr($response->body(), 0, 400), $secrets);
        if (! $response->successful()) {
            return $this->result(false, "HTTP {$response->status()}: {$body}", false, $response->status(), $body);
        }
        if ($reason = $this->rejection($response->json(), $config)) {
            return $this->result(false, "{$reason}. Reply: {$body}", false, $response->status(), $body);
        }

        return $this->result(true, null, false, $response->status(), $body);
    }

    private function rejection($json, array $config): ?string
    {
        $path = trim((string) ($config['success_path'] ?? ''));
        if ($path !== '') {
            $actual = $this->text(data_get($json, $path));
            if (strcasecmp($actual, trim((string) ($config['success_value'] ?? ''))) !== 0) {
                return "Provider did not confirm: '{$path}' was '{$actual}'";
            }

            return null;
        }
        // Safety net when no success rule is set: obvious failure words in a JSON reply.
        if (is_array($json)) {
            $status = strtolower($this->text($json['status'] ?? ''));
            if (($json['success'] ?? null) === false || ($json['error'] ?? null) === true
                || in_array($status, ['error', 'failed', 'fail', 'failure'], true)) {
                return 'Provider reported an error';
            }
        }

        return null;
    }

    private function text($value): string
    {
        return match (true) {
            $value === true => 'true', $value === false => 'false', $value === null => '',
            is_scalar($value) => (string) $value, default => json_encode($value),
        };
    }

    private function params(array $rows, array $vars): array
    {
        $map = [];
        foreach ($vars as $key => $value) {
            $map['{'.$key.'}'] = $value;
        }
        $out = [];
        foreach ($rows as $row) {
            $name = trim((string) ($row['name'] ?? ''));
            $value = strtr((string) ($row['value'] ?? ''), $map);
            if ($name !== '' && $value !== '') { // an empty optional field (such as no sender name) is left out
                $out[$name] = $value;
            }
        }

        return $out;
    }

    /** Input is always +251XXXXXXXXX. */
    public function formatPhone(string $phone, string $format): string
    {
        $national = substr($phone, 4);

        return match ($format) {
            'e164' => '251'.$national, 'local' => '0'.$national, 'national' => $national, default => $phone,
        };
    }

    /** Only public https addresses: this server must not be pointed at internal services. */
    private function safeUrl(string $url): string
    {
        $parts = parse_url($url);
        if (($parts['scheme'] ?? '') !== 'https' || empty($parts['host'])) {
            throw new RuntimeException('The provider address must start with https://');
        }
        $ips = filter_var($parts['host'], FILTER_VALIDATE_IP) ? [$parts['host']] : (gethostbynamel($parts['host']) ?: []);
        if (! $ips) {
            throw new RuntimeException("Cannot find the server {$parts['host']}");
        }
        foreach ($ips as $ip) {
            if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                throw new RuntimeException('The provider address points to a private network and is blocked.');
            }
        }

        return $url;
    }

    private function redact(string $text, array $secrets): string
    {
        foreach ($secrets as $secret) {
            if (is_string($secret) && strlen($secret) >= 4) {
                $text = str_replace($secret, '***', $text);
            }
        }

        return $text;
    }

    private function result(bool $ok, ?string $error, bool $ambiguous = false, ?int $status = null, ?string $body = null): array
    {
        return compact('ok', 'error', 'ambiguous', 'status', 'body');
    }
}

<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * The public address of this site, for links inside SMS and Telegram posts that are built by the
 * background worker (which has no browser address). Order: an explicit APP_URL, then the address an
 * agent or admin is really using (learned from their requests), then Render's RENDER_EXTERNAL_URL.
 */
class Site
{
    public static function url(string $path = ''): string
    {
        return self::base().'/'.ltrim($path, '/');
    }

    public static function base(): string
    {
        $configured = rtrim((string) config('app.url'), '/');
        if ($configured !== '' && ! self::isLocal($configured)) {
            return $configured;
        }
        $seen = Setting::read('site')['url'] ?? null;
        if ($seen) {
            return $seen;
        }
        $render = rtrim((string) env('RENDER_EXTERNAL_URL', ''), '/');

        return $render !== '' ? $render : ($configured ?: 'http://localhost');
    }

    /**
     * Links for ONE agent's customers. The base is the exact address the agent has open when they use
     * "My customer page" (the same address as their customer page link), so posts and SMS send
     * customers to the page the agent shares, never to a default or localhost address.
     */
    public static function agentUrl(\App\Models\User $agent, string $path = ''): string
    {
        $base = Setting::read('shop_base.'.$agent->id)['url'] ?? self::base();

        return rtrim($base, '/').'/'.ltrim($path, '/');
    }

    public static function shopUrl(\App\Models\User $agent, string $suffix = ''): string
    {
        return self::agentUrl($agent, '/#/a/'.$agent->agent_code.$suffix);
    }

    public static function rememberAgentBase(\App\Models\User $agent, Request $request): void
    {
        $root = rtrim($request->getSchemeAndHttpHost(), '/');
        if (self::isLocal($root) || (Setting::read('shop_base.'.$agent->id)['url'] ?? null) === $root) {
            return;
        }
        Setting::write('shop_base.'.$agent->id, ['url' => $root]);
    }

    /** Called for every signed-in request: remember the address people really use. Cheap (checked every 5 minutes). */
    public static function learn(Request $request): void
    {
        if (! Cache::add('site_url_check', 1, 300)) {
            return;
        }
        $root = rtrim($request->getSchemeAndHttpHost(), '/');
        if (self::isLocal($root) || (Setting::read('site')['url'] ?? null) === $root) {
            return;
        }
        Setting::write('site', ['url' => $root]);
    }

    private static function isLocal(string $url): bool
    {
        $host = (string) parse_url($url, PHP_URL_HOST);

        return $host === '' || $host === 'localhost' || str_starts_with($host, '127.') || ! str_contains($host, '.');
    }
}

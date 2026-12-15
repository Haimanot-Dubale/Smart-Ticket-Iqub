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

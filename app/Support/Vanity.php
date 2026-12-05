<?php

namespace App\Support;

/**
 * Another address for the systems (05/12/2026, the electrician customer before he has his own domain): the same app
 * answers on a neutral host (e.g. braz.31-220-73-231.sslip.io) and, there, everything the browser sees stays on
 * neutral hosts too: the company pages, the sign-in at the Core's neutral host and the return to the app.
 *
 * KIBAN_VANITY_HOSTS="app-host=https://core-host;other-app-host=https://other-core-host". Without it nothing changes.
 */
class Vanity
{
    /** @return array<string, string> app host => Core address (https://...) */
    public static function hosts(): array
    {
        $hosts = [];

        foreach (array_filter(explode(';', (string) config('kiban.vanity_hosts'))) as $pair) {
            [$host, $core] = array_pad(array_map('trim', explode('=', $pair, 2)), 2, '');

            if ($host !== '' && str_starts_with($core, 'https://')) {
                $hosts[mb_strtolower($host)] = rtrim($core, '/');
            }
        }

        return $hosts;
    }

    /** The neutral host of the current request, or null on the usual address. */
    public static function host(): ?string
    {
        // Commands and queued jobs have a fake request on "localhost": never a neutral host.
        if (! app()->bound('request')) {
            return null;
        }

        $host = mb_strtolower((string) request()->getHost());

        return array_key_exists($host, self::hosts()) ? $host : null;
    }

    /** Where the app is, as the browser sees it: the neutral host, or APP_URL. */
    public static function appUrl(): string
    {
        $host = self::host();

        return $host !== null ? 'https://'.$host : rtrim((string) config('app.url'), '/');
    }

    /** Where the Core is, as the browser sees it (sign-in, account): the neutral Core host, or KIBAN_CORE_URL. */
    public static function coreUrl(): string
    {
        $host = self::host();

        return $host !== null ? self::hosts()[$host] : rtrim((string) config('kiban.core.url'), '/');
    }
}

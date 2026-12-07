<?php

namespace Tests\Feature;

use App\Support\Vanity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A neutral address of the app (05/12/2026): on it, the sign-in goes to the Core's neutral address and comes back to
 * the neutral address; the usual address does not change.
 */
class VanityHostTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_sign_in_on_a_neutral_address_stays_on_neutral_addresses(): void
    {
        config(['kiban.vanity_hosts' => 'braz.exemplo.test=https://conta-braz.exemplo.test']);
        $this->tenant('braz-eletrica', ['campo' => []], ['white_label' => true]);

        $response = $this->get('http://braz.exemplo.test/braz-eletrica/auth/login');
        $location = (string) $response->headers->get('Location');

        $this->assertStringStartsWith('https://conta-braz.exemplo.test/oauth/authorize?', $location);
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
        $this->assertSame('https://braz.exemplo.test/auth/callback', $query['redirect_uri']);

        // The usual address keeps the usual Core.
        $usual = (string) $this->get(config('app.url').'/braz-eletrica/auth/login')->headers->get('Location');
        $this->assertStringStartsWith(rtrim((string) config('kiban.core.url'), '/').'/oauth/authorize?', $usual);
        $this->assertSame([], array_diff_key(Vanity::hosts(), ['braz.exemplo.test' => true]));
    }

    public function test_the_scripts_come_from_the_neutral_address(): void
    {
        // The browser blocks scripts loaded later (the search of a select) from another address: on the neutral
        // address every file comes from it. The origin is chosen when the app starts, so this re-registers it.
        config(['kiban.vanity_hosts' => 'braz.exemplo.test=https://conta-braz.exemplo.test']);
        $this->app->instance('request', \Illuminate\Http\Request::create('https://braz.exemplo.test/braz-eletrica'));
        (new \App\Providers\AppServiceProvider($this->app))->register();

        $this->assertStringStartsWith('https://braz.exemplo.test/js/', asset('js/app.js'));
    }
}

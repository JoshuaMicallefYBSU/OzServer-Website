<?php

namespace Tests\Feature;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AuthTest extends TestCase
{
    private function connect(): void
    {
        config([
            'ozsystems.url' => 'https://ozsystems.example.test',
            'ozsystems.client_id' => 'client-id',
            'ozsystems.client_secret' => 'client-secret',
            'ozsystems.redirect' => 'http://localhost/auth/ozsystems/callback',
        ]);
    }

    private function account(array $roles, array $attributes = []): array
    {
        return [
            'cid' => 1234567,
            'active' => true,
            'name' => ['first' => 'Test', 'short' => 'Test M', 'full' => 'Test M 1234567'],
            'roles' => $roles,
            'attributes' => $attributes,
            'settings' => (object) [],
            'sessions_valid_from' => null,
        ];
    }

    public function test_logging_in_is_unavailable_until_ozsystems_is_set_up(): void
    {
        $this->get('/auth/sso/login')->assertRedirect('/')->assertSessionHas('error');
    }

    public function test_a_developer_signs_in_through_ozsystems_and_reaches_the_console(): void
    {
        $this->connect();
        Http::fake([
            'ozsystems.example.test/oauth/token' => Http::response(['access_token' => 'user-token']),
            'ozsystems.example.test/api/v1/me' => Http::response(['account' => $this->account(['Developer'], ['view console']), 'server_time' => now()->toIso8601ZuluString()]),
            // The account sync, which signing in may start
            'ozsystems.example.test/api/v1/accounts*' => Http::response(['accounts' => [], 'next' => null]),
        ]);

        // Sent to sign in, and on to OzSystems with PKCE
        $this->get('/console')->assertRedirect('/auth/sso/login');
        $login = $this->get('/auth/sso/login');
        $authorize = $login->headers->get('Location');
        $this->assertStringStartsWith('https://ozsystems.example.test/oauth/authorize?', $authorize);
        parse_str(parse_url($authorize, PHP_URL_QUERY), $query);
        $this->assertSame('S256', $query['code_challenge_method']);

        // Back from OzSystems: to the console, signed in
        $this->get('/auth/ozsystems/callback?'.http_build_query(['code' => 'the-code', 'state' => $query['state']]))
            ->assertRedirect('/console');
        $this->assertAuthenticated();
        $this->get('/console')->assertOk()->assertSee('Sign out');

        Http::assertSent(fn (Request $request) => $request->url() === 'https://ozsystems.example.test/oauth/token'
            && ($request->data()['grant_type'] ?? null) === 'authorization_code'
            && $request['code'] === 'the-code' && $request['client_secret'] === 'client-secret' && filled($request['code_verifier']));
    }

    public function test_a_callback_nobody_started_signs_nobody_in(): void
    {
        $this->connect();
        Http::fake();

        $this->get('/auth/ozsystems/callback?code=x&state=forged')->assertRedirect('/?sso=expired');
        $this->assertGuest();
        // No code is ever swapped (the account sync may still run)
        Http::assertNotSent(fn (Request $request) => ($request->data()['grant_type'] ?? null) === 'authorization_code');
    }
}

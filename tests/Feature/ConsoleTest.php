<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ConsoleTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.ozserver_api.url' => 'https://api.example.test',
            'services.ozserver_api.console_token' => 'console-token-0123456789abcdef',
        ]);
        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class);
    }

    /** Everything the console has. */
    private const ALL = ['view console', 'send console messages', 'edit division info'];

    /** Someone signed in through OzSystems, holding these OzServer attributes. */
    private function member(string ...$attributes): User
    {
        return User::fromAccount([
            'cid' => 1234567,
            'active' => true,
            'name' => ['first' => 'Test', 'short' => 'Test M', 'full' => 'Test M 1234567'],
            'roles' => ['Developer'],
            'attributes' => $attributes,
        ]);
    }

    public function test_someone_not_signed_in_is_sent_to_sign_in(): void
    {
        $this->get('/console')->assertRedirect('/auth/sso/login');
        $this->getJson('/console/api/messages')->assertStatus(401);
        $this->getJson('/console/api/visits')->assertStatus(401);
    }

    public function test_someone_signed_in_without_view_console_is_sent_away(): void
    {
        // A role's name is not enough: only the attribute opens it
        $pilot = $this->member('send console messages', 'edit division info');

        $this->actingAs($pilot)->get('/console')
            ->assertRedirect('/')
            ->assertSessionHas('error', 'You do not have permission to access the OzServer console.');
        $this->actingAs($pilot)->getJson('/console/api/messages')->assertStatus(403);
        $this->actingAs($pilot)->getJson('/console/api/logs?since=2+minutes&limit=1000')->assertStatus(403);
        $this->actingAs($pilot)->getJson('/console/api/visits')->assertStatus(403);
    }

    public function test_the_homepage_says_why(): void
    {
        $this->actingAs($this->member())->followingRedirects()->get('/console')
            ->assertOk()
            ->assertSee('You do not have permission to access the OzServer console.');
    }

    public function test_people_with_view_console_open_it_without_a_password(): void
    {
        $this->actingAs($this->member('view console'))->get('/console')
            ->assertOk()
            ->assertDontSee('type="password"', false)
            ->assertSee('Sign out');
    }

    public function test_a_suspended_developer_is_sent_away(): void
    {
        $suspended = $this->member(...self::ALL);
        $suspended->active = false;

        $this->actingAs($suspended)->get('/console')->assertRedirect('/');
    }

    public function test_the_old_password_route_is_gone(): void
    {
        $this->postJson('/console/unlock', ['password' => 'anything'])->assertNotFound();
    }

    public function test_sending_forwards_to_the_api_with_the_token(): void
    {
        Http::fake(['api.example.test/*' => Http::response(['id' => 7], 201)]);

        $this->actingAs($this->member(...self::ALL))
            ->postJson('/console/api/messages', [
                'body' => 'Please restart vatSys',
                'server' => 'live',
                'callsigns' => [],
                // Whatever the browser says, every message is signed by the team.
                'sent_by' => 'Someone Else',
            ])
            ->assertStatus(201)
            ->assertJson(['id' => 7]);

        Http::assertSent(fn (Request $request) => $request->url() === 'https://api.example.test/api/v1/admin/messages'
            && $request->hasHeader('Authorization', 'Bearer console-token-0123456789abcdef')
            && $request['title'] === ''
            && $request['callsigns'] === null
            && $request['allow_reply'] === true
            && $request['expires_minutes'] === 15
            && $request['sent_by'] === 'OzServer Development Team');
    }

    public function test_sending_to_chosen_controllers_passes_the_list(): void
    {
        Http::fake(['api.example.test/*' => Http::response(['id' => 8], 201)]);

        $this->actingAs($this->member(...self::ALL))
            ->postJson('/console/api/messages', ['body' => 'Hi', 'callsigns' => ['ML-BLA_CTR', 'ML_APP']])
            ->assertStatus(201);

        Http::assertSent(fn (Request $request) => $request['callsigns'] === ['ML-BLA_CTR', 'ML_APP']);
    }

    public function test_sending_validates_before_forwarding(): void
    {
        Http::fake();

        $this->actingAs($this->member(...self::ALL))
            ->postJson('/console/api/messages', ['title' => '', 'body' => 'x', 'expires_minutes' => 1, 'sent_by' => 'Dev'])
            ->assertStatus(422);

        Http::assertNothingSent();
    }

    public function test_a_withdraw_id_too_long_for_an_integer_is_not_a_route(): void
    {
        Http::fake();

        $this->actingAs($this->member(...self::ALL))
            ->postJson('/console/api/messages/99999999999999999999/withdraw')
            ->assertNotFound();

        Http::assertNothingSent();
    }

    public function test_the_api_refusing_the_token_does_not_look_like_a_locked_console(): void
    {
        Http::fake(['api.example.test/*' => Http::response(['message' => 'A valid console token is required.'], 401)]);

        $this->actingAs($this->member(...self::ALL))
            ->getJson('/console/api/clients?server=all')
            ->assertStatus(502);
    }

    public function test_the_log_feed_needs_a_signed_in_developer(): void
    {
        Http::fake();

        $this->getJson('/console/api/logs?since=2+minutes&limit=1000')->assertStatus(401);

        Http::assertNothingSent();
    }

    public function test_the_log_feed_forwards_to_the_api_without_a_token_when_none_is_set(): void
    {
        // Neither token: the feed does not depend on messages being configured.
        config(['services.ozserver_api.console_token' => null]);
        Http::fake(['api.example.test/*' => Http::response([['message' => 'Claimed BLA', 'context' => (object) []]])]);

        $response = $this->actingAs($this->member(...self::ALL))
            ->getJson('/console/api/logs?since=1+hour&limit=5000&server=sb1')
            ->assertOk()
            ->assertJsonPath('0.message', 'Claimed BLA');
        // Passed back as it came: an empty object is still an object.
        $this->assertStringContainsString('"context":{}', $response->getContent());

        Http::assertSent(fn (Request $request) => str_starts_with($request->url(), 'https://api.example.test/api/v1/client-logs?')
            && $request['since'] === '1 hour'
            && (int) $request['limit'] === 5000
            && $request['server'] === 'sb1'
            && ! $request->hasHeader('Authorization'));
    }

    public function test_the_log_feed_sends_its_own_token_when_one_is_set(): void
    {
        config(['services.ozserver_api.client_logs_token' => 'logs-token-0123456789']);
        Http::fake(['api.example.test/*' => Http::response([])]);

        $this->actingAs($this->member(...self::ALL))
            ->getJson('/console/api/logs?since=2+minutes&limit=1000')
            ->assertOk();

        // Every server: no server is passed on. And never the messages token.
        Http::assertSent(fn (Request $request) => $request->hasHeader('Authorization', 'Bearer logs-token-0123456789')
            && ! str_contains($request->url(), 'server='));
    }

    public function test_the_log_feed_falls_back_to_the_console_token(): void
    {
        Http::fake(['api.example.test/*' => Http::response([])]);

        $this->actingAs($this->member(...self::ALL))
            ->getJson('/console/api/logs?since=2+minutes&limit=1000')
            ->assertOk();

        Http::assertSent(fn (Request $request) => $request->hasHeader('Authorization', 'Bearer console-token-0123456789abcdef'));
    }

    public function test_the_log_feed_validates_before_forwarding(): void
    {
        Http::fake();

        $session = $this->actingAs($this->member(...self::ALL));
        $session->getJson('/console/api/logs?since=100+years&limit=1000')->assertStatus(422);
        $session->getJson('/console/api/logs?since=2+minutes&limit=50000')->assertStatus(422);
        $session->getJson('/console/api/logs?since=2+minutes&limit=1000&server=prod')->assertStatus(422);

        Http::assertNothingSent();
    }

    public function test_divisions_need_a_developer(): void
    {
        Http::fake();

        $this->getJson('/console/api/divisions')->assertStatus(401);
        $this->actingAs($this->member())->getJson('/console/api/divisions')->assertStatus(403);
        $this->actingAs($this->member())->putJson('/console/api/divisions/australia', ['code' => 'AUS'])->assertStatus(403);

        Http::assertNothingSent();
    }

    public function test_a_division_code_is_changed_through_the_api_with_the_console_token(): void
    {
        Http::fake(['api.example.test/*' => Http::response(['code' => 'AUS', 'url' => '/stats/AUS'])]);

        $this->actingAs($this->member(...self::ALL))
            ->putJson('/console/api/divisions/australia', ['code' => 'aus'])
            ->assertOk()
            ->assertJson(['code' => 'AUS']);

        Http::assertSent(fn (Request $request) => $request->method() === 'PUT'
            && $request->url() === 'https://api.example.test/api/v1/admin/divisions/australia'
            && $request['code'] === 'AUS'
            && $request->hasHeader('Authorization', 'Bearer console-token-0123456789abcdef'));
    }

    public function test_a_division_code_is_checked_before_it_is_sent(): void
    {
        Http::fake();

        $session = $this->actingAs($this->member(...self::ALL));
        $session->putJson('/console/api/divisions/australia', ['code' => 'a b'])->assertStatus(422);
        $session->putJson('/console/api/divisions/Not_A_Region', ['code' => 'AUS'])->assertNotFound();

        Http::assertNothingSent();
    }

    public function test_the_console_has_a_divisions_section(): void
    {
        $this->actingAs($this->member(...self::ALL))->get('/console')
            ->assertOk()
            ->assertSee('data-tab="divisions"', false);
    }
    public function test_viewers_can_read_everything_but_change_nothing(): void
    {
        Http::fake(['api.example.test/*' => Http::response([])]);
        $viewer = $this->member('view console');

        $this->actingAs($viewer)->get('/console')->assertOk()
            ->assertSee('const CAN_SEND = false;', false)
            ->assertSee('const CAN_EDIT_DIVISIONS = false;', false)
            ->assertSee('You can read the messages sent, but not send or withdraw them.')
            ->assertSee('You can see the codes, but not change them.');

        foreach (['/console/api/messages', '/console/api/clients', '/console/api/divisions', '/console/api/visits', '/console/api/logs?since=2+minutes&limit=1000'] as $url) {
            $this->getJson($url)->assertOk();
        }

        Http::fake();
        $this->postJson('/console/api/messages', ['body' => 'Hi'])->assertForbidden();
        $this->postJson('/console/api/messages/7/withdraw')->assertForbidden();
        $this->putJson('/console/api/divisions/australia', ['code' => 'AUS'])->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_each_change_needs_its_own_attribute(): void
    {
        Http::fake(['api.example.test/*' => Http::response(['id' => 7, 'code' => 'AUS', 'url' => '/stats/AUS'], 201)]);

        $sender = $this->member('view console', 'send console messages');
        $this->actingAs($sender)->get('/console')->assertSee('const CAN_SEND = true;', false)->assertSee('const CAN_EDIT_DIVISIONS = false;', false);
        $this->postJson('/console/api/messages', ['body' => 'Hi'])->assertStatus(201);
        $this->putJson('/console/api/divisions/australia', ['code' => 'AUS'])->assertForbidden();

        $editor = $this->member('view console', 'edit division info');
        $this->actingAs($editor)->get('/console')->assertSee('const CAN_SEND = false;', false)->assertSee('const CAN_EDIT_DIVISIONS = true;', false);
        $this->putJson('/console/api/divisions/australia', ['code' => 'AUS'])->assertStatus(201);
        $this->postJson('/console/api/messages', ['body' => 'Hi'])->assertForbidden();
    }

    public function test_nothing_works_without_view_console_even_with_the_other_attributes(): void
    {
        Http::fake();

        $this->actingAs($this->member('send console messages', 'edit division info'));
        $this->postJson('/console/api/messages', ['body' => 'Hi'])->assertForbidden();
        $this->putJson('/console/api/divisions/australia', ['code' => 'AUS'])->assertForbidden();

        Http::assertNothingSent();
    }

    public function test_a_suspended_account_holds_no_attributes(): void
    {
        $suspended = $this->member(...self::ALL);
        $suspended->active = false;

        $this->assertFalse($suspended->can('view console'));
        $this->assertTrue($this->member(...self::ALL)->can('view console'));
    }
    private function divisionsAnswer(): array
    {
        return [[
            'code' => 'PAC', 'name' => 'VATPAC', 'region' => 'australia', 'region_label' => 'Australia', 'url' => '/stats/PAC',
            'tokens' => [['id' => 4, 'label' => 'VATPAC Ops', 'prefix' => 'ozs_pac_1a2b', 'created_at' => '2026-12-09T08:00:00Z', 'last_used_at' => null]],
        ]];
    }

    public function test_a_viewer_sees_the_keys_listed_but_none_of_any_key(): void
    {
        Http::fake(['api.example.test/*' => Http::response($this->divisionsAnswer())]);

        $this->actingAs($this->member('view console'))->getJson('/console/api/divisions')
            ->assertOk()
            ->assertJsonPath('0.tokens.0.label', 'VATPAC Ops')
            ->assertJsonPath('0.tokens.0.prefix', '');
    }

    public function test_an_editor_sees_each_key_s_first_characters(): void
    {
        Http::fake(['api.example.test/*' => Http::response($this->divisionsAnswer())]);

        $this->actingAs($this->member('view console', 'edit division info'))->getJson('/console/api/divisions')
            ->assertOk()
            ->assertJsonPath('0.tokens.0.prefix', 'ozs_pac_1a2b');
    }

    public function test_keys_are_made_and_revoked_only_with_edit_division_info(): void
    {
        Http::fake([
            'api.example.test/api/v1/admin/divisions/australia/tokens/4' => Http::response(['revoked' => true]),
            'api.example.test/api/v1/admin/divisions/australia/tokens' => Http::response(['id' => 5, 'label' => 'VATPAC Ops', 'token' => 'ozs_pac_secret'], 201),
        ]);

        $this->actingAs($this->member('view console'));
        $this->postJson('/console/api/divisions/australia/tokens', ['label' => 'VATPAC Ops'])->assertForbidden();
        $this->deleteJson('/console/api/divisions/australia/tokens/4')->assertForbidden();
        Http::assertNothingSent();

        $this->actingAs($this->member('view console', 'edit division info'));
        $this->postJson('/console/api/divisions/australia/tokens', ['label' => ''])->assertStatus(422);
        $this->postJson('/console/api/divisions/australia/tokens', ['label' => 'VATPAC Ops'])
            ->assertStatus(201)
            ->assertJson(['token' => 'ozs_pac_secret']);
        $this->deleteJson('/console/api/divisions/australia/tokens/4')->assertOk()->assertJson(['revoked' => true]);

        Http::assertSent(fn (Request $request) => $request->method() === 'POST'
            && $request->url() === 'https://api.example.test/api/v1/admin/divisions/australia/tokens'
            && $request['label'] === 'VATPAC Ops'
            && $request->hasHeader('Authorization', 'Bearer console-token-0123456789abcdef'));
        Http::assertSent(fn (Request $request) => $request->method() === 'DELETE'
            && $request->url() === 'https://api.example.test/api/v1/admin/divisions/australia/tokens/4');
    }
    public function test_the_tas_checks_need_view_console(): void
    {
        Http::fake();

        $this->getJson('/console/api/tas')->assertStatus(401);
        $this->actingAs($this->member('send console messages'))->getJson('/console/api/tas')->assertForbidden();

        Http::assertNothingSent();
    }

    public function test_the_tas_checks_are_read_from_the_api_for_the_server_shown(): void
    {
        Http::fake(['api.example.test/*' => Http::response(['flag_seconds' => 120, 'flights' => [
            ['callsign' => 'ANZ2', 'server' => 'live', 'flagged' => true, 'delta_seconds' => 180, 'status' => 'monitoring'],
        ]])]);

        $this->actingAs($this->member('view console'))->getJson('/console/api/tas?server=live')
            ->assertOk()
            ->assertJsonPath('flights.0.callsign', 'ANZ2')
            ->assertJsonPath('flights.0.flagged', true);
        $this->actingAs($this->member('view console'))->getJson('/console/api/tas?server=moon')->assertStatus(422);

        Http::assertSent(fn (Request $request) => str_starts_with($request->url(), 'https://api.example.test/api/v1/admin/tas?')
            && $request['server'] === 'live'
            && $request->hasHeader('Authorization', 'Bearer console-token-0123456789abcdef'));
    }

    public function test_the_console_has_a_tas_section(): void
    {
        Http::fake(['api.example.test/*' => Http::response([])]);

        $this->actingAs($this->member('view console'))->get('/console')
            ->assertOk()
            ->assertSee('data-tab="tas"', false);
    }

    public function test_all_controllers_needs_its_own_attribute(): void
    {
        Http::fake();
        $range = '/console/api/event-controllers?from=2026-12-07T07:00:00Z&to=2026-12-07T11:00:00Z';

        $this->getJson($range)->assertStatus(401);
        $this->actingAs($this->member('view console', 'send console messages', 'edit division info'))->getJson($range)->assertForbidden();
        $this->actingAs($this->member('view console', 'send console messages'))->getJson('/console/api/event-controllers/events')->assertForbidden();
        // Not without the console itself either.
        $this->actingAs($this->member('view all event controllers'))->getJson($range)->assertForbidden();

        Http::assertNothingSent();
    }

    public function test_all_controllers_reads_the_range_from_the_api(): void
    {
        Http::fake(['api.example.test/*' => Http::response(['controllers' => [
            ['cid' => 1342084, 'name' => 'Joshua M', 'minutes' => 105, 'connections' => [['callsign' => 'BN-INL_CTR']]],
        ]])]);
        $member = $this->member('view console', 'view all event controllers');

        $this->actingAs($member)->getJson('/console/api/event-controllers?from=2026-12-07T07:00:00Z&to=2026-12-07T11:00:00Z')
            ->assertOk()
            ->assertJsonPath('controllers.0.name', 'Joshua M');
        $this->actingAs($member)->getJson('/console/api/event-controllers?from=tuesday&to=2026-12-07T11:00:00Z')->assertStatus(422);
        $this->actingAs($member)->getJson('/console/api/event-controllers')->assertStatus(422);

        Http::assertSent(fn (Request $request) => str_starts_with($request->url(), 'https://api.example.test/api/v1/admin/event-controllers?')
            && $request['from'] === '2026-12-07T07:00:00Z' && $request['to'] === '2026-12-07T11:00:00Z'
            && $request->hasHeader('Authorization', 'Bearer console-token-0123456789abcdef'));
    }

    public function test_the_all_controllers_tab_shows_only_with_the_attribute(): void
    {
        Http::fake(['api.example.test/*' => Http::response([])]);

        $this->actingAs($this->member('view console'))->get('/console')
            ->assertOk()
            ->assertDontSee('data-ltab="all"', false);
        $this->actingAs($this->member('view console', 'view all event controllers'))->get('/console')
            ->assertOk()
            ->assertSee('data-ltab="all"', false)
            ->assertSee('id="evc-list"', false);
    }
}

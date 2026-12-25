<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\EventViews;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class RecordsTest extends TestCase
{
    private function member(int $cid = 1234567, string ...$attributes): User
    {
        return User::fromAccount([
            'cid' => $cid,
            'active' => true,
            'name' => ['first' => 'Test', 'short' => 'Test M', 'full' => "Test M {$cid}"],
            'roles' => ['VATSIM Member'],
            'attributes' => $attributes,
        ]);
    }

    private function useApi(): void
    {
        config([
            'services.ozserver_api.url' => 'https://api.example.test',
            'services.ozserver_api.console_token' => 'console-token-0123456789abcdef',
        ]);
    }

    public function test_an_event_s_controllers_need_the_attribute(): void
    {
        $this->useApi();
        Http::fake();

        $this->getJson('/records/21931/controllers')->assertStatus(401);
        $this->actingAs($this->member(1234567, 'view console'))->getJson('/records/21931/controllers')->assertForbidden();

        Http::assertNothingSent();
    }

    public function test_an_event_s_controllers_are_read_from_the_api_with_the_console_token(): void
    {
        $this->useApi();
        Http::fake(['api.example.test/*' => Http::response(['event' => ['id' => 21931], 'controllers' => [
            ['cid' => 1342084, 'name' => 'Joshua M', 'minutes' => 105, 'connections' => [['callsign' => 'BN-INL_CTR']]],
        ]])]);

        $this->actingAs($this->member(1234567, 'view all event controllers'))->getJson('/records/07dec26-milk-run-monday/controllers')
            ->assertOk()
            ->assertJsonPath('controllers.0.name', 'Joshua M');

        Http::assertSent(fn (Request $request) => $request->url() === 'https://api.example.test/api/v1/admin/records/07dec26-milk-run-monday/controllers'
            && $request->hasHeader('Authorization', 'Bearer console-token-0123456789abcdef'));
    }

    public function test_the_all_atc_tab_shows_only_with_the_attribute(): void
    {
        $this->get('/records/21931')->assertOk()->assertDontSee('data-tab="allatc"', false);
        $this->actingAs($this->member())->get('/records/21931')->assertOk()->assertDontSee('data-tab="allatc"', false);
        $this->actingAs($this->member(1234567, 'view all event controllers'))->get('/records/21931')
            ->assertOk()
            ->assertSee('data-tab="allatc"', false);
        // Never on the live map.
        $this->actingAs($this->member(1234567, 'view all event controllers'))->get('/live-map')->assertOk()->assertDontSee('data-tab="allatc"', false);
    }

    public function test_opening_an_event_signed_in_remembers_it_for_that_member(): void
    {
        $this->actingAs($this->member())->get('/records/30nov26-milk-run-monday')->assertOk();
        $this->actingAs($this->member())->get('/records/30nov26-milk-run-monday')->assertOk();

        $this->assertSame(['30nov26-milk-run-monday'], array_keys(EventViews::of(1234567)));
        $this->assertSame([], EventViews::of(7654321));
    }

    public function test_nothing_is_kept_about_someone_not_signed_in(): void
    {
        $this->get('/records/30nov26-milk-run-monday')->assertOk();

        $this->assertFalse(Schema::hasTable('event_views') && DB::table('event_views')->exists());
    }

    public function test_the_list_is_given_the_member_s_viewed_events(): void
    {
        EventViews::record(1234567, '21931');

        $this->actingAs($this->member())->get('/records')
            ->assertOk()
            ->assertSee('const SIGNED_IN = true;', false)
            ->assertSee('"21931":', false)
            ->assertSee('Log out');
    }

    public function test_members_get_a_menu_with_their_ozsystems_profile_on_every_page(): void
    {
        config(['ozsystems.url' => 'https://ozsystems.example.test']);

        foreach (['/', '/how-to', '/records'] as $page) {
            $this->get($page)->assertOk()->assertDontSee('OzSystems Profile');
        }
        foreach (['/', '/how-to', '/records', '/my-stats'] as $page) {
            $this->actingAs($this->member())->get($page)
                ->assertOk()
                ->assertSeeInOrder(['Test M', 'href="/my-stats"', '<a href="https://ozsystems.example.test/profile">OzSystems Profile</a>', 'href="/auth/logout"'], false);
        }
    }

    public function test_the_console_is_in_the_nav_only_for_those_who_may_open_it(): void
    {
        Http::fake();

        foreach (['/', '/records', '/how-to', '/my-stats'] as $page) {
            $this->actingAs($this->member(1234567, 'view console'))->get($page)->assertOk()->assertSee('href="/console"', false);
            $this->actingAs($this->member())->get($page)->assertOk()->assertDontSee('href="/console"', false);
        }
    }

    public function test_the_list_asks_someone_not_signed_in_to_log_in(): void
    {
        $this->get('/records')
            ->assertOk()
            ->assertSee('const SIGNED_IN = false;', false)
            ->assertSee('const VIEWED = {};', false)
            ->assertSee('to see which events you have already watched');
    }

    public function test_the_list_can_be_filtered_by_region_and_sorted(): void
    {
        $this->get('/records')
            ->assertOk()
            ->assertSee('id="regions"', false)
            ->assertSee('<option value="oldest">Oldest first</option>', false)
            ->assertSee('/api/v1/regions', false);
    }
}

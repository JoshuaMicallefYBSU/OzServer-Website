<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\SessionStats;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class StatsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.ozserver_api.url' => 'https://api.example.test',
            'services.ozserver_api.console_token' => 'console-token-0123456789abcdef',
        ]);
    }

    private function member(int $cid = 1234567): User
    {
        return User::fromAccount([
            'cid' => $cid,
            'active' => true,
            'name' => ['first' => 'Test', 'short' => 'Test M', 'full' => "Test M {$cid}"],
            'roles' => ['VATSIM Member'],
        ]);
    }

    private function connection(array $overrides = []): array
    {
        return array_merge([
            'id' => 1, 'callsign' => 'ML-MUN_CTR', 'division' => 'VATPAC', 'facility_type' => 'ENR', 'rating' => 5,
            'logon_at' => '2026-12-08T04:00:00.000Z', 'last_seen_at' => '2026-12-08T07:30:00.000Z', 'minutes' => 210,
            'online' => false, 'plugin' => true, 'sectors' => ['MUN', 'ASP', 'BKE'], 'tags_controlled' => 42, 'peak_tags' => 9,
            'handoffs_out' => 17, 'handoffs_in' => 11,
            'busiest_hour' => ['at' => '2026-12-08T06:00:00+00:00', 'tags' => 14],
            'events' => [['id' => 21931, 'name' => 'Tasman Takeover', 'slug' => '06dec26-tasman-takeover',
                'start_time' => '2026-12-08T03:00:00Z', 'end_time' => '2026-12-08T07:00:00Z', 'tags' => 30]],
        ], $overrides);
    }

    public function test_someone_not_signed_in_is_sent_to_sign_in(): void
    {
        Http::fake();

        $this->get('/my-stats')->assertRedirect('/auth/sso/login');
        Http::assertNothingSent();
    }

    public function test_a_controller_sees_their_own_connections_and_only_theirs_are_asked_for(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-08T12:00:00Z'));
        Http::fake(['api.example.test/*' => Http::response([
            $this->connection(),
            $this->connection(['id' => 2, 'callsign' => 'NZZO_FSS', 'division' => 'VATNZ', 'plugin' => false,
                'logon_at' => '2026-03-02T00:00:00Z', 'last_seen_at' => '2026-03-02T02:00:00Z', 'minutes' => 120, 'events' => []]),
        ])]);

        $this->actingAs($this->member())->get('/my-stats')
            ->assertOk()
            ->assertSee('ML-MUN_CTR')
            ->assertSee('NZZO_FSS')
            ->assertSee('3h 30m')
            ->assertSee('OzServer</span>', false)
            ->assertSee('href="/records/06dec26-tasman-takeover"', false)
            ->assertSee('C1')
            ->assertSee('Total 2026')
            ->assertSee('17 out')
            ->assertSee('Month by month')
            ->assertSee('December 2026: 3.5 hours')
            ->assertSee('Personal bests')
            ->assertSee('Most-worked position');

        Http::assertSent(fn (Request $request) => str_starts_with($request->url(), 'https://api.example.test/api/v1/controller-sessions?')
            && (int) $request['cid'] === 1234567
            && $request->hasHeader('Authorization', 'Bearer console-token-0123456789abcdef'));
    }

    public function test_the_sessions_token_is_sent_when_one_is_set(): void
    {
        config(['services.ozserver_api.sessions_token' => 'sessions-token-0123456789abcdef']);
        Http::fake(['api.example.test/*' => Http::response([])]);

        $this->actingAs($this->member())->get('/my-stats')->assertOk()->assertSee('No connections recorded');

        Http::assertSent(fn (Request $request) => $request->hasHeader('Authorization', 'Bearer sessions-token-0123456789abcdef'));
    }

    public function test_a_division_can_be_picked(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-08T12:00:00Z'));
        Http::fake(['api.example.test/*' => Http::response([
            $this->connection(),
            $this->connection(['id' => 2, 'callsign' => 'NZZO_FSS', 'division' => 'VATNZ']),
        ])]);

        $this->actingAs($this->member())->get('/my-stats?division=VATNZ')
            ->assertOk()
            ->assertSee('NZZO_FSS')
            ->assertDontSee('ML-MUN_CTR');
    }

    public function test_the_api_failing_says_so_rather_than_showing_nothing(): void
    {
        Http::fake(['api.example.test/*' => Http::response(['message' => 'down'], 500)]);

        $this->actingAs($this->member())->get('/my-stats')
            ->assertOk()
            ->assertSee('could not be read right now');
    }

    public function test_hours_are_split_by_month_quarter_and_position(): void
    {
        $now = CarbonImmutable::parse('2026-12-08T12:00:00Z');
        $summary = SessionStats::summary([
            // Two hours across midnight into 1 December: one in each month.
            ['callsign' => 'ML-MUN_CTR', 'facility_type' => 'ENR', 'tags_controlled' => 3,
                'logon_at' => '2026-11-30T23:00:00Z', 'last_seen_at' => '2026-12-01T01:00:00Z'],
            // Ninety minutes of tower in March.
            ['callsign' => 'YSSY_TWR', 'facility_type' => 'DEL/GND/TWR', 'tags_controlled' => 5,
                'logon_at' => '2026-03-10T08:00:00Z', 'last_seen_at' => '2026-03-10T09:30:00Z'],
            // The year before: in no 2026 figure.
            ['callsign' => 'SY_APP', 'facility_type' => 'APP/DEP', 'tags_controlled' => 9,
                'logon_at' => '2025-12-31T10:00:00Z', 'last_seen_at' => '2025-12-31T12:00:00Z'],
        ], 2026, $now);

        $this->assertSame([1.0, 1.0], array_column($summary['periods'], 'hours'));
        $this->assertSame([1.5, 0.0, 0.0, 2.0], array_column($summary['quarters'], 'hours'));
        $this->assertSame(3.5, $summary['year']);
        $this->assertSame(['DEL/GND/TWR' => 1.5, 'APP/DEP' => 0.0, 'ENR' => 2.0, 'FMP' => 0.0], $summary['facilities']);
        $this->assertSame(2, $summary['connections']);
        $this->assertSame(8, $summary['tags']);
        $this->assertSame('3h 05m', SessionStats::duration(185));
    }
    public function test_personal_bests_streaks_and_events_are_worked_out(): void
    {
        $now = CarbonImmutable::parse('2026-12-08T12:00:00Z'); // a Tuesday
        $sessions = [
            // This week, last week and the week before: a three-week streak.
            $this->connection(['logon_at' => '2026-12-07T04:00:00Z', 'last_seen_at' => '2026-12-07T05:00:00Z', 'minutes' => 60, 'tags_controlled' => 5, 'peak_tags' => 3, 'events' => [['id' => 21931, 'name' => 'Tasman Takeover', 'slug' => '06dec26-tasman-takeover', 'start_time' => '2026-12-07T04:30:00Z', 'end_time' => '2026-12-07T07:00:00Z', 'tags' => 4]]]),
            // Back on another position for the same event.
            $this->connection(['callsign' => 'ML-BLA_CTR', 'logon_at' => '2026-12-07T05:30:00Z', 'last_seen_at' => '2026-12-07T06:30:00Z', 'minutes' => 60, 'tags_controlled' => 7, 'peak_tags' => 2, 'events' => [['id' => 21931, 'name' => 'Tasman Takeover', 'slug' => '06dec26-tasman-takeover', 'start_time' => '2026-12-07T04:30:00Z', 'end_time' => '2026-12-07T07:00:00Z', 'tags' => 6]]]),
            $this->connection(['callsign' => 'SY_APP', 'logon_at' => '2026-12-01T04:00:00Z', 'last_seen_at' => '2026-12-01T09:00:00Z', 'minutes' => 300, 'tags_controlled' => 12, 'peak_tags' => 15, 'events' => []]),
            $this->connection(['logon_at' => '2026-11-26T04:00:00Z', 'last_seen_at' => '2026-11-26T06:00:00Z', 'minutes' => 120, 'tags_controlled' => 20, 'peak_tags' => 4, 'events' => []]),
            // A month earlier, on its own.
            $this->connection(['logon_at' => '2026-10-01T04:00:00Z', 'last_seen_at' => '2026-10-01T05:00:00Z', 'minutes' => 60, 'tags_controlled' => 1, 'peak_tags' => 1, 'events' => []]),
        ];

        $records = SessionStats::records($sessions, $now);
        $this->assertSame(300, $records['longest']['minutes']);
        $this->assertSame(20, $records['most_tags']['tags_controlled']);
        $this->assertSame('SY_APP', $records['peak']['callsign']);
        $this->assertSame(['callsign' => 'SY_APP', 'hours' => 5.0], $records['top_position']);
        $this->assertSame(3, $records['streak']);
        $this->assertSame(3, $records['best_streak']);

        $months = SessionStats::monthly($sessions, 2026);
        $this->assertSame([1.0, 2.0, 7.0], [$months[9]['hours'], $months[10]['hours'], $months[11]['hours']]);

        // The two connections in the same event are one entry: only the time inside its window counts.
        $events = SessionStats::events($sessions);
        $this->assertCount(1, $events);
        $this->assertSame(21931, $events[0]['id']);
        $this->assertSame(1.5, $events[0]['hours']);
        $this->assertSame(10, $events[0]['tags']);
        $this->assertSame(['ML-MUN_CTR', 'ML-BLA_CTR'], $events[0]['callsigns']);
    }
}

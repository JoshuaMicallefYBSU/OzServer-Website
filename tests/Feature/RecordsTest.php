<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\EventViews;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class RecordsTest extends TestCase
{
    private function member(int $cid = 1234567): User
    {
        return User::fromAccount([
            'cid' => $cid,
            'active' => true,
            'name' => ['first' => 'Test', 'short' => 'Test M', 'full' => "Test M {$cid}"],
            'roles' => ['Pilot'],
        ]);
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

    public function test_the_list_asks_someone_not_signed_in_to_log_in(): void
    {
        $this->get('/records')
            ->assertOk()
            ->assertSee('const SIGNED_IN = false;', false)
            ->assertSee('const VIEWED = {};', false)
            ->assertSee('to see which events you have already watched');
    }
}

<?php

namespace App\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Which recorded events each signed-in member has opened, for the /records list. One row per member and event: their
 * CID, the event as its address named it (its slug or its VATSIM id), and when they first and last opened it.
 *
 * Only for someone signed in: nothing is kept about anyone else, and nothing about a member but their CID, as on
 * OzBays.
 *
 * The table makes itself, as page_visits does: the site is deployed by copying files, with no migration step.
 */
class EventViews
{
    private const TABLE = 'event_views';

    public static function record(int $cid, string $event): void
    {
        self::ensureTable();
        $now = now();

        DB::table(self::TABLE)->upsert(
            [['cid' => $cid, 'event' => $event, 'first_viewed_at' => $now, 'last_viewed_at' => $now]],
            ['cid', 'event'],
            ['last_viewed_at'],
        );
    }

    /**
     * The events this member has opened, and when they first did.
     *
     * @return array<string, string> event (slug or id) => ISO 8601 time
     */
    public static function of(int $cid): array
    {
        self::ensureTable();

        return DB::table(self::TABLE)->where('cid', $cid)->pluck('first_viewed_at', 'event')
            ->map(fn ($at) => Carbon::parse($at)->toIso8601ZuluString())
            ->all();
    }

    private static function ensureTable(): void
    {
        Cache::rememberForever('event-views-table', function () {
            if (! Schema::hasTable(self::TABLE)) {
                Schema::create(self::TABLE, function (Blueprint $table) {
                    $table->unsignedInteger('cid');
                    $table->string('event', 160);
                    $table->timestamp('first_viewed_at');
                    $table->timestamp('last_viewed_at');
                    $table->primary(['cid', 'event']);
                });
            }

            return true;
        });
    }
}

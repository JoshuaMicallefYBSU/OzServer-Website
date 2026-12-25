<?php

use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\ConsoleController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\RecordsController;
use App\Http\Controllers\StatsController;
use Illuminate\Support\Facades\Route;

// Each public page counts its visits (App\Http\Middleware\RecordPageVisit), shown in the /console.
Route::get('/', [HomeController::class, 'index'])->middleware('visit:home')->name('home');

Route::get('/live-map', function () {
    return view('map');
})->middleware('visit:map');

// The controller guide. The plugin's "OzServer How-To" menu button opens it in vatSys's browser.
Route::view('/how-to', 'how-to')->middleware('visit:how-to');

// The VATPAC events OzServer recorded, and the live map playing one of them back. The recordings
// are read from the OzServer API by the pages themselves; which ones a signed-in member has opened
// is kept here (App\Support\EventViews).
Route::get('/records', [RecordsController::class, 'index'])->middleware('visit:records');
// An event is named by its date and name (30nov26-spilled-milk-run-monday), or by its VATSIM id.
// Every event counts as the one page: a browser's first in an hour is its visit, whichever it opens.
Route::get('/records/{event}', [RecordsController::class, 'show'])
    ->where('event', '[a-z0-9-]{1,160}')->middleware('visit:event-review');
// Everyone who controlled during an event, for those with "view all event controllers" (RecordsController).
Route::get('/records/{event}/controllers', [RecordsController::class, 'controllers'])
    ->where('event', '[a-z0-9-]{1,160}')->middleware('throttle:30,1,event-controllers');

// The signed-in controller's own connections and hours, as the OzServer API recorded them. Nobody
// else's: the API is asked for their CID only (StatsController).
Route::get('/my-stats', [StatsController::class, 'index'])->middleware(['auth', 'throttle:30,1,my-stats'])->name('my-stats');

// Events were first at /event-review; links made then still land on them, query string included.
Route::get('/event-review/{event}', fn (string $event) => redirect()->to(
    '/records/'.$event.(request()->getQueryString() ? '?'.request()->getQueryString() : ''), 301))
    ->where('event', '[a-z0-9-]{1,160}');
Route::redirect('/event-review', '/records', 301);

// The map used to live at /ops, then /map; old links and bookmarks still land on it, query string
// included.
foreach (['/ops', '/map'] as $oldMapUrl) {
    Route::get($oldMapUrl, fn () => redirect()->to(
        '/live-map'.(request()->getQueryString() ? '?'.request()->getQueryString() : ''), 301));
}

// The console is for whoever holds its attributes in OzSystems: "view console" to open it and read
// everything, "send console messages" to send and withdraw messages, "edit division info" to change
// division codes. Anyone not signed in is sent to sign in first; anyone else signed in is sent to the
// homepage, told they may not open it (ConsoleController). The message and log routes forward to the
// OzServer API with tokens only this server holds.
//
// Each throttle is named: unnamed ones are all counted together per address.
Route::get('/console', [ConsoleController::class, 'show'])->middleware('auth');
Route::prefix('/console/api')->middleware('throttle:60,1,console-api')->group(function () {
    Route::get('/messages', [ConsoleController::class, 'messages']);
    Route::post('/messages', [ConsoleController::class, 'send']);
    // At most 15 digits: a longer id would not fit the int the controller takes.
    Route::post('/messages/{id}/withdraw', [ConsoleController::class, 'withdraw'])->where('id', '[0-9]{1,15}');
    Route::get('/clients', [ConsoleController::class, 'clients']);
    // Each division's code, for its public stats at api.ozserver.org/stats/{code}.
    // Every tracked flight's TAS check, read by the TAS section every 15 seconds.
    Route::get('/tas', [ConsoleController::class, 'tas']);
    // How much each API endpoint is used, read by the Traffic section every minute while it is open.
    Route::get('/traffic', [ConsoleController::class, 'traffic']);
    Route::get('/divisions', [ConsoleController::class, 'divisions']);
    Route::put('/divisions/{region}', [ConsoleController::class, 'updateDivision'])->where('region', '[a-z-]{1,40}');
    // Each division's keys for its controllers' own figures: made and revoked with "edit division info".
    Route::post('/divisions/{region}/tokens', [ConsoleController::class, 'createDivisionToken'])->where('region', '[a-z-]{1,40}');
    Route::delete('/divisions/{region}/tokens/{id}', [ConsoleController::class, 'revokeDivisionToken'])
        ->where(['region' => '[a-z-]{1,40}', 'id' => '[0-9]{1,15}']);
});
// The log feed is read every 2 seconds by each open console (30 a minute), so it is counted apart
// from the routes above: room for three consoles behind one address, and their history loads.
Route::get('/console/api/logs', [ConsoleController::class, 'logs'])->middleware('throttle:120,1,console-logs');
// Visits to the public pages. Needs a developer, not the messages token.
Route::get('/console/api/visits', [ConsoleController::class, 'visits'])->middleware('throttle:30,1,console-visits');

// Signing in - through OzSystems, as on OzBays
Route::prefix('auth')->group(function () {
    Route::get('/sso/login', [AuthController::class, 'login'])->middleware('guest')->name('auth.sso.login');
    Route::get('/ozsystems/callback', [AuthController::class, 'callback'])->middleware(['guest', 'throttle:30,1'])->name('auth.ozsystems.callback');
    Route::get('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('auth.logout');
});

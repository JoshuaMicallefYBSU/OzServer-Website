<?php

use App\Http\Controllers\ConsoleController;
use App\Http\Controllers\HomeController;
use Illuminate\Support\Facades\Route;

// Each public page counts its visits (App\Http\Middleware\RecordPageVisit), shown in the /console.
Route::get('/', [HomeController::class, 'index'])->middleware('visit:home');

Route::get('/live-map', function () {
    return view('map');
})->middleware('visit:map');

// The controller guide. The plugin's "OzServer How-To" menu button opens it in vatSys's browser.
Route::view('/how-to', 'how-to')->middleware('visit:how-to');

// The VATPAC events OzServer recorded, and the live map playing one of them back. The recordings
// are read from the OzServer API by the pages themselves.
Route::view('/records', 'records')->middleware('visit:records');
// An event is named by its date and name (30nov26-spilled-milk-run-monday), or by its VATSIM id.
// Every event counts as the one page: a browser's first in an hour is its visit, whichever it opens.
Route::get('/records/{event}', fn (string $event) => view('map', ['review' => $event]))
    ->where('event', '[a-z0-9-]{1,160}')->middleware('visit:event-review');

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

// No password configured means no console (ConsoleController answers 404). The password is
// checked server-side and held in the session; the message and log routes forward to the OzServer
// API with tokens only this server holds.
//
// Each throttle is named: unnamed ones are all counted together per address, so a console's own
// polling used up the attempts allowed on the password.
Route::get('/console', [ConsoleController::class, 'show']);
Route::post('/console/unlock', [ConsoleController::class, 'unlock'])->middleware('throttle:10,1,console-unlock');
Route::post('/console/lock', [ConsoleController::class, 'lock']);
Route::prefix('/console/api')->middleware('throttle:60,1,console-api')->group(function () {
    Route::get('/messages', [ConsoleController::class, 'messages']);
    Route::post('/messages', [ConsoleController::class, 'send']);
    // At most 15 digits: a longer id would not fit the int the controller takes.
    Route::post('/messages/{id}/withdraw', [ConsoleController::class, 'withdraw'])->where('id', '[0-9]{1,15}');
    Route::get('/clients', [ConsoleController::class, 'clients']);
});
// The log feed is read every 2 seconds by each open console (30 a minute), so it is counted apart
// from the routes above: room for three consoles behind one address, and their history loads.
Route::get('/console/api/logs', [ConsoleController::class, 'logs'])->middleware('throttle:120,1,console-logs');
// Visits to the public pages. Needs the console unlocked, not the messages token.
Route::get('/console/api/visits', [ConsoleController::class, 'visits'])->middleware('throttle:30,1,console-visits');

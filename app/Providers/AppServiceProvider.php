<?php

namespace App\Providers;

use App\Services\OzSystems\MemberProvider;
use App\Services\OzSystems\Members;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // One copy of the accounts per request
        $this->app->scoped(Members::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Signed-in members are found in the copy of OzSystems' accounts, not a users table
        Auth::provider('ozsystems', fn () => new MemberProvider);
    }
}

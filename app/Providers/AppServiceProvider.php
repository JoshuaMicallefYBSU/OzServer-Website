<?php

namespace App\Providers;

use App\Services\OzSystems\MemberProvider;
use App\Services\OzSystems\Members;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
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

        // OzServer's attributes are given to roles in OzSystems: "view console", "send console messages" and
        // "edit division info". Anything not held is refused.
        Gate::before(fn (User $user, string $ability) => $user->holds($ability) ?: null);
    }
}

<?php

namespace App\Providers;

use App\Models\User;
use App\Observers\CustomerUserObserver;
use Illuminate\Support\ServiceProvider;
use Illuminate\Auth\Notifications\ResetPassword;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
   public function boot(): void
{
    User::observe(CustomerUserObserver::class);

    ResetPassword::createUrlUsing(function (User $user, string $token) {
        return rtrim(config('app.frontend_url'), '/')
            . '/merchant/reset-password?'
            . http_build_query([
                'token' => $token,
                'email' => $user->getEmailForPasswordReset(),
            ]);
    });
}
}

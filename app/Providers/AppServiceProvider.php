<?php

namespace App\Providers;

use App\Modules\Platform\Mail\SkipReservedAddresses;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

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
        // Demo and test addresses (name@demo.grassroots.test) are never emailed: they would bounce and hurt our sender reputation.
        Event::listen(MessageSending::class, [SkipReservedAddresses::class, 'handle']);
    }
}

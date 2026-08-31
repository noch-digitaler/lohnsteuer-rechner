<?php

namespace NochDigitaler\LohnsteuerRechner;

use Illuminate\Support\ServiceProvider;

class LohnsteuerRechnerServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__ . "/../database/migrations" => database_path("migrations"),
            ], "lohnsteuer-rechner-migrations");
        }
    }

    public function register(): void
    {
        $this->app->singleton(LohnsteuerRechner::class);
    }
}

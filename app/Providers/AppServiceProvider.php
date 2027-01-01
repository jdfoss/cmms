<?php

namespace App\Providers;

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
        \Illuminate\Support\Facades\Event::listen(
            \Illuminate\Foundation\Events\DiagnosingHealth::class,
            function () {
                \Illuminate\Support\Facades\DB::selectOne("select 1");
            },
        );
        require_once app_path("web_helpers.php");
    }
}

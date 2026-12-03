<?php

namespace App\Providers;

use Illuminate\Http\Resources\Json\JsonResource;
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
        // Flat JSON for every resource (no "data" wrapper). Paginated lists still
        // return `{ data, links, meta }`: Laravel always wraps those.
        JsonResource::withoutWrapping();
    }
}

<?php

namespace App\Providers;

use App\Support\Store;
use Illuminate\Support\Facades\View;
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
        View::composer(['storefront.*', 'auth.*', 'layouts.*'], function ($view): void {
            $view->with('store', Store::viewData());
        });
    }
}

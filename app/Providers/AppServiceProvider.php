<?php

namespace App\Providers;

use App\Repositories\Product\Contracts\ProductInterface;
use App\Repositories\Product\ProductRepository;
use GuzzleHttp\Client;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(Client::class, function () {
            return new Client([
                'timeout' => 30,
                'connect_timeout' => 10,
            ]);
        });

        $this->app->bind(ProductInterface::class, ProductRepository::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}

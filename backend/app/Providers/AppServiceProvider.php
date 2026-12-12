<?php

namespace App\Providers;

use App\Services\Payments\FakeGateway;
use App\Services\Payments\PaymentGateway;
use App\Services\Payments\PaymobGateway;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // PAYMENTS_DRIVER: fake (demo, default) or paymob (real money).
        $this->app->singleton(PaymentGateway::class, fn () => match (config('calma.payments_driver')) {
            'paymob' => new PaymobGateway,
            default => new FakeGateway,
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}

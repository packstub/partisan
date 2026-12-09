<?php

use Illuminate\Support\ServiceProvider;
use Packstub\Partisan\Foundation\GuardedApplication;

class GuardedTestThrowingProvider extends ServiceProvider
{
    public function register(): void
    {
        throw new RuntimeException('register failed');
    }
}

it('returns a service provider when a guarded provider fails to register', function () {
    $app = new GuardedApplication(sys_get_temp_dir());
    $app->guardProviders(['\\guardedTestThrowingProvider']);

    $provider = $app->register(GuardedTestThrowingProvider::class);

    expect($provider)->toBeInstanceOf(ServiceProvider::class)
        ->and($app->providerFailed(GuardedTestThrowingProvider::class))->toBeTrue()
        ->and($app->register(GuardedTestThrowingProvider::class))->toBeInstanceOf(ServiceProvider::class);
});

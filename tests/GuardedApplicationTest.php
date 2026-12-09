<?php

use Illuminate\Support\ServiceProvider;
use Orchestra\Testbench\Foundation\Application;
use Packstub\Partisan\Foundation\GuardedApplication;
use Packstub\Partisan\Foundation\Testbench;

class GuardedTestThrowingProvider extends ServiceProvider
{
    public function register(): void
    {
        throw new RuntimeException('register failed');
    }
}

class GuardedTestBootThrowingProvider extends ServiceProvider
{
    public function boot(): void
    {
        throw new RuntimeException('boot failed');
    }
}

class GuardedTestRegisteringProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->app->instance('registered again', $this->app->register(GuardedTestBootThrowingProvider::class));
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

it('leaves a provider that registers after boot to throw, as a deferred provider does', function () {
    $app = new GuardedApplication(sys_get_temp_dir());
    $app->guardProviders([GuardedTestThrowingProvider::class]);
    $app->boot();

    expect(fn () => $app->register(GuardedTestThrowingProvider::class))->toThrow(RuntimeException::class, 'register failed')
        ->and($app->providerFailed(GuardedTestThrowingProvider::class))->toBeFalse();
});

it('leaves a provider that boots after boot to throw too', function () {
    $app = new GuardedApplication(sys_get_temp_dir());
    $app->guardProviders([GuardedTestBootThrowingProvider::class]);
    $app->boot();

    expect(fn () => $app->register(GuardedTestBootThrowingProvider::class))->toThrow(RuntimeException::class, 'boot failed')
        ->and($app->providerFailed(GuardedTestBootThrowingProvider::class))->toBeFalse();
});

it('returns the registered instance when a provider that failed to boot is registered again', function () {
    $app = new GuardedApplication(sys_get_temp_dir());
    $app->guardProviders([GuardedTestBootThrowingProvider::class, GuardedTestRegisteringProvider::class]);
    $provider = $app->register(GuardedTestBootThrowingProvider::class);
    $app->register(GuardedTestRegisteringProvider::class);
    $app->boot();

    expect($app->providerFailed(GuardedTestBootThrowingProvider::class))->toBeTrue()
        ->and($app->make('registered again'))->toBe($provider);
});

it('builds the application with the same steps as Testbench', function () {
    $body = static function (ReflectionMethod $method): string {
        $lines = array_slice(file($method->getFileName()), $method->getStartLine(), $method->getEndLine() - $method->getStartLine());

        return (string) preg_replace('/\s+/', '', implode('', $lines));
    };

    $upstream = $body(new ReflectionMethod(Application::class, 'resolveDefaultApplication'));
    $ours = $body(new ReflectionMethod(Testbench::class, 'resolveApplication'));

    preg_match('/return(\(newApplicationBuilder.*?->create\(\));/', $upstream, $steps);

    expect($steps)->not->toBeEmpty('Testbench no longer builds its default application the way partisan copies it')
        ->and($ours)->toContain(str_replace('(newApplication(', '(newGuardedApplication(', $steps[1]));
});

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

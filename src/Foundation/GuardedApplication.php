<?php

namespace Packstub\Partisan\Foundation;

use Illuminate\Foundation\Application;
use Illuminate\Support\ServiceProvider;
use Throwable;

/**
 * The application partisan boots. For partisan:check and partisan:about it
 * guards the package's own providers: one that throws while registering or
 * booting is recorded instead of ending the run, so the command can report
 * it and still describe everything that did boot.
 */
class GuardedApplication extends Application
{
    /** @var list<class-string> */
    protected array $guardedProviders = [];

    /** @var array<class-string, ProviderFailure> */
    protected array $providerFailures = [];

    /**
     * @param  list<class-string>  $providers
     */
    public function guardProviders(array $providers): void
    {
        $this->guardedProviders = $providers;
    }

    /**
     * @return array<class-string, ProviderFailure>
     */
    public function providerFailures(): array
    {
        return $this->providerFailures;
    }

    public function register($provider, $force = false)
    {
        $name = is_string($provider) ? $provider : $provider::class;

        if (! in_array($name, $this->guardedProviders, true)) {
            return parent::register($provider, $force);
        }

        if (isset($this->providerFailures[$name])) {
            return $provider;
        }

        try {
            return parent::register($provider, $force);
        } catch (Throwable $error) {
            $this->providerFailures[$name] = new ProviderFailure($name, 'register', $error);

            return $provider;
        }
    }

    protected function bootProvider(ServiceProvider $provider)
    {
        if (! in_array($provider::class, $this->guardedProviders, true)) {
            parent::bootProvider($provider);

            return;
        }

        try {
            parent::bootProvider($provider);
        } catch (Throwable $error) {
            $this->providerFailures[$provider::class] ??= new ProviderFailure($provider::class, 'boot', $error);
        }
    }
}

<?php

namespace Packstub\Partisan\Foundation;

use Illuminate\Foundation\Application;
use Illuminate\Support\ServiceProvider;
use Throwable;

/**
 * The application partisan boots. For partisan:check and partisan:about it
 * guards the package's own providers, and any provider they register in
 * turn: one that throws while registering or booting is recorded instead of
 * ending the run, so the command can report it and still describe
 * everything that did boot.
 */
class GuardedApplication extends Application
{
    /**
     * Guarded providers, by normalised class name: the declared ones map to
     * null, one registered by a guarded provider to that provider's name.
     *
     * @var array<string, string|null>
     */
    protected array $guardedProviders = [];

    /**
     * The guarded provider registering right now, if any.
     */
    protected ?string $registeringGuarded = null;

    /** @var array<string, ProviderFailure> */
    protected array $providerFailures = [];

    /**
     * @param  list<string>  $providers
     */
    public function guardProviders(array $providers): void
    {
        foreach ($providers as $provider) {
            $this->guardedProviders[self::normalise($provider)] = null;
        }
    }

    /**
     * @return array<string, ProviderFailure>
     */
    public function providerFailures(): array
    {
        return $this->providerFailures;
    }

    /**
     * Whether $provider threw while registering or booting.
     */
    public function providerFailed(string $provider): bool
    {
        return isset($this->providerFailures[self::normalise($provider)]);
    }

    public function register($provider, $force = false)
    {
        $name = ltrim(is_string($provider) ? $provider : $provider::class, '\\');
        $key = self::normalise($name);

        // A provider registered from inside a guarded provider's register()
        // is the package's too: guard it, and say who registered it.
        if (! array_key_exists($key, $this->guardedProviders)) {
            if ($this->registeringGuarded === null) {
                return parent::register($provider, $force);
            }

            $this->guardedProviders[$key] = $this->registeringGuarded;
        }

        if (isset($this->providerFailures[$key])) {
            return is_string($provider) ? self::placeholder($this) : $provider;
        }

        $outer = $this->registeringGuarded;
        $this->registeringGuarded = $name;

        try {
            if (is_string($provider) && ! $this->getProvider($provider)) {
                $provider = $this->resolveProvider($provider);
            }

            return parent::register($provider, $force);
        } catch (Throwable $error) {
            $this->providerFailures[$key] = new ProviderFailure($name, 'register', $error, $this->guardedProviders[$key]);

            return $provider instanceof ServiceProvider ? $provider : self::placeholder($this);
        } finally {
            $this->registeringGuarded = $outer;
        }
    }

    protected function bootProvider(ServiceProvider $provider)
    {
        $key = self::normalise($provider::class);

        if (! array_key_exists($key, $this->guardedProviders)) {
            parent::bootProvider($provider);

            return;
        }

        try {
            parent::bootProvider($provider);
        } catch (Throwable $error) {
            $this->providerFailures[$key] ??= new ProviderFailure($provider::class, 'boot', $error, $this->guardedProviders[$key]);
        }
    }

    /**
     * Class names are case-insensitive and may carry a leading backslash.
     */
    protected static function normalise(string $provider): string
    {
        return strtolower(ltrim($provider, '\\'));
    }

    /**
     * Stands in for a provider that could not be constructed, so register()
     * still returns a ServiceProvider.
     */
    protected static function placeholder(Application $app): ServiceProvider
    {
        return new class($app) extends ServiceProvider {};
    }
}

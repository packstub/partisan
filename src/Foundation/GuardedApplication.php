<?php

namespace Packstub\Partisan\Foundation;

use Illuminate\Foundation\Application;
use Illuminate\Support\ServiceProvider;
use Throwable;

/**
 * The application partisan boots. For partisan:check and partisan:about it
 * guards the package's own providers while the application boots: one that
 * throws in register(), in boot() or in a booted callback it adds is
 * recorded instead of ending the run, so the command can report it and
 * still describe everything that did boot.
 *
 * Guarded: the providers declared in composer.json, and any provider in the
 * package's namespace that one of them registers. Not guarded: providers
 * from other packages, even when a package provider registers them, and
 * anything that first runs after the application has booted (a deferred
 * provider, an afterResolving callback): those end the run as before.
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
     * The package's root namespace, lower case, for nested providers.
     */
    protected ?string $guardedNamespace = null;

    /**
     * The guarded provider registering or booting right now, if any.
     */
    protected ?string $currentGuarded = null;

    /** @var array<string, ProviderFailure> */
    protected array $providerFailures = [];

    /**
     * @param  list<string>  $providers
     */
    public function guardProviders(array $providers, ?string $namespace = null): void
    {
        foreach ($providers as $provider) {
            $this->guardedProviders[self::normalise($provider)] = null;
        }

        $this->guardedNamespace = $namespace === null || $namespace === '' ? null : self::normalise($namespace);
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

        if (! $this->guards($key)) {
            // Another package's provider: its booted callbacks are its own.
            return $this->whileGuarding(null, fn () => parent::register($provider, $force));
        }

        if (isset($this->providerFailures[$key])) {
            return is_string($provider) ? self::placeholder($this) : $provider;
        }

        $parent = $this->guardedProviders[$key] ??= $this->currentGuarded;

        return $this->whileGuarding($name, function () use ($provider, $force, $key, $name, $parent) {
            try {
                if (is_string($provider) && ! $this->getProvider($provider)) {
                    $provider = $this->resolveProvider($provider);
                }

                return parent::register($provider, $force);
            } catch (Throwable $error) {
                $this->providerFailures[$key] = new ProviderFailure($name, 'register', $error, $parent);

                return $provider instanceof ServiceProvider ? $provider : self::placeholder($this);
            }
        });
    }

    protected function bootProvider(ServiceProvider $provider)
    {
        $key = self::normalise($provider::class);

        if (! array_key_exists($key, $this->guardedProviders) || isset($this->providerFailures[$key])) {
            if (! isset($this->providerFailures[$key])) {
                parent::bootProvider($provider);
            }

            return;
        }

        $this->whileGuarding($provider::class, function () use ($provider, $key) {
            try {
                parent::bootProvider($provider);
            } catch (Throwable $error) {
                $this->providerFailures[$key] ??= new ProviderFailure($provider::class, 'boot', $error, $this->guardedProviders[$key]);
            }
        });
    }

    /**
     * A booted callback added by a guarded provider (`$this->app->booted()`
     * in its boot()) is guarded for that provider.
     */
    public function booted($callback)
    {
        $owner = $this->currentGuarded;

        if ($owner === null || $this->isBooted()) {
            parent::booted($callback);

            return;
        }

        parent::booted(function ($app) use ($callback, $owner) {
            $key = self::normalise($owner);

            if (isset($this->providerFailures[$key])) {
                return;
            }

            try {
                $callback($app);
            } catch (Throwable $error) {
                $this->providerFailures[$key] = new ProviderFailure($owner, 'booted', $error, $this->guardedProviders[$key] ?? null);
            }
        });
    }

    /**
     * Whether a provider about to register is guarded: a declared one while
     * the application boots, or one in the package's namespace registered
     * by a guarded provider.
     */
    protected function guards(string $key): bool
    {
        if ($this->currentGuarded !== null) {
            return array_key_exists($key, $this->guardedProviders)
                || ($this->guardedNamespace !== null && str_starts_with($key, $this->guardedNamespace));
        }

        // After boot, a provider registers because something asked for its
        // service (a deferred provider): swallowing the failure there would
        // only move it to a confusing "Target class does not exist".
        return array_key_exists($key, $this->guardedProviders) && ! $this->isBooted();
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    protected function whileGuarding(?string $provider, callable $callback): mixed
    {
        $outer = $this->currentGuarded;
        $this->currentGuarded = $provider;

        try {
            return $callback();
        } finally {
            $this->currentGuarded = $outer;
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

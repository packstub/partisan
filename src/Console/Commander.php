<?php

namespace Packstub\Partisan\Console;

use Illuminate\Support\ServiceProvider;
use Orchestra\Testbench\Console\Commander as TestbenchCommander;
use Orchestra\Testbench\Foundation\Application;
use Orchestra\Testbench\Foundation\Config;
use Orchestra\Testbench\Foundation\TestbenchServiceProvider;
use Packstub\Partisan\Agent\AgentMode;
use Packstub\Partisan\Foundation\GuardedApplication;
use Packstub\Partisan\Foundation\Testbench;
use Packstub\Partisan\PackageContext;
use Packstub\Partisan\PartisanServiceProvider;
use Packstub\Partisan\Support\CommandLine;

class Commander extends TestbenchCommander
{
    /** @var class-string<Application> */
    protected static string $testbench = Testbench::class;

    /**
     * Commands that report a package provider that throws while registering
     * or booting, instead of ending with its exception.
     */
    protected const array REPORTS_PROVIDER_FAILURES = ['partisan:check', 'partisan:about'];

    /** @var array<int, class-string<ServiceProvider>> */
    protected array $providers = [
        TestbenchServiceProvider::class,
        PartisanServiceProvider::class,
    ];

    public function __construct(
        Config|array $config,
        string $workingPath,
        protected readonly PackageContext $package,
    ) {
        parent::__construct($config, $workingPath);

        // The package's own providers (composer.json extra.laravel.providers)
        // go through Testbench's config so they register at the same
        // bootstrap phase as testbench.yaml providers — early enough for
        // their commands, late enough for config/mergeConfigFrom to work.
        if (getenv('PARTISAN_DISCOVER') !== '0') {
            // Merged by hand instead of Config::addProviders(): a commented-out
            // providers list in testbench.yaml parses as null, which the
            // helper doesn't tolerate.
            $this->config['providers'] = array_values(array_unique(array_merge(
                (array) $this->config['providers'],
                array_filter($this->package->providers, static function (string $provider): bool {
                    try {
                        return class_exists($provider);
                    } catch (\Throwable) {
                        // e.g. a provider extending a class from an uninstalled
                        // optional dependency — skip it rather than crash.
                        return false;
                    }
                }),
            )));
        }
    }

    /**
     * An agent running partisan with no command wants to know what is here,
     * not Laravel's 200-line command list: show the package dashboard instead.
     */
    public function handle(): void
    {
        if (AgentMode::enabled() && ! $this->hasCommandArgument()) {
            $_SERVER['argv'] = [...($_SERVER['argv'] ?? ['partisan']), 'partisan:about'];
        }

        parent::handle();
    }

    protected function hasCommandArgument(): bool
    {
        return CommandLine::commandName() !== null;
    }

    /**
     * Whether the command line runs one of the commands that report
     * provider failures, abbreviations included.
     */
    protected function reportsProviderFailures(): bool
    {
        $name = CommandLine::commandName();

        foreach (self::REPORTS_PROVIDER_FAILURES as $command) {
            if (CommandLine::names($name, $command)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Remap the skeleton application onto the package before Testbench
     * registers providers.
     */
    protected function resolveApplicationCallback()
    {
        $testbench = parent::resolveApplicationCallback();

        return function ($app) use ($testbench) {
            $this->package->applyTo($app);

            if ($app instanceof GuardedApplication && $this->reportsProviderFailures()) {
                $app->guardProviders($this->package->providers, $this->package->namespace);
            }

            $testbench($app);
        };
    }
}

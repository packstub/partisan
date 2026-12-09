<?php

it('passes on a healthy package and reports every item', function () {
    $process = partisanWithEnv(['PARTISAN_AGENT' => '1'], 'partisan:check');

    expect($process->getExitCode())->toBe(0, $process->getOutput().$process->getErrorOutput())
        ->and($process->getOutput())
        ->toContain('providers: pass — 2 registered (AdminPanelProvider, WidgetServiceProvider)')
        ->toContain('commands: pass — 1 registered (widget:existing)')
        ->toContain('routes: pass')
        ->toContain('filament: pass — admin: 0 resources, 0 pages')
        ->toContain('migrations: pass — 0 applied to an in-memory sqlite')
        ->toContain('pint: ')
        ->toContain('autoload: pass')
        ->not->toContain('help[');
});

it('passes a provider declared with a leading backslash', function () {
    $composer = json_decode(file_get_contents(test()->fixture.'/composer.json'), true);
    $composer['extra']['laravel']['providers'] = array_map(static fn (string $provider): string => '\\'.$provider, $composer['extra']['laravel']['providers']);
    file_put_contents(test()->fixture.'/composer.json', json_encode($composer, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

    $process = partisanWithEnv(['PARTISAN_AGENT' => '1'], 'partisan:check');

    expect($process->getExitCode())->toBe(0, $process->getOutput().$process->getErrorOutput())
        ->and($process->getOutput())->toContain('providers: pass — 2 registered (AdminPanelProvider, WidgetServiceProvider)');
});

it('renders PASS and FAIL columns for people', function () {
    $process = partisanExpectingSuccess('partisan:check');

    expect($process->getOutput())->toContain('providers')->toContain('PASS')->not->toContain('providers: pass');
});

it('counts Filament resources and package routes once a resource exists', function () {
    partisanExpectingSuccess('make:model', 'Invoice');
    partisanExpectingSuccess('make:filament-resource', 'Invoice');

    $process = partisanWithEnv(['PARTISAN_AGENT' => '1'], 'partisan:check');

    expect($process->getExitCode())->toBe(0, $process->getOutput().$process->getErrorOutput())
        ->and($process->getOutput())
        ->toContain('filament: pass — admin: 1 resources, 0 pages')
        ->toContain('routes: pass — 3 point at the package');
});

it('applies the package migrations', function () {
    partisanExpectingSuccess('make:model', 'Invoice', '--migration');

    $process = partisanWithEnv(['PARTISAN_AGENT' => '1'], 'partisan:check');

    expect($process->getOutput())->toContain('migrations: pass — 1 applied');
});

it('reports a provider that throws while booting and goes on with the other rows', function () {
    file_put_contents(test()->fixture.'/src/WidgetServiceProvider.php', <<<'PHP'
        <?php

        namespace Acme\Widget;

        use Illuminate\Support\ServiceProvider;

        class WidgetServiceProvider extends ServiceProvider
        {
            public function boot(): void
            {
                throw new \RuntimeException('widget boot failed');
            }
        }
        PHP);

    $process = partisanWithEnv(['PARTISAN_AGENT' => '1'], 'partisan:check');

    expect($process->getExitCode())->toBe(1)
        ->and($process->getOutput())
        ->toContain('providers: fail — Acme\Widget\WidgetServiceProvider threw RuntimeException in boot(): widget boot failed (src/WidgetServiceProvider.php:11)')
        ->toContain('commands: pass — none registered by the package')
        ->toContain('filament: pass — admin: 0 resources, 0 pages')
        ->toContain('migrations: pass')
        ->toContain('autoload: pass')
        ->toContain('Fix the exception first');
});

it('reports a provider that throws while registering', function () {
    file_put_contents(test()->fixture.'/src/WidgetServiceProvider.php', <<<'PHP'
        <?php

        namespace Acme\Widget;

        use Illuminate\Support\ServiceProvider;

        class WidgetServiceProvider extends ServiceProvider
        {
            public function register(): void
            {
                throw new \LogicException('widget register failed');
            }
        }
        PHP);

    $process = partisan('partisan:check');

    expect($process->getExitCode())->toBe(1)
        ->and($process->getOutput())
        ->toContain('FAIL')
        ->toContain('WidgetServiceProvider threw LogicException in register(): widget register failed')
        ->toContain('autoload');
});

it('reports a provider that a package provider registers itself', function () {
    file_put_contents(test()->fixture.'/src/WidgetServiceProvider.php', <<<'PHP'
        <?php

        namespace Acme\Widget;

        use Illuminate\Support\ServiceProvider;

        class WidgetServiceProvider extends ServiceProvider
        {
            public function register(): void
            {
                $this->app->register(EventsServiceProvider::class);
            }
        }
        PHP);
    file_put_contents(test()->fixture.'/src/EventsServiceProvider.php', <<<'PHP'
        <?php

        namespace Acme\Widget;

        use Illuminate\Support\ServiceProvider;

        class EventsServiceProvider extends ServiceProvider
        {
            public function boot(): void
            {
                throw new \RuntimeException('events boot failed');
            }
        }
        PHP);

    $process = partisanWithEnv(['PARTISAN_AGENT' => '1'], 'partisan:check');

    expect($process->getExitCode())->toBe(1)
        ->and($process->getOutput())
        ->toContain('providers: fail — Acme\Widget\EventsServiceProvider (registered by Acme\Widget\WidgetServiceProvider) threw RuntimeException in boot(): events boot failed')
        ->toContain('autoload: pass');
});

it('reports a throwing provider however the command is typed', function (array $args, bool $backslash = false) {
    if ($backslash) {
        $composer = json_decode(file_get_contents(test()->fixture.'/composer.json'), true);
        $composer['extra']['laravel']['providers'] = ['\\Acme\\Widget\\WidgetServiceProvider'];
        file_put_contents(test()->fixture.'/composer.json', json_encode($composer, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }

    file_put_contents(test()->fixture.'/src/WidgetServiceProvider.php', <<<'PHP'
        <?php

        namespace Acme\Widget;

        use Illuminate\Support\ServiceProvider;

        class WidgetServiceProvider extends ServiceProvider
        {
            public function boot(): void
            {
                throw new \RuntimeException('widget boot failed');
            }
        }
        PHP);

    $process = partisanWithEnv(['PARTISAN_AGENT' => '1'], ...$args);

    expect($process->getExitCode())->toBe(1, $process->getOutput().$process->getErrorOutput())
        ->and($process->getOutput())
        ->toContain('providers: fail — Acme\Widget\WidgetServiceProvider threw RuntimeException in boot(): widget boot failed')
        ->toContain('autoload: pass');
})->with([
    'an option value as its own word' => [['--env', 'testing', 'partisan:check']],
    'an abbreviation' => [['partisan:ch']],
    'a provider declared with a leading backslash' => [['partisan:check'], true],
]);

it('reports a throwing provider and an unregistered one on rows of their own', function () {
    $composer = json_decode(file_get_contents(test()->fixture.'/composer.json'), true);
    $composer['extra']['laravel']['providers'][] = 'Acme\Widget\MissingServiceProvider';
    file_put_contents(test()->fixture.'/composer.json', json_encode($composer, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    file_put_contents(test()->fixture.'/src/WidgetServiceProvider.php', <<<'PHP'
        <?php

        namespace Acme\Widget;

        use Illuminate\Support\ServiceProvider;

        class WidgetServiceProvider extends ServiceProvider
        {
            public function boot(): void
            {
                throw new \RuntimeException("first line;\n  second line");
            }
        }
        PHP);

    $process = partisanWithEnv(['PARTISAN_AGENT' => '1'], 'partisan:check');

    expect($process->getExitCode())->toBe(1)
        ->and($process->getOutput())
        ->toContain("providers: fail — Acme\\Widget\\WidgetServiceProvider threw RuntimeException in boot(): first line; second line (src/WidgetServiceProvider.php:11)\n")
        ->toContain("providers: fail — not registered: Acme\\Widget\\MissingServiceProvider\n")
        ->toContain('Fix the exception first')
        ->toContain('Check the class names');
});

it('reports a package provider registered from boot() that throws while registering', function () {
    file_put_contents(test()->fixture.'/src/WidgetServiceProvider.php', <<<'PHP'
        <?php

        namespace Acme\Widget;

        use Illuminate\Support\ServiceProvider;

        class WidgetServiceProvider extends ServiceProvider
        {
            public function boot(): void
            {
                $this->app->register(EventsServiceProvider::class);
            }
        }
        PHP);
    file_put_contents(test()->fixture.'/src/EventsServiceProvider.php', <<<'PHP'
        <?php

        namespace Acme\Widget;

        use Illuminate\Support\ServiceProvider;

        class EventsServiceProvider extends ServiceProvider
        {
            public function register(): void
            {
                throw new \RuntimeException('events register failed');
            }
        }
        PHP);

    $process = partisanWithEnv(['PARTISAN_AGENT' => '1'], 'partisan:check');

    expect($process->getExitCode())->toBe(1)
        ->and($process->getOutput())
        ->toContain('providers: fail — Acme\Widget\EventsServiceProvider (registered by Acme\Widget\WidgetServiceProvider) threw RuntimeException in register(): events register failed (src/EventsServiceProvider.php:11)')
        ->not->toContain('Acme\Widget\WidgetServiceProvider threw');
});

it('reports a booted callback that a package provider adds', function () {
    file_put_contents(test()->fixture.'/src/WidgetServiceProvider.php', <<<'PHP'
        <?php

        namespace Acme\Widget;

        use Illuminate\Support\ServiceProvider;

        class WidgetServiceProvider extends ServiceProvider
        {
            public function boot(): void
            {
                $this->app->booted(function () {
                    throw new \RuntimeException('routes failed');
                });
            }
        }
        PHP);

    $process = partisanWithEnv(['PARTISAN_AGENT' => '1'], 'partisan:check');

    expect($process->getExitCode())->toBe(1)
        ->and($process->getOutput())
        ->toContain('providers: fail — Acme\Widget\WidgetServiceProvider threw RuntimeException in a booted callback: routes failed')
        ->toContain('autoload: pass');
});

it('leaves a provider from another package to end the run, even when a package provider registers it', function (string $method) {
    file_put_contents(test()->fixture.'/src/WidgetServiceProvider.php', str_replace('METHOD', $method, <<<'PHP'
        <?php

        namespace Vendor\Other {
            use Illuminate\Support\ServiceProvider;

            class OtherServiceProvider extends ServiceProvider
            {
                public function METHOD(): void
                {
                    throw new \RuntimeException('other package failed');
                }
            }
        }

        namespace Acme\Widget {
            use Illuminate\Support\ServiceProvider;

            class WidgetServiceProvider extends ServiceProvider
            {
                public function register(): void
                {
                    $this->app->register(\Vendor\Other\OtherServiceProvider::class);
                }
            }
        }
        PHP));

    $process = partisanWithEnv(['PARTISAN_AGENT' => '1'], 'partisan:check');

    expect($process->getExitCode())->toBe(1)
        ->and($process->getOutput().$process->getErrorOutput())->toContain('other package failed')
        ->and($process->getOutput())->not->toContain('providers: fail')->not->toContain('autoload: pass');
})->with(['register', 'boot']);

it('still ends a generator with the exception when a provider throws', function () {
    file_put_contents(test()->fixture.'/src/WidgetServiceProvider.php', <<<'PHP'
        <?php

        namespace Acme\Widget;

        use Illuminate\Support\ServiceProvider;

        class WidgetServiceProvider extends ServiceProvider
        {
            public function boot(): void
            {
                throw new \RuntimeException('widget boot failed');
            }
        }
        PHP);

    $process = partisan('make:model', 'Invoice');

    expect($process->getExitCode())->not->toBe(0)
        ->and($process->getOutput().$process->getErrorOutput())->toContain('widget boot failed')
        ->and(is_file(test()->fixture.'/src/Models/Invoice.php'))->toBeFalse();
});

it('fails autoload for a factory whose namespace composer does not map', function () {
    mkdir(test()->fixture.'/database/factories', 0755, true);
    file_put_contents(test()->fixture.'/database/factories/InvoiceFactory.php', <<<'PHP'
        <?php

        namespace Acme\Widget\Database\Factories;

        use Illuminate\Database\Eloquent\Factories\Factory;

        class InvoiceFactory extends Factory
        {
        }
        PHP);

    $process = partisanWithEnv(['PARTISAN_AGENT' => '1'], 'partisan:check');

    expect($process->getExitCode())->toBe(1)
        ->and($process->getOutput())
        ->toContain('autoload: fail — Acme\Widget\Database\Factories\InvoiceFactory is not covered by composer.json autoload (database/factories/InvoiceFactory.php)')
        ->toMatch('/help\[\d\]:/')
        ->toContain('autoload-dev');
});

it('fails autoload when a class does not match its path', function () {
    file_put_contents(test()->fixture.'/src/Console/Misplaced.php', "<?php\n\nnamespace Acme\\Widget\\Support;\n\nclass Misplaced\n{\n}\n");

    $process = partisanWithEnv(['PARTISAN_AGENT' => '1'], 'partisan:check');

    expect($process->getExitCode())->toBe(1)
        ->and($process->getOutput())->toContain('src/Console/Misplaced.php declares Acme\Widget\Support\Misplaced but its path maps to Acme\Widget\Console\Misplaced');
});

it('reports the files pint would change', function () {
    file_put_contents(test()->fixture.'/pint.json', '{"preset":"laravel","rules":{"declare_strict_types":true}}');

    $process = partisanWithEnv(['PARTISAN_AGENT' => '1'], 'partisan:check');

    expect($process->getExitCode())->toBe(1)
        ->and($process->getOutput())
        ->toMatch('/pint: fail — 3 files need formatting: .*WidgetServiceProvider\.php/')
        ->toContain('Run `vendor/bin/pint src`');
});

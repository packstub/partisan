<?php

it('lists the files a generator wrote when an AI agent runs partisan', function () {
    $process = partisanWithEnv(['PARTISAN_AGENT' => '1'], 'make:model', 'Invoice', '--migration');

    expect($process->getExitCode())->toBe(0, $process->getOutput().$process->getErrorOutput())
        ->and($process->getOutput())
        ->toContain("created[2]:\n")
        ->toContain('  - src/Models/Invoice.php')
        ->toMatch('#  - database/migrations/\d{4}_\d{2}_\d{2}_\d{6}_create_invoices_table\.php#')
        ->toContain('help[1]:')
        ->toContain('vendor/bin/partisan make:model --help')
        ->not->toContain("\e[");
});

it('reports every file of a Filament resource', function () {
    $process = partisanWithEnv(['PARTISAN_AGENT' => '1'], 'make:filament-resource', 'Invoice');

    expect($process->getExitCode())->toBe(0, $process->getOutput().$process->getErrorOutput())
        ->and($process->getOutput())
        ->toContain("created[6]:\n")
        ->toContain('  - src/Filament/Resources/Invoices/InvoiceResource.php')
        ->toContain('  - src/Filament/Resources/Invoices/Schemas/InvoiceForm.php')
        ->toContain('  - src/Filament/Resources/Invoices/Tables/InvoicesTable.php');
});

it('reports updated files next to created ones', function () {
    $process = partisanWithEnv(['PARTISAN_AGENT' => '1'], 'make:command', 'SyncInvoices');

    expect($process->getExitCode())->toBe(0, $process->getOutput().$process->getErrorOutput())
        ->and($process->getOutput())
        ->toContain("created[1]:\n  - src/Console/SyncInvoices.php")
        ->toContain("updated[1]:\n  - src/WidgetServiceProvider.php");
});

it('gives a definitive empty state when a generator wrote nothing', function () {
    partisanExpectingSuccess('make:model', 'Invoice');

    $process = partisanWithEnv(['PARTISAN_AGENT' => '1'], 'make:model', 'Invoice');

    expect($process->getOutput())->toContain('created[0]: no files written');
});

it('shows the package dashboard instead of the command list when run without a command', function () {
    $process = partisanWithEnv(['PARTISAN_AGENT' => '1']);

    expect($process->getExitCode())->toBe(0, $process->getOutput().$process->getErrorOutput())
        ->and($process->getOutput())
        ->toContain('package: acme/widget')
        ->toContain('namespace: Acme\Widget\\')
        ->toContain('source: src')
        ->toContain('providers[2]: Acme\Widget\Providers\AdminPanelProvider, Acme\Widget\WidgetServiceProvider')
        ->toContain('artisan: vendor/bin/partisan')
        ->toMatch('/generators\[\d+\]: .*make:filament-resource.*make:model/')
        ->toContain('help[4]:')
        ->toContain('partisan:check')
        ->not->toContain('Available commands');
});

it('keeps the full command list for people', function () {
    $process = partisan();

    expect($process->getOutput())->toContain('Available commands')
        ->not->toContain('generators[');
});

it('detects the agent from the environment', function () {
    $process = partisanWithEnv(['PARTISAN_AGENT' => false, 'AI_AGENT' => 'claude-code'], 'make:model', 'Invoice');

    expect($process->getOutput())->toContain("created[1]:\n  - src/Models/Invoice.php");
});

it('stays quiet for people', function () {
    $process = partisanWithEnv(['PARTISAN_AGENT' => false, 'AI_AGENT' => false, 'CLAUDECODE' => false], 'make:model', 'Invoice');

    expect($process->getOutput())->not->toContain('created[');
});

it('prints only the generator\'s own arguments and options for --help', function () {
    $process = partisanWithEnv(['PARTISAN_AGENT' => '1'], 'make:model', '--help');

    expect($process->getExitCode())->toBe(0, $process->getOutput().$process->getErrorOutput())
        ->and($process->getOutput())
        ->toContain("make:model — Create a new Eloquent model class\n")
        ->toContain("usage: vendor/bin/partisan make:model <name> [options]\n")
        ->toContain("arguments[1]:\n  name  The name of the model")
        ->toContain('-m, --migration')
        ->not->toContain('--env')
        ->not->toContain('--ansi')
        ->not->toContain('created[0]');
});

it('keeps the full help for people', function () {
    $process = partisanExpectingSuccess('make:model', '--help');

    expect($process->getOutput())->toContain('--env')->not->toContain('usage: vendor/bin/partisan');
});

it('follows an input error with the generator usage so the retry needs no --help', function () {
    $process = partisanWithEnv(['PARTISAN_AGENT' => '1'], 'make:model', 'Invoice', '--model=Foo');
    $output = $process->getOutput().$process->getErrorOutput();

    expect($process->getExitCode())->toBe(1)
        ->and($output)
        ->toContain('The "--model" option does not exist.')
        ->toContain('usage: vendor/bin/partisan make:model <name> [options]')
        ->toContain('-m, --migration')
        ->not->toContain('Run `vendor/bin/partisan make:model --help`');
});

it('keeps working when a package configures the exception handler, as Laravel Pulse does', function () {
    file_put_contents(test()->fixture.'/src/WidgetServiceProvider.php', <<<'PHP'
        <?php

        namespace Acme\Widget;

        use Illuminate\Contracts\Debug\ExceptionHandler;
        use Illuminate\Support\ServiceProvider;

        class WidgetServiceProvider extends ServiceProvider
        {
            public function register(): void
            {
                // laravel/pulse, Recorders\Exceptions: a method of the
                // framework's handler, not of the contract.
                $this->callAfterResolving(ExceptionHandler::class, function (ExceptionHandler $handler) {
                    $handler->reportable(function (\Throwable $e) {});
                });
            }

            public function boot(): void
            {
                $this->app->make(ExceptionHandler::class)->renderable(function (\LogicException $e) {});
            }
        }
        PHP);

    $process = partisanWithEnv(['PARTISAN_AGENT' => '1'], 'make:model', 'Invoice');

    expect($process->getExitCode())->toBe(0, $process->getOutput().$process->getErrorOutput())
        ->and($process->getOutput())->toContain('  - src/Models/Invoice.php');

    // The usage after an input error still comes from partisan's wrapper.
    $typo = partisanWithEnv(['PARTISAN_AGENT' => '1'], 'make:model', 'Invoice', '--nope');

    expect($typo->getOutput().$typo->getErrorOutput())
        ->toContain('--nope')
        ->toContain('make:model')
        ->not->toContain('undefined method');
});

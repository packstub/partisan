<?php

namespace Packstub\Partisan\Foundation;

use Illuminate\Foundation\Configuration\ApplicationBuilder;
use Orchestra\Testbench\Foundation\Application as TestbenchApplication;

/**
 * Testbench's application resolver, creating a GuardedApplication.
 */
class Testbench extends TestbenchApplication
{
    protected function resolveApplication()
    {
        // A custom bootstrap/app.php builds its own application: leave it be.
        if (\is_string($this->getApplicationBootstrapFile('app.php'))) {
            return parent::resolveApplication();
        }

        // Same steps as Testbench's default application, on our subclass.
        return (new ApplicationBuilder(new GuardedApplication($this->getApplicationBasePath())))
            ->withProviders()
            ->withMiddleware(static function ($middleware) {
                //
            })
            ->withCommands()
            ->create();
    }
}

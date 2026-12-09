<?php

namespace Packstub\Partisan\Foundation;

use Throwable;

/**
 * A package provider that threw while partisan booted the package.
 */
final readonly class ProviderFailure
{
    /**
     * @param  class-string  $provider
     * @param  'register'|'boot'  $phase
     */
    public function __construct(
        public string $provider,
        public string $phase,
        public Throwable $error,
    ) {}

    /**
     * "Acme\FooServiceProvider threw RuntimeException in boot(): message (src/FooServiceProvider.php:12)"
     */
    public function describe(string $rootPath): string
    {
        $file = $this->error->getFile();
        $prefix = rtrim($rootPath, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR;

        if (str_starts_with($file, $prefix)) {
            $file = substr($file, strlen($prefix));
        }

        return \sprintf(
            '%s threw %s in %s(): %s (%s:%d)',
            $this->provider,
            $this->error::class,
            $this->phase,
            $this->error->getMessage(),
            $file,
            $this->error->getLine(),
        );
    }
}

<?php

namespace Packstub\Partisan\Foundation;

use Illuminate\Support\Str;
use Throwable;

/**
 * A package provider that threw while partisan booted the package.
 */
final readonly class ProviderFailure
{
    /**
     * @param  'register'|'boot'|'booted'  $phase
     * @param  string|null  $registeredBy  the package provider that registered this one, if not declared itself
     */
    public function __construct(
        public string $provider,
        public string $phase,
        public Throwable $error,
        public ?string $registeredBy = null,
    ) {}

    /**
     * "Acme\FooServiceProvider threw RuntimeException in boot(): message (src/FooServiceProvider.php:12)",
     * always on one line.
     */
    public function describe(string $rootPath): string
    {
        $file = $this->error->getFile();
        $prefix = rtrim($rootPath, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR;

        if (str_starts_with($file, $prefix)) {
            $file = substr($file, strlen($prefix));
        }

        // Agent-mode output is one line per row: a multi-line message (a
        // query exception, a dump) must not break it.
        $message = Str::limit((string) preg_replace('/\s+/', ' ', trim($this->error->getMessage())), 300);

        return \sprintf(
            '%s%s threw %s in %s: %s (%s:%d)',
            $this->provider,
            $this->registeredBy === null ? '' : ' (registered by '.$this->registeredBy.')',
            $this->error::class,
            $this->phase === 'booted' ? 'a booted callback' : $this->phase.'()',
            $message,
            $file,
            $this->error->getLine(),
        );
    }
}

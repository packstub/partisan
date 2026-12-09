<?php

namespace Packstub\Partisan\Support;

/**
 * Reads the command name from the command line before the console exists,
 * the way Symfony's ArgvInput does: options are skipped, including the
 * value of an option written as two words (`--env testing`).
 */
final class CommandLine
{
    /**
     * Global options whose value may follow as a separate word.
     */
    private const array OPTIONS_WITH_VALUE = ['--env'];

    /**
     * @param  array<int, string>|null  $argv
     */
    public static function commandName(?array $argv = null): ?string
    {
        /** @var array<int, string> $argv */
        $argv ??= $_SERVER['argv'] ?? [];
        $arguments = array_values(array_slice($argv, 1));

        for ($i = 0; $i < count($arguments); $i++) {
            $argument = $arguments[$i];

            if ($argument === '--') {
                return $arguments[$i + 1] ?? null;
            }

            if ($argument === '' || str_starts_with($argument, '-')) {
                if (in_array($argument, self::OPTIONS_WITH_VALUE, true)) {
                    $i++;
                }

                continue;
            }

            return $argument;
        }

        return null;
    }

    /**
     * Whether $typed names $command, abbreviations included: Symfony runs
     * `partisan:ch` or `p:check` when only one command matches, each part a
     * case-insensitive prefix of the command's part.
     */
    public static function names(?string $typed, string $command): bool
    {
        if ($typed === null || $typed === '') {
            return false;
        }

        $typedParts = explode(':', strtolower($typed));
        $commandParts = explode(':', strtolower($command));

        if (count($typedParts) !== count($commandParts)) {
            return false;
        }

        foreach ($typedParts as $index => $part) {
            if (! str_starts_with($commandParts[$index], $part)) {
                return false;
            }
        }

        return true;
    }
}

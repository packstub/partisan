<?php

use Packstub\Partisan\Support\CommandLine;

it('reads the command name past options and option values', function (array $argv, ?string $name) {
    expect(CommandLine::commandName(['partisan', ...$argv]))->toBe($name);
})->with([
    [['partisan:check'], 'partisan:check'],
    [['-v', '--no-interaction', 'partisan:check'], 'partisan:check'],
    [['--env', 'testing', 'partisan:check'], 'partisan:check'],
    [['--env=testing', 'partisan:check'], 'partisan:check'],
    [['--', 'partisan:check'], 'partisan:check'],
    [['--no-interaction'], null],
]);

it('matches the abbreviations Symfony runs', function (string $typed, bool $matches) {
    expect(CommandLine::names($typed, 'partisan:check'))->toBe($matches);
})->with([
    ['partisan:check', true],
    ['partisan:ch', true],
    ['p:c', true],
    ['Partisan:Check', true],
    ['check', false],
    ['partisan:about', false],
    ['partisan:check:x', false],
]);

<?php
declare(strict_types=1);

use Raxos\Container\Attribute\Env;
use Raxos\Container\Container;
use Raxos\Container\Error\DependencyCannotAutowireException;

covers(Env::class, Container::class);

it('casts every scalar environment type and keeps false and zero values', function (string $value, mixed $callback, mixed $expected): void {
    $previous = getenv('RAXOS_UNIT_ENV');
    putenv('RAXOS_UNIT_ENV='.$value);
    try {
        expect(new Container()->call($callback))->toBe($expected);
    } finally {
        putenv($previous === false ? 'RAXOS_UNIT_ENV' : 'RAXOS_UNIT_ENV='.$previous);
    }
})->with([
    ['0', static fn (#[Env('RAXOS_UNIT_ENV')] int $value): int => $value, 0],
    ['1.25', static fn (#[Env('RAXOS_UNIT_ENV')] float $value): float => $value, 1.25],
    ['', static fn (#[Env('RAXOS_UNIT_ENV')] string $value): string => $value, ''],
    ['ON', static fn (#[Env('RAXOS_UNIT_ENV')] bool $value): bool => $value, true],
    ['false', static fn (#[Env('RAXOS_UNIT_ENV')] bool $value): bool => $value, false]
]);

it('uses nullable and default fallbacks and reports missing required environment values', function (): void {
    $previous = getenv('RAXOS_UNIT_ENV');
    putenv('RAXOS_UNIT_ENV');
    try {
        $container = new Container();
        expect($container->call(static fn (#[Env('RAXOS_UNIT_ENV')] ?string $value): ?string => $value))->toBeNull()
            ->and($container->call(static fn (#[Env('RAXOS_UNIT_ENV')] int $value = 23): int => $value))->toBe(23);
        expect(fn () => $container->call(static fn (#[Env('RAXOS_UNIT_ENV')] string $value): string => $value))->toThrow(DependencyCannotAutowireException::class);
    } finally {
        putenv($previous === false ? 'RAXOS_UNIT_ENV' : 'RAXOS_UNIT_ENV='.$previous);
    }
});

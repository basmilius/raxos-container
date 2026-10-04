<?php
declare(strict_types=1);

use Raxos\Container\Attribute\Env;
use Raxos\Container\Container;
use Raxos\Container\Error\{InvalidCallableException, TaggedDependencyNotFoundException};
use Raxos\Contract\Container\ContainerExceptionInterface;
use RaxosTests\Container\Dependency;

it('preserves registered bindings and instances with the conditional APIs', function (): void {
    $container = new Container();
    $first = new Dependency();
    $container->instance(Dependency::class, $first);
    $container->singletonIf(Dependency::class, static fn(): Dependency => new Dependency());
    expect($container->get(Dependency::class))->toBe($first);
    $container->bind('service', Dependency::class);
    $container->bindIf('service', 'missing');
    expect($container->get('service'))->toBeInstanceOf(Dependency::class);
    $container->unbind('service');
    expect($container->has('service'))->toBeFalse();
});

it('keeps tagged instances separate and removes all tagged variants on request', function (): void {
    $container = new Container();
    $first = new Dependency();
    $second = new Dependency();
    $container->instance(Dependency::class, $first, 'first');
    $container->instance(Dependency::class, $second, 'second');
    expect($container->get(Dependency::class, 'first'))->toBe($first)
        ->and($container->get(Dependency::class, 'second'))->toBe($second)
        ->and(iterator_to_array($container->tagged('first')))->toBe([Dependency::class => $first]);
    $container->unbind(Dependency::class, true);
    expect($container->has(Dependency::class, 'first'))->toBeFalse()->and($container->has(Dependency::class, 'second'))->toBeFalse();
});

it('injects callable dependencies while preserving supplied arguments and scalar defaults', function (bool $production): void {
    $container = new Container($production);
    $callable = static fn(Dependency $dependency, string $label = 'default'): string => $label . ':' . $dependency->value();
    expect($container->call($callable))->toBe('default:42')
        ->and($container->call($callable, ['label' => 'explicit']))->toBe('explicit:42')
        ->and($container->call([new Dependency(), 'value']))->toBe(42);
})->with([false, true]);

it('casts configured environment values and falls back when the value is absent', function (): void {
    putenv('RAXOS_TEST_NUMBER=17');
    putenv('RAXOS_TEST_FLAG=yes');
    try {
        $container = new Container();
        expect($container->call(static fn(#[Env('RAXOS_TEST_NUMBER')] int $value): int => $value))->toBe(17)
            ->and($container->call(static fn(#[Env('RAXOS_TEST_FLAG')] bool $value): bool => $value))->toBeTrue()
            ->and($container->call(static fn(#[Env('RAXOS_TEST_MISSING')] string $value = 'default'): string => $value))->toBe('default');
    } finally {
        putenv('RAXOS_TEST_NUMBER');
        putenv('RAXOS_TEST_FLAG');
    }
});

it('rejects missing tagged services and invalid callables', function (): void {
    $container = new Container();
    expect(fn(): object => $container->get(Dependency::class, 'missing'))->toThrow(TaggedDependencyNotFoundException::class)
        ->and(fn(): mixed => $container->call([3, 'missing']))->toThrow(InvalidCallableException::class);
});

it('releases failed singleton factories so a later attempt can succeed', function (): void {
    $container = new Container();
    $attempts = 0;
    $container->singleton(Dependency::class, static function () use (&$attempts): Dependency {
        if (++$attempts === 1) {
            throw new RuntimeException('temporary');
        }

        return new Dependency();
    });
    expect(fn(): object => $container->get(Dependency::class))->toThrow(RuntimeException::class, 'temporary');
    expect($container->get(Dependency::class))->toBeInstanceOf(Dependency::class)->and($attempts)->toBe(2);
});

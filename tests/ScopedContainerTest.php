<?php
declare(strict_types=1);

use Raxos\Container\Container;
use Raxos\Container\Error\CircularDependencyDetectedException;
use Raxos\Container\Error\ScopeNotActiveException;
use RaxosTests\Container\ScopedContext;
use RaxosTests\Container\ScopedContextContract;

covers(Container::class);

it('isolates nested request instances while preserving application singletons', function (): void {
    $container = new Container();
    $container->scoped('context', static fn() => new stdClass());
    $container->singleton('application', static fn() => new stdClass());
    expect($container->has('context'))->toBeTrue();
    expect(fn() => $container->get('context'))->toThrow(ScopeNotActiveException::class);
    $app = $container->get('application');
    $outer = $container->scope(function (Container $container) use ($app): object {
        $context = $container->get('context');
        expect($container->get('context'))->toBe($context)->and($container->get('application'))->toBe($app);
        $nested = $container->scope(static fn(Container $container): object => $container->get('context'));
        expect($nested)->not->toBe($context)->and($container->get('context'))->toBe($context);

        return $context;
    });
    expect($container->scope(static fn(Container $container): object => $container->get('context')))->not->toBe($outer)
        ->and($container->get('application'))->toBe($app);
});

it('cleans scope instances after failure and detects factory cycles', function (): void {
    $container = new Container();
    $container->scoped('context', static fn() => new stdClass());
    $reference = null;

    try {
        $container->scope(function (Container $container) use (&$reference): void {
            $reference = WeakReference::create($container->get('context'));

            throw new LogicException('scope');
        });
    } catch (LogicException) {
    }
    expect($reference->get())->toBeNull();
    $container->scoped('cycle', static fn(Container $container): object => $container->get('cycle'));
    expect(fn() => $container->scope(static fn(Container $container): object => $container->get('cycle')))->toThrow(CircularDependencyDetectedException::class);
    expect($container->scope(static fn(Container $container): object => $container->get('context')))->toBeInstanceOf(stdClass::class);
});

it('autowires scoped concrete classes and supports tagged unbinding', function (): void {
    $container = new Container();
    $container->scoped(stdClass::class);
    $container->scoped('tagged', stdClass::class, tag: 'blue');
    $container->scope(function (Container $container): void {
        expect($container->get(stdClass::class))->toBe($container->get(stdClass::class))
            ->and($container->get('tagged', 'blue'))->toBeInstanceOf(stdClass::class);
        $container->unbind('tagged', tagged: true);
        expect($container->has('tagged', 'blue'))->toBeFalse();
    });
});

it('isolates scoped interface bindings even when their concrete class declares Singleton', function (): void {
    $container = new Container();
    $container->scoped(ScopedContextContract::class, ScopedContext::class);
    $first = $container->scope(static function (Container $container): object {
        $value = $container->get(ScopedContextContract::class);
        expect($container->get(ScopedContextContract::class))->toBe($value);

        return $value;
    });
    $second = $container->scope(static fn(Container $container): object => $container->get(ScopedContextContract::class));
    expect($first)->not->toBe($second);
});

it('releases scoped worker state after a thousand request cycles', function (): void {
    $container = new Container();
    $container->scoped('context', static function (): object {
        $context = new stdClass();
        $context->payload = str_repeat('x', 32768);

        return $context;
    });

    for ($index = 0; $index < 1000; ++$index) {
        $reference = $container->scope(static fn(Container $container): WeakReference => WeakReference::create($container->get('context')));
        expect($reference->get())->toBeNull();
    }
    expect(fn() => $container->get('context'))->toThrow(ScopeNotActiveException::class);
});

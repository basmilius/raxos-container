<?php
declare(strict_types=1);

use Raxos\Container\Container;
use Raxos\Container\Error\{CircularDependencyDetectedException, DependencyCannotAutowireException, DependencyCannotInstantiateException, ReflectionFailedException};
use Raxos\Contract\Container\ContainerInterface;
use RaxosTests\Container\{AttributedSingleton, CircularFirst, Dependency, InjectedService, InvokableService, LazyService, Service};

covers(Container::class);

it('autowires constructor dependencies in production and development', function (bool $production): void {
    $container = new Container(production: $production);
    $service = $container->get(Service::class);
    expect($service->dependency->value())->toBe(42);
})->with([false, true]);

it('detects constructor cycles in production and development and cleans up the resolution state', function (bool $production): void {
    $container = new Container($production);
    expect(fn() => $container->get(CircularFirst::class))->toThrow(CircularDependencyDetectedException::class);
    expect($container->get(Dependency::class)->value())->toBe(42);
})->with([false, true]);

it('honors singleton attributes and eagerly injects only uninitialized properties', function (): void {
    $container = new Container();
    $dependency = new Dependency();
    $container->instance(Dependency::class, $dependency);
    $singleton = $container->get(AttributedSingleton::class);
    expect($container->get(AttributedSingleton::class))->toBe($singleton);
    $service = $container->get(InjectedService::class);
    expect($service->dependency)->toBe($dependency)->and($service->initialized)->not->toBe($dependency);
});

it('invokes class handlers and autowired instance methods', function (): void {
    $container = new Container();
    expect($container->call(InvokableService::class, ['multiplier' => 2]))->toBe(84)
        ->and($container->call([Dependency::class, 'value']))->toBe(42);
});

it('initializes lazy property dependencies', function (): void {
    $service = (new Container())->get(LazyService::class);
    expect($service->dependency->value())->toBe(42);
});

it('resolves singleton class strings once', function (): void {
    $container = new Container(production: true);
    $container->singleton(stdClass::class, stdClass::class);
    expect($container->get(stdClass::class))->toBeInstanceOf(stdClass::class);
    expect($container->get(stdClass::class))->toBe($container->get(stdClass::class));
});

it('resolves singleton factories once and regular bindings for every request', function (): void {
    $container = new Container();
    $container->singleton(stdClass::class, static fn() => new stdClass());
    expect($container->get(stdClass::class))->toBe($container->get(stdClass::class));
    $transient = new Container();
    $transient->bind(stdClass::class, static fn() => new stdClass());
    expect($transient->get(stdClass::class))->not->toBe($transient->get(stdClass::class));
});

it('registers itself under concrete and contract identifiers', function (): void {
    $container = new Container();
    expect($container->get(Container::class))->toBe($container)
        ->and($container->get(ContainerInterface::class))->toBe($container);
});

it('detects recursive singleton factories and leaves the container usable after failure', function (bool $production): void {
    $container = new Container($production);
    $calls = 0;
    $container->singleton('recursive', function () use ($container, &$calls): object {
        if (++$calls > 4) {
            throw new LogicException('Recursion guard failed.');
        }

        return $container->get('recursive');
    });
    expect(fn() => $container->get('recursive'))->toThrow(CircularDependencyDetectedException::class);
    $container->instance('recursive', new stdClass());
    expect($container->get('recursive'))->toBeInstanceOf(stdClass::class)->and($calls)->toBe(1);
})->with([false, true]);

it('reports uninstantiable, missing and untyped required dependencies while allowing optional unions', function (): void {
    $container = new Container();
    expect(fn() => $container->get(Countable::class))->toThrow(DependencyCannotInstantiateException::class)
        ->and(fn() => $container->get('MissingRaxosUnitClass'))->toThrow(ReflectionFailedException::class)
        ->and(fn() => $container->call(static fn(int $value): int => $value))->toThrow(DependencyCannotAutowireException::class)
        ->and(fn() => $container->call([new stdClass(), 'missing']))->toThrow(ReflectionFailedException::class);
    expect($container->call(static fn(Countable|null $value = null): ?Countable => $value))->toBeNull()
        ->and($container->call(static fn(Countable|Dependency $value): object => $value))->toBeInstanceOf(Dependency::class)
        ->and($container->call(static fn(array $values): array => $values))->toBe([]);
});

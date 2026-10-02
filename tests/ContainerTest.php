<?php
declare(strict_types=1);

use Raxos\Container\Container;

it('autowires constructor dependencies in production and development', function (bool $production): void {
    $container = new Container(production: $production);
    $service = $container->get(RaxosTests\Container\Service::class);
    expect($service->dependency->value())->toBe(42);
})->with([false, true]);

it('initializes lazy property dependencies', function (): void {
    $service = (new Container())->get(RaxosTests\Container\LazyService::class);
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

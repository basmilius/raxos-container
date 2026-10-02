<?php
declare(strict_types=1);

use Raxos\Container\Container;
use RaxosTests\Container\{UnitLazyDependency, UnitProxyConstructor};

covers(Container::class);

it('defers constructor-proxy creation until a method is first invoked', function (): void {
    UnitLazyDependency::$instances = 0;
    $service = new Container()->get(UnitProxyConstructor::class);
    expect(UnitLazyDependency::$instances)->toBe(0)->and(new ReflectionClass(UnitLazyDependency::class)->isUninitializedLazyObject($service->dependency))->toBeTrue();
    expect($service->dependency->value())->toBe(17)->and(UnitLazyDependency::$instances)->toBe(1);
    expect($service->dependency->value())->toBe(17)->and(UnitLazyDependency::$instances)->toBe(1);
});

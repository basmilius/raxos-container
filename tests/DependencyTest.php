<?php
declare(strict_types=1);

use Raxos\Container\Dependency;
use Raxos\Reflection\{ClassReflector, FunctionReflector, TypeReflector};
use RaxosTests\Container\{Dependency as TestDependency, Service};

covers(Dependency::class);

it('resolves dependency names for classes, methods, parameters and named types', function (): void {
    $class = new ClassReflector(Service::class);
    $method = $class->getConstructor();
    $parameter = $method->getParameter('dependency');
    expect(new Dependency($class)->name)->toBe(Service::class)
        ->and(new Dependency($class)->shortName)->toBe('Service')->and(new Dependency($class)->typeName)->toBe('Service')
        ->and(new Dependency($method)->name)->toBe(Service::class . '::__construct')
        ->and(new Dependency($method)->typeName)->toBe('Service')
        ->and(new Dependency($parameter)->name)->toBe(TestDependency::class)
        ->and(new Dependency(new TypeReflector(Service::class))->shortName)->toBe('Service');
});

it('compares dependency identities and includes callable source locations', function (): void {
    $function = new FunctionReflector(static fn(): int => 1);
    $dependency = new Dependency($function);
    expect($dependency->name)->toContain(__FILE__ . ':' . $function->getStartLine())
        ->and($dependency->shortName)->toContain(__FILE__)
        ->and(new Dependency('Raxos\\Unit')->typeName)->toBe('Unit')
        ->and(new Dependency('Raxos\\Unit')->equals(new Dependency('Raxos\\Unit')))->toBeTrue()
        ->and(new Dependency('Raxos\\Unit')->equals(new Dependency('Other\\Unit')))->toBeFalse();
});

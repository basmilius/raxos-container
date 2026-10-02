<?php
declare(strict_types=1);

namespace RaxosTests\Container;

use Raxos\Container\Attribute\{Inject, Proxy, Singleton};

final class Dependency
{
    public function value(): int
    {
        return 42;
    }
}

final readonly class Service
{
    public function __construct(public Dependency $dependency)
    {
    }
}

final class LazyService
{
    #[Inject, Proxy]
    public Dependency $dependency;
}

#[Singleton]
final class AttributedSingleton
{
    public function __construct(public Dependency $dependency)
    {
    }
}

final class InjectedService
{
    #[Inject]
    public Dependency $dependency;

    #[Inject]
    public Dependency $initialized;

    public function __construct()
    {
        $this->initialized = new Dependency();
    }
}

final class CircularFirst
{
    public function __construct(public CircularSecond $second)
    {
    }
}

final class CircularSecond
{
    public function __construct(public CircularFirst $first)
    {
    }
}

final class InvokableService
{
    public function __invoke(Dependency $dependency, int $multiplier = 1): int
    {
        return $dependency->value() * $multiplier;
    }
}

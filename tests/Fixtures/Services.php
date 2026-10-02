<?php
declare(strict_types=1);

namespace RaxosTests\Container;

use Raxos\Container\Attribute\Inject;
use Raxos\Container\Attribute\Proxy;

final class Dependency
{
    public function value(): int
    {
        return 42;
    }
}

final readonly class Service
{
    public function __construct(public Dependency $dependency) {}
}

final class LazyService
{
    #[Inject, Proxy]
    public Dependency $dependency;
}

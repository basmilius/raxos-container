<?php
declare(strict_types=1);

namespace RaxosTests\Container;

use Raxos\Container\Attribute\Inject;
use Raxos\Container\Attribute\Proxy;
use Raxos\Container\Attribute\Singleton;

enum UnitTag
{

    case PRIMARY;

}

class UnitLazyDependency
{

    public static int $instances = 0;

    public int $number;

    public function __construct()
    {
        ++self::$instances;
        $this->number = 17;
    }

    public function value(): int
    {
        return $this->number;
    }

}

final readonly class UnitProxyConstructor
{

    public function __construct(#[Proxy] public UnitLazyDependency $dependency) {}

}

final class UnitTaggedProperties
{

    #[Inject('0')]
    public Dependency $zero;

    #[Inject(UnitTag::PRIMARY)]
    public Dependency $primary;

}

#[Singleton('0')]
final class UnitTaggedSingleton {}

interface ScopedContextContract {}

#[Singleton]
final class ScopedContext implements ScopedContextContract
{

    public array $payload = [];

}

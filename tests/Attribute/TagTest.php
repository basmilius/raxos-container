<?php
declare(strict_types=1);

use Raxos\Container\Attribute\{Inject, Singleton, Tag};
use Raxos\Container\Container;
use RaxosTests\Container\{Dependency, UnitTag, UnitTaggedProperties, UnitTaggedSingleton};

covers(Container::class, Inject::class, Singleton::class, Tag::class);

it('keeps zero and enum tags separate from untagged dependencies', function (): void {
    $container = new Container();
    $plain = new Dependency();
    $zero = new Dependency();
    $primary = new Dependency();
    $container->instance(Dependency::class, $plain);
    $container->instance(Dependency::class, $zero, '0');
    $container->instance(Dependency::class, $primary, UnitTag::PRIMARY);
    expect($container->get(Dependency::class))->toBe($plain)->and($container->get(Dependency::class, '0'))->toBe($zero)
        ->and($container->call(static fn (#[Tag('0')] Dependency $dependency): Dependency => $dependency))->toBe($zero)
        ->and(iterator_to_array($container->tagged(UnitTag::PRIMARY)))->toBe([Dependency::class => $primary]);
    $properties = $container->get(UnitTaggedProperties::class);
    expect($properties->zero)->toBe($zero)->and($properties->primary)->toBe($primary);
    $singleton = $container->get(UnitTaggedSingleton::class);
    expect($container->get(UnitTaggedSingleton::class, '0'))->toBe($singleton);
});

<?php
declare(strict_types=1);

use Psr\Container\NotFoundExceptionInterface;
use Raxos\Container\{Container, PsrContainerAdapter};
use Raxos\Container\Error\{DependencyCannotInstantiateException, NotFoundException};

covers(PsrContainerAdapter::class);

it('delegates registered services and membership checks to the underlying container', function (): void {
    $container = new Container();
    $value = new stdClass();
    $container->instance('unit', $value);
    $adapter = new PsrContainerAdapter($container);
    expect($adapter->has('unit'))->toBeTrue()->and($adapter->has('missing'))->toBeFalse()->and($adapter->get('unit'))->toBe($value);
});

it('translates missing services and preserves failures of registered services', function (): void {
    $container = new Container();
    $adapter = new PsrContainerAdapter($container);
    try {
        $adapter->get('MissingRaxosUnit');
        test()->fail('Expected a missing service.');
    } catch (NotFoundException $error) {
        expect($error)->toBeInstanceOf(NotFoundExceptionInterface::class)->and($error->getPrevious())->not->toBeNull();
    }
    $container->bind(Countable::class, Countable::class);
    expect(fn () => $adapter->get(Countable::class))->toThrow(DependencyCannotInstantiateException::class);
});

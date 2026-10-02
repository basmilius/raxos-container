<?php
declare(strict_types=1);

use Raxos\Container\DependencyChain;
use Raxos\Container\Error\CircularDependencyDetectedException;

covers(DependencyChain::class);

it('preserves resolution order and exposes its source location', function (): void {
    $chain = new DependencyChain('unit.php', 42);
    $chain->add('First');
    $chain->add('Second');
    expect($chain->first()->name)->toBe('First')->and($chain->last()->name)->toBe('Second')
        ->and(array_keys($chain->toArray()))->toBe(['First', 'Second'])
        ->and($chain->__debugInfo())->toBe(['origin' => ['file' => 'unit.php', 'line' => 42], 'dependencies' => $chain->toArray()]);
    $copy = clone $chain;
    $copy->add('Third');
    expect(array_keys($chain->toArray()))->toBe(['First', 'Second'])->and($copy->last()->name)->toBe('Third');
});

it('rejects repeated dependency identities without adding a duplicate', function (): void {
    $chain = new DependencyChain('unit.php', 42);
    $chain->add('First');
    expect(fn () => $chain->add('First'))->toThrow(CircularDependencyDetectedException::class)
        ->and($chain->toArray())->toHaveCount(1);
});

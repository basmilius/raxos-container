<?php
declare(strict_types=1);

namespace Raxos\Container\Attribute;

use Attribute;
use Raxos\Contract\Container\AttributeInterface;
use UnitEnum;

/**
 * Class Singleton
 *
 * @author Bas Milius <bas@mili.us>
 * @package Raxos\Container\Attribute
 * @since 2.1.0
 */
#[Attribute(Attribute::TARGET_CLASS)]
final readonly class Singleton implements AttributeInterface
{

    /**
     * Singleton constructor.
     *
     * @param UnitEnum|string|null $tag
     *
     * @author Bas Milius <bas@mili.us>
     * @since 2.1.0
     */
    public function __construct(
        public UnitEnum|string|null $tag = null
    ) {}

}

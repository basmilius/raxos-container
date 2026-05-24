<?php
declare(strict_types=1);

namespace Raxos\Container\Error;

use Raxos\Contract\Container\ContainerExceptionInterface;
use Raxos\Error\Exception;
use function get_debug_type;

/**
 * Class InvalidCallableException
 *
 * @author Bas Milius <bas@mili.us>
 * @package Raxos\Container\Error
 * @since 2.2.0
 */
final class InvalidCallableException extends Exception implements ContainerExceptionInterface
{

    /**
     * InvalidCallableException constructor.
     *
     * @param mixed $callable
     *
     * @author Bas Milius <bas@mili.us>
     * @since 2.2.0
     */
    public function __construct(
        public readonly mixed $callable
    )
    {
        parent::__construct(
            'container_invalid_callable',
            'The given callable cannot be invoked by the container. Got ' . get_debug_type($this->callable) . '.'
        );
    }

}

<?php
declare(strict_types=1);

namespace Raxos\Container\Error;

use Psr\Container\NotFoundExceptionInterface;
use Raxos\Contract\Container\ContainerExceptionInterface;
use Raxos\Error\Exception;
use Throwable;

/**
 * Class NotFoundException
 *
 * @author Bas Milius <bas@mili.us>
 * @package Raxos\Container\Error
 * @since 2.2.0
 */
final class NotFoundException extends Exception implements ContainerExceptionInterface, NotFoundExceptionInterface
{

    /**
     * NotFoundException constructor.
     *
     * @param string $id
     * @param Throwable|null $previous
     *
     * @author Bas Milius <bas@mili.us>
     * @since 2.2.0
     */
    public function __construct(
        public readonly string $id,
        ?Throwable $previous = null
    )
    {
        parent::__construct(
            'container_not_found',
            "No entry was found for identifier {$this->id}.",
            previous: $previous
        );
    }

}

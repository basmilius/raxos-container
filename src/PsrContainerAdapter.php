<?php
declare(strict_types=1);

namespace Raxos\Container;

use Psr\Container\ContainerInterface as PsrContainerInterface;
use Raxos\Container\Error\NotFoundException;
use Raxos\Contract\Container\{ContainerExceptionInterface, ContainerInterface};

/**
 * Class PsrContainerAdapter
 *
 * @author Bas Milius <bas@mili.us>
 * @package Raxos\Container
 * @since 2.2.0
 */
final readonly class PsrContainerAdapter implements PsrContainerInterface
{

    /**
     * PsrContainerAdapter constructor.
     *
     * @param ContainerInterface $container
     *
     * @author Bas Milius <bas@mili.us>
     * @since 2.2.0
     */
    public function __construct(
        public ContainerInterface $container
    ) {}

    /**
     * {@inheritdoc}
     *
     * @throws ContainerExceptionInterface
     * @author Bas Milius <bas@mili.us>
     * @since 2.2.0
     */
    public function get(string $id): object
    {
        try {
            return $this->container->get($id);
        } catch (ContainerExceptionInterface $err) {
            if (!$this->container->has($id)) {
                throw new NotFoundException($id, $err);
            }

            throw $err;
        }
    }

    /**
     * {@inheritdoc}
     *
     * @author Bas Milius <bas@mili.us>
     * @since 2.2.0
     */
    public function has(string $id): bool
    {
        return $this->container->has($id);
    }

}

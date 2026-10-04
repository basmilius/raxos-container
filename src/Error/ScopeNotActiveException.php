<?php
declare(strict_types=1);

namespace Raxos\Container\Error;

use Raxos\Contract\Container\ContainerExceptionInterface;
use Raxos\Error\Exception;

/**
 * Class ScopeNotActiveException
 *
 * Reports a scoped binding requested outside an active container scope.
 *
 * @author Bas Milius <bas@mili.us>
 * @package Raxos\Container\Error
 * @since 3.3.0
 */
final class ScopeNotActiveException extends Exception implements ContainerExceptionInterface
{

    /**
     * Identifies the binding that requires an active scope.
     *
     * @param string $abstract
     *
     * @author Bas Milius <bas@mili.us>
     * @since 3.3.0
     */
    public function __construct(string $abstract)
    {
        parent::__construct('container_scope_not_active', "Scoped dependency {$abstract} requires an active scope.");
    }

}

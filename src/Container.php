<?php
declare(strict_types=1);

namespace Raxos\Container;

use Closure;
use Generator;
use Raxos\Container\Attribute\Env;
use Raxos\Container\Attribute\Inject;
use Raxos\Container\Attribute\Proxy;
use Raxos\Container\Attribute\Singleton;
use Raxos\Container\Attribute\Tag;
use Raxos\Container\Error\AutowireFailedException;
use Raxos\Container\Error\CircularDependencyDetectedException;
use Raxos\Container\Error\DependencyCannotAutowireException;
use Raxos\Container\Error\DependencyCannotInstantiateException;
use Raxos\Container\Error\InvalidCallableException;
use Raxos\Container\Error\ReflectionFailedException;
use Raxos\Container\Error\ScopeNotActiveException;
use Raxos\Container\Error\TaggedDependencyNotFoundException;
use Raxos\Contract\Container\ContainerExceptionInterface;
use Raxos\Contract\Container\ContainerInterface;
use Raxos\Contract\Container\ScopedContainerInterface;
use Raxos\Reflection\ClassReflector;
use Raxos\Reflection\FunctionReflector;
use Raxos\Reflection\MethodReflector;
use Raxos\Reflection\ParameterReflector;
use Raxos\Reflection\TypeReflector;
use ReflectionException;
use ReflectionMethod;
use Throwable;
use UnitEnum;
use function array_filter;
use function array_key_exists;
use function array_key_last;
use function array_pop;
use function debug_backtrace;
use function is_array;
use function is_callable;
use function is_object;
use function is_string;
use function iterator_to_array;
use function method_exists;
use function Raxos\Foundation\env;
use function str_ends_with;
use function str_starts_with;
use function strlen;
use function strtolower;
use function substr;
use const ARRAY_FILTER_USE_BOTH;
use const DEBUG_BACKTRACE_IGNORE_ARGS;

/**
 * Class Container
 *
 * Resolves constructor dependencies through bindings, application singletons and isolated scopes.
 *
 * @author Bas Milius <bas@mili.us>
 * @package Raxos\Container
 * @since 2.0.0
 */
class Container implements ScopedContainerInterface
{

    /**
     * Tracks the active dependency path so cycles fail before recursive construction.
     *
     * @var array<string, true>
     * @author Bas Milius <bas@mili.us>
     * @since 3.2.0
     */
    private array $resolving = [];

    /**
     * Registers factories whose instances belong to the current scope rather than the application.
     *
     * @var array<string, callable|string|null>
     * @author Bas Milius <bas@mili.us>
     * @since 3.3.0
     */
    private array $scopedDefinitions = [];

    /**
     * Keeps nested scopes independent and releases each scope's instances when its callback ends.
     *
     * @var list<array<string, object>>
     * @author Bas Milius <bas@mili.us>
     * @since 3.3.0
     */
    private array $scopes = [];

    /**
     * Container constructor.
     *
     * @param bool $production
     * @param array<string, callable|string|null> $definitions
     * @param array<string, callable|string|null> $singletons
     *
     * @author Bas Milius <bas@mili.us>
     * @since 2.0.0
     */
    public function __construct(
        public readonly bool $production = false,
        private array $definitions = [],
        private array $singletons = []
    )
    {
        $this->singletons[ContainerInterface::class] = $this;
        $this->singletons[self::class] = $this;
        $this->singletons[static::class] = $this;
    }

    /**
     * {@inheritdoc}
     *
     * @author Bas Milius <bas@mili.us>
     * @since 2.0.0
     */
    public function bind(
        string $abstract,
        callable|string|null $concrete
    ): void
    {
        $this->definitions[$abstract] = $concrete;
    }

    /**
     * {@inheritdoc}
     *
     * @author Bas Milius <bas@mili.us>
     * @since 2.0.0
     */
    public function bindIf(
        string $abstract,
        callable|string|null $concrete
    ): void
    {
        if ($this->has($abstract)) {
            return;
        }

        $this->bind($abstract, $concrete);
    }

    /**
     * Registers a binding that resolves once per scope and fails when requested outside a scope.
     *
     * @param string $abstract
     * @param callable|string|null $concrete
     * @param UnitEnum|string|null $tag
     *
     * @return void
     * @author Bas Milius <bas@mili.us>
     * @since 3.3.0
     */
    public function scoped(
        string $abstract,
        callable|string|null $concrete = null,
        UnitEnum|string|null $tag = null
    ): void
    {
        $identifier = $this->resolveTaggedIdentifier($abstract, $tag);
        $this->scopedDefinitions[$identifier] = $concrete;

        foreach ($this->scopes as &$scope) {
            unset($scope[$identifier]);
        }
    }

    /**
     * Nested scopes have independent instances; the enclosing scope is restored even after an exception.
     *
     * @template T
     * @param callable(self):T $fn
     *
     * @return T
     * @throws Throwable
     * @author Bas Milius <bas@mili.us>
     * @since 3.3.0
     */
    public function scope(callable $fn): mixed
    {
        $this->scopes[] = [];

        try {
            return $fn($this);
        } finally {
            array_pop($this->scopes);
        }
    }

    /**
     * {@inheritdoc}
     *
     * @author Bas Milius <bas@mili.us>
     * @since 2.0.0
     */
    public function singleton(
        string $abstract,
        callable|string|null $concrete,
        UnitEnum|string|null $tag = null
    ): void
    {
        $abstract = $this->resolveTaggedIdentifier($abstract, $tag);

        $this->singletons[$abstract] = $concrete;
    }

    /**
     * {@inheritdoc}
     *
     * @author Bas Milius <bas@mili.us>
     * @since 2.0.0
     */
    public function singletonIf(
        string $abstract,
        callable|string|null $concrete,
        UnitEnum|string|null $tag = null
    ): void
    {
        if ($this->has($abstract, $tag)) {
            return;
        }

        $this->singleton($abstract, $concrete, $tag);
    }

    /**
     * {@inheritdoc}
     *
     * @author Bas Milius <bas@mili.us>
     * @since 2.2.0
     */
    public function instance(
        string $abstract,
        object $instance,
        UnitEnum|string|null $tag = null
    ): void
    {
        $identifier = $this->resolveTaggedIdentifier($abstract, $tag);

        $this->singletons[$identifier] = $instance;
    }

    /**
     * {@inheritdoc}
     *
     * @author Bas Milius <bas@mili.us>
     * @since 2.2.0
     */
    public function tagged(UnitEnum|string $tag): iterable
    {
        $tagName = $tag instanceof UnitEnum ? $tag->name : $tag;
        $suffix = "@{$tagName}";
        $suffixLength = strlen($suffix);

        foreach ($this->singletons as $key => $_) {
            if (!str_ends_with($key, $suffix)) {
                continue;
            }

            $abstract = substr($key, 0, -$suffixLength);

            yield $abstract => $this->resolve($abstract, $tag);
        }
    }

    /**
     * {@inheritdoc}
     *
     * @author Bas Milius <bas@mili.us>
     * @since 2.0.0
     */
    public function unbind(
        string $abstract,
        bool $tagged = false
    ): void
    {
        unset($this->definitions[$abstract], $this->singletons[$abstract], $this->scopedDefinitions[$abstract]);

        foreach ($this->scopes as &$scope) {
            unset($scope[$abstract]);
        }

        if (!$tagged) {
            return;
        }

        foreach ($this->scopedDefinitions as $identifier => $_) {
            if (str_starts_with($identifier, "{$abstract}@")) {
                unset($this->scopedDefinitions[$identifier]);

                foreach ($this->scopes as &$scope) {
                    unset($scope[$identifier]);
                }
            }
        }

        $this->singletons = array_filter(
            array: $this->singletons,
            callback: static fn(mixed $_, string $key) => !str_starts_with($key, "{$abstract}@"),
            mode: ARRAY_FILTER_USE_BOTH
        );
    }

    /**
     * {@inheritdoc}
     *
     * @author Bas Milius <bas@mili.us>
     * @since 2.0.0
     */
    public function get(
        string $abstract,
        UnitEnum|string|null $tag = null
    ): object
    {
        return $this->resolve($abstract, $tag);
    }

    /**
     * {@inheritdoc}
     *
     * @author Bas Milius <bas@mili.us>
     * @since 2.0.0
     */
    public function has(
        string $abstract,
        UnitEnum|string|null $tag = null
    ): bool
    {
        return array_key_exists($this->resolveTaggedIdentifier($abstract, $tag), $this->scopedDefinitions)
            || isset($this->definitions[$abstract])
            || isset($this->singletons[$this->resolveTaggedIdentifier($abstract, $tag)]);
    }

    /**
     * {@inheritdoc}
     *
     * @author Bas Milius <bas@mili.us>
     * @since 2.2.0
     */
    public function call(
        Closure|array|string $callable,
        array $args = []
    ): mixed
    {
        try {
            $chain = $this->createChain();

            if ($callable instanceof Closure) {
                $reflector = new FunctionReflector($callable);

                return $reflector->invokeArgs(iterator_to_array($this->autowireDependencies($chain, $reflector, $args)));
            }

            if (is_array($callable)) {
                [$target, $method] = $this->parseArrayCallable($callable);
            } elseif (is_string($callable) && method_exists($callable, '__invoke')) {
                $target = $callable;
                $method = '__invoke';
            } else {
                throw new InvalidCallableException($callable);
            }

            $instance = is_object($target) ? $target : $this->resolve($target);
            $methodRef = new MethodReflector(new ReflectionMethod($instance, $method));
            $arguments = iterator_to_array($this->autowireDependencies($chain, $methodRef, $args));

            return $methodRef->invokeArgs($instance, $arguments);
        } catch (ReflectionException $err) {
            throw new ReflectionFailedException($err);
        }
    }

    /**
     * Resolve the array form of a callable to its target and method name.
     *
     * @param array $callable
     *
     * @return array{0: object|string, 1: string}
     * @throws ContainerExceptionInterface
     * @author Bas Milius <bas@mili.us>
     * @since 2.2.0
     */
    private function parseArrayCallable(array $callable): array
    {
        if (!isset($callable[0], $callable[1]) || !is_string($callable[1])) {
            throw new InvalidCallableException($callable);
        }

        $target = $callable[0];

        if (!is_object($target) && !is_string($target)) {
            throw new InvalidCallableException($callable);
        }

        return [$target, $callable[1]];
    }

    /**
     * Autowire a dependency.
     *
     * @param DependencyChain|null $chain
     * @param string $abstract
     * @param bool $cacheSingleton
     *
     * @return object
     * @throws ContainerExceptionInterface
     * @author Bas Milius <bas@mili.us>
     * @since 2.0.0
     */
    private function autowire(
        ?DependencyChain $chain,
        string $abstract,
        bool $cacheSingleton = true
    ): object
    {
        try {
            $classRef = new ClassReflector($abstract);
            $constructorRef = $classRef->getConstructor();

            if (!$classRef->isInstantiable()) {
                throw new DependencyCannotInstantiateException($chain, new Dependency($abstract));
            }

            $instance = $constructorRef === null
                ? $classRef->newInstanceWithoutConstructor()
                : $classRef->newInstanceArgs(iterator_to_array($this->autowireDependencies($chain, $constructorRef)));

            foreach ($classRef->getProperties() as $property) {
                $inject = $property->getAttribute(Inject::class);

                if ($inject === null || $property->isInitialized($instance)) {
                    continue;
                }

                if ($property->hasAttribute(Proxy::class)) {
                    $property->setValue(
                        $instance,
                        $property->getType()->class()->reflection->newLazyProxy(
                            fn() => $this->get($property->getType()->getName(), $inject->tag)
                        )
                    );
                } else {
                    $property->setValue($instance, $this->get($property->getType()->getName(), $inject->tag));
                }
            }

            $singleton = $classRef->getAttribute(Singleton::class);

            if ($singleton !== null && $cacheSingleton) {
                $identifier = $this->resolveTaggedIdentifier($abstract, $singleton->tag);
                $this->singletons[$identifier] = $instance;
            }

            return $instance;
        } catch (ReflectionException $err) {
            throw new ReflectionFailedException($err);
        }
    }

    /**
     * Autowire the dependencies of a function or method.
     *
     * @param DependencyChain|null $chain
     * @param FunctionReflector|MethodReflector $method
     * @param array<string, mixed> $args
     *
     * @return Generator
     * @throws ContainerExceptionInterface
     * @author Bas Milius <bas@mili.us>
     * @since 2.0.0
     */
    private function autowireDependencies(
        ?DependencyChain $chain,
        FunctionReflector|MethodReflector $method,
        array $args = []
    ): Generator
    {
        try {
            $chain?->add($method);

            foreach ($method->getParameters() as $parameter) {
                $name = $parameter->getName();

                if (array_key_exists($name, $args)) {
                    yield $name => $args[$name];

                    continue;
                }

                yield $name => $this->autowireDependency(
                    $chain === null ? null : clone $chain,
                    $parameter,
                    $parameter->getAttribute(Tag::class)?->name
                );
            }
        } catch (ReflectionException $err) {
            throw new ReflectionFailedException($err);
        }
    }

    /**
     * Autowire a parameter.
     *
     * @param DependencyChain|null $chain
     * @param ParameterReflector $parameter
     * @param UnitEnum|string|null $tag
     *
     * @return mixed
     * @throws ContainerExceptionInterface
     * @author Bas Milius <bas@mili.us>
     * @since 2.0.0
     */
    private function autowireDependency(
        ?DependencyChain $chain,
        ParameterReflector $parameter,
        UnitEnum|string|null $tag = null
    ): mixed
    {
        try {
            $parameterType = $parameter->getType();

            if ($parameterType->isBuiltIn()) {
                return $this->autowireBuiltInDependency($chain, $parameter);
            }

            $lastException = null;
            $proxy = $parameter->hasAttribute(Proxy::class);

            foreach ($parameterType->split() as $typeRef) {
                try {
                    return $this->autowireObjectDependency($typeRef, $tag, $proxy);
                } catch (Throwable $err) {
                    $lastException = $err;
                }
            }

            if ($parameter->hasDefaultValue()) {
                return $parameter->getDefaultValue();
            }

            throw $lastException ?? new DependencyCannotInstantiateException($chain, new Dependency($parameter));
        } catch (ReflectionException $err) {
            throw new ReflectionFailedException($err);
        } catch (Throwable $err) {
            if ($err instanceof ContainerExceptionInterface) {
                throw $err;
            }

            throw new AutowireFailedException($err);
        }
    }

    /**
     * Autowire a built-in dependency for a parameter.
     *
     * @param DependencyChain|null $chain
     * @param ParameterReflector $parameter
     *
     * @return mixed
     * @throws ContainerExceptionInterface
     * @author Bas Milius <bas@mili.us>
     * @since 2.0.0
     */
    private function autowireBuiltInDependency(
        ?DependencyChain $chain,
        ParameterReflector $parameter
    ): mixed
    {
        try {
            $env = $parameter->getAttribute(Env::class);

            if ($env !== null) {
                return $this->resolveEnvDependency($chain, $parameter, $env);
            }

            $typeRef = $parameter->getType();
            $tag = $parameter->getAttribute(Tag::class)?->name;

            if ($this->has($typeRef->getName(), $tag)) {
                return $this->get($typeRef->getName(), $tag);
            }

            if ($parameter->hasDefaultValue()) {
                return $parameter->getDefaultValue();
            }

            if ($parameter->isVariadic() || $parameter->isIterable()) {
                return [];
            }

            if ($parameter->isOptional()) {
                return null;
            }

            throw new DependencyCannotAutowireException($chain, new Dependency($parameter));
        } catch (ReflectionException $err) {
            throw new ReflectionFailedException($err);
        }
    }

    /**
     * Resolves a parameter annotated with {@see Env}.
     *
     * @param DependencyChain|null $chain
     * @param ParameterReflector $parameter
     * @param Env $env
     *
     * @return string|int|float|bool|null
     * @throws ContainerExceptionInterface
     * @throws ReflectionException
     * @author Bas Milius <bas@mili.us>
     * @since 2.2.0
     */
    private function resolveEnvDependency(
        ?DependencyChain $chain,
        ParameterReflector $parameter,
        Env $env
    ): string|int|float|bool|null
    {
        $raw = env($env->name);

        if ($raw === null) {
            if ($parameter->hasDefaultValue()) {
                return $parameter->getDefaultValue();
            }

            if ($parameter->getType()->isNullable()) {
                return null;
            }

            throw new DependencyCannotAutowireException($chain, new Dependency($parameter));
        }

        $raw = (string)$raw;

        return match ($parameter->getType()->getName()) {
            'int' => (int)$raw,
            'float' => (float)$raw,
            'bool' => match (strtolower($raw)) {
                '1', 'true', 'yes', 'on' => true,
                default => false,
            },
            default => $raw,
        };
    }

    /**
     * Autowire an object dependency for a parameter.
     *
     * @param TypeReflector $typeRef
     * @param UnitEnum|string|null $tag
     * @param bool $proxy
     *
     * @return object
     * @throws ContainerExceptionInterface
     * @author Bas Milius <bas@mili.us>
     * @since 2.0.0
     */
    private function autowireObjectDependency(
        TypeReflector $typeRef,
        UnitEnum|string|null $tag = null,
        bool $proxy = false
    ): object
    {
        try {
            if ($proxy) {
                return $typeRef
                    ->class()
                    ->reflection
                    ->newLazyProxy(fn() => $this->resolve($typeRef->getName(), $tag));
            }

            return $this->resolve($typeRef->getName(), $tag);
        } catch (ReflectionException $err) {
            throw new ReflectionFailedException($err);
        }
    }

    /**
     * Resolves a dependency.
     *
     * @param string $abstract
     * @param UnitEnum|string|null $tag
     *
     * @return object
     * @throws ContainerExceptionInterface
     * @author Bas Milius <bas@mili.us>
     * @since 2.0.0
     */
    private function resolve(
        string $abstract,
        UnitEnum|string|null $tag = null
    ): object
    {
        try {
            $identifier = $this->resolveTaggedIdentifier($abstract, $tag);

            $scoped = array_key_exists($identifier, $this->scopedDefinitions);
            $scopeIndex = array_key_last($this->scopes);

            if ($scoped && $scopeIndex === null) {
                throw new ScopeNotActiveException($abstract);
            }

            if ($scoped && isset($this->scopes[$scopeIndex][$identifier])) {
                return $this->scopes[$scopeIndex][$identifier];
            }

            if (!$scoped && isset($this->singletons[$identifier]) && is_object($this->singletons[$identifier]) && !($this->singletons[$identifier] instanceof Closure)) {
                /** @var object */
                return $this->singletons[$identifier];
            }

            if (isset($this->resolving[$identifier])) {
                $chain = $this->createChain();

                if ($chain !== null) {
                    foreach (array_keys($this->resolving) as $dependency) {
                        $chain->add($dependency);
                    }
                }

                throw new CircularDependencyDetectedException($chain, new Dependency($identifier));
            }

            $this->resolving[$identifier] = true;

            try {
                $chain = $this->createChain();

                if ($scoped) {
                    $definition = $this->scopedDefinitions[$identifier];
                    $instance = is_callable($definition)
                        ? $definition($this)
                        : $this->autowire($chain, is_string($definition) ? $definition : $abstract, cacheSingleton: false);
                    $this->scopes[$scopeIndex][$identifier] = $instance;

                    return $instance;
                }

                if (isset($this->singletons[$identifier])) {
                    $instance = $this->singletons[$identifier];

                    if ($instance instanceof Closure) {
                        $instance = $instance($this);
                    } elseif (is_string($instance)) {
                        $instance = $this->autowire($chain, $instance);
                    }

                    $this->singletons[$identifier] = $instance;
                    $chain?->add(new ClassReflector($instance));

                    return $instance;
                }

                // Closure or class-string definition.
                if (isset($this->definitions[$abstract])) {
                    $definition = $this->definitions[$abstract];

                    if ($definition instanceof Closure) {
                        $chain?->add(new FunctionReflector($definition));

                        return $definition($this);
                    }

                    if (is_string($definition)) {
                        return $this->autowire($chain, $definition);
                    }
                }

                // If we don't have a tagged dependency at this point, we don't have it.
                if ($tag !== null) {
                    throw new TaggedDependencyNotFoundException($chain, new Dependency($abstract), $tag);
                }

                return $this->autowire($chain, $abstract);
            } finally {
                unset($this->resolving[$identifier]);
            }
        } catch (ReflectionException $err) {
            throw new ReflectionFailedException($err);
        }
    }

    /**
     * Resolves the tagged identifier for the abstract.
     *
     * @param string $abstract
     * @param UnitEnum|string|null $tag
     *
     * @return string
     * @author Bas Milius <bas@mili.us>
     * @since 2.0.0
     */
    private function resolveTaggedIdentifier(
        string $abstract,
        UnitEnum|string|null $tag = null
    ): string
    {
        if ($tag instanceof UnitEnum) {
            $tag = $tag->name;
        }

        return $tag !== null ? "{$abstract}@{$tag}" : $abstract;
    }

    /**
     * Creates a new dependency chain.
     *
     * @return DependencyChain|null
     * @author Bas Milius <bas@mili.us>
     * @since 2.0.0
     */
    private function createChain(): ?DependencyChain
    {
        if ($this->production) {
            return null;
        }

        $trace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, limit: 2);

        return new DependencyChain($trace[1]['file'], $trace[1]['line']);
    }

}

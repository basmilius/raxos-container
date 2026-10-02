<?php
declare(strict_types=1);

namespace Raxos\Container;

use Closure;
use Generator;
use Raxos\Container\Attribute\{Env, Inject, Proxy, Singleton, Tag};
use Raxos\Container\Error\{AutowireFailedException, CircularDependencyDetectedException, DependencyCannotAutowireException, DependencyCannotInstantiateException, InvalidCallableException, ReflectionFailedException, TaggedDependencyNotFoundException};
use Raxos\Contract\Container\{ContainerExceptionInterface, ContainerInterface};
use Raxos\Reflection\{ClassReflector, FunctionReflector, MethodReflector, ParameterReflector, TypeReflector};
use Reflection;
use ReflectionException;
use ReflectionMethod;
use Throwable;
use UnitEnum;
use function array_filter;
use function array_key_exists;
use function debug_backtrace;
use function is_array;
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
 * @author Bas Milius <bas@mili.us>
 * @package Raxos\Container
 * @since 2.0.0
 */
class Container implements ContainerInterface
{

    /**
     * @var array<string, true>
     * @author Bas Milius <bas@mili.us>
     * @since 3.2.0
     */
    private array $resolving = [];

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
     * @author Bas Milius <bas@mili.us>
     * @since 2.0.0
     */
    public function bind(string $abstract, callable|string|null $concrete): void
    {
        $this->definitions[$abstract] = $concrete;
    }

    /**
     * {@inheritdoc}
     * @author Bas Milius <bas@mili.us>
     * @since 2.0.0
     */
    public function bindIf(string $abstract, callable|string|null $concrete): void
    {
        if ($this->has($abstract)) {
            return;
        }

        $this->bind($abstract, $concrete);
    }

    /**
     * {@inheritdoc}
     * @author Bas Milius <bas@mili.us>
     * @since 2.0.0
     */
    public function singleton(string $abstract, callable|string|null $concrete, UnitEnum|string|null $tag = null): void
    {
        $abstract = $this->resolveTaggedIdentifier($abstract, $tag);

        $this->singletons[$abstract] = $concrete;
    }

    /**
     * {@inheritdoc}
     * @author Bas Milius <bas@mili.us>
     * @since 2.0.0
     */
    public function singletonIf(string $abstract, callable|string|null $concrete, UnitEnum|string|null $tag = null): void
    {
        if ($this->has($abstract, $tag)) {
            return;
        }

        $this->singleton($abstract, $concrete, $tag);
    }

    /**
     * {@inheritdoc}
     * @author Bas Milius <bas@mili.us>
     * @since 2.2.0
     */
    public function instance(string $abstract, object $instance, UnitEnum|string|null $tag = null): void
    {
        $identifier = $this->resolveTaggedIdentifier($abstract, $tag);

        $this->singletons[$identifier] = $instance;
    }

    /**
     * {@inheritdoc}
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
     * @author Bas Milius <bas@mili.us>
     * @since 2.0.0
     */
    public function unbind(string $abstract, bool $tagged = false): void
    {
        unset($this->definitions[$abstract], $this->singletons[$abstract]);

        if (!$tagged) {
            return;
        }

        $this->singletons = array_filter(
            array: $this->singletons,
            callback: static fn(mixed $_, string $key) => !str_starts_with($key, "{$abstract}@"),
            mode: ARRAY_FILTER_USE_BOTH
        );
    }

    /**
     * {@inheritdoc}
     * @author Bas Milius <bas@mili.us>
     * @since 2.0.0
     */
    public function get(string $abstract, UnitEnum|string|null $tag = null): object
    {
        return $this->resolve($abstract, $tag);
    }

    /**
     * {@inheritdoc}
     * @author Bas Milius <bas@mili.us>
     * @since 2.0.0
     */
    public function has(string $abstract, UnitEnum|string|null $tag = null): bool
    {
        return isset($this->definitions[$abstract])
            || isset($this->singletons[$this->resolveTaggedIdentifier($abstract, $tag)]);
    }

    /**
     * {@inheritdoc}
     * @author Bas Milius <bas@mili.us>
     * @since 2.2.0
     */
    public function call(Closure|array|string $callable, array $args = []): mixed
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
     *
     * @return object
     * @throws ContainerExceptionInterface
     * @author Bas Milius <bas@mili.us>
     * @since 2.0.0
     */
    private function autowire(?DependencyChain $chain, string $abstract): object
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

            if ($singleton !== null) {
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
    private function autowireDependencies(?DependencyChain $chain, FunctionReflector|MethodReflector $method, array $args = []): Generator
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
    private function autowireDependency(?DependencyChain $chain, ParameterReflector $parameter, UnitEnum|string|null $tag = null): mixed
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
    private function autowireBuiltInDependency(?DependencyChain $chain, ParameterReflector $parameter): mixed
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
    private function resolveEnvDependency(?DependencyChain $chain, ParameterReflector $parameter, Env $env): string|int|float|bool|null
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
    private function autowireObjectDependency(TypeReflector $typeRef, UnitEnum|string|null $tag = null, bool $proxy = false): object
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
     * @since 3.2.0
     */
    private function resolve(string $abstract, UnitEnum|string|null $tag = null): object
    {
        try {
            $identifier = $this->resolveTaggedIdentifier($abstract, $tag);

            // Hot-path: already-resolved singleton (non-Closure). Skip reflection entirely.
            if (isset($this->singletons[$identifier]) && is_object($this->singletons[$identifier]) && !($this->singletons[$identifier] instanceof Closure)) {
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

                // Singletons that still need to be resolved (Closure factory).
                if (isset($this->singletons[$identifier])) {
                    $instance = $this->singletons[$identifier];

                    if ($instance instanceof Closure) {
                        $instance = $instance($this);
                    } elseif (is_string($instance)) {
                        $instance = $this->autowire($chain, $instance);
                    }

                    $this->singletons[$identifier] = $instance;
                    $chain?->add(new ClassReflector($abstract));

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
     * @since 3.2.0
     */
    private function resolveTaggedIdentifier(string $abstract, UnitEnum|string|null $tag = null): string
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

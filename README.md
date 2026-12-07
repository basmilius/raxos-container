<a href="https://raxos.dev" target="_blank" rel="noopener">
    <picture>
        <source media="(prefers-color-scheme: dark)" srcset="https://raw.githubusercontent.com/RaxosPHP/workspace/main/assets/raxos-symbol.svg"/>
        <img src="https://raw.githubusercontent.com/RaxosPHP/workspace/main/assets/raxos-symbol-light.svg" alt="Raxos" height="42"/>
    </picture>
</a>

---

# Raxos Container

Resolve services through constructor injection, explicit bindings and PHP attributes.

[Documentation](https://raxos.dev/container/) | [Packagist](https://packagist.org/packages/raxos/container) | [Raxos](https://github.com/RaxosPHP/workspace)

- Class and factory bindings, shared singletons and prebuilt instances.
- Automatic constructor injection and dependency-cycle detection.
- Tagged services and the `#[Inject]`, `#[Singleton]`, `#[Proxy]` and `#[Tag]` attributes.
- Dependency injection for callable arguments.

## Installation

Requires PHP 8.5 or later. Composer checks the remaining package and extension dependencies declared in [composer.json](composer.json).

```sh
composer require "raxos/container:^3.3"
```

## Usage

```php
<?php
declare(strict_types=1);

use Raxos\Container\Container;

require __DIR__ . '/vendor/autoload.php';

final readonly class Catalog
{
    public function name(int $id): string
    {
        return "Product {$id}";
    }
}

final readonly class ProductService
{
    public function __construct(public Catalog $catalog) {}
}

$container = new Container();
$container->singleton(Catalog::class, Catalog::class);

$service = $container->get(ProductService::class);
echo $service->catalog->name(42);
```

`bind()` builds a fresh service on each resolution. `singleton()` builds once and reuses the instance; `instance()` registers an object you already have. Constructor dependencies are resolved automatically when no explicit binding exists.

## Documentation

- [Binding and resolving](https://raxos.dev/container/binding-and-resolving)
- [Autowiring and attributes](https://raxos.dev/container/autowiring)
- [Calling callables](https://raxos.dev/container/calling-callables)

## Testing

Run this library's Pest suite from the Raxos workspace:

```sh
git clone --recurse-submodules https://github.com/RaxosPHP/workspace.git
cd raxos
composer install
vendor/bin/pest --testsuite=container
```

See [Testing Raxos](https://github.com/RaxosPHP/workspace/blob/main/TESTING.md) for PHP extensions, integration services and coverage commands. The library's [Tests workflow](.github/workflows/tests.yml) also runs in GitHub Actions.

## License

[MIT](LICENSE). Copyright (c) 2017 - present Bas Milius.

See [scoped services](https://raxos.dev/container/scopes) for the optional APIs and their lifetime or transport guarantees.

---

<p align="center">
    <a href="https://bas.dev" target="_blank" rel="noopener">
        <img src="https://bmcdn.nl/assets/branding/logo.svg" alt="" height="30"/>
    </a>
</p>

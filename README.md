<p align="center">
  <img src="doc/images/logo.svg" width="128" height="128" alt="">
</p>

<h1 align="center">Ladybug</h1>

<div align="center">

[![Latest version](https://img.shields.io/packagist/v/raulfraile/ladybug)](https://packagist.org/packages/raulfraile/ladybug)
[![Downloads](https://img.shields.io/packagist/dt/raulfraile/ladybug)](https://packagist.org/packages/raulfraile/ladybug/stats)
[![PHP version](https://img.shields.io/packagist/dependency-v/raulfraile/ladybug/php)](https://packagist.org/packages/raulfraile/ladybug)
[![Tests](https://github.com/raulfraile/ladybug/actions/workflows/tests.yml/badge.svg?branch=main)](https://github.com/raulfraile/ladybug/actions/workflows/tests.yml)

</div>

Simple PHP variable dumper: a readable replacement for `var_dump()` and `print_r()`.

- HTML, console and plain text output, chosen automatically
- JSON and XML exports
- Token-efficient exports (TOON and a compact notation) to paste dumps into AI tools
- Hides passwords, tokens and other secrets, and cuts very long values
- Custom inspectors for your own classes
- No dependencies, no configuration

Requires PHP 8.4 or later with the `mbstring` extension. For older PHP versions, use Ladybug 1.x.

![Object dumped as HTML](doc/images/object.png)

## Installation

```bash
composer require --dev raulfraile/ladybug
```

## Usage

```php
ld($var1, $var2);  // Dump
ldd($var);         // Dump and die
```

Or, without the helpers:

```php
$dumper = new Ladybug\Dumper();
$dumper->setFormat('json');

echo $dumper->dump($var);
```

See the [documentation](doc/usage.md) for all the helpers, formats and options, and the
[examples](examples). If you come from version 1, read the [upgrade guide](UPGRADE-2.0.md).

## Frameworks

- **Symfony:** [LadybugBundle](https://github.com/raulfraile/LadybugBundle) adds dumps in Twig and a panel in the profiler
- **Laravel:** [ladybug-laravel](https://github.com/raulfraile/ladybug-laravel) shows only the relevant data of Eloquent
  models and collections, and adds `@ld` to Blade
- **Slim, CakePHP, Yii and others:** the helpers work directly. See [how to use them](doc/frameworks.md)

## Dumping for AI tools

`toon` contains only the values, in [TOON](https://github.com/toon-format/spec) format. `llm` also keeps class
names and visibility:

```
[2]{id,name}:
  1,Raul
  2,John
```

```
App\User{+id:1,+name:"Raul",#roles:["admin"],-status:App\Status::Active="active"}
```

Size in bytes of a list of 50 users with 4 fields, as arrays and as objects:

| Output                        | Arrays | Objects |
|-------------------------------|-------:|--------:|
| `var_dump()`                  |  8,693 |   9,086 |
| `print_r()`                   |  7,957 |   8,107 |
| `json_encode()`, pretty print |  5,991 |   5,991 |
| `json_encode()`               |  3,490 |   3,490 |
| Ladybug `llm`                 |  3,090 |   3,340 |
| Ladybug `toon`                |  1,866 |   1,866 |

Tokens depend on the model, and the savings on the data: TOON is at its best with uniform lists like this one.

## Credits

- Raul Fraile ([@raulfraile](https://twitter.com/raulfraile))
- [All contributors](https://github.com/raulfraile/ladybug/contributors)

## License

Ladybug is released under the MIT License. See the [LICENSE](LICENSE) file for details.

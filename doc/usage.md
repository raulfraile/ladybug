# Usage

## Helpers

| Helper | Shortcut | |
|---|---|---|
| `ladybug_dump(...$vars)` | `ld()` | Dumps one or more variables |
| `ladybug_dump_die(...$vars)` | `ldd()` | Dumps and terminates the script |
| `ladybug_dump_class(...$vars)` | `ldc()` | Dumps without the contents of objects |
| `ladybug_dump_class_die(...$vars)` | `ldcd()` | The same, and terminates the script |
| `ladybug_set_format($format)` | | Sets the format |
| `ladybug_set_option($name, $value)` | | Sets an option |
| `ladybug_set_options($options)` | | Sets several options |

The shortcuts are not defined if the functions already exist. `getLadybug()` returns the `Ladybug\Dumper` instance
that the helpers use.

## Formats

By default, the format is `console` on the command line, `text` for Ajax requests (those with the header
`X-Requested-With: XMLHttpRequest`) and `html` otherwise. To choose another one, use its name or the
`Ladybug\Format` enum:

```php
ladybug_set_format('toon');
$dumper->setFormat(Ladybug\Format::Toon);
$dumper->setFormat(null); // Automatic
```

| Format | |
|---|---|
| `html` | Collapsible blocks. Self-contained and without JavaScript. Light or dark, as the system |
| `console` | Text with colours, if the output is a terminal and `NO_COLOR` is not set |
| `text` | Plain text |
| `json`, `xml` | All the information, including types, methods and constants |
| `toon` | Only the values, in [TOON](https://github.com/toon-format/spec) 4.4 |
| `llm` | One line per variable, with class names and visibility |

`toon` and `llm` omit constants, methods and information about classes; `toon` also omits static properties. In
`llm`, `+`, `#` and `-` mean public, protected and private. Data that is not available is explained between
parentheses, e.g. `(uninitialized)`.

## Options

| Option | Default | |
|---|---|---|
| `format` | `null` | See above |
| `array_max_nesting_level` | `9` | Depth at which the contents of arrays are omitted |
| `object_max_nesting_level` | `3` | Depth at which the contents of objects are omitted |
| `expanded` | `false` | Whether HTML blocks are open |
| `silenced` | `false` | Disables all the dumps. `ldd()` and `ldcd()` don't terminate the script |
| `backtrace` | `false` | Shows the calls that led to the dump, without their arguments (`html`, `console` and `text`) |
| `hide_secrets` | `true` | [Hides passwords, tokens...](#secrets) |
| `max_string_length` | `10000` | Characters shown of each string. `0` for no limit |
| `max_items` | `1000` | Items shown of each array or SPL data structure. `0` for no limit |
| `summaries` | `true` | [Only the relevant data](#objects) of the classes included in PHP |

```php
$dumper->setOption('object_max_nesting_level', 5);
```

## Secrets

Dumps end up in logs, screenshots and AI tools, so these values are shown as `hidden`:

- Strings, numbers and arrays whose name ends in `password`, `secret`, `token`, `api_key`, `private_key`, `credentials`,
  `authorization` and similar, in any style: `dbPassword`, `DB_PASSWORD`... It applies to array keys, properties,
  constants, default values of parameters and variables used by closures
- Properties promoted from parameters with `#[\SensitiveParameter]`
- Arguments in the stack traces of exceptions
- Passwords in URLs, such as `mysql://user:***@localhost/db`

Empty values, `null` and booleans are always shown. To show everything, disable it:

```php
$dumper->setOption('hide_secrets', false);
```

It is a safety net, not a guarantee: secrets with other names, or inside a text, are not detected.

## Location

Dumps show the file and line where they were made. If you call Ladybug from your own function, register it to show
where that function was called instead:

```php
function debug(mixed $var): void
{
    ladybug_dump($var);
}

getLadybug()->registerHelper('debug'); // or 'App\Debug::dump'
```

If the detected location is not useful, e.g. in compiled templates, set it with `dumpAt()`:

```php
echo $dumper->dumpAt(new Ladybug\Location('templates/page.html', 12), $var);
```

### Links to the editor

In HTML, locations, classes and enums have a link to open them in your editor if you set `xdebug.file_link_format` in
`php.ini`. The Xdebug extension is not needed. For example:

```ini
; PhpStorm
xdebug.file_link_format = "phpstorm://open?file=%f&line=%l"
; VS Code
xdebug.file_link_format = "vscode://file/%f:%l"
```

The icon depends on what is before `://`. These are recognised: `antigravity`, `codebuddy`, `cursor`, `devin`, `emacs`,
`idea`, `jetbrains`, `kiro`, `mvim`, `netbeans`, `nvim`, `phpstorm`, `qoder`, `subl`, `sublime`, `trae`, `trae-cn`,
`vscode`, `vscode-insiders`, `vscodium`, `windsurf` and `zed`. The rest have a generic icon. The logos are trademarks of
their respective owners, and their licences are in [LICENSE.md](../src/Renderer/icons/LICENSE.md).

## Objects

Those that appear several times in the same dump have a number, such as `object(User) #1`, to tell them from others with
the same values (`html`, `console` and `text`).

Dumping an object does not modify it. Its code is not run either, with the only exception of `__toString()`:
property hooks are shown as `virtual` or with their raw value, and lazy objects are not initialized.

Of these classes included in PHP, only the relevant data is shown, instead of their properties, constants and methods:

| | |
|---|---|
| Dates | The date and time zone, intervals as `1 day 2 hours`, and periods |
| Exceptions | Message, location, trace without arguments, and the previous exceptions |
| SPL | The elements of data structures, and the path, size and permissions of files |
| XML and HTML | The code of documents, nodes and SimpleXML elements |
| PDO | Driver and version, and the SQL of statements. It does not run queries |
| Others | Closures, generators, weak references, reflection and GD images |

To show everything, set the option `summaries` to `false`. Classes that extend them always show everything, as they may
add something relevant, with the summary first if there is one.

## Custom inspectors

An inspector chooses what is relevant in an object or resource. For example, to show the amount of `Money` objects:

```php
use Ladybug\Inspector\Inspector;
use Ladybug\Node\Node;

final class MoneyInspector implements Inspector
{
    public function inspect(mixed $value, \Closure $analyze): ?Node
    {
        return $value instanceof Money ? $analyze($value->format()) : null;
    }
}

$dumper->addInspector(new MoneyInspector());
getLadybug()->addInspector(new MoneyInspector()); // For the helpers
```

Return `null` for the values that the inspector does not support. Otherwise, return the result of `$analyze()`, which
accepts any value, or one of these classes of `Ladybug\Node`:

| Class | |
|---|---|
| `CollectionNode` | Titled list. Each `Item` has a value, returned by `$analyze()`, and an optional key. If the list is not complete, pass the number of items omitted |
| `CodeNode` | Titled block of text |
| `ImageNode` | Image in PNG format |
| `SummaryNode` | Contains any of the previous ones, and replaces the properties, methods and constants of the object |

The result is shown together with the properties, except in a `SummaryNode`, or in `toon` and `llm`, where it replaces them. Custom inspectors
have priority over the built-in ones, and are not used for enums nor for objects whose contents are omitted.

These classes, `Dumper`, `Format`, `Location` and the helpers are the public API. The rest are internal and can change
in any version.

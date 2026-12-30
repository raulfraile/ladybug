# Using Ladybug with a framework

Symfony and Laravel have their own packages: [LadybugBundle](https://github.com/raulfraile/LadybugBundle) and
[ladybug-laravel](https://github.com/raulfraile/ladybug-laravel). In the rest, `ld()` and `ldd()` work without configuration.
These are the details of [Slim](#slim), [CakePHP](#cakephp) and [Yii](#yii), tested with Slim 4.16, CakePHP 5.4 and Yii 2.0.

## Before you start

**In production**, a forgotten dump must not be shown. The examples below silence Ladybug when the debug mode is off: `ld()` shows
nothing, and `ldd()` does not stop the script either. For that, the package has to be installed there too, so do not use `--dev`:

```bash
composer require raulfraile/ladybug
```

**Headers:** `ld()` prints immediately, before the framework sends its headers. If `output_buffering` is off in `php.ini`, the
headers of that response are lost, and Yii shows an error. The `php.ini-development` file of PHP already turns it on:

```ini
output_buffering = 4096
```

Without it, use `ldd()`, dump from a template, or get the dump as a string with `getLadybug()->dump($user)`.

## Slim

In `public/index.php`, after loading Composer, with the variable that you use for the debug mode:

```php
ladybug_set_option('silenced', !$debug);
```

To use `ld()` in the templates of [Twig-View](https://github.com/slimphp/Twig-View):

```php
use Twig\TwigFunction;

$twig->getEnvironment()->addFunction(new TwigFunction(
    'ld',
    fn(mixed ...$variables) => getLadybug()->dumpAt(null, ...$variables),
    ['is_safe' => ['html']],
));
```

```twig
{{ ld(user) }}
```

These dumps do not show the location, as it would be that of the compiled template.

## CakePHP

At the end of `config/bootstrap.php`:

```php
ladybug_set_option('silenced', !Configure::read('debug'));
getLadybug()->addInspector(new \App\Ladybug\EntityInspector());
```

The inspector is optional. It shows only the fields of the entities, without the internal details of the ORM. The dump of an entity
with three fields goes from 100 lines to 7, in the `text` format:

```php
// src/Ladybug/EntityInspector.php
namespace App\Ladybug;

use Cake\Datasource\EntityInterface;
use Ladybug\Inspector\Inspector;
use Ladybug\Node\Node;
use Ladybug\Node\SummaryNode;

final class EntityInspector implements Inspector
{
    public function inspect(mixed $value, \Closure $analyze): ?Node
    {
        return $value instanceof EntityInterface ? new SummaryNode($analyze($value->toArray())) : null;
    }
}
```

The fields in `$_hidden` are not shown. In templates, use `<?php ld($user) ?>`.

## Yii

In `config/web.php`:

```php
'bootstrap' => ['log', function () {
    ladybug_set_option('silenced', !YII_DEBUG);
    getLadybug()->addInspector(new \app\components\ActiveRecordInspector());
}],
```

The inspector is optional. It shows only the attributes and the loaded relations of the records. The dump of a record with three
attributes goes from 184 lines to 7, in the `text` format:

```php
// components/ActiveRecordInspector.php
namespace app\components;

use Ladybug\Inspector\Inspector;
use Ladybug\Node\Node;
use Ladybug\Node\SummaryNode;
use yii\db\BaseActiveRecord;

final class ActiveRecordInspector implements Inspector
{
    public function inspect(mixed $value, \Closure $analyze): ?Node
    {
        return $value instanceof BaseActiveRecord
            ? new SummaryNode($analyze($value->getAttributes() + $value->getRelatedRecords()))
            : null;
    }
}
```

In views, use `<?php ld($user) ?>`. In an action, if PHP does not buffer the output, return the dump:

```php
return getLadybug()->dump($user);
```

<?php

declare(strict_types=1);

namespace Ladybug\Inspector;

use Ladybug\Node\CollectionNode;
use Ladybug\Node\Item;
use Ladybug\Node\Node;

/**
 * Driver of database connections, and SQL of their statements. It does not run queries.
 *
 * @internal
 */
final class PdoInspector implements Inspector
{
    /** Drivers that know the version of the server without asking for it */
    private const array WITH_VERSION = ['mysql', 'pgsql', 'sqlite'];

    #[\Override]
    public function inspect(mixed $value, \Closure $analyze): ?Node
    {
        // Subclasses may have other properties
        if (!is_object($value) || !new \ReflectionClass($value)->isInternal()) {
            return null;
        }

        if ($value instanceof \PDOStatement) {
            return new CollectionNode('Statement', [new Item('sql', $analyze($value->queryString))]);
        }

        if (!$value instanceof \PDO) {
            return null;
        }

        $driver = $value->getAttribute(\PDO::ATTR_DRIVER_NAME);
        $items = [new Item('driver', $analyze($driver))];
        if (in_array($driver, self::WITH_VERSION, true)) {
            $items[] = new Item('server version', $analyze($value->getAttribute(\PDO::ATTR_SERVER_VERSION)));
        }
        $items[] = new Item('errors', $analyze(match ($value->getAttribute(\PDO::ATTR_ERRMODE)) {
            \PDO::ERRMODE_SILENT => 'silent',
            \PDO::ERRMODE_WARNING => 'warnings',
            default => 'exceptions',
        }));

        return new CollectionNode('Connection', $items);
    }
}

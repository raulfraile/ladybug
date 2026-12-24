<?php

declare(strict_types=1);

namespace Ladybug\Inspector;

use Ladybug\Node\CollectionNode;
use Ladybug\Node\Item;
use Ladybug\Node\Node;

/**
 * Date and time zone, which PHP does not expose as properties.
 *
 * @internal
 */
final class DateInspector implements Inspector
{
    #[\Override]
    public function inspect(mixed $value, \Closure $analyze): ?Node
    {
        if ($value instanceof \DateTimeInterface) {
            // Subclasses may override format()
            $date = \DateTimeImmutable::createFromInterface($value);

            return new CollectionNode('Date', [
                new Item('date', $analyze($date->format('Y-m-d\TH:i:s.uP'))),
                new Item('timezone', $analyze($date->getTimezone()->getName())),
            ]);
        }

        if ($value instanceof \DateTimeZone) {
            return new CollectionNode('Time zone', [
                new Item('name', $analyze(new \DateTimeImmutable('now', $value)->getTimezone()->getName())),
            ]);
        }

        return null;
    }
}

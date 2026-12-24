<?php

declare(strict_types=1);

namespace Ladybug\Tests\Classes;

use Ladybug\Inspector\Inspector;
use Ladybug\Node\Node;

final class PointInspector implements Inspector
{
    public function inspect(mixed $value, \Closure $analyze): ?Node
    {
        return $value instanceof Point ? $analyze($value->x.', '.$value->y) : null;
    }
}

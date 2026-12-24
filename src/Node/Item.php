<?php

declare(strict_types=1);

namespace Ladybug\Node;

/**
 * Array element, or element of a collection returned by an inspector.
 */
final readonly class Item
{
    public function __construct(
        public int|string|null $key,
        public Node $value,
    ) {
    }
}

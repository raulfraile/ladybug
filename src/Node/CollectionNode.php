<?php

declare(strict_types=1);

namespace Ladybug\Node;

/**
 * Titled list of values, returned by inspectors.
 */
final readonly class CollectionNode implements Node
{
    /**
     * @param list<Item> $items
     */
    public function __construct(
        public string $title,
        public array $items,
    ) {
    }
}

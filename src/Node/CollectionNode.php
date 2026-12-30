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
     * @param int        $omitted Number of items missing at the end
     */
    public function __construct(
        public string $title,
        public array $items,
        public int $omitted = 0,
    ) {}
}

<?php

declare(strict_types=1);

namespace Ladybug\Node;

/**
 * @internal
 */
final readonly class ArrayNode implements Node
{
    /**
     * @param list<Item> $items
     * @param bool       $truncated Whether the items were omitted because of the nesting level
     * @param int        $omitted   Number of items missing at the end
     */
    public function __construct(
        public int $length,
        public array $items,
        public bool $list,
        public bool $truncated = false,
        public int $omitted = 0,
    ) {}
}

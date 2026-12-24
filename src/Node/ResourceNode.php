<?php

declare(strict_types=1);

namespace Ladybug\Node;

/**
 * @internal
 */
final readonly class ResourceNode implements Node
{
    public function __construct(
        public string $resourceType,
        public int $id,
        public ?Node $details = null,
    ) {
    }
}

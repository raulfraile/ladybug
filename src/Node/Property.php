<?php

declare(strict_types=1);

namespace Ladybug\Node;

/**
 * @internal
 */
final readonly class Property
{
    /**
     * @param string $owner Class that declares the property
     */
    public function __construct(
        public string $name,
        public Node $value,
        public Visibility $visibility,
        public bool $static,
        public string $owner,
    ) {
    }
}

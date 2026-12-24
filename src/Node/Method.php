<?php

declare(strict_types=1);

namespace Ladybug\Node;

/**
 * @internal
 */
final readonly class Method
{
    /**
     * @param string $signature Name, parameters and return type
     */
    public function __construct(
        public string $name,
        public string $signature,
        public Visibility $visibility,
        public bool $static,
        public string $description = '',
    ) {
    }
}

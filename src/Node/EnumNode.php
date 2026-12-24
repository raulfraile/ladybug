<?php

declare(strict_types=1);

namespace Ladybug\Node;

use Ladybug\Location;

/**
 * @internal
 */
final readonly class EnumNode implements Node
{
    public function __construct(
        public string $class,
        public string $case,
        public int|string|null $value,
        public ?Location $location = null,
    ) {}
}

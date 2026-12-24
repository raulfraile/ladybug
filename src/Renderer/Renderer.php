<?php

declare(strict_types=1);

namespace Ladybug\Renderer;

use Ladybug\Location;
use Ladybug\Node\Node;

/**
 * @internal
 */
interface Renderer
{
    /**
     * @param list<Node> $nodes
     */
    public function render(array $nodes, ?Location $location = null): string;
}

<?php

declare(strict_types=1);

namespace Ladybug\Renderer;

use Ladybug\Frame;
use Ladybug\Location;
use Ladybug\Node\Node;

/**
 * @internal
 */
interface Renderer
{
    /**
     * @param list<Node>  $nodes
     * @param list<Frame> $backtrace Only for formats that show the location
     */
    public function render(array $nodes, ?Location $location = null, array $backtrace = []): string;
}

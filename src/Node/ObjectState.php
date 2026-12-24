<?php

declare(strict_types=1);

namespace Ladybug\Node;

/**
 * Whether the contents of an object are included and, if not, the reason.
 *
 * @internal
 */
enum ObjectState: string
{
    case Expanded = 'expanded';
    case MaxLevel = 'max nesting level reached';
    case Recursion = 'recursion';
    case Lazy = 'lazy, not initialized';
}

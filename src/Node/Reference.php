<?php

declare(strict_types=1);

namespace Ladybug\Node;

/**
 * Identifies an object. Shared by all its nodes, as it is not known in advance if it will appear again.
 *
 * @internal
 */
final class Reference
{
    /** Only for objects that appear several times in the dump */
    public ?int $number = null;
}

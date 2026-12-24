<?php

declare(strict_types=1);

namespace Ladybug\Inspector;

use Ladybug\Node\Node;

/**
 * Extracts information that is not available through reflection.
 *
 * Inspectors must leave the inspected value as they found it.
 */
interface Inspector
{
    /**
     * @param object|resource         $value
     * @param \Closure(mixed): Node   $analyze Analyses a nested value
     *
     * @return Node|null Null if this inspector does not support the value
     */
    public function inspect(mixed $value, \Closure $analyze): ?Node;
}

<?php

declare(strict_types=1);

namespace Ladybug\Inspector;

use Ladybug\Node\Node;

/**
 * Extracts the relevant information of an object or resource.
 *
 * It can return the result of analysing any other value, or a CollectionNode, CodeNode or ImageNode. Inside a SummaryNode,
 * it replaces the properties and methods of the object.
 * Inspectors must leave the inspected value as they found it.
 */
interface Inspector
{
    /**
     * @param object|resource       $value
     * @param \Closure(mixed): Node $analyze Converts any value to a node
     *
     * @return Node|null Null if this inspector does not support the value
     */
    public function inspect(mixed $value, \Closure $analyze): ?Node;
}

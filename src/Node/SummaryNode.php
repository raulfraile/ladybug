<?php

declare(strict_types=1);

namespace Ladybug\Node;

/**
 * Result of an inspector that replaces the properties, methods and constants of the object, instead of being added to them.
 *
 * For classes with many internal details, such as the models of an ORM.
 */
final readonly class SummaryNode implements Node
{
    public function __construct(public Node $node) {}
}

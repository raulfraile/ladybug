<?php

declare(strict_types=1);

namespace Ladybug\Node;

/**
 * Stands for a value that cannot be shown, e.g. an uninitialized property.
 *
 * @internal
 */
final readonly class NoteNode implements Node
{
    public function __construct(public string $text)
    {
    }
}

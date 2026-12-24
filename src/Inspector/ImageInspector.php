<?php

declare(strict_types=1);

namespace Ladybug\Inspector;

use Ladybug\Node\ImageNode;
use Ladybug\Node\Node;

/**
 * Size and preview of GD images.
 *
 * @internal
 */
final class ImageInspector implements Inspector
{
    #[\Override]
    public function inspect(mixed $value, \Closure $analyze): ?Node
    {
        if (!$value instanceof \GdImage) {
            return null;
        }

        $stream = fopen('php://memory', 'w+b');
        if (false === $stream) {
            return null;
        }

        imagepng($value, $stream);
        rewind($stream);

        return new ImageNode(imagesx($value), imagesy($value), (string) stream_get_contents($stream));
    }
}

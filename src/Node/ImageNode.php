<?php

declare(strict_types=1);

namespace Ladybug\Node;

final readonly class ImageNode implements Node
{
    /**
     * @param string $png Binary PNG data
     */
    public function __construct(
        public int $width,
        public int $height,
        public string $png,
    ) {
    }
}

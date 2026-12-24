<?php

declare(strict_types=1);

namespace Ladybug\Node;

final readonly class CodeNode implements Node
{
    public function __construct(
        public string $title,
        public string $content,
    ) {
    }
}

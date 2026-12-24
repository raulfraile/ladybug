<?php

declare(strict_types=1);

namespace Ladybug\Renderer;

use Ladybug\Location;

/**
 * @internal
 */
final class JsonRenderer implements Renderer
{
    #[\Override]
    public function render(array $nodes, ?Location $location = null, array $backtrace = []): string
    {
        return self::encode(array_map(Exporter::export(...), $nodes), JSON_PRETTY_PRINT);
    }

    /**
     * @internal
     */
    public static function encode(mixed $value, int $flags = 0): string
    {
        return json_encode($value, $flags | JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
            | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PRESERVE_ZERO_FRACTION, 4096);
    }
}

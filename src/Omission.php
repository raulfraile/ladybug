<?php

declare(strict_types=1);

namespace Ladybug;

/**
 * Text that replaces what was omitted from a big value.
 *
 * @internal
 */
final class Omission
{
    public static function items(int $count): string
    {
        return self::text($count, 'item');
    }

    public static function characters(int $count): string
    {
        return self::text($count, 'character');
    }

    private static function text(int $count, string $unit): string
    {
        return number_format($count).' more '.$unit.(1 !== $count ? 's' : '');
    }
}

<?php

declare(strict_types=1);

namespace Ladybug\Tests\Classes;

enum Suit: string
{
    case Hearts = 'H';
    case Spades = 'S';

    public const self DEFAULT = self::Hearts;
}

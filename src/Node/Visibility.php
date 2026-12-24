<?php

declare(strict_types=1);

namespace Ladybug\Node;

/**
 * @internal
 */
enum Visibility: string
{
    case Public = 'public';
    case Protected = 'protected';
    case Private = 'private';

    public static function of(\ReflectionProperty|\ReflectionMethod $member): self
    {
        return match (true) {
            $member->isPrivate() => self::Private,
            $member->isProtected() => self::Protected,
            default => self::Public,
        };
    }

    public function symbol(): string
    {
        return match ($this) {
            self::Public => '+',
            self::Protected => '#',
            self::Private => '-',
        };
    }

    /**
     * @return 0|1|2
     */
    public function order(): int
    {
        return match ($this) {
            self::Public => 0,
            self::Protected => 1,
            self::Private => 2,
        };
    }
}

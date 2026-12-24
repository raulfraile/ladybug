<?php

declare(strict_types=1);

namespace Ladybug\Tests\Classes;

abstract class ParentClass
{
    public static int $instances = 3;

    protected ?ParentClass $child = null;

    private string $secret = 'parent';
}

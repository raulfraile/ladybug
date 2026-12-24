<?php

declare(strict_types=1);

namespace Ladybug\Tests;

use Ladybug\ClassDocs;
use Ladybug\Tests\Classes\Point;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

final class ClassDocsTest extends TestCase
{
    public function testFind(): void
    {
        self::assertEquals(
            new ClassDocs('php', 'https://www.php.net/manual/en/class.splstack.php'),
            ClassDocs::find(new \ReflectionClass(\SplStack::class)),
        );
        self::assertEquals(
            new ClassDocs('symfony', 'https://github.com/symfony/symfony/blob/HEAD/src/Symfony/Component/Yaml/Yaml.php'),
            ClassDocs::find(new \ReflectionClass(Yaml::class)),
        );
        self::assertNull(ClassDocs::find(new \ReflectionClass(\__PHP_Incomplete_Class::class)));
        self::assertNull(ClassDocs::find(new \ReflectionClass(Point::class)));
        self::assertNull(ClassDocs::find(new \ReflectionClass(new class extends \ArrayObject {})));
    }
}

<?php

declare(strict_types=1);

namespace Ladybug\Tests;

use Ladybug\Toon;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ToonTest extends TestCase
{
    /**
     * Fixtures of the specification that use the default options.
     *
     * @return iterable<string, array{mixed, string}>
     */
    public static function fixtures(): iterable
    {
        foreach (glob(__DIR__.'/fixtures/toon/*.json') ?: [] as $file) {
            $fixture = json_decode((string) file_get_contents($file), flags: JSON_THROW_ON_ERROR);
            assert($fixture instanceof \stdClass);

            foreach ($fixture->tests as $index => $test) {
                $options = (array) ($test->options ?? []);
                if (',' === ($options['delimiter'] ?? ',') && 2 === ($options['indentSize'] ?? 2)) {
                    yield basename($file).' #'.$index.' '.$test->name => [$test->input, $test->expected];
                }
            }
        }
    }

    #[DataProvider('fixtures')]
    public function testSpecification(mixed $input, string $expected): void
    {
        self::assertSame($expected, Toon::encode($input));
    }

    public function testFloats(): void
    {
        $floats = [NAN, INF, -0.0, 1.0, 0.1 + 0.2, -1.5e-7, 1e21, 1e20, 1.5e-6, 123456.789];

        self::assertSame(
            '[10]: null,null,0,1,0.30000000000000004,-1.5e-7,1e+21,100000000000000000000,0.0000015,123456.789',
            Toon::encode($floats),
        );
    }

    public function testArraysThatAreNotLists(): void
    {
        self::assertSame("\"5\": a\n\"6\": b", Toon::encode([5 => 'a', 6 => 'b']));
    }

    public function testInvalidUtf8(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Toon::encode("\xff");
    }

    public function testUnsupportedValue(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Toon::encode([new \ArrayObject()]);
    }
}

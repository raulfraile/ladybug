<?php

declare(strict_types=1);

namespace Ladybug\Tests;

use Ladybug\Dumper;
use Ladybug\Format;
use Ladybug\Inspector\Inspector;
use Ladybug\Location;
use Ladybug\Node\Node;
use Ladybug\Tests\Classes\Point;
use Ladybug\Tests\Classes\PointInspector;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

function custom_helper(Dumper $dumper): string
{
    return $dumper->dump(1);
}

final class DumperTest extends TestCase
{
    private Dumper $dumper;

    protected function setUp(): void
    {
        $this->dumper = new Dumper();
        $this->dumper->setFormat(Format::Text);
    }

    public function testDump(): void
    {
        self::assertSame(sprintf("int 1\n\n%s:%d\n", __FILE__, __LINE__), $this->dumper->dump(1));
        self::assertSame(sprintf("int 1\nint 2\n\n%s:%d\n", __FILE__, __LINE__), $this->dumper->dump(a: 1, b: 2));
    }

    public function testDumpAt(): void
    {
        self::assertSame("int 1\nint 2\n\npage.twig:12\n", $this->dumper->dumpAt(new Location('page.twig', 12), 1, 2));
        self::assertSame("int 1\n", $this->dumper->dumpAt(null, 1));
    }

    public function testBacktrace(): void
    {
        $this->dumper->setOption('backtrace', true);
        $this->dumper->registerHelper('Ladybug\Tests\custom_helper');

        foreach ([fn(): string => custom_helper($this->dumper), fn(): string => $this->dumper->dumpAt(null, 1)] as $dump) {
            [, $backtrace] = explode(">> Backtrace\n", $dump());
            $lines = explode("\n", $backtrace);

            // The helper itself is omitted
            self::assertStringContainsString('{closure', $lines[0]);
            self::assertStringEndsWith(sprintf(' %s:%d', __FILE__, __LINE__ - 5), $lines[0]);
            self::assertStringContainsString(self::class.'->testBacktrace', $lines[1]);
            self::assertStringNotContainsString('custom_helper', $backtrace);
        }

        $this->dumper->setFormat('html');
        self::assertStringContainsString('-&gt;testBacktrace', $this->dumper->dump(1));
        $this->dumper->setFormat('toon');
        self::assertSame('1', $this->dumper->dump(1));
        $this->dumper->setOptions(['format' => 'text']);
        self::assertStringNotContainsString('Backtrace', $this->dumper->dump(1));
    }

    public function testRegisterHelper(): void
    {
        $this->dumper->registerHelper('\Ladybug\Tests\custom_helper');
        self::assertStringEndsWith(sprintf("%s:%d\n", __FILE__, __LINE__), custom_helper($this->dumper));
    }

    public function testHelpers(): void
    {
        ladybug_set_format('text');

        foreach (['ladybug_dump', 'ld'] as $helper) {
            ob_start();
            $helper(1);
            self::assertSame(sprintf("int 1\n\n%s:%d\n", __FILE__, __LINE__ - 1), ob_get_clean());
        }

        ob_start();
        ldc(new Point());
        self::assertSame(sprintf(
            "object(%s) (max nesting level reached)\n\n%s:%d\n",
            Point::class,
            __FILE__,
            __LINE__ - 5,
        ), ob_get_clean());
        self::assertSame(3, getLadybug()->getOption('object_max_nesting_level'));
        self::assertSame(Format::Text, getLadybug()->getFormat());

        ladybug_set_format(null);
    }

    public function testCustomInspectors(): void
    {
        $this->dumper->addInspector(new PointInspector());

        self::assertStringContainsString("  string(4) \"1, 2\"\n  >> Properties\n", $this->dumper->dump(new Point(1, 2)));

        $this->dumper->setFormat('llm');
        self::assertSame(Point::class.'("1, 2")', $this->dumper->dump(new Point(1, 2)));
        // Built-in inspectors still work
        self::assertSame('ArrayObject['.Point::class.'("1, 2")]', $this->dumper->dump(new \ArrayObject([new Point(1, 2)])));

        $this->dumper->setFormat('toon');
        self::assertSame('[2]: "1, 2","3, 4"', $this->dumper->dump([new Point(1, 2), new Point(3, 4)]));

        $this->dumper->setInspectors();
        self::assertSame("x: 1\ny: 2", $this->dumper->dump(new Point(1, 2)));
    }

    public function testCustomInspectorsHavePriority(): void
    {
        $this->dumper->setFormat('toon');
        $this->dumper->addInspector(new class implements Inspector {
            public function inspect(mixed $value, \Closure $analyze): ?Node
            {
                return $value instanceof \DateTimeInterface ? $analyze($value->format('Y')) : null;
            }
        });

        self::assertSame('"2026"', $this->dumper->dump(new \DateTimeImmutable('2026-12-24')));
    }

    public function testErrorsOfCustomInspectors(): void
    {
        $this->dumper->setFormat('llm');
        $this->dumper->addInspector(new class implements Inspector {
            public function inspect(mixed $value, \Closure $analyze): ?Node
            {
                throw new \RuntimeException('Oops');
            }
        });

        self::assertSame('stdClass(inspector failed with RuntimeException: Oops)', $this->dumper->dump(new \stdClass()));
    }

    public function testFormat(): void
    {
        $this->dumper->setFormat('json');
        self::assertSame(Format::Json, $this->dumper->getFormat());
        self::assertJson($this->dumper->dump(1));

        $this->expectExceptionMessageIsOrContains('Unknown format "foo". Available formats: html, console,');
        $this->dumper->setFormat('foo');
    }

    public function testFormatDetection(): void
    {
        self::assertSame(Format::Console, Format::detect('cli'));
        self::assertSame(Format::Text, Format::detect('fpm-fcgi', ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']));
        self::assertSame(Format::Html, Format::detect('fpm-fcgi', []));
    }

    public function testSilenced(): void
    {
        $this->dumper->setOption('silenced', true);

        self::assertSame('', $this->dumper->dump(1));
    }

    public function testNestingOptions(): void
    {
        $this->dumper->setOptions(['array_max_nesting_level' => 1, 'format' => 'llm']);

        self::assertSame('(array with 1 items)', $this->dumper->dump([1]));
    }

    public function testInvalidOptionsAreNotApplied(): void
    {
        $options = $this->dumper->getOptions();

        try {
            $this->dumper->setOptions(['expanded' => true, 'theme' => 'modern']);
            self::fail('Exception expected');
        } catch (\InvalidArgumentException $e) {
            self::assertStringStartsWith('Unknown option "theme".', $e->getMessage());
        }

        self::assertSame($options, $this->dumper->getOptions());
    }

    /**
     * @return iterable<array{string, mixed}>
     */
    public static function invalidValues(): iterable
    {
        yield ['array_max_nesting_level', 0];
        yield ['object_max_nesting_level', '3'];
        yield ['expanded', 1];
        yield ['silenced', null];
        yield ['format', 5];
    }

    #[DataProvider('invalidValues')]
    public function testInvalidValues(string $option, mixed $value): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->dumper->setOption($option, $value);
    }
}

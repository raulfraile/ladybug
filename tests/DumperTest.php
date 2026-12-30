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
use Ladybug\Tests\Classes\Suit;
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

    #[DataProvider('limitedDumps')]
    public function testLimits(string $format, string $expected): void
    {
        $this->dumper->setOption('max_string_length', 3);
        $this->dumper->setOption('max_items', 2);
        $this->dumper->setFormat($format);

        self::assertSame($expected, $this->dumper->dumpAt(null, ['a' => 'ñandú', 'b' => [1, 2], 'c' => 3]));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function limitedDumps(): iterable
    {
        yield 'text' => ['text', <<<'TEXT'
            array(3)
              [a]: string(5) "ñan"... 2 more characters
              [b]: array(2)
                [0]: int 1
                [1]: int 2
              ... 1 more item

            TEXT];
        yield 'llm' => ['llm', '{a:"ñan"(2 more characters),b:[1,2],(1 more item)}'];
        yield 'toon' => ['toon', <<<'TOON'
            items:
              a: ñan... (2 more characters)
              b[2]: 1,2
            omitted: 1
            TOON];
    }

    public function testLimitsInOtherFormats(): void
    {
        $this->dumper->setOption('max_items', 2);
        $this->dumper->setOption('max_string_length', 4);
        $this->dumper->setFormat('html');
        self::assertStringContainsString('array(1500)', $this->dumper->dump(range(1, 1500)));
        self::assertStringContainsString('… 1,498 more items', $this->dumper->dump(range(1, 1500)));
        self::assertStringContainsString('… 1 more character<', $this->dumper->dump('12345'));

        $this->dumper->setFormat('json');
        self::assertStringContainsString('"omitted": 1498', $this->dumper->dump(range(1, 1500)));
        self::assertStringNotContainsString('omitted', $this->dumper->dump([1, 2], '1234'));
        $this->dumper->setFormat('xml');
        self::assertStringContainsString(' omitted="1498"', $this->dumper->dump(range(1, 1500)));
    }

    public function testLimitsInObjects(): void
    {
        $this->dumper->setOption('max_items', 2);
        $this->dumper->setOption('max_string_length', 4);
        $this->dumper->setFormat('llm');

        $heap = new \SplMinHeap();
        foreach ([3, 1, 2] as $value) {
            $heap->insert($value);
        }
        self::assertSame('SplMinHeap[1,2,(1 more item)]', $this->dumper->dump($heap));
        self::assertCount(3, $heap);
        self::assertSame('ArrayObject{a:1,b:2,(1 more item)}', $this->dumper->dump(new \ArrayObject(['a' => 1, 'b' => 2, 'c' => 3])));
        self::assertSame('SplQueue[]', $this->dumper->dump(new \SplQueue()));

        $this->dumper->setFormat('text');
        $this->dumper->setOption('summaries', false);
        self::assertStringContainsString('String: "Logi... (', $this->dumper->dump(new \LogicException()));
    }

    public function testDefaultLimits(): void
    {
        $this->dumper->setFormat('llm');
        $string = str_repeat('a', 10_000);

        self::assertSame('"'.$string.'"', $this->dumper->dump($string));
        self::assertSame('"'.$string.'"(5 more characters)', $this->dumper->dump($string.'aaaaa'));
        self::assertStringEndsWith(',1000]', $this->dumper->dump(range(1, 1000)));
        self::assertStringEndsWith(',1000,(9,000 more items)]', $this->dumper->dump(range(1, 10_000)));

        $this->dumper->setOption('max_string_length', 0);
        $this->dumper->setOption('max_items', 0);
        self::assertSame('"'.$string.'aaaaa"', $this->dumper->dump($string.'aaaaa'));
        self::assertStringEndsWith(',10000]', $this->dumper->dump(range(1, 10_000)));
    }

    /**
     * The end of the password must not be needed to detect it.
     */
    public function testSecretsAreHiddenBeforeCutting(): void
    {
        $this->dumper->setFormat('llm');
        $this->dumper->setOption('max_string_length', 12);

        self::assertSame('"mysql://a:**"(6 more characters)', $this->dumper->dump('mysql://a:password@host'));
    }

    public function testRepeatedObjectsHaveANumber(): void
    {
        $this->dumper->setOption('object_max_nesting_level', 1);
        $point = new Point(1, 2);
        $other = new Point(1, 2);

        self::assertSame(<<<'TEXT'
            array(4)
              [0]: object(Ladybug\Tests\Classes\Point) #1 (max nesting level reached)
              [1]: object(Ladybug\Tests\Classes\Point) (max nesting level reached)
              [2]: object(Ladybug\Tests\Classes\Point) #1 (max nesting level reached)
              [3]: enum(Ladybug\Tests\Classes\Suit::Hearts) = "H"
            enum(Ladybug\Tests\Classes\Suit::Hearts) = "H"

            TEXT, $this->dumper->dumpAt(null, [$point, $other, $point, Suit::Hearts], Suit::Hearts));

        $recursive = new \stdClass();
        $recursive->self = $recursive;
        $this->dumper->setOption('object_max_nesting_level', 3);
        $result = $this->dumper->dumpAt(null, $recursive, new \stdClass());
        self::assertStringStartsWith("object(stdClass) #1\n", $result);
        self::assertStringContainsString("[self]: object(stdClass) #1 (recursion)\n", $result);
        self::assertStringContainsString("\nobject(stdClass)\n", $result);

        $this->dumper->setFormat('html');
        self::assertSame(2, substr_count($this->dumper->dump($point, $point, $other), '<span class="lb-note">#1</span>'));
        self::assertStringNotContainsString('#1<', $this->dumper->dump($point, $other));
        $this->dumper->setFormat('llm');
        self::assertStringNotContainsString('#1', $this->dumper->dump($point, $point));
    }

    public function testSummaries(): void
    {
        $this->dumper->setFormat('text');
        $date = new \DateTimeImmutable('2026-01-02 03:04:05', new \DateTimeZone('UTC'));
        $summary = "  >> Date\n  [date]: string(32) \"2026-01-02T03:04:05.000000+00:00\"\n  [timezone]: string(3) \"UTC\"\n";
        self::assertSame("object(DateTimeImmutable)\n".$summary, $this->dumper->dumpAt(null, $date));

        // Classes that extend them may add something relevant
        $own = new class ('2026-01-02 03:04:05', new \DateTimeZone('UTC')) extends \DateTimeImmutable {
            public string $note = 'mine';
        };
        $dump = $this->dumper->dumpAt(null, $own);
        self::assertStringContainsString($summary, $dump);
        self::assertStringContainsString('"mine"', $dump);
        self::assertStringContainsString('Methods', $dump);

        $this->dumper->setOption('summaries', false);
        $dump = $this->dumper->dumpAt(null, $date);
        self::assertStringContainsString($summary, $dump);
        self::assertStringContainsString('[ATOM]', $dump);
        self::assertStringContainsString('Methods', $dump);
    }

    /**
     * They choose by themselves, with a SummaryNode.
     */
    public function testSummariesDoNotAffectCustomInspectors(): void
    {
        $this->dumper->addInspector(new class implements Inspector {
            public function inspect(mixed $value, \Closure $analyze): ?Node
            {
                return $value instanceof \DateTimeInterface ? $analyze($value->format('Y')) : null;
            }
        });
        $this->dumper->setFormat('text');
        $dump = $this->dumper->dumpAt(null, new \DateTimeImmutable('2026-12-24'));
        self::assertStringContainsString('"2026"', $dump);
        self::assertStringContainsString('Methods', $dump);
    }
}

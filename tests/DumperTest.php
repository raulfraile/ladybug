<?php

declare(strict_types=1);

namespace Ladybug\Tests;

use Ladybug\Dumper;
use Ladybug\Format;
use Ladybug\Location;
use Ladybug\Tests\Classes\Point;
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

    public function testFormat(): void
    {
        $this->dumper->setFormat('json');
        self::assertSame(Format::Json, $this->dumper->getFormat());
        self::assertJson($this->dumper->dump(1));

        $this->expectExceptionMessage('Unknown format "foo". Available formats: html, console,');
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

<?php

declare(strict_types=1);

namespace Ladybug\Tests;

use Ladybug\Analyzer;
use Ladybug\Format;
use Ladybug\Location;
use Ladybug\Renderer\ConsoleRenderer;
use Ladybug\Renderer\HtmlRenderer;
use Ladybug\Tests\Classes\Example;
use Ladybug\Tests\Classes\Point;
use Ladybug\Tests\Classes\Suit;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RendererTest extends TestCase
{
    private const string HOSTILE = '</pre><script>alert("1\'")</script>&amp;';

    public function testText(): void
    {
        $value = [['name' => 'Raul', 'ok' => true], null, Suit::Hearts];

        self::assertSame(<<<'TEXT'
            array(3)
              [0]: array(2)
                [name]: string(4) "Raul"
                [ok]: bool true
              [1]: null
              [2]: enum(Ladybug\Tests\Classes\Suit::Hearts) = "H"
            int 5

            file.php:12

            TEXT, $this->render(Format::Text, [$value, 5], new Location('file.php', 12)));
    }

    /**
     * @see https://github.com/raulfraile/ladybug/issues/48
     */
    public function testEmptyArraysDoNotAddBlankLines(): void
    {
        $value = ['a' => [], 'b' => 1, 'c' => [[]], 'd' => []];
        $expected = <<<'TEXT'
            array(4)
              [a]: array(0)
              [b]: int 1
              [c]: array(1)
                [0]: array(0)
              [d]: array(0)

            TEXT;

        self::assertSame($expected, $this->render(Format::Text, [$value]));
        self::assertSame($expected, new ConsoleRenderer(false)->render([new Analyzer()->analyze($value)]));
    }

    public function testObjectAsText(): void
    {
        $file = new \ReflectionClass(Point::class)->getFileName();

        self::assertSame(<<<TEXT
            object(Ladybug\\Tests\\Classes\\Point)
              >> Properties
              + [x]: int 1
              + [y]: int 2
              >> Class info
              Filename: $file
              Namespace: Ladybug\\Tests\\Classes
              >> Methods
              + __construct(int \$x = 0, int \$y = 0)

            TEXT, $this->render(Format::Text, [new Point(1, 2)]));
    }

    public function testConsoleColors(): void
    {
        $nodes = [new Analyzer()->analyze([1])];

        self::assertStringContainsString("\e[31m1\e[0m", new ConsoleRenderer(true)->render($nodes));
        self::assertSame($this->render(Format::Text, [[1]]), new ConsoleRenderer(false)->render($nodes));
    }

    public function testControlCharactersAreNotSentToTheTerminal(): void
    {
        $text = $this->render(Format::Text, [["\e[2J" => "a\e]0;title\x07\u{9b}31m"]]);

        self::assertDoesNotMatchRegularExpression('/[\x00-\x09\x0B-\x1F\x7F]|\xC2[\x80-\x9F]/', $text);
        self::assertStringContainsString('\x1B[2J', $text);
    }

    public function testHtmlIsEscaped(): void
    {
        $object = new \stdClass();
        $object->{self::HOSTILE} = self::HOSTILE;
        $string = new class (self::HOSTILE) {
            public function __construct(private string $text) {}

            public function __toString(): string
            {
                return $this->text;
            }
        };

        $html = $this->render(Format::Html, [[self::HOSTILE => self::HOSTILE], $object, $string], new Location(self::HOSTILE, 1));

        self::assertStringNotContainsString('<script', $html);
        self::assertStringNotContainsString('alert("', $html);
        self::assertSame(1, substr_count($html, '</style>'));
    }

    public function testHtmlIsWellFormed(): void
    {
        $html = $this->render(Format::Html, $this->values(), new Location('file.php', 12));

        // Differences with XML: <img> has no closing tag and "open" has no value
        $xml = preg_replace(['/(<img [^>]+)>/', '/ open>/'], ['$1/>', ' open="">'], $html);
        self::assertNotFalse(simplexml_load_string((string) $xml));
        self::assertStringContainsString('file.php:12', $html);
    }

    public function testExpandedHtml(): void
    {
        $nodes = [new Analyzer()->analyze([1])];

        self::assertStringNotContainsString('<details open>', new HtmlRenderer()->render($nodes));
        self::assertStringContainsString('<details open>', new HtmlRenderer(true)->render($nodes));
    }

    public function testHtmlIsCompact(): void
    {
        self::assertStringEndsWith(
            '</style><div class="lb-dump"><details><summary>array(1)</summary><div class="lb-body">'
                .'<div class="lb-row"><b>id</b> int <span class="lb-int">1</span></div></div></details></div></div>'."\n",
            $this->render(Format::Html, [['id' => 1]]),
        );
    }

    public function testJson(): void
    {
        self::assertSame([
            ['type' => 'array', 'length' => 1, 'items' => [['key' => 'a', 'type' => 'float', 'value' => 1.0]]],
            ['type' => 'null', 'value' => null],
            ['type' => 'float', 'value' => 'nan'],
        ], json_decode($this->render(Format::Json, [['a' => 1.0], null, NAN]), true));
    }

    public function testXml(): void
    {
        $value = "a\r\n\t<b> ñ ";
        $xml = new \SimpleXMLElement($this->render(Format::Xml, [1, ['k' => $value], new Point(1, 2)]));

        self::assertCount(3, $xml->entry);
        self::assertSame('int', (string) $xml->entry[0]['type']);
        self::assertSame('1', (string) $xml->entry[0]->value);
        self::assertSame('k', (string) $xml->entry[1]->items->item['key']);
        self::assertSame($value, (string) $xml->entry[1]->items->item->value);
        self::assertSame('y', (string) $xml->entry[2]->properties->property[1]['name']);
    }

    public function testToon(): void
    {
        self::assertSame("[2]{x,y}:\n  1,2\n  3,4", $this->render(Format::Toon, [[new Point(1, 2), new Point(3, 4)]]));
        self::assertSame("[2]:\n  - x: 1\n    y: 2\n  - H", $this->render(Format::Toon, [new Point(1, 2), Suit::Hearts]));
        self::assertSame('users: []', $this->render(Format::Toon, [['users' => []]]));
        self::assertSame('[2]: 1,2', $this->render(Format::Toon, [new \ArrayObject([1, 2])]));
    }

    public function testLlm(): void
    {
        self::assertSame(
            'Ladybug\Tests\Classes\Point{+x:1,+y:2}'."\n".'{a:[1,1.0,"b\n"],"some key":Ladybug\Tests\Classes\Suit::Hearts="H"}',
            $this->render(Format::Llm, [new Point(1, 2), ['a' => [1, 1.0, "b\n"], 'some key' => Suit::Hearts]]),
        );
        self::assertSame('ArrayObject[1,2]', $this->render(Format::Llm, [new \ArrayObject([1, 2])]));
        self::assertSame('stdClass{}', $this->render(Format::Llm, [new \stdClass()]));
    }

    /**
     * @return iterable<string, array{Format}>
     */
    public static function formats(): iterable
    {
        foreach (Format::cases() as $format) {
            yield $format->value => [$format];
        }
    }

    #[DataProvider('formats')]
    public function testAllValuesInAllFormats(Format $format): void
    {
        $result = $this->render($format, $this->values());

        self::assertNotSame('', $result);
        self::assertTrue(mb_check_encoding($result, 'UTF-8'));
    }

    public function testNoValues(): void
    {
        foreach (['console' => '', 'text' => '', 'json' => '[]', 'toon' => '[]', 'llm' => ''] as $format => $expected) {
            self::assertSame($expected, $this->render(Format::from($format), []));
        }
    }

    /**
     * @return list<mixed>
     */
    private function values(): array
    {
        $values = [
            null, false, 1, 1.5, NAN, INF, 'text', "\xff\x00\x1b", ' - no: "x"', "a\nb", 'ñ', [], [[]], ["\xff" => 1, '' => 2],
            new Example(), new \stdClass(), Suit::Spades, \RoundingMode::HalfEven, new \SplQueue(), new \ArrayObject(['a' => [1]]),
            new \DateTimeImmutable(), new \DateTimeZone('UTC'), static fn(int $x) => $x, new \Exception('error'),
            fopen(__FILE__, 'r'), fopen('php://memory', 'r'), new \DOMDocument(), new \ReflectionClass(self::class),
            new \RuntimeException('error', 5, new \LogicException('previous')), new \DateInterval('P1D'), new \SplFileInfo(__FILE__),
            new \DOMElement('a', 'text'), \WeakReference::create($this), new \WeakMap(),
        ];
        if (extension_loaded('gd')) {
            $values[] = imagecreatetruecolor(2, 2);
        }

        return $values;
    }

    /**
     * @param list<mixed> $values
     */
    private function render(Format $format, array $values, ?Location $location = null): string
    {
        return $format->renderer()->render(array_map(new Analyzer()->analyze(...), $values), $location);
    }
}

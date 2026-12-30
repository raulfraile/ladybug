<?php

declare(strict_types=1);

namespace Ladybug\Tests;

use Ladybug\Analyzer;
use Ladybug\Dumper;
use Ladybug\Format;
use Ladybug\Inspector\Inspector;
use Ladybug\Node\CodeNode;
use Ladybug\Node\CollectionNode;
use Ladybug\Node\ImageNode;
use Ladybug\Node\Item;
use Ladybug\Node\Node;
use Ladybug\Node\ObjectNode;
use Ladybug\Node\ResourceNode;
use Ladybug\Node\ScalarNode;
use Ladybug\Node\SummaryNode;
use Ladybug\Tests\Classes\Point;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

final class InspectorTest extends TestCase
{
    /**
     * @return iterable<string, array{\Countable&\Traversable<mixed>, string, list<mixed>}>
     */
    public static function structures(): iterable
    {
        $numbers = [10, 15, 1];

        $fill = static function (object $structure, string $method) use ($numbers): object {
            foreach ($numbers as $number) {
                $structure->$method($number);
            }

            return $structure;
        };

        yield 'max heap' => [$fill(new \SplMaxHeap(), 'insert'), 'Heap', [15, 10, 1]];
        yield 'min heap' => [$fill(new \SplMinHeap(), 'insert'), 'Heap', [1, 10, 15]];
        yield 'queue' => [$fill(new \SplQueue(), 'enqueue'), 'Queue', [10, 15, 1]];
        yield 'stack' => [$fill(new \SplStack(), 'push'), 'Stack', [1, 15, 10]];
        yield 'fixed array' => [\SplFixedArray::fromArray($numbers), 'Array', $numbers];
        yield 'array object' => [new \ArrayObject($numbers), 'Array', $numbers];

        $priorities = new \SplPriorityQueue();
        $priorities->insert('low', 1);
        $priorities->insert('high', 2);
        yield 'priority queue' => [$priorities, 'Priority queue', ['high', 'low']];
    }

    /**
     * @param \Countable&\Traversable<mixed> $structure
     * @param list<mixed>                    $expected
     */
    #[DataProvider('structures')]
    public function testStructuresAreNotModified(\Countable&\Traversable $structure, string $title, array $expected): void
    {
        $count = count($structure);
        $details = $this->details($structure);

        self::assertInstanceOf(CollectionNode::class, $details);
        self::assertSame($title, $details->title);
        self::assertSame($expected, $this->values($details));
        self::assertSame($count, count($structure));
    }

    public function testDates(): void
    {
        $details = $this->details(new \DateTime('2026-01-02 03:04:05', new \DateTimeZone('Europe/Madrid')));

        self::assertInstanceOf(CollectionNode::class, $details);
        self::assertSame(['2026-01-02T03:04:05.000000+01:00', 'Europe/Madrid'], $this->values($details));

        $details = $this->details(new \DateTimeZone('Europe/Madrid'));
        self::assertInstanceOf(CollectionNode::class, $details);
        self::assertSame(['Europe/Madrid'], $this->values($details));
    }

    public function testClosure(): void
    {
        $used = 5;
        $details = $this->details(static fn(int $a = 1): int => $a + $used);

        self::assertInstanceOf(CollectionNode::class, $details);
        self::assertSame(['function(int $a = 1): int', __FILE__.':'.(__LINE__ - 3), 5], $this->values($details));
    }

    #[RequiresPhpExtension('dom')]
    public function testDomDocument(): void
    {
        $document = new \DOMDocument();
        $document->loadXML('<a><b>1</b></a>');
        $details = $this->details($document);

        self::assertInstanceOf(CodeNode::class, $details);
        self::assertStringContainsString("<a>\n  <b>1</b>\n</a>", $details->content);
        self::assertFalse($document->formatOutput);

        $details = $this->details(\Dom\XMLDocument::createFromString('<a><b>1</b></a>'));
        self::assertInstanceOf(CodeNode::class, $details);
        self::assertStringContainsString('<a><b>1</b></a>', $details->content);

        $details = $this->details(\Dom\HTMLDocument::createFromString('<!DOCTYPE html><p>1</p>'));
        self::assertInstanceOf(CodeNode::class, $details);
        self::assertStringContainsString('<p>1</p>', $details->content);
    }

    #[RequiresPhpExtension('gd')]
    public function testImage(): void
    {
        $image = imagecreatetruecolor(20, 10);
        self::assertNotFalse($image);
        $details = $this->details($image);

        self::assertInstanceOf(ImageNode::class, $details);
        self::assertSame([20, 10], [$details->width, $details->height]);
        self::assertStringStartsWith("\x89PNG", $details->png);
    }

    public function testFile(): void
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'ladybug');
        file_put_contents($path, str_repeat('a', 1536));
        chmod($path, 0o640);
        $file = fopen($path, 'r');
        self::assertIsResource($file);
        fseek($file, 5);

        $node = new Analyzer()->analyze($file);
        $position = ftell($file);
        fclose($file);
        unlink($path);

        self::assertSame(5, $position);
        self::assertInstanceOf(ResourceNode::class, $node);
        self::assertInstanceOf(CollectionNode::class, $node->details);
        $values = $this->values($node->details);
        self::assertContains(realpath(sys_get_temp_dir()).'/'.basename($path), $values);
        self::assertContains('rw-r-----', $values);
        self::assertContains('1.5 KB', $values);
    }

    public function testOtherStreams(): void
    {
        $node = new Analyzer()->analyze(fopen('php://memory', 'r'));

        self::assertInstanceOf(ResourceNode::class, $node);
        self::assertInstanceOf(CollectionNode::class, $node->details);
        self::assertSame('Stream', $node->details->title);
    }

    private function details(object $value): ?Node
    {
        $node = new Analyzer()->analyze($value);
        self::assertInstanceOf(ObjectNode::class, $node);

        return $node->details;
    }

    /**
     * @return list<mixed>
     */
    private function values(CollectionNode $collection): array
    {
        $values = [];
        foreach ($collection->items as $item) {
            self::assertInstanceOf(ScalarNode::class, $item->value);
            $values[] = $item->value->value;
        }

        return $values;
    }

    public function testSummaryReplacesTheContents(): void
    {
        $inspector = new class implements Inspector {
            public function inspect(mixed $value, \Closure $analyze): ?Node
            {
                return $value instanceof Point
                    ? new SummaryNode(new CollectionNode('Point', [new Item('x', $analyze($value->x)), new Item('token', $analyze('s3cret'))]))
                    : null;
            }
        };
        $dumper = new Dumper();
        $dumper->addInspector($inspector);

        foreach (Format::cases() as $format) {
            $dumper->setFormat($format);
            $dump = $dumper->dumpAt(null, new Point(15, 98765));
            self::assertStringContainsString('15', $dump, $format->value);
            self::assertStringNotContainsString('98765', $dump, $format->value);
            self::assertStringNotContainsString('s3cret', $dump, $format->value);
        }

        $dumper->setFormat('text');
        self::assertSame("object(Ladybug\Tests\Classes\Point)\n  >> Point\n  [x]: int 15\n  [token]: hidden\n", $dumper->dumpAt(null, new Point(15, 98765)));
    }
}

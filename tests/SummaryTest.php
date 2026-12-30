<?php

declare(strict_types=1);

namespace Ladybug\Tests;

use Ladybug\Dumper;
use Ladybug\Tests\Classes\Example;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

/**
 * What is shown of the classes included in PHP.
 */
final class SummaryTest extends TestCase
{
    /**
     * @return iterable<string, array{object, string}>
     */
    public static function summaries(): iterable
    {
        yield 'interval' => [new \DateInterval('P1Y2DT1H30S'), 'DateInterval{interval:"1 year 2 days 1 hour 30 seconds"}'];
        yield 'empty interval' => [new \DateInterval('PT0S'), 'DateInterval{interval:"0 seconds"}'];
        yield 'negative interval' => [
            new \DateTime('2026-03-05 12:00:00.5')->diff(new \DateTime('2026-01-01 12:00:00')),
            'DateInterval{interval:"- 2 months 4 days 0.5 seconds","total days":63}',
        ];
        yield 'relative interval' => [\DateInterval::createFromDateString('last day of next month'), 'DateInterval{interval:"last day of next month"}'];

        $utc = new \DateTimeZone('UTC');
        yield 'period' => [
            new \DatePeriod(new \DateTime('2026-01-01', $utc), new \DateInterval('P1D'), new \DateTime('2026-01-05', $utc)),
            'DatePeriod{start:"2026-01-01T00:00:00.000000+00:00",end:"2026-01-05T00:00:00.000000+00:00",interval:"1 day","includes start":true,"includes end":false}',
        ];
        yield 'period with recurrences' => [
            new \DatePeriod(new \DateTime('2026-01-01', $utc), new \DateInterval('P1D'), 3),
            'DatePeriod{start:"2026-01-01T00:00:00.000000+00:00",recurrences:3,interval:"1 day","includes start":true,"includes end":false}',
        ];

        yield 'missing file' => [new \SplFileInfo('/does/not/exist'), 'SplFileInfo{path:"/does/not/exist"}'];
        yield 'file of another protocol' => [new \SplFileInfo('ftp://localhost:1/a'), 'SplFileInfo{path:"ftp://localhost:1/a"}'];
        yield 'temporary file' => [new \SplTempFileObject(), 'SplTempFileObject{path:"php://temp","line (from 0)":0}'];

        yield 'weak map' => [new \WeakMap(), 'WeakMap[]'];
        yield 'destroyed object' => [\WeakReference::create(new \stdClass()), 'WeakReference{object:null}'];

        yield 'method' => [
            new \ReflectionMethod(\ArrayAccess::class, 'offsetGet'),
            'ReflectionMethod{method:"ArrayAccess::offsetGet(mixed $offset): mixed"}',
        ];
        yield 'function' => [new \ReflectionFunction('strlen'), 'ReflectionFunction{function:"strlen(string $string): int"}'];
        yield 'parameter' => [
            new \ReflectionParameter('strlen', 0),
            'ReflectionParameter{parameter:"$string",type:"string",position:0,function:"strlen()"}',
        ];
        yield 'property' => [new \ReflectionProperty(\Exception::class, 'message'), 'ReflectionProperty{property:"Exception::$message"}'];
        yield 'constant' => [new \ReflectionClassConstant(\DateTime::class, 'ATOM'), 'ReflectionClassConstant{constant:"DateTimeInterface::ATOM"}'];
    }

    #[DataProvider('summaries')]
    public function testSummary(object $value, string $expected): void
    {
        self::assertSame($expected, $this->dump($value));
    }

    public function testException(): void
    {
        $line = __LINE__ + 1;
        $create = static fn(string $argument): \Throwable => new \RuntimeException('boom', 5, new \LogicException('first', 0, new \TypeError('origin')));
        $dump = $this->dump($create('argument'));
        $location = '"'.__FILE__.':'.$line.'"';

        self::assertStringStartsWith('RuntimeException{message:"boom",code:5,location:'.$location.',trace:["'.__FILE__.':'.($line + 1).' Ladybug\\\\Tests\\\\SummaryTest', $dump);
        self::assertStringContainsString('previous:[{class:LogicException,message:first,location:'.$location, str_replace(['"LogicException"', '"first"'], ['LogicException', 'first'], $dump));
        self::assertStringContainsString('{class:"TypeError",message:"origin",location:'.$location, $dump);
        self::assertStringNotContainsString('argument', $dump);

        // At the maximum level of objects, the previous ones are still visible
        self::assertStringContainsString('origin', $this->dump([$create('argument')]));
    }

    public function testLimits(): void
    {
        $exception = null;
        for ($i = 0; $i < 5; $i++) {
            $exception = new \Exception('number '.$i, 0, $exception);
        }
        $map = new \WeakMap();
        $objects = [new \stdClass(), new \stdClass(), new \stdClass()];
        foreach ($objects as $object) {
            $map[$object] = 1;
        }

        $dumper = $this->dumper();
        $dumper->setOption('max_items', 2);
        $dump = $dumper->dumpAt(null, $exception);
        self::assertStringContainsString('number 2', $dump);
        self::assertStringNotContainsString('number 1', $dump);
        self::assertStringContainsString('(2 more items)', $dump);
        self::assertStringContainsString('(1 more item)', $dumper->dumpAt(null, $map));
    }

    public function testFiles(): void
    {
        $file = new \SplFileObject(__FILE__);
        $file->seek(3);
        $position = $file->ftell();
        $dump = $this->dump($file);

        self::assertStringContainsString('path:"'.__FILE__.'"', $dump);
        self::assertMatchesRegularExpression('/type:"[^"]+",permissions:"[rwx-]{9}",size:"[\d.]+ KB",modified:"\d{4}-/', $dump);
        self::assertStringContainsString('"line (from 0)":3', $dump);
        self::assertSame([3, $position], [$file->key(), $file->ftell()]);

        self::assertStringContainsString('type:"dir"', $this->dump(new \SplFileInfo(__DIR__)));

        // Its properties would be lost in this format
        $own = new class (__FILE__) extends \SplFileInfo {
            public string $original = 'photo.jpg';
        };
        self::assertStringContainsString('photo.jpg', $this->dump($own));
    }

    public function testGenerator(): void
    {
        /** @var \ArrayObject<int, int> $runs */
        $runs = new \ArrayObject();
        $generator = (static function () use ($runs): \Generator {
            $runs[] = 1;
            yield 1;
            yield 2;
        })();
        self::assertStringContainsString('function:"function()","current line":"'.__FILE__.':', $this->dump($generator));
        self::assertCount(0, $runs);
        self::assertSame(1, $generator->current());
        self::assertCount(1, $runs);
        $line = __LINE__ - 7;
        self::assertStringContainsString(':'.$line.'"', $this->dump($generator));
        self::assertSame(1, $generator->current());

        $generator->next();
        $generator->next();
        self::assertSame('Generator{state:"finished"}', $this->dump($generator));
    }

    /**
     * @return \Generator<int>
     */
    private function numbers(): \Generator
    {
        yield 1;
    }

    public function testGeneratorOfMethod(): void
    {
        self::assertStringContainsString('SummaryTest::numbers()', $this->dump($this->numbers()));
    }

    public function testWeakReferences(): void
    {
        $object = (object) ['name' => 'Ana'];
        $map = new \WeakMap();
        $map[$object] = 'value';

        self::assertSame('WeakReference{object:stdClass{+name:"Ana"}}', $this->dump(\WeakReference::create($object)));
        self::assertSame('WeakMap[{object:stdClass{+name:"Ana"},value:"value"}]', $this->dump($map));
        unset($object);
        self::assertCount(0, $map);
    }

    #[RequiresPhpExtension('dom')]
    #[RequiresPhpExtension('simplexml')]
    public function testXml(): void
    {
        $document = new \DOMDocument();
        $document->loadXML('<a><b id="1">x</b><b>y</b></a>');
        $root = $document->documentElement;
        self::assertNotNull($root);

        self::assertSame('DOMElement{XML:"<a><b id=\"1\">x</b><b>y</b></a>"}', $this->dump($root));
        self::assertSame('DOMNodeList[{XML:"<b id=\"1\">x</b>"},{XML:"<b>y</b>"}]', str_replace(['XML("', '")'], ['{XML:"', '"}'], $this->dump($root->childNodes)));
        self::assertSame('DOMElement{XML:"<new>1</new>"}', $this->dump(new \DOMElement('new', '1')));

        $html = new \DOMDocument();
        $html->loadHTML('<p>a<br>b</p>');
        self::assertSame('DOMElement{HTML:"<p>a<br>b</p>"}', $this->dump($html->getElementsByTagName('p')->item(0)));
        $modern = \Dom\HTMLDocument::createFromString('<!DOCTYPE html><p>a<br>b</p>');
        self::assertSame('Dom\HTMLElement{HTML:"<p>a<br>b</p>"}', $this->dump($modern->querySelector('p')));

        $xml = new \SimpleXMLElement('<a k="v"><b>1</b><b>2</b></a>');
        self::assertStringContainsString('<a k=\"v\"><b>1</b><b>2</b></a>', $this->dump($xml));
        $dump = $this->dump($xml->b);
        self::assertStringContainsString('<b>1</b>', $dump);
        self::assertStringContainsString('<b>2</b>', $dump);
        self::assertSame('SimpleXMLElement[]', $this->dump($xml->missing));
        self::assertStringContainsString('k=\"v\"', $this->dump($xml['k']));

        // Dumping does not move the pointer
        $xml->rewind();
        $xml->next();
        $this->dump($xml);
        self::assertSame('2', (string) $xml->current());
    }

    #[RequiresPhpExtension('pdo_sqlite')]
    public function testDatabase(): void
    {
        $connection = new \PDO('sqlite::memory:');
        self::assertMatchesRegularExpression('/^PDO\{driver:"sqlite","server version":"[\d.]+",errors:"exceptions"\}$/', $this->dump($connection));

        $statement = $connection->prepare('SELECT 1 AS number');
        self::assertSame('PDOStatement{sql:"SELECT 1 AS number"}', $this->dump($statement));
        $statement->execute();
        $this->dump($statement);
        self::assertSame(['number' => 1], $statement->fetch(\PDO::FETCH_ASSOC));
    }

    public function testReflectionOfClasses(): void
    {
        $file = str_replace('\\', '\\\\', (string) new \ReflectionClass(Example::class)->getFileName());
        self::assertStringStartsWith('ReflectionClass{class:"Ladybug\\\\Tests\\\\Classes\\\\Example",location:"'.$file.':', $this->dump(new \ReflectionClass(Example::class)));
        self::assertSame('ReflectionClass{class:"stdClass@anonymous"}', preg_replace('/,location:.*(?=\})/', '', $this->dump(new \ReflectionClass(new class extends \stdClass {}))));
    }

    /**
     * Objects whose constructor was not called: the full dump is shown.
     */
    public function testUninitializedObjects(): void
    {
        foreach ([\DateInterval::class, \DatePeriod::class, \SplFileObject::class, \PDO::class, \DOMNodeList::class, \SimpleXMLElement::class, \ReflectionMethod::class] as $class) {
            $reflection = new \ReflectionClass($class);
            if (!$reflection->isInstantiable()) {
                continue;
            }
            try {
                $object = $reflection->newInstanceWithoutConstructor();
            } catch (\ReflectionException) {
                continue;
            }
            self::assertStringStartsWith($class, $this->dump($object));
        }
    }

    private function dump(mixed $value): string
    {
        return $this->dumper()->dumpAt(null, $value);
    }

    private function dumper(): Dumper
    {
        $dumper = new Dumper();
        $dumper->setFormat('llm');

        return $dumper;
    }
}

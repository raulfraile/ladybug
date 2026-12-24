<?php

declare(strict_types=1);

namespace Ladybug\Tests;

use Ladybug\Analyzer;
use Ladybug\Location;
use Ladybug\Node\ArrayNode;
use Ladybug\Node\EnumNode;
use Ladybug\Node\Method;
use Ladybug\Node\NoteNode;
use Ladybug\Node\ObjectNode;
use Ladybug\Node\ObjectState;
use Ladybug\Node\Property;
use Ladybug\Node\ResourceNode;
use Ladybug\Node\ScalarNode;
use Ladybug\Node\Visibility;
use Ladybug\Tests\Classes\Example;
use Ladybug\Tests\Classes\ParentClass;
use Ladybug\Tests\Classes\Point;
use Ladybug\Tests\Classes\SomeTrait;
use Ladybug\Tests\Classes\Suit;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AnalyzerTest extends TestCase
{
    /**
     * @return iterable<string, array{mixed, string, string}>
     */
    public static function scalars(): iterable
    {
        yield 'null' => [null, 'null', 'null'];
        yield 'true' => [true, 'bool', 'true'];
        yield 'false' => [false, 'bool', 'false'];
        yield 'int' => [-15, 'int', '-15'];
        yield 'float' => [15.5, 'float', '15.5'];
        yield 'float without decimals' => [1.0, 'float', '1.0'];
        yield 'nan' => [NAN, 'float', 'nan'];
        yield 'infinite' => [-INF, 'float', '-inf'];
        yield 'string' => ['Hello', 'string', 'Hello'];
    }

    #[DataProvider('scalars')]
    public function testScalars(mixed $value, string $type, string $text): void
    {
        $node = new Analyzer()->analyze($value);

        self::assertInstanceOf(ScalarNode::class, $node);
        self::assertSame($type, $node->type);
        self::assertSame($text, $node->text());
    }

    public function testStringEncoding(): void
    {
        foreach ([['abc', 3, 'ASCII'], ['ñandú', 5, 'UTF-8'], ["\xff\xfe", 2, 'binary'], ['', 0, 'ASCII']] as [$value, $length, $encoding]) {
            $node = new Analyzer()->analyze($value);
            self::assertInstanceOf(ScalarNode::class, $node);
            self::assertSame($length, $node->length);
            self::assertSame($encoding, $node->encoding);
        }
    }

    public function testMathConstants(): void
    {
        foreach ([[M_PI, 'pi'], [3.1416, 'pi'], [M_E, 'e'], [M_EULER, 'euler_mascheroni'], [3.14, null], [3.0, null], [3.1417, null]] as [$value, $constant]) {
            $node = new Analyzer()->analyze($value);
            self::assertInstanceOf(ScalarNode::class, $node);
            self::assertSame($constant, $node->constant);
        }
    }

    public function testArray(): void
    {
        $node = new Analyzer()->analyze(['a' => 1, 5 => [true]]);

        self::assertInstanceOf(ArrayNode::class, $node);
        self::assertSame(2, $node->length);
        self::assertFalse($node->list);
        self::assertSame(['a', 5], array_column($node->items, 'key'));
        self::assertInstanceOf(ArrayNode::class, $node->items[1]->value);
        self::assertTrue($node->items[1]->value->list);
    }

    public function testArrayNestingLevel(): void
    {
        $node = new Analyzer(arrayMaxLevel: 2)->analyze([[1], []]);

        self::assertInstanceOf(ArrayNode::class, $node);
        self::assertFalse($node->truncated);
        self::assertEquals(new ArrayNode(1, [], true, true), $node->items[0]->value);
        self::assertEquals(new ArrayNode(0, [], true, false), $node->items[1]->value);
    }

    public function testRecursiveArray(): void
    {
        $array = [];
        $array['self'] = &$array;

        self::assertInstanceOf(ArrayNode::class, new Analyzer()->analyze($array));
    }

    public function testClassInfo(): void
    {
        $node = $this->object(new Example());

        self::assertSame(Example::class, $node->class);
        self::assertNotNull($node->info);
        self::assertSame(new \ReflectionClass(Example::class)->getFileName(), $node->info->location?->file);
        self::assertSame('Ladybug\Tests\Classes', $node->info->namespace);
        self::assertSame(ParentClass::class, $node->info->parent);
        self::assertSame([\Countable::class], $node->info->interfaces);
        self::assertSame([SomeTrait::class], $node->info->traits);
        self::assertTrue($node->info->final);
        self::assertSame(['ANSWER'], array_keys($node->constants));
    }

    public function testProperties(): void
    {
        $node = $this->object(new Example());

        self::assertEquals(new ScalarNode('int', 1), $this->property($node, 'readonly')->value);
        self::assertEquals(new NoteNode('uninitialized'), $this->property($node, 'uninitialized')->value);
        self::assertEquals(new EnumNode(Suit::class, 'Hearts', 'H', new Location((string) new \ReflectionClass(Suit::class)->getFileName(), 7)), $this->property($node, 'suit')->value);
        self::assertSame(Visibility::Private, $this->property($node, 'fromTrait')->visibility);

        $instances = $this->property($node, 'instances');
        self::assertTrue($instances->static);
        self::assertSame(ParentClass::class, $instances->owner);
    }

    public function testPrivatePropertiesOfParents(): void
    {
        $values = [];
        foreach ($this->object(new Example())->properties as $property) {
            if ('secret' === $property->name) {
                self::assertInstanceOf(ScalarNode::class, $property->value);
                $values[$property->owner] = $property->value->value;
            }
        }

        self::assertSame([Example::class => 'own', ParentClass::class => 'parent'], $values);
    }

    public function testDynamicProperties(): void
    {
        $object = new \stdClass();
        $object->{'some name'} = 1;
        $object->{'5'} = 2;

        self::assertSame(['5', 'some name'], array_column($this->object($object)->properties, 'name'));
    }

    public function testCodeOfTheObjectIsNotExecuted(): void
    {
        Example::$calls = [];
        $object = new Example();
        unset($object->suit);
        $node = $this->object($object);

        self::assertSame([], Example::$calls);
        self::assertEquals(new NoteNode('virtual'), $this->property($node, 'virtual')->value);
        self::assertEquals(new NoteNode('uninitialized'), $this->property($node, 'suit')->value);
        self::assertEquals(new Analyzer()->analyze('raw'), $this->property($node, 'hooked')->value);
    }

    public function testLazyObjectsAreNotInitialized(): void
    {
        $class = new \ReflectionClass(Point::class);
        $ghost = $class->newLazyGhost(static fn(Point $point) => $point->__construct(1, 2));
        $proxy = $class->newLazyProxy(static fn(): Point => new Point(1, 2));

        self::assertSame(ObjectState::Lazy, $this->object($ghost)->state);
        self::assertSame(ObjectState::Lazy, $this->object($proxy)->state);
        self::assertTrue($class->isUninitializedLazyObject($ghost));
        self::assertTrue($class->isUninitializedLazyObject($proxy));

        self::assertSame(1, $ghost->x);
        self::assertSame(ObjectState::Expanded, $this->object($ghost)->state);
    }

    public function testRecursion(): void
    {
        $child = $this->property($this->object(new Example()), 'child')->value;

        self::assertInstanceOf(ObjectNode::class, $child);
        self::assertSame(ObjectState::Recursion, $child->state);
    }

    public function testRepeatedObjectsAreNotRecursion(): void
    {
        $point = new Point();
        $node = new Analyzer()->analyze([$point, $point]);

        self::assertInstanceOf(ArrayNode::class, $node);
        foreach ($node->items as $item) {
            self::assertInstanceOf(ObjectNode::class, $item->value);
            self::assertSame(ObjectState::Expanded, $item->value->state);
        }
    }

    public function testObjectNestingLevel(): void
    {
        $node = $this->object(new Point(), new Analyzer(objectMaxLevel: 1));

        self::assertSame(ObjectState::MaxLevel, $node->state);
        self::assertSame([], $node->properties);
    }

    public function testMethods(): void
    {
        $node = $this->object(new Example());

        $method = array_find($node->methods, static fn(Method $method): bool => 'doSomething' === $method->name);
        self::assertNotNull($method);
        self::assertSame(Visibility::Protected, $method->visibility);
        self::assertTrue($method->static);
        self::assertSame('Does several things.', $method->description);
        self::assertSame(
            'doSomething(string|int $id, Countable&Traversable $list, ?Ladybug\Tests\Classes\Undefined $undefined = null, '
            .'object $new = new \ArrayObject(), string &...$rest): ?static',
            $method->signature,
        );
    }

    public function testToString(): void
    {
        $throws = new class {
            public function __toString(): string
            {
                throw new \RuntimeException();
            }
        };
        $works = new class {
            public function __toString(): string
            {
                return 'hello';
            }
        };

        self::assertSame('(__toString() threw RuntimeException)', $this->object($throws)->string);
        self::assertSame('hello', $this->object($works)->string);
    }

    public function testAnonymousClass(): void
    {
        self::assertSame('class@anonymous', $this->object(new class {})->class);
    }

    public function testEnumWithoutValue(): void
    {
        self::assertEquals(new EnumNode(\RoundingMode::class, 'HalfEven', null), new Analyzer()->analyze(\RoundingMode::HalfEven));
    }

    public function testUnsupportedStates(): void
    {
        // Constructor not called
        $date = new \ReflectionClass(\DateTimeImmutable::class)->newInstanceWithoutConstructor();

        self::assertNull($this->object($date)->details);
    }

    public function testErrorHandlerIsRestored(): void
    {
        $handler = static fn(): bool => true;
        set_error_handler($handler);
        new Analyzer()->analyze(new Example());
        $current = set_error_handler(null);
        restore_error_handler();
        restore_error_handler();

        self::assertSame($handler, $current);
    }

    public function testClosedResource(): void
    {
        $file = fopen(__FILE__, 'r');
        self::assertIsResource($file);
        fclose($file);
        $node = new Analyzer()->analyze($file);

        self::assertInstanceOf(ResourceNode::class, $node);
        self::assertSame('closed', $node->resourceType);
    }

    private function object(object $value, Analyzer $analyzer = new Analyzer()): ObjectNode
    {
        $node = $analyzer->analyze($value);
        self::assertInstanceOf(ObjectNode::class, $node);

        return $node;
    }

    private function property(ObjectNode $node, string $name): Property
    {
        $property = array_find($node->properties, static fn(Property $property): bool => $name === $property->name);
        self::assertNotNull($property);

        return $property;
    }
}

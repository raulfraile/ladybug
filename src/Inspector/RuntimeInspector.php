<?php

declare(strict_types=1);

namespace Ladybug\Inspector;

use Ladybug\Node\CollectionNode;
use Ladybug\Node\Item;
use Ladybug\Node\Node;

/**
 * Position of generators, which are not advanced, and contents of weak references.
 *
 * @internal
 */
final class RuntimeInspector implements Inspector
{
    /**
     * @param int $maxItems 0 for no limit
     */
    public function __construct(private readonly int $maxItems = 0) {}

    #[\Override]
    public function inspect(mixed $value, \Closure $analyze): ?Node
    {
        return match (true) {
            $value instanceof \Generator => $this->generator($value, $analyze),
            $value instanceof \WeakReference => new CollectionNode('Weak reference', [new Item('object', $analyze($value->get()))]),
            $value instanceof \WeakMap => $this->weakMap($value, $analyze),
            default => null,
        };
    }

    /**
     * @param \Generator<mixed, mixed, mixed, mixed> $generator
     * @param \Closure(mixed): Node                 $analyze
     */
    private function generator(\Generator $generator, \Closure $analyze): Node
    {
        try {
            $reflection = new \ReflectionGenerator($generator);
            $line = $reflection->getExecutingFile().':'.$reflection->getExecutingLine();
        } catch (\ReflectionException) {
            return new CollectionNode('Generator', [new Item('state', $analyze('finished'))]);
        }

        $function = $reflection->getFunction();
        $class = $function instanceof \ReflectionMethod ? explode("\0", $function->class)[0].'::' : '';

        return new CollectionNode('Generator', [
            new Item('function', $analyze($class.($function->isClosure() ? 'function' : $function->getName()).'()')),
            new Item('current line', $analyze($line)),
        ]);
    }

    /**
     * @param \WeakMap<object, mixed> $map
     * @param \Closure(mixed): Node   $analyze
     */
    private function weakMap(\WeakMap $map, \Closure $analyze): Node
    {
        $items = [];
        foreach ($map as $object => $value) {
            $items[] = new Item(null, new CollectionNode('Item', [
                new Item('object', $analyze($object)),
                new Item('value', $analyze($value)),
            ]));
            if (count($items) === $this->maxItems) {
                break;
            }
        }

        return new CollectionNode('Weak map', $items, count($map) - count($items));
    }
}

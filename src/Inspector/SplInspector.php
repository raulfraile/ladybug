<?php

declare(strict_types=1);

namespace Ladybug\Inspector;

use Ladybug\Node\CollectionNode;
use Ladybug\Node\Item;
use Ladybug\Node\Node;

/**
 * Elements of SPL data structures.
 *
 * Only exact classes are supported, as iterating over a subclass could run its code.
 *
 * @internal
 */
final class SplInspector implements Inspector
{
    private const array TITLES = [
        \SplMaxHeap::class => 'Heap',
        \SplMinHeap::class => 'Heap',
        \SplPriorityQueue::class => 'Priority queue',
        \SplQueue::class => 'Queue',
        \SplStack::class => 'Stack',
        \SplDoublyLinkedList::class => 'List',
        \SplFixedArray::class => 'Array',
        \SplObjectStorage::class => 'Objects',
        \ArrayObject::class => 'Array',
        \ArrayIterator::class => 'Array',
    ];

    /**
     * @param int $maxItems 0 for no limit
     */
    public function __construct(private readonly int $maxItems = 0) {}

    #[\Override]
    public function inspect(mixed $value, \Closure $analyze): ?Node
    {
        if (!$value instanceof \Traversable || !$value instanceof \Countable || !isset(self::TITLES[$value::class])) {
            return null;
        }

        // Iterating moves the internal pointer, and removes the elements of heaps
        $copy = clone $value;
        $hasKeys = ($copy instanceof \ArrayObject || $copy instanceof \ArrayIterator)
            && !array_is_list($copy->getArrayCopy());
        $total = count($copy);
        $items = [];
        foreach ($copy as $key => $element) {
            $items[] = new Item($hasKeys && (is_int($key) || is_string($key)) ? $key : null, $analyze($element));
            if (count($items) === $this->maxItems) {
                break;
            }
        }

        return new CollectionNode(self::TITLES[$value::class], $items, $total - count($items));
    }
}

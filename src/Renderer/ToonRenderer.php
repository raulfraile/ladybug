<?php

declare(strict_types=1);

namespace Ladybug\Renderer;

use Ladybug\Location;
use Ladybug\Node\ArrayNode;
use Ladybug\Node\CodeNode;
use Ladybug\Node\CollectionNode;
use Ladybug\Node\EnumNode;
use Ladybug\Node\ImageNode;
use Ladybug\Node\Item;
use Ladybug\Node\Node;
use Ladybug\Node\NoteNode;
use Ladybug\Node\ObjectNode;
use Ladybug\Node\ObjectState;
use Ladybug\Node\ResourceNode;
use Ladybug\Node\ScalarNode;
use Ladybug\Omission;
use Ladybug\Toon;

/**
 * Plain values, without types: objects become maps with their properties.
 *
 * Values that cannot be represented are replaced by a text between parentheses.
 *
 * @internal
 */
final class ToonRenderer implements Renderer
{
    #[\Override]
    public function render(array $nodes, ?Location $location = null, array $backtrace = []): string
    {
        return Toon::encode(1 === count($nodes) ? $this->value($nodes[0]) : array_map($this->value(...), $nodes));
    }

    private function value(Node $node): mixed
    {
        return match (true) {
            $node instanceof ScalarNode => is_string($node->value)
                ? $this->text($node->value).($node->omitted > 0 ? '... ('.Omission::characters($node->omitted).')' : '')
                : $node->value,
            $node instanceof ArrayNode => $this->array($node),
            $node instanceof EnumNode => $node->value ?? $node->case,
            $node instanceof ObjectNode => $this->object($node),
            $node instanceof ResourceNode => null !== $node->details
                ? $this->value($node->details)
                : '(resource '.$node->resourceType.')',
            $node instanceof CollectionNode => $this->withOmitted($this->items($node->items), $node->omitted),
            $node instanceof CodeNode => $this->text($node->content),
            $node instanceof ImageNode => sprintf('(image %dx%d)', $node->width, $node->height),
            $node instanceof NoteNode => '('.$node->text.')',
            default => throw new \LogicException('Unsupported node '.$node::class),
        };
    }

    private function array(ArrayNode $node): mixed
    {
        if ($node->truncated) {
            return sprintf('(array with %d items)', $node->length);
        }

        $items = $node->list
            ? array_map(fn(Item $item): mixed => $this->value($item->value), $node->items)
            : $this->items($node->items);

        return $this->withOmitted($items, $node->omitted);
    }

    /**
     * The items are kept apart, as only lists of similar values are encoded as tables.
     */
    private function withOmitted(mixed $items, int $omitted): mixed
    {
        return $omitted > 0 ? (object) ['items' => $items, 'omitted' => $omitted] : $items;
    }

    private function object(ObjectNode $node): mixed
    {
        if (ObjectState::Expanded !== $node->state) {
            return sprintf('(%s: %s)', $node->class, $node->state->value);
        }

        // Inspectors already return the relevant data
        if (null !== $node->details) {
            return $this->value($node->details);
        }

        $result = [];
        foreach ($node->properties as $property) {
            if (!$property->static) {
                // Parents can have private properties with the same name
                $name = $this->text($property->name);
                $result[array_key_exists($name, $result) ? $property->owner.'.'.$name : $name] = $this->value($property->value);
            }
        }

        return (object) $result;
    }

    /**
     * @param list<Item> $items
     *
     * @return list<mixed>|\stdClass
     */
    private function items(array $items): array|\stdClass
    {
        $result = [];
        $hasKeys = false;
        foreach ($items as $item) {
            if (null === $item->key) {
                $result[] = $this->value($item->value);
            } else {
                $hasKeys = true;
                $result[is_string($item->key) ? $this->text($item->key) : $item->key] = $this->value($item->value);
            }
        }

        return $hasKeys ? (object) $result : array_values($result);
    }

    private function text(string $text): string
    {
        return mb_scrub($text, 'UTF-8');
    }
}

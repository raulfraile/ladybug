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
use Ladybug\Node\Property;
use Ladybug\Node\ResourceNode;
use Ladybug\Node\ScalarNode;
use Ladybug\Omission;

/**
 * One line per variable, without spaces nor information about the class except its name.
 *
 * The result of inspectors replaces the properties of the object.
 *
 *     App\User{+id:15,#roles:["admin"],-status:App\Status::Active="active"}
 *
 * @internal
 */
final class LlmRenderer implements Renderer
{
    #[\Override]
    public function render(array $nodes, ?Location $location = null, array $backtrace = []): string
    {
        return implode("\n", array_map($this->node(...), $nodes));
    }

    private function node(Node $node): string
    {
        return match (true) {
            $node instanceof ScalarNode => is_string($node->value)
                ? JsonRenderer::encode($node->value).($node->omitted > 0 ? '('.Omission::characters($node->omitted).')' : '')
                : $node->text(),
            $node instanceof ArrayNode => match (true) {
                $node->truncated => sprintf('(array with %d items)', $node->length),
                $node->list => $this->list($node->items, $node->omitted),
                default => $this->map($node->items, $node->omitted),
            },
            $node instanceof EnumNode => $node->class.'::'.$node->case
                .(null !== $node->value ? '='.JsonRenderer::encode($node->value) : ''),
            $node instanceof ObjectNode => $this->object($node),
            $node instanceof ResourceNode => 'resource('.$node->resourceType.')'
                .(null !== $node->details ? $this->node($node->details) : ''),
            $node instanceof CollectionNode => null === ($node->items[0] ?? null)?->key
                ? $this->list($node->items, $node->omitted)
                : $this->map($node->items, $node->omitted),
            $node instanceof CodeNode => '{'.$node->title.':'.JsonRenderer::encode($node->content).'}',
            $node instanceof ImageNode => sprintf('(%dx%d)', $node->width, $node->height),
            $node instanceof NoteNode => '('.$node->text.')',
            default => throw new \LogicException('Unsupported node '.$node::class),
        };
    }

    private function object(ObjectNode $node): string
    {
        if (ObjectState::Expanded !== $node->state) {
            return $node->class.'('.$node->state->value.')';
        }

        if (null !== $node->details) {
            $details = $this->node($node->details);

            // Collections, code and arrays already have delimiters
            return $node->class.(preg_match('/^[\[{(]/', $details) ? $details : '('.$details.')');
        }

        $properties = array_map(fn(Property $property): string => $property->visibility->symbol()
            .($property->static ? 'static ' : '')
            .$this->key($property->name).':'.$this->node($property->value), $node->properties);

        return $node->class.'{'.implode(',', $properties).'}';
    }

    /**
     * @param list<Item> $items
     */
    private function list(array $items, int $omitted): string
    {
        return '['.$this->join(array_map(fn(Item $item): string => $this->node($item->value), $items), $omitted).']';
    }

    /**
     * @param list<Item> $items
     */
    private function map(array $items, int $omitted): string
    {
        return '{'.$this->join(array_map(
            fn(Item $item): string => $this->key((string) $item->key).':'.$this->node($item->value),
            $items,
        ), $omitted).'}';
    }

    /**
     * @param list<string> $items
     */
    private function join(array $items, int $omitted): string
    {
        return implode(',', $omitted > 0 ? [...$items, '('.Omission::items($omitted).')'] : $items);
    }

    private function key(string $key): string
    {
        return preg_match('/^(\w+|-?\d+)$/D', $key) ? $key : JsonRenderer::encode($key);
    }
}

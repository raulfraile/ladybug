<?php

declare(strict_types=1);

namespace Ladybug\Renderer;

use Ladybug\Node\ArrayNode;
use Ladybug\Node\CodeNode;
use Ladybug\Node\CollectionNode;
use Ladybug\Node\EnumNode;
use Ladybug\Node\ImageNode;
use Ladybug\Node\Item;
use Ladybug\Node\Method;
use Ladybug\Node\Node;
use Ladybug\Node\NoteNode;
use Ladybug\Node\ObjectNode;
use Ladybug\Node\ObjectState;
use Ladybug\Node\Property;
use Ladybug\Node\ResourceNode;
use Ladybug\Node\ScalarNode;

/**
 * Converts nodes to arrays, shared by the JSON and XML formats.
 *
 * Empty fields are omitted, except the value of scalars.
 *
 * @internal
 */
final class Exporter
{
    /**
     * @return array<string, mixed>
     */
    public static function export(Node $node): array
    {
        return match (true) {
            $node instanceof ScalarNode => ['type' => $node->type, 'value' => self::scalar($node)] + self::filter([
                'length' => $node->length,
                'encoding' => $node->encoding,
                'constant' => $node->constant,
                'omitted' => $node->omitted ?: null,
            ]),
            $node instanceof ArrayNode => self::filter([
                'type' => 'array',
                'length' => $node->length,
                'truncated' => $node->truncated,
                'omitted' => $node->omitted ?: null,
                'items' => array_map(self::item(...), $node->items),
            ]),
            $node instanceof EnumNode => self::filter([
                'type' => 'enum',
                'class' => $node->class,
                'case' => $node->case,
                'value' => $node->value,
            ]),
            $node instanceof ObjectNode => self::object($node),
            $node instanceof ResourceNode => self::filter([
                'type' => 'resource',
                'resourceType' => $node->resourceType,
                'details' => null !== $node->details ? self::export($node->details) : null,
            ]),
            $node instanceof CollectionNode => self::filter([
                'type' => 'collection',
                'title' => $node->title,
                'omitted' => $node->omitted ?: null,
                'items' => array_map(self::item(...), $node->items),
            ]),
            $node instanceof CodeNode => ['type' => 'code', 'title' => $node->title, 'value' => $node->content],
            $node instanceof ImageNode => ['type' => 'image', 'width' => $node->width, 'height' => $node->height],
            $node instanceof NoteNode => ['type' => 'note', 'value' => $node->text],
            default => throw new \LogicException('Unsupported node '.$node::class),
        };
    }

    private static function scalar(ScalarNode $node): bool|int|float|string|null
    {
        // Not representable as numbers
        return is_float($node->value) && !is_finite($node->value) ? $node->text() : $node->value;
    }

    /**
     * @return array<string, mixed>
     */
    private static function item(Item $item): array
    {
        return (null !== $item->key ? ['key' => $item->key] : []) + self::export($item->value);
    }

    /**
     * @return array<string, mixed>
     */
    private static function object(ObjectNode $node): array
    {
        if (ObjectState::Expanded !== $node->state) {
            return ['type' => 'object', 'class' => $node->class, 'state' => $node->state->value];
        }

        $constants = [];
        foreach ($node->constants as $name => $value) {
            $constants[] = ['name' => $name] + self::export($value);
        }

        return self::filter([
            'type' => 'object',
            'class' => $node->class,
            'file' => $node->info?->location?->file,
            'namespace' => $node->info?->namespace,
            'parent' => $node->info?->parent,
            'interfaces' => $node->info?->interfaces,
            'traits' => $node->info?->traits,
            'final' => $node->info?->final,
            'readonly' => $node->info?->readonly,
            'string' => $node->string,
            'details' => null !== $node->details ? self::export($node->details) : null,
            'properties' => array_map(static fn(Property $property): array => self::filter([
                'name' => $property->name,
                'visibility' => $property->visibility->value,
                'static' => $property->static,
                'owner' => $property->owner !== $node->class ? $property->owner : null,
            ]) + self::export($property->value), $node->properties),
            'constants' => $constants,
            'methods' => array_map(static fn(Method $method): array => self::filter([
                'name' => $method->name,
                'visibility' => $method->visibility->value,
                'static' => $method->static,
                'signature' => $method->signature,
                'description' => $method->description,
            ]), $node->methods),
        ]);
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    private static function filter(array $data): array
    {
        return array_filter($data, static fn(mixed $value): bool => !in_array($value, [null, false, '', []], true));
    }
}

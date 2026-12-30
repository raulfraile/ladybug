<?php

declare(strict_types=1);

namespace Ladybug\Inspector;

use Ladybug\Node\CollectionNode;
use Ladybug\Node\Item;
use Ladybug\Node\Node;
use Ladybug\Node\NoteNode;
use Ladybug\Secrets;

/**
 * Message, location, trace without arguments, and previous exceptions.
 *
 * @internal
 */
final class ExceptionInspector implements Inspector
{
    /** Shown in another way, or not relevant */
    private const array OWN_PROPERTIES = ['message', 'code', 'file', 'line', 'string', 'trace', 'previous'];

    /**
     * @param int $maxItems 0 for no limit
     */
    public function __construct(private readonly bool $hideSecrets = false, private readonly int $maxItems = 0) {}

    #[\Override]
    public function inspect(mixed $value, \Closure $analyze): ?Node
    {
        if (!$value instanceof \Throwable) {
            return null;
        }

        $items = $this->describe($value, $analyze);

        // One list, as nested objects would reach the maximum level
        $previous = [];
        for ($current = $value->getPrevious(); null !== $current; $current = $current->getPrevious()) {
            $previous[] = $current;
        }
        if ([] !== $previous) {
            $shown = $this->limit($previous);
            $items[] = new Item('previous', new CollectionNode('Previous', array_map(
                fn(\Throwable $exception): Item => new Item(null, new CollectionNode('Exception', [
                    new Item('class', $analyze($this->className($exception::class))),
                    ...$this->describe($exception, $analyze),
                ])),
                $shown,
            ), count($previous) - count($shown)));
        }

        return new CollectionNode('Exception', $items);
    }

    /**
     * @param \Closure(mixed): Node $analyze
     *
     * @return list<Item>
     */
    private function describe(\Throwable $exception, \Closure $analyze): array
    {
        $items = [new Item('message', $analyze($exception->getMessage()))];
        if (0 !== $exception->getCode()) {
            $items[] = new Item('code', $analyze($exception->getCode()));
        }
        $items[] = new Item('location', $analyze($exception->getFile().':'.$exception->getLine()));
        array_push($items, ...$this->properties($exception, $analyze));

        $trace = $exception->getTrace();
        if ([] !== $trace) {
            $shown = $this->limit($trace);
            $items[] = new Item('trace', new CollectionNode('Trace', array_map(
                fn(array $frame): Item => new Item(null, $analyze($this->frame($frame))),
                $shown,
            ), count($trace) - count($shown)));
        }

        return $items;
    }

    /**
     * Those that the class adds to the ones of PHP.
     *
     * @param \Closure(mixed): Node $analyze
     *
     * @return list<Item>
     */
    private function properties(\Throwable $exception, \Closure $analyze): array
    {
        $items = [];
        foreach (get_mangled_object_vars($exception) as $mangled => $value) {
            // "name", "\0*\0name" or "\0Class\0name". The name of anonymous classes also has a null byte
            $mangled = (string) $mangled;
            $position = strrpos($mangled, "\0");
            $name = false !== $position ? substr($mangled, $position + 1) : $mangled;
            if (in_array($name, self::OWN_PROPERTIES, true)) {
                continue;
            }

            $class = false !== $position ? substr($mangled, 1, $position - 1) : '*';
            $class = '*' !== $class && class_exists($class, false) ? $class : $exception::class;
            $isSecret = $this->hideSecrets && Secrets::isValue($value)
                && property_exists($class, $name) && Secrets::isProperty(new \ReflectionProperty($class, $name));
            $items[] = new Item($name, $isSecret ? new NoteNode(Secrets::HIDDEN) : $analyze($value));
        }

        return $items;
    }

    /**
     * @param array<mixed> $frame
     */
    private function frame(array $frame): string
    {
        $text = static fn(string $key): string => is_scalar($frame[$key] ?? null) ? (string) $frame[$key] : '';
        $location = isset($frame['file']) ? $text('file').':'.$text('line') : '[internal function]';

        return $location.' '.$this->className($text('class')).$text('type').$text('function').'()';
    }

    /**
     * Without the path of anonymous classes, which goes after a null byte.
     */
    private function className(string $class): string
    {
        return explode("\0", $class)[0];
    }

    /**
     * @template T
     *
     * @param list<T> $items
     *
     * @return list<T>
     */
    private function limit(array $items): array
    {
        return $this->maxItems > 0 ? array_slice($items, 0, $this->maxItems) : $items;
    }
}

<?php

declare(strict_types=1);

namespace Ladybug\Inspector;

use Ladybug\Node\CollectionNode;
use Ladybug\Node\Item;
use Ladybug\Node\Node;
use Ladybug\Signature;

/**
 * What the reflection objects represent.
 *
 * @internal
 */
final class ReflectionInspector implements Inspector
{
    public function __construct(private readonly bool $hideSecrets = false) {}

    #[\Override]
    public function inspect(mixed $value, \Closure $analyze): ?Node
    {
        // Subclasses may have other properties
        if (!is_object($value) || !new \ReflectionClass($value)->isInternal()) {
            return null;
        }

        $data = match (true) {
            $value instanceof \ReflectionClass => [
                'class' => $this->className($value->getName()),
                'location' => $this->location($value),
            ],
            $value instanceof \ReflectionMethod => [
                'method' => $this->className($value->class).'::'.Signature::of($value, $this->hideSecrets),
                'location' => $this->location($value),
            ],
            $value instanceof \ReflectionFunction => [
                'function' => Signature::of($value, $this->hideSecrets),
                'location' => $this->location($value),
            ],
            $value instanceof \ReflectionProperty => [
                'property' => $this->className($value->class).'::$'.$value->getName(),
                'type' => $this->type($value->getType()),
            ],
            $value instanceof \ReflectionParameter => [
                'parameter' => '$'.$value->getName(),
                'type' => $this->type($value->getType()),
                'position' => $value->getPosition(),
                'function' => $this->functionName($value->getDeclaringFunction()),
            ],
            $value instanceof \ReflectionClassConstant => [
                'constant' => $this->className($value->class).'::'.$value->getName(),
            ],
            $value instanceof \ReflectionType => ['type' => $this->type($value)],
            // Neither its arguments are evaluated, nor its class loaded
            $value instanceof \ReflectionAttribute => ['attribute' => $value->getName()],
            default => [],
        };
        $data = array_filter($data, static fn(int|string|null $item): bool => null !== $item);

        return [] === $data ? null : new CollectionNode('Reflection', array_map(
            static fn(string $key, int|string $item): Item => new Item($key, $analyze($item)),
            array_keys($data),
            $data,
        ));
    }

    /**
     * @param \ReflectionClass<object>|\ReflectionFunctionAbstract $reflection
     */
    private function location(\ReflectionClass|\ReflectionFunctionAbstract $reflection): ?string
    {
        $file = $reflection->getFileName();

        return false !== $file ? $file.':'.$reflection->getStartLine() : null;
    }

    private function functionName(\ReflectionFunctionAbstract $function): string
    {
        return ($function instanceof \ReflectionMethod ? $this->className($function->class).'::' : '')
            .($function->isClosure() ? 'function' : $function->getName()).'()';
    }

    private function type(?\ReflectionType $type): ?string
    {
        return null !== $type ? (string) $type : null;
    }

    /**
     * Without the path of anonymous classes, which goes after a null byte.
     */
    private function className(string $class): string
    {
        return explode("\0", $class)[0];
    }
}

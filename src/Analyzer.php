<?php

declare(strict_types=1);

namespace Ladybug;

use Ladybug\Inspector\ClosureInspector;
use Ladybug\Inspector\DateInspector;
use Ladybug\Inspector\DomInspector;
use Ladybug\Inspector\FileInspector;
use Ladybug\Inspector\ImageInspector;
use Ladybug\Inspector\Inspector;
use Ladybug\Inspector\SplInspector;
use Ladybug\Node\ArrayNode;
use Ladybug\Node\ClassInfo;
use Ladybug\Node\EnumNode;
use Ladybug\Node\Item;
use Ladybug\Node\Method;
use Ladybug\Node\Node;
use Ladybug\Node\NoteNode;
use Ladybug\Node\ObjectNode;
use Ladybug\Node\ObjectState;
use Ladybug\Node\Property;
use Ladybug\Node\ResourceNode;
use Ladybug\Node\ScalarNode;
use Ladybug\Node\Visibility;

/**
 * Converts any PHP value into a tree of nodes.
 *
 * Apart from __toString() and custom inspectors, it never runs code of the dumped objects: property hooks, magic
 * methods and lazy initializers are not called.
 *
 * @internal
 */
final class Analyzer
{
    private const array MATH_CONSTANTS = ['pi' => M_PI, 'e' => M_E, 'euler_mascheroni' => M_EULER];

    /** @var list<Inspector> */
    private readonly array $inspectors;

    /** @var array<int, true> Ids of the objects being analysed */
    private array $ancestors = [];

    /**
     * @param list<Inspector> $customInspectors They have priority over the built-in ones
     */
    public function __construct(
        private readonly int $arrayMaxLevel = 9,
        private readonly int $objectMaxLevel = 3,
        private readonly array $customInspectors = [],
    ) {
        $this->inspectors = [
            ...$customInspectors,
            new SplInspector(),
            new DateInspector(),
            new ClosureInspector(),
            new DomInspector(),
            new ImageInspector(),
            new FileInspector(),
        ];
    }

    public function analyze(mixed $value, int $level = 1): Node
    {
        return match (true) {
            null === $value => new ScalarNode('null', null),
            is_bool($value) => new ScalarNode('bool', $value),
            is_int($value) => new ScalarNode('int', $value),
            is_float($value) => new ScalarNode('float', $value, constant: $this->mathConstant($value)),
            is_string($value) => $this->analyzeString($value),
            is_array($value) => $this->analyzeArray($value, $level),
            $value instanceof \UnitEnum => new EnumNode(
                $value::class,
                $value->name,
                $value instanceof \BackedEnum ? $value->value : null,
                $this->location(new \ReflectionClass($value)),
            ),
            is_object($value) => $this->analyzeObject($value, $level),
            default => $this->analyzeResource($value, $level), // @phpstan-ignore argument.type (PHPStan loses the type of closed resources)
        };
    }

    private function mathConstant(float $value): ?string
    {
        if (!is_finite($value)) {
            return null;
        }

        // Accept constants written by hand, with at least 4 decimals
        $decimals = strlen(substr((string) strrchr((string) $value, '.'), 1));
        if ($decimals < 4) {
            return null;
        }

        return array_find_key(
            self::MATH_CONSTANTS,
            static fn(float $constant): bool => $value === $constant || $value === round($constant, $decimals),
        );
    }

    private function analyzeString(string $value): ScalarNode
    {
        [$length, $encoding] = match (true) {
            mb_check_encoding($value, 'ASCII') => [strlen($value), 'ASCII'],
            mb_check_encoding($value, 'UTF-8') => [mb_strlen($value, 'UTF-8'), 'UTF-8'],
            default => [strlen($value), 'binary'],
        };

        return new ScalarNode('string', $value, $length, $encoding);
    }

    /**
     * @param array<mixed> $value
     */
    private function analyzeArray(array $value, int $level): ArrayNode
    {
        $truncated = [] !== $value && $level >= $this->arrayMaxLevel;
        $items = [];

        if (!$truncated) {
            foreach ($value as $key => $element) {
                $items[] = new Item($key, $this->analyze($element, $level + 1));
            }
        }

        return new ArrayNode(count($value), $items, array_is_list($value), $truncated);
    }

    /**
     * @param resource $value Open or closed
     */
    private function analyzeResource(mixed $value, int $level): ResourceNode
    {
        $isOpen = is_resource($value);
        $details = $isOpen ? $this->inspect($value, $level) : null;

        return new ResourceNode($isOpen ? get_resource_type($value) : 'closed', $details);
    }

    private function analyzeObject(object $object, int $level): ObjectNode
    {
        $class = new \ReflectionClass($object);
        $id = spl_object_id($object);
        $name = $this->className($class);

        $state = match (true) {
            isset($this->ancestors[$id]) => ObjectState::Recursion,
            $class->isUninitializedLazyObject($object) => ObjectState::Lazy,
            $level >= $this->objectMaxLevel => ObjectState::MaxLevel,
            default => ObjectState::Expanded,
        };

        if (ObjectState::Expanded !== $state) {
            return new ObjectNode($name, $state);
        }

        $this->ancestors[$id] = true;
        // Reading deprecated properties or constants must not reach the error handler of the application
        set_error_handler(static fn(): bool => true);

        try {
            return new ObjectNode(
                $name,
                $state,
                $this->classInfo($class),
                $this->properties($object, $class, $level),
                $this->constants($class, $level),
                $this->methods($class),
                $this->inspect($object, $level),
                $this->string($object),
            );
        } finally {
            restore_error_handler();
            unset($this->ancestors[$id]);
        }
    }

    /**
     * @param object|resource $value
     */
    private function inspect(mixed $value, int $level): ?Node
    {
        $analyze = fn(mixed $nested): Node => $this->analyze($nested, $level + 1);

        foreach ($this->inspectors as $inspector) {
            try {
                $node = $inspector->inspect($value, $analyze);
            } catch (\Throwable $e) {
                // Errors in custom inspectors must be visible, but not break the dump. The built-in ones can fail with
                // e.g. date objects whose constructor was not called
                $node = in_array($inspector, $this->customInspectors, true)
                    ? new NoteNode(sprintf('inspector failed with %s: %s', $e::class, $e->getMessage()))
                    : null;
            }

            if (null !== $node) {
                return $node;
            }
        }

        return null;
    }

    private function string(object $object): ?string
    {
        if (!$object instanceof \Stringable) {
            return null;
        }

        try {
            return $object->__toString();
        } catch (\Throwable $e) {
            return sprintf('(__toString() threw %s)', $e::class);
        }
    }

    /**
     * The name of anonymous classes contains a null byte followed by the path, which is removed.
     *
     * @param \ReflectionClass<covariant object> $class
     */
    private function className(\ReflectionClass $class): string
    {
        return explode("\0", $class->getName())[0];
    }

    /**
     * @param \ReflectionClass<covariant object> $class
     */
    private function location(\ReflectionClass $class): ?Location
    {
        $file = $class->getFileName();

        return false !== $file ? new Location($file, (int) $class->getStartLine()) : null;
    }

    /**
     * @param \ReflectionClass<object> $class
     */
    private function classInfo(\ReflectionClass $class): ClassInfo
    {
        return new ClassInfo(
            $this->location($class),
            $class->getNamespaceName(),
            $class->getParentClass() ? $class->getParentClass()->getName() : null,
            $class->getInterfaceNames(),
            $class->getTraitNames(),
            $class->isFinal(),
            $class->isReadOnly(),
        );
    }

    /**
     * @param \ReflectionClass<object> $class
     *
     * @return list<Property>
     */
    private function properties(object $object, \ReflectionClass $class, int $level): array
    {
        // Raw values, by mangled name: "name", "\0*\0name" (protected) or "\0Class\0name" (private)
        $values = get_mangled_object_vars($object);
        $properties = [];
        $seen = [];

        for ($current = $class; false !== $current; $current = $current->getParentClass()) {
            foreach ($current->getProperties() as $reflected) {
                $name = $reflected->getName();
                $owner = $reflected->getDeclaringClass();
                $id = $reflected->isPrivate() ? $owner->getName().'::'.$name : $name;

                if (isset($seen[$id])) {
                    continue;
                }
                $seen[$id] = true;

                $mangled = match (true) {
                    $reflected->isPrivate() => "\0".$owner->getName()."\0".$name,
                    $reflected->isProtected() => "\0*\0".$name,
                    default => $name,
                };

                $properties[] = new Property(
                    $name,
                    !$reflected->isStatic() && array_key_exists($mangled, $values)
                        ? $this->analyze($values[$mangled], $level + 1)
                        : $this->propertyValue($object, $reflected, $level),
                    Visibility::of($reflected),
                    $reflected->isStatic(),
                    $this->className($owner),
                );
                unset($values[$mangled]);
            }
        }

        foreach ($values as $name => $value) {
            $name = (string) $name;
            if (!str_starts_with($name, "\0")) {
                $properties[] = new Property(
                    $name,
                    $this->analyze($value, $level + 1),
                    Visibility::Public,
                    false,
                    $this->className($class),
                );
            }
        }

        usort($properties, static fn(Property $a, Property $b): int => [$b->static, $a->visibility->order(), strtolower($a->name)]
            <=> [$a->static, $b->visibility->order(), strtolower($b->name)]);

        return $properties;
    }

    /**
     * Value of a property that is static or has no raw value.
     */
    private function propertyValue(object $object, \ReflectionProperty $property, int $level): Node
    {
        if ($property->isStatic()) {
            return $property->isInitialized()
                ? $this->analyze($property->getValue(), $level + 1)
                : new NoteNode('uninitialized');
        }

        if (!$property->getDeclaringClass()->isInternal()) {
            return new NoteNode($property->isVirtual() ? 'virtual' : 'uninitialized');
        }

        // Properties computed by PHP itself, e.g. DOMNode::$nodeName
        try {
            return $this->analyze($property->getValue($object), $level + 1);
        } catch (\Throwable) {
            return new NoteNode('not available');
        }
    }

    /**
     * @param \ReflectionClass<object> $class
     *
     * @return array<string, Node>
     */
    private function constants(\ReflectionClass $class, int $level): array
    {
        $constants = [];
        foreach ($class->getReflectionConstants() as $constant) {
            try {
                $constants[$constant->getName()] = $this->analyze($constant->getValue(), $level + 1);
            } catch (\Throwable) {
                $constants[$constant->getName()] = new NoteNode('not available');
            }
        }

        return $constants;
    }

    /**
     * @param \ReflectionClass<object> $class
     *
     * @return list<Method>
     */
    private function methods(\ReflectionClass $class): array
    {
        $methods = array_map(fn(\ReflectionMethod $method): Method => new Method(
            $method->getName(),
            Signature::of($method),
            Visibility::of($method),
            $method->isStatic(),
            $this->description($method),
        ), $class->getMethods());

        usort($methods, static fn(Method $a, Method $b): int => [$a->visibility->order(), strtolower($a->name)]
            <=> [$b->visibility->order(), strtolower($b->name)]);

        return $methods;
    }

    /**
     * First paragraph of the PHPDoc comment.
     */
    private function description(\ReflectionMethod $method): string
    {
        $comment = preg_replace('~^\s*(/\*\*|\*/|\*)[ \t]?|\s*\*/$~m', '', (string) $method->getDocComment());
        $paragraph = preg_split('/\R\s*\R|^\s*@/m', trim((string) $comment))[0] ?? '';

        return (string) preg_replace('/\s+/', ' ', trim($paragraph));
    }
}

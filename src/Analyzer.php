<?php

declare(strict_types=1);

namespace Ladybug;

use Ladybug\Inspector\ClosureInspector;
use Ladybug\Inspector\DateInspector;
use Ladybug\Inspector\DomInspector;
use Ladybug\Inspector\ExceptionInspector;
use Ladybug\Inspector\FileInspector;
use Ladybug\Inspector\ImageInspector;
use Ladybug\Inspector\Inspector;
use Ladybug\Inspector\PdoInspector;
use Ladybug\Inspector\ReflectionInspector;
use Ladybug\Inspector\RuntimeInspector;
use Ladybug\Inspector\SplInspector;
use Ladybug\Node\ArrayNode;
use Ladybug\Node\ClassInfo;
use Ladybug\Node\CodeNode;
use Ladybug\Node\CollectionNode;
use Ladybug\Node\EnumNode;
use Ladybug\Node\Item;
use Ladybug\Node\Method;
use Ladybug\Node\Node;
use Ladybug\Node\NoteNode;
use Ladybug\Node\ObjectNode;
use Ladybug\Node\ObjectState;
use Ladybug\Node\Property;
use Ladybug\Node\Reference;
use Ladybug\Node\ResourceNode;
use Ladybug\Node\ScalarNode;
use Ladybug\Node\SummaryNode;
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

    /** @var array<int, array{object, Reference}> By id. Keeping the objects prevents PHP from reusing their ids */
    private array $references = [];

    private int $repeatedObjects = 0;

    /**
     * @param list<Inspector> $customInspectors They have priority over the built-in ones
     * @param int             $maxStringLength  0 for no limit
     * @param int             $maxItems         Per array. 0 for no limit
     * @param bool            $summaries        Whether to show only the relevant data of the classes included in PHP
     */
    public function __construct(
        private readonly int $arrayMaxLevel = 9,
        private readonly int $objectMaxLevel = 3,
        private readonly array $customInspectors = [],
        private readonly bool $hideSecrets = false,
        private readonly int $maxStringLength = 0,
        private readonly int $maxItems = 0,
        private readonly bool $summaries = false,
    ) {
        $this->inspectors = [
            ...$customInspectors,
            new SplInspector($maxItems),
            new DateInspector(),
            new ClosureInspector($hideSecrets),
            new DomInspector($maxItems),
            new ImageInspector(),
            new FileInspector(),
            new ExceptionInspector($hideSecrets, $maxItems),
            new PdoInspector(),
            new RuntimeInspector($maxItems),
            new ReflectionInspector($hideSecrets),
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

    /**
     * Like analyze(), but hides the value if it is a secret.
     *
     * @param bool $secret Whether it is known to be a secret, whatever its name
     */
    private function analyzeNamed(int|string $name, mixed $value, int $level, bool $secret = false): Node
    {
        return $this->hideSecrets && ($secret || Secrets::isName((string) $name)) && Secrets::isValue($value)
            ? new NoteNode(Secrets::HIDDEN)
            : $this->analyze($value, $level);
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

        [$text, $omitted] = $this->cut($this->clean($value));

        return new ScalarNode('string', $text, $length, $encoding, omitted: $omitted);
    }

    private function clean(string $text): string
    {
        return $this->hideSecrets ? Secrets::clean($text) : $text;
    }

    /**
     * @return array{string, int} Beginning of the text and number of characters omitted
     */
    private function cut(string $text): array
    {
        $isUtf8 = mb_check_encoding($text, 'UTF-8');
        $omitted = ($isUtf8 ? mb_strlen($text, 'UTF-8') : strlen($text)) - $this->maxStringLength;
        if (0 === $this->maxStringLength || $omitted <= 0) {
            return [$text, 0];
        }

        return [
            $isUtf8 ? mb_substr($text, 0, $this->maxStringLength, 'UTF-8') : substr($text, 0, $this->maxStringLength),
            $omitted,
        ];
    }

    /**
     * For texts without a node of their own, which include a note if they were cut.
     */
    private function cleanAndCut(string $text): string
    {
        [$text, $omitted] = $this->cut($this->clean($text));

        return $text.($omitted > 0 ? '... ('.Omission::characters($omitted).')' : '');
    }

    /**
     * @param array<mixed> $value
     */
    private function analyzeArray(array $value, int $level): ArrayNode
    {
        $truncated = [] !== $value && $level >= $this->arrayMaxLevel;
        $omitted = !$truncated && $this->maxItems > 0 ? max(0, count($value) - $this->maxItems) : 0;
        $items = [];

        if (!$truncated) {
            $isStackFrame = isset($value['function'], $value['args']);
            foreach ($omitted > 0 ? array_slice($value, 0, $this->maxItems, true) : $value as $key => $element) {
                $items[] = new Item(
                    $key,
                    $this->analyzeNamed($key, $element, $level + 1, $isStackFrame && 'args' === $key),
                );
            }
        }

        return new ArrayNode(count($value), $items, array_is_list($value), $truncated, $omitted);
    }

    /**
     * @param resource $value Open or closed
     */
    private function analyzeResource(mixed $value, int $level): ResourceNode
    {
        $isOpen = is_resource($value);
        $details = $isOpen ? $this->inspect($value, $level) : null;
        if ($details instanceof SummaryNode) {
            $details = $details->node;
        }

        return new ResourceNode($isOpen ? get_resource_type($value) : 'closed', $details);
    }

    private function analyzeObject(object $object, int $level): ObjectNode
    {
        $class = new \ReflectionClass($object);
        $id = spl_object_id($object);
        $name = $this->className($class);
        $reference = $this->reference($object);

        $state = match (true) {
            isset($this->ancestors[$id]) => ObjectState::Recursion,
            $class->isUninitializedLazyObject($object) => ObjectState::Lazy,
            $level >= $this->objectMaxLevel => ObjectState::MaxLevel,
            default => ObjectState::Expanded,
        };

        if (ObjectState::Expanded !== $state) {
            return new ObjectNode($name, $state, reference: $reference);
        }

        $this->ancestors[$id] = true;
        // Reading deprecated properties or constants must not reach the error handler of the application
        set_error_handler(static fn(): bool => true);

        try {
            $details = $this->inspect($object, $level);
            if ($details instanceof SummaryNode) {
                return new ObjectNode($name, $state, details: $details->node, reference: $reference);
            }

            return new ObjectNode(
                $name,
                $state,
                $this->classInfo($class),
                $this->properties($object, $class, $level),
                $this->constants($class, $level),
                $this->methods($class),
                $details,
                $this->string($object),
                $reference,
            );
        } finally {
            restore_error_handler();
            unset($this->ancestors[$id]);
        }
    }

    private function reference(object $object): Reference
    {
        $id = spl_object_id($object);
        if (!isset($this->references[$id])) {
            $this->references[$id] = [$object, new Reference()];

            return $this->references[$id][1];
        }

        $reference = $this->references[$id][1];
        $reference->number ??= ++$this->repeatedObjects;

        return $reference;
    }

    /**
     * @param object|resource $value
     */
    private function inspect(mixed $value, int $level): ?Node
    {
        $analyze = fn(mixed $nested): Node => $this->analyze($nested, $level + 1);

        foreach ($this->inspectors as $inspector) {
            $isCustom = in_array($inspector, $this->customInspectors, true);
            try {
                $node = $inspector->inspect($value, $analyze);
            } catch (\Throwable $e) {
                // Errors in custom inspectors must be visible, but not break the dump. The built-in ones can fail with
                // e.g. date objects whose constructor was not called
                $node = $isCustom
                    ? new NoteNode(sprintf('inspector failed with %s: %s', $e::class, $e->getMessage()))
                    : null;
            }

            if (null !== $node) {
                // Subclasses may add relevant properties
                if ($this->summaries && !$isCustom && is_object($value) && new \ReflectionClass($value)->isInternal()) {
                    $node = new SummaryNode($node);
                }

                return $this->cleanNode($node);
            }
        }

        return null;
    }

    /**
     * Hides the secrets in the result of an inspector, and cuts long texts.
     */
    private function cleanNode(Node $node): Node
    {
        return match (true) {
            $node instanceof SummaryNode => new SummaryNode($this->cleanNode($node->node)),
            $node instanceof CodeNode => new CodeNode($node->title, $this->cleanAndCut($node->content)),
            $node instanceof CollectionNode => new CollectionNode(
                $node->title,
                array_map($this->cleanItem(...), $node->items),
                $node->omitted,
            ),
            default => $node,
        };
    }

    private function cleanItem(Item $item): Item
    {
        $isSecret = $this->hideSecrets && Secrets::isName((string) $item->key) && match (true) {
            $item->value instanceof ScalarNode => Secrets::isValue($item->value->value),
            $item->value instanceof ArrayNode => $item->value->length > 0,
            default => false,
        };

        return new Item($item->key, $isSecret ? new NoteNode(Secrets::HIDDEN) : $this->cleanNode($item->value));
    }

    private function string(object $object): ?string
    {
        if (!$object instanceof \Stringable) {
            return null;
        }

        try {
            return $this->cleanAndCut($object->__toString());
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
        try {
            $values = get_mangled_object_vars($object);
        } catch (\Error) {
            // Some classes of PHP, such as SimpleXMLElement, if their constructor was not called
            $values = [];
        }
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

                $secret = Secrets::isProperty($reflected);
                $properties[] = new Property(
                    $name,
                    !$reflected->isStatic() && array_key_exists($mangled, $values)
                        ? $this->analyzeNamed($name, $values[$mangled], $level + 1, $secret)
                        : $this->propertyValue($object, $reflected, $level, $secret),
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
                    $this->analyzeNamed($name, $value, $level + 1),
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
    private function propertyValue(object $object, \ReflectionProperty $property, int $level, bool $secret): Node
    {
        if ($property->isStatic()) {
            return $property->isInitialized()
                ? $this->analyzeNamed($property->getName(), $property->getValue(), $level + 1, $secret)
                : new NoteNode('uninitialized');
        }

        if (!$property->getDeclaringClass()->isInternal()) {
            return new NoteNode($property->isVirtual() ? 'virtual' : 'uninitialized');
        }

        // Properties computed by PHP itself, e.g. DOMNode::$nodeName
        try {
            return $this->analyzeNamed($property->getName(), $property->getValue($object), $level + 1, $secret);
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
                $constants[$constant->getName()] = $this->analyzeNamed($constant->getName(), $constant->getValue(), $level + 1);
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
            Signature::of($method, $this->hideSecrets),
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

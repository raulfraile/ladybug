<?php

declare(strict_types=1);

namespace Ladybug\Node;

/**
 * @internal
 */
final readonly class ObjectNode implements Node
{
    /**
     * @param list<Property>       $properties
     * @param array<string, Node>  $constants
     * @param list<Method>         $methods
     * @param Node|null            $details    Extra information provided by an inspector
     */
    public function __construct(
        public string $class,
        public ObjectState $state,
        public ?ClassInfo $info = null,
        public array $properties = [],
        public array $constants = [],
        public array $methods = [],
        public ?Node $details = null,
        public ?string $string = null,
        public ?Reference $reference = null,
    ) {}
}

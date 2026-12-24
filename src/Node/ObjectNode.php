<?php

declare(strict_types=1);

namespace Ladybug\Node;

use Ladybug\ClassDocs;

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
        public int $id,
        public ObjectState $state,
        public ?ClassInfo $info = null,
        public array $properties = [],
        public array $constants = [],
        public array $methods = [],
        public ?Node $details = null,
        public ?string $string = null,
        public ?ClassDocs $docs = null,
    ) {
    }

    /**
     * Number of public, protected and private members.
     *
     * @param list<Property>|list<Method> $members
     *
     * @return array{int, int, int}
     */
    public static function countByVisibility(array $members): array
    {
        $counts = [0, 0, 0];
        foreach ($members as $member) {
            ++$counts[$member->visibility->order()];
        }

        return $counts;
    }
}

<?php

declare(strict_types=1);

namespace Ladybug\Node;

use Ladybug\Location;

/**
 * @internal
 */
final readonly class ClassInfo
{
    /**
     * @param Location|null $location   Null for built-in classes
     * @param list<string>  $interfaces
     * @param list<string>  $traits
     */
    public function __construct(
        public ?Location $location,
        public string $namespace,
        public ?string $parent,
        public array $interfaces,
        public array $traits,
        public bool $final,
        public bool $readonly,
    ) {}

    /**
     * Non-empty values, by label.
     *
     * @return array<string, string>
     */
    public function labels(): array
    {
        return array_filter([
            'Filename' => $this->location->file ?? 'built-in',
            'Interfaces' => implode(', ', $this->interfaces),
            'Traits' => implode(', ', $this->traits),
            'Namespace' => $this->namespace,
            'Parent' => (string) $this->parent,
            'Modifiers' => implode(', ', array_keys(array_filter([
                'final' => $this->final,
                'readonly' => $this->readonly,
            ]))),
        ], static fn(string $value): bool => '' !== $value);
    }
}

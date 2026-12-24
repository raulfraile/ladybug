<?php

declare(strict_types=1);

namespace Ladybug\Node;

/**
 * @internal
 */
final readonly class ScalarNode implements Node
{
    /**
     * @param 'null'|'bool'|'int'|'float'|'string' $type
     * @param int|null    $length   Number of characters (strings only)
     * @param string|null $encoding ASCII, UTF-8 or binary (strings only)
     * @param string|null $constant Name of the mathematical constant (floats only)
     * @param int         $omitted  Number of characters missing in the value (strings only)
     */
    public function __construct(
        public string $type,
        public bool|int|float|string|null $value,
        public ?int $length = null,
        public ?string $encoding = null,
        public ?string $constant = null,
        public int $omitted = 0,
    ) {}

    /**
     * Unquoted representation: null, true, 15, 1.0, NAN, hello...
     */
    public function text(): string
    {
        return is_string($this->value) ? $this->value : strtolower(var_export($this->value, true));
    }
}

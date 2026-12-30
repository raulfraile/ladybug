<?php

declare(strict_types=1);

namespace Ladybug\Inspector;

use Ladybug\Node\CollectionNode;
use Ladybug\Node\Item;
use Ladybug\Node\Node;
use Ladybug\Signature;

/**
 * Signature, location and captured variables of closures.
 *
 * @internal
 */
final class ClosureInspector implements Inspector
{
    public function __construct(private readonly bool $hideSecrets = false) {}

    #[\Override]
    public function inspect(mixed $value, \Closure $analyze): ?Node
    {
        if (!$value instanceof \Closure) {
            return null;
        }

        $function = new \ReflectionFunction($value);
        $items = [new Item('signature', $analyze(Signature::of($function, $this->hideSecrets)))];

        if (false !== $function->getFileName()) {
            $items[] = new Item('location', $analyze($function->getFileName().':'.$function->getStartLine()));
        }

        foreach ($function->getClosureUsedVariables() as $name => $variable) {
            $items[] = new Item('use $'.$name, $analyze($variable));
        }

        return new CollectionNode('Closure', $items);
    }
}

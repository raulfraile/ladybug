<?php

declare(strict_types=1);

namespace Ladybug\Inspector;

use Ladybug\Node\CodeNode;
use Ladybug\Node\Node;

/**
 * Source code of DOM documents.
 *
 * @internal
 */
final class DomInspector implements Inspector
{
    #[\Override]
    public function inspect(mixed $value, \Closure $analyze): ?Node
    {
        if ($value instanceof \DOMDocument) {
            // Work on a copy to not change the formatting options of the original
            $copy = $value->cloneNode(true);
            assert($copy instanceof \DOMDocument);
            $copy->formatOutput = true;

            return new CodeNode('XML', trim((string) $copy->saveXML()));
        }

        if ($value instanceof \Dom\XMLDocument) {
            return new CodeNode('XML', trim((string) $value->saveXml()));
        }

        if ($value instanceof \Dom\HTMLDocument) {
            return new CodeNode('HTML', trim($value->saveHtml()));
        }

        return null;
    }
}

<?php

declare(strict_types=1);

namespace Ladybug\Inspector;

use Ladybug\Node\CodeNode;
use Ladybug\Node\CollectionNode;
use Ladybug\Node\Item;
use Ladybug\Node\Node;

/**
 * Source code of DOM documents.
 *
 * @internal
 */
final class DomInspector implements Inspector
{
    /**
     * @param int $maxItems 0 for no limit
     */
    public function __construct(private readonly int $maxItems = 0) {}

    #[\Override]
    public function inspect(mixed $value, \Closure $analyze): ?Node
    {
        if (!is_object($value)) {
            return null;
        }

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

        // Subclasses may have other properties
        if (!new \ReflectionClass($value)->isInternal()) {
            return null;
        }

        return match (true) {
            $value instanceof \DOMNode, $value instanceof \Dom\Node => $this->node($value),
            $value instanceof \DOMNodeList, $value instanceof \DOMNamedNodeMap,
            $value instanceof \Dom\NodeList, $value instanceof \Dom\HTMLCollection,
            $value instanceof \Dom\NamedNodeMap => $this->list($value),
            $value instanceof \SimpleXMLElement => $this->simpleXml($value),
            default => null,
        };
    }

    private function node(\DOMNode|\Dom\Node $node): CodeNode
    {
        if ($node instanceof \Dom\Node) {
            $document = $node->ownerDocument;

            return $document instanceof \Dom\HTMLDocument
                ? new CodeNode('HTML', trim($document->saveHtml($node)))
                : new CodeNode('XML', $document instanceof \Dom\XMLDocument ? trim((string) $document->saveXml($node)) : '');
        }

        $document = $node->ownerDocument;
        if (null === $document) {
            // Not added to any document yet
            $document = new \DOMDocument();
            $node = $document->importNode($node, true);
        }

        return XML_HTML_DOCUMENT_NODE === $document->nodeType
            ? new CodeNode('HTML', trim((string) $document->saveHTML($node)))
            : new CodeNode('XML', trim((string) $document->saveXML($node)));
    }

    /**
     * @param \Countable&\Traversable<mixed> $nodes
     */
    private function list(\Countable&\Traversable $nodes): CollectionNode
    {
        $items = [];
        foreach ($nodes as $node) {
            if ($node instanceof \DOMNode || $node instanceof \Dom\Node) {
                $items[] = new Item(null, $this->node($node));
            }
            if (count($items) === $this->maxItems) {
                break;
            }
        }

        return new CollectionNode('Nodes', $items, count($nodes) - count($items));
    }

    /**
     * Expressions such as $xml->item return all the elements with that name, but asXML() only the first one.
     */
    private function simpleXml(\SimpleXMLElement $element): Node
    {
        $nodes = [];
        // Going over it with foreach would move its internal pointer
        for ($i = 0; isset($element[$i]); $i++) {
            $nodes[] = new Item(null, new CodeNode('XML', trim((string) $element[$i]->asXML())));
        }

        if (1 === count($nodes)) {
            return $nodes[0]->value;
        }
        $shown = $this->maxItems > 0 ? array_slice($nodes, 0, $this->maxItems) : $nodes;

        return new CollectionNode('Nodes', $shown, count($nodes) - count($shown));
    }
}

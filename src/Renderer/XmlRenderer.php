<?php

declare(strict_types=1);

namespace Ladybug\Renderer;

use Ladybug\Location;

/**
 * @internal
 */
final class XmlRenderer implements Renderer
{
    /** Names of the elements of each list */
    private const array SINGULAR = [
        'items' => 'item',
        'interfaces' => 'interface',
        'traits' => 'trait',
        'properties' => 'property',
        'constants' => 'constant',
        'methods' => 'method',
    ];

    /** Fields that contain dumped data, which can have several lines */
    private const array ELEMENTS = ['value', 'string', 'signature', 'description'];

    #[\Override]
    public function render(array $nodes, ?Location $location = null, array $backtrace = []): string
    {
        $result = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<result>\n";
        foreach ($nodes as $node) {
            $result .= $this->element('entry', Exporter::export($node), 1);
        }

        return $result."</result>\n";
    }

    /**
     * @param array<mixed> $data
     */
    private function element(string $name, array $data, int $depth): string
    {
        $indent = str_repeat('  ', $depth);
        $attributes = '';
        $children = '';

        foreach ($data as $key => $value) {
            $key = (string) $key;
            if (!is_array($value)) {
                if (in_array($key, self::ELEMENTS, true)) {
                    $children .= sprintf("%s  <%s>%s</%2\$s>\n", $indent, $key, $this->escape($value));
                } else {
                    $attributes .= sprintf(' %s="%s"', $key, $this->escape($value));
                }
            } elseif (array_is_list($value)) {
                $children .= $indent.'  <'.$key.">\n";
                foreach ($value as $item) {
                    $children .= is_array($item)
                        ? $this->element(self::SINGULAR[$key], $item, $depth + 2)
                        : sprintf("%s    <%s>%s</%2\$s>\n", $indent, self::SINGULAR[$key], $this->escape($item));
                }
                $children .= $indent.'  </'.$key.">\n";
            } else {
                $children .= $this->element($key, $value, $depth + 1);
            }
        }

        return $indent.'<'.$name.$attributes.('' !== $children ? ">\n".$children.$indent.'</'.$name.">\n" : "/>\n");
    }

    private function escape(mixed $value): string
    {
        $text = is_string($value) ? $value : (null === $value ? '' : JsonRenderer::encode($value));
        $text = htmlspecialchars($text, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE | ENT_DISALLOWED, 'UTF-8');

        // Parsers normalize these characters
        return strtr($text, ["\r" => '&#13;', "\n" => '&#10;', "\t" => '&#9;']);
    }
}

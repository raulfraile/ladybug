<?php

declare(strict_types=1);

namespace Ladybug\Renderer;

use Ladybug\Location;

final class YamlRenderer implements Renderer
{
    public function render(array $nodes, ?Location $location = null): string
    {
        return [] !== $nodes ? $this->sequence(array_map(Exporter::export(...), $nodes), 0) : "[]\n";
    }

    /**
     * @param array<mixed> $items
     */
    private function sequence(array $items, int $depth): string
    {
        $indent = str_repeat('  ', $depth);
        $result = '';

        foreach ($items as $item) {
            $result .= $indent.'- '.(is_array($item)
                // The first key goes on the line of the hyphen
                ? substr($this->mapping($item, $depth + 1), strlen($indent) + 2)
                : $this->scalar($item)."\n");
        }

        return $result;
    }

    /**
     * @param array<mixed> $data
     */
    private function mapping(array $data, int $depth): string
    {
        $result = '';
        foreach ($data as $key => $value) {
            $result .= str_repeat('  ', $depth).$key.':'.match (true) {
                !is_array($value) => ' '.$this->scalar($value)."\n",
                array_is_list($value) => "\n".$this->sequence($value, $depth + 1),
                default => "\n".$this->mapping($value, $depth + 1),
            };
        }

        return $result;
    }

    /**
     * JSON scalars are valid YAML. Quoting all the strings avoids ambiguities, e.g. "no" or "1.0".
     */
    private function scalar(mixed $value): string
    {
        return JsonRenderer::encode($value);
    }
}

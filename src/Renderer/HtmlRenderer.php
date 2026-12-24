<?php

declare(strict_types=1);

namespace Ladybug\Renderer;

use Ladybug\Frame;
use Ladybug\Location;
use Ladybug\Node\ArrayNode;
use Ladybug\Node\CodeNode;
use Ladybug\Node\CollectionNode;
use Ladybug\Node\EnumNode;
use Ladybug\Node\ImageNode;
use Ladybug\Node\Item;
use Ladybug\Node\Method;
use Ladybug\Node\Node;
use Ladybug\Node\NoteNode;
use Ladybug\Node\ObjectNode;
use Ladybug\Node\ObjectState;
use Ladybug\Node\Property;
use Ladybug\Node\ResourceNode;
use Ladybug\Node\ScalarNode;
use Ladybug\Node\Visibility;
use Ladybug\Omission;

/**
 * Self-contained HTML fragment. Works without JavaScript.
 *
 * @internal
 */
final readonly class HtmlRenderer implements Renderer
{
    public function __construct(private bool $expanded = false) {}

    #[\Override]
    public function render(array $nodes, ?Location $location = null, array $backtrace = []): string
    {
        $content = '';
        foreach ($nodes as $node) {
            $content .= '<div class="lb-dump">'.$this->node($node).'</div>';
        }

        return '<div class="ladybug"><style>'.$this->css().'</style>'.$content.$this->backtrace($backtrace).$this->footer($location)."</div>\n";
    }

    private function css(): string
    {
        // The editor does not depend on the file
        $url = new Location('', 0)->link();

        return file_get_contents(__DIR__.'/ladybug.css').(null !== $url ? Editor::fromUrl($url)->css() : '');
    }

    private function footer(?Location $location): string
    {
        if (null === $location) {
            return '';
        }

        $label = '<span class="lb-label lb-private">'.$this->escape((string) $location).'</span>';

        return '<div class="lb-footer">'.$this->link($location, $label).'</div>';
    }

    /**
     * @param list<Frame> $backtrace
     */
    private function backtrace(array $backtrace): string
    {
        if ([] === $backtrace) {
            return '';
        }

        return $this->block('Backtrace'.$this->count(count($backtrace)), implode('', array_map(
            fn(Frame $frame): string => '<div>'.$this->escape($frame->function).(null !== $frame->location
                ? ' <span class="lb-note">'.$this->link($frame->location, $this->escape((string) $frame->location)).'</span>'
                : '').'</div>',
            $backtrace,
        )));
    }

    /**
     * Adds a link to open the location in the editor, with its icon. Without the setting, returns only the text.
     *
     * @param string $text HTML of the link. If empty, it only has the icon
     */
    private function link(?Location $location, string $text = ''): string
    {
        $url = $location?->link();
        if (null === $url) {
            return $text;
        }

        $editor = Editor::fromUrl($url);

        return sprintf(
            '<a class="lb-link" href="%s" title="Open in %s">%s<span class="lb-editor"></span></a>',
            $this->escape($url),
            $editor->name,
            '' !== $text ? $text.' ' : '',
        );
    }

    /**
     * @param string $prefix HTML shown before the value: key, visibility...
     */
    private function node(Node $node, string $prefix = ''): string
    {
        return match (true) {
            $node instanceof ScalarNode => $this->scalar($node, $prefix),
            $node instanceof ArrayNode => $this->array($node, $prefix),
            $node instanceof ObjectNode => $this->object($node, $prefix),
            $node instanceof EnumNode => $this->block($prefix.'enum ('.$this->escape($node->class.'::'.$node->case).')'
                .$this->icon($node->location)
                .(null !== $node->value ? ' '.$this->value(get_debug_type($node->value), (string) $node->value) : '')),
            $node instanceof ResourceNode => $this->block(
                $prefix.'resource ('.$this->escape($node->resourceType).')',
                null !== $node->details ? $this->node($node->details) : '',
            ),
            $node instanceof CollectionNode => $this->block(
                $prefix.$this->escape($node->title).$this->count(count($node->items) + $node->omitted),
                $this->items($node->items, $node->omitted),
                true,
            ),
            $node instanceof CodeNode => $this->block(
                $prefix.$this->escape($node->title),
                '<pre class="lb-code">'.$this->escape($node->content).'</pre>',
                true,
            ),
            $node instanceof ImageNode => $this->block(
                $prefix.'Image '.$this->note(sprintf('%dx%d', $node->width, $node->height)),
                sprintf('<img class="lb-image" alt="" src="data:image/png;base64,%s">', base64_encode($node->png)),
                true,
            ),
            $node instanceof NoteNode => $this->block($prefix.$this->note($node->text)),
            default => throw new \LogicException('Unsupported node '.$node::class),
        };
    }

    private function scalar(ScalarNode $node, string $prefix): string
    {
        if ('null' === $node->type) {
            return $this->block($prefix.$this->value('null', 'null'));
        }

        $type = $node->type.(null !== $node->length ? '('.$node->length.')' : '');

        return $this->block($prefix.$type.' '.$this->value($node->type, $node->text())
            .($node->omitted > 0 ? $this->note('… '.Omission::characters($node->omitted)) : '')
            .(null !== $node->constant ? ' '.$this->note($node->constant) : '')
            .('binary' === $node->encoding ? ' '.$this->note('binary') : ''));
    }

    private function array(ArrayNode $node, string $prefix): string
    {
        return $this->block(
            $prefix.'array('.$node->length.')'.($node->truncated ? ' '.$this->note('max nesting level reached') : ''),
            $this->items($node->items, $node->omitted),
        );
    }

    private function object(ObjectNode $node, string $prefix): string
    {
        $number = $node->reference?->number;
        $summary = $prefix.'object ('.$this->escape($node->class).')'
            .(null !== $number ? ' '.$this->note('#'.$number) : '');
        if (ObjectState::Expanded !== $node->state) {
            return $this->block($summary.' '.$this->note($node->state->value));
        }

        $content = null !== $node->details ? $this->node($node->details) : '';

        if ([] !== $node->properties) {
            $content .= $this->block(
                'Properties'.$this->visibilityCounts($node->properties),
                implode('', array_map(fn(Property $property): string => $this->node(
                    $property->value,
                    $this->visibility($property->visibility).$this->key($property->name)
                        .($property->static ? $this->note('static').' ' : ''),
                ), $node->properties)),
            );
        }

        if (null !== $node->info) {
            $info = '';
            foreach ($node->info->labels() as $label => $value) {
                $info .= '<div>'.$label.': '.$this->escape($value).'</div>';
            }
            if (null !== $node->string) {
                $info .= '<div>String: '.$this->value('string', $node->string).'</div>';
            }
            $content .= $this->block('Class info', $info);
        }

        if ([] !== $node->constants) {
            $constants = '';
            foreach ($node->constants as $name => $value) {
                $constants .= $this->node($value, $this->key($name));
            }
            $content .= $this->block('Class constants'.$this->count(count($node->constants)), $constants);
        }

        if ([] !== $node->methods) {
            $content .= $this->block(
                'Methods'.$this->visibilityCounts($node->methods),
                implode('', array_map(fn(Method $method): string => $this->block(
                    $this->visibility($method->visibility).($method->static ? $this->note('static').' ' : '')
                        .$this->escape($method->signature),
                    $this->escape($method->description),
                ), $node->methods)),
            );
        }

        return $this->block($summary.$this->icon($node->info?->location), $content);
    }

    private function icon(?Location $location): string
    {
        $link = $this->link($location);

        return '' !== $link ? ' '.$link : '';
    }

    /**
     * @param list<Item> $items
     */
    private function items(array $items, int $omitted): string
    {
        return implode('', array_map(
            fn(Item $item): string => $this->node($item->value, null !== $item->key ? $this->key((string) $item->key) : ''),
            $items,
        )).($omitted > 0 ? '<div>'.$this->note('… '.Omission::items($omitted)).'</div>' : '');
    }

    /**
     * @param string $summary HTML that is always visible
     * @param string $content Collapsible HTML
     */
    private function block(string $summary, string $content = '', bool $open = false): string
    {
        if ('' === $content) {
            return '<div class="lb-block"><div class="lb-head">'.$summary.'</div></div>';
        }

        return '<details class="lb-block"'.($open || $this->expanded ? ' open' : '').'><summary class="lb-head">'
            .$summary.'</summary><div class="lb-body">'.$content.'</div></details>';
    }

    private function key(string $key): string
    {
        return '<span class="lb-label lb-key">'.$this->escape($key).'</span> ';
    }

    private function visibility(Visibility $visibility): string
    {
        return sprintf('<span class="lb-label lb-%s" title="%1$s">%s</span> ', $visibility->value, $visibility->symbol());
    }

    /**
     * @param list<Property>|list<Method> $members
     */
    private function visibilityCounts(array $members): string
    {
        $result = '';
        foreach (Visibility::cases() as $visibility) {
            $count = count(array_filter($members, static fn(Property|Method $member): bool => $visibility === $member->visibility));
            $result .= sprintf('<span class="lb-label lb-%s" title="%1$s">%d</span> ', $visibility->value, $count);
        }

        return '<span class="lb-right">'.$result.'</span>';
    }

    private function count(int $count): string
    {
        return '<span class="lb-right"><span class="lb-label">'.$count.'</span></span>';
    }

    private function value(string $type, string $value): string
    {
        return '<span class="lb-'.$type.'">'.$this->escape($value).'</span>';
    }

    private function note(string $text): string
    {
        return '<span class="lb-note">'.$this->escape($text).'</span>';
    }

    private function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE | ENT_DISALLOWED | ENT_HTML5, 'UTF-8');
    }
}

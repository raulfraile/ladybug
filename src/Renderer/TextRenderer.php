<?php

declare(strict_types=1);

namespace Ladybug\Renderer;

use Ladybug\Location;
use Ladybug\Node\ArrayNode;
use Ladybug\Node\CodeNode;
use Ladybug\Node\CollectionNode;
use Ladybug\Node\EnumNode;
use Ladybug\Node\ImageNode;
use Ladybug\Node\Node;
use Ladybug\Node\NoteNode;
use Ladybug\Node\ObjectNode;
use Ladybug\Node\ObjectState;
use Ladybug\Node\ResourceNode;
use Ladybug\Node\ScalarNode;
use Ladybug\Node\Visibility;
use Ladybug\Omission;

/**
 * Plain text. Also defines the layout of the console format, which only adds colours.
 *
 * @internal
 */
class TextRenderer implements Renderer
{
    private const string INDENT = '  ';

    #[\Override]
    public function render(array $nodes, ?Location $location = null, array $backtrace = []): string
    {
        $result = '';
        foreach ($nodes as $node) {
            $result .= $this->node($node, 1)."\n";
        }

        if (null !== $location) {
            $result .= "\n".$this->style('location', (string) $location)."\n";
        }

        if ([] !== $backtrace) {
            $result .= "\n".$this->heading('Backtrace')."\n";
            foreach ($backtrace as $frame) {
                $result .= self::INDENT.$this->escape($frame->function)
                    .(null !== $frame->location ? ' '.$this->style('location', (string) $frame->location) : '')."\n";
            }
        }

        return $result;
    }

    /**
     * Hook to add colours to the text, which is already escaped.
     */
    protected function style(string $style, string $text): string
    {
        return $text;
    }

    /**
     * @param int $depth Indentation of the nested lines
     */
    private function node(Node $node, int $depth): string
    {
        return match (true) {
            $node instanceof ScalarNode => $this->scalar($node),
            $node instanceof ArrayNode => $this->array($node, $depth),
            $node instanceof ObjectNode => $this->object($node, $depth),
            $node instanceof EnumNode => $this->enum($node),
            $node instanceof ResourceNode => $this->style('type', 'resource').'('.$this->escape($node->resourceType).')'
                .(null !== $node->details ? $this->line($depth).$this->node($node->details, $depth) : ''),
            $node instanceof CollectionNode => $this->collection($node, $depth),
            $node instanceof CodeNode => $this->heading($node->title).$this->line($depth)
                .$this->escape($node->content, $depth),
            $node instanceof ImageNode => $this->heading('Image').$this->line($depth)
                .sprintf('Dimensions: %dx%d', $node->width, $node->height),
            $node instanceof NoteNode => $this->style('note', $node->text),
            default => throw new \LogicException('Unsupported node '.$node::class),
        };
    }

    private function scalar(ScalarNode $node): string
    {
        return match ($node->type) {
            'null' => $this->style('null', 'null'),
            'string' => $this->style('type', 'string').'('.$node->length.') '
                .$this->style('string', '"'.$this->escape($node->text()).'"')
                .($node->omitted > 0 ? $this->style('note', '... '.Omission::characters($node->omitted)) : ''),
            default => $this->style('type', $node->type).' '.$this->style($node->type, $node->text())
                .(null !== $node->constant ? ' '.$this->style('note', '('.$node->constant.')') : ''),
        };
    }

    private function enum(EnumNode $node): string
    {
        $value = match (true) {
            is_string($node->value) => ' = '.$this->style('string', '"'.$this->escape($node->value).'"'),
            is_int($node->value) => ' = '.$this->style('int', (string) $node->value),
            default => '',
        };

        return $this->style('type', 'enum').'('.$node->class.'::'.$node->case.')'.$value;
    }

    private function array(ArrayNode $node, int $depth): string
    {
        $result = $this->style('type', 'array').'('.$node->length.')';
        if ($node->truncated) {
            return $result.' '.$this->style('note', '(max nesting level reached)');
        }

        foreach ($node->items as $item) {
            $result .= $this->line($depth).$this->named((string) $item->key, $item->value, $depth);
        }

        return $result.$this->omittedItems($node->omitted, $depth);
    }

    private function collection(CollectionNode $node, int $depth): string
    {
        $result = $this->heading($node->title);
        foreach ($node->items as $item) {
            $result .= $this->line($depth).(null !== $item->key
                ? $this->named((string) $item->key, $item->value, $depth)
                : $this->node($item->value, $depth + 1));
        }

        return $result.$this->omittedItems($node->omitted, $depth);
    }

    private function omittedItems(int $count, int $depth): string
    {
        return $count > 0 ? $this->line($depth).$this->style('note', '... '.Omission::items($count)) : '';
    }

    private function object(ObjectNode $node, int $depth): string
    {
        $number = $node->reference?->number;
        $result = $this->style('type', 'object').'('.$node->class.')'
            .(null !== $number ? ' '.$this->style('note', '#'.$number) : '');
        if (ObjectState::Expanded !== $node->state) {
            return $result.' '.$this->style('note', '('.$node->state->value.')');
        }

        $line = $this->line($depth);

        if (null !== $node->details) {
            $result .= $line.$this->node($node->details, $depth);
        }

        if ([] !== $node->properties) {
            $result .= $line.$this->heading('Properties');
            foreach ($node->properties as $property) {
                $result .= $line.$this->visibility($property->visibility, $property->static)
                    .$this->named($property->name, $property->value, $depth);
            }
        }

        if (null !== $node->info) {
            $result .= $line.$this->heading('Class info');
            foreach ($node->info->labels() as $label => $value) {
                $result .= $line.$label.': '.$this->escape($value);
            }
            if (null !== $node->string) {
                $result .= $line.'String: '.$this->style('string', '"'.$this->escape($node->string).'"');
            }
        }

        if ([] !== $node->constants) {
            $result .= $line.$this->heading('Constants');
            foreach ($node->constants as $name => $value) {
                $result .= $line.$this->named($name, $value, $depth);
            }
        }

        if ([] !== $node->methods) {
            $result .= $line.$this->heading('Methods');
            foreach ($node->methods as $method) {
                $result .= $line.$this->visibility($method->visibility, $method->static)
                    .$this->escape($method->signature);
            }
        }

        return $result;
    }

    private function named(string $name, Node $value, int $depth): string
    {
        return '['.$this->style('key', $this->escape($name)).']: '.$this->node($value, $depth + 1);
    }

    private function visibility(Visibility $visibility, bool $static): string
    {
        return $this->style($visibility->value, $visibility->symbol()).' '.($static ? 'static ' : '');
    }

    private function heading(string $title): string
    {
        return $this->style('heading', '>> '.$title);
    }

    private function line(int $depth): string
    {
        return "\n".str_repeat(self::INDENT, $depth);
    }

    /**
     * Makes control characters visible, as they could alter the terminal.
     *
     * @param int|null $depth Indentation of the lines after the first one
     */
    private function escape(string $text, ?int $depth = null): string
    {
        $text = (string) preg_replace_callback(
            '/[\x00-\x08\x0B-\x1F\x7F]|\xC2[\x80-\x9F]/',
            static fn(array $matches): string => sprintf('\x%02X', ord(substr($matches[0], -1))),
            mb_scrub($text, 'UTF-8'),
        );

        return null !== $depth ? str_replace("\n", $this->line($depth), $text) : $text;
    }
}

<?php

declare(strict_types=1);

namespace Ladybug;

use Ladybug\Inspector\Inspector;

class Dumper
{
    private const array DEFAULT_OPTIONS = [
        'format' => null,
        'array_max_nesting_level' => 9,
        'object_max_nesting_level' => 3,
        'expanded' => false,
        'silenced' => false,
        'backtrace' => false,
        'hide_secrets' => true,
        'max_string_length' => 10_000,
        'max_items' => 1_000,
        'summaries' => true,
    ];

    /** @var array{format: Format|null, array_max_nesting_level: int, object_max_nesting_level: int, expanded: bool, silenced: bool, backtrace: bool, hide_secrets: bool, max_string_length: int, max_items: int, summaries: bool} */
    private array $options = self::DEFAULT_OPTIONS;

    /** @var list<string> */
    private array $helpers = ['ladybug\dumper::dump'];

    /** @var list<Inspector> */
    private array $inspectors = [];

    /**
     * Returns the representation of one or more variables.
     */
    public function dump(mixed ...$variables): string
    {
        return $this->dumpAt(Location::detect($this->helpers), ...$variables);
    }

    /**
     * Like dump(), but shows the given location instead of detecting it.
     *
     * @param Location|null $location Null to not show any location
     */
    public function dumpAt(?Location $location, mixed ...$variables): string
    {
        if ($this->options['silenced']) {
            return '';
        }

        $analyzer = new Analyzer(
            $this->options['array_max_nesting_level'],
            $this->options['object_max_nesting_level'],
            $this->inspectors,
            $this->options['hide_secrets'],
            $this->options['max_string_length'],
            $this->options['max_items'],
            $this->options['summaries'],
        );
        $nodes = array_map($analyzer->analyze(...), array_values($variables));

        return ($this->options['format'] ?? Format::detect())
            ->renderer($this->options['expanded'])
            ->render($nodes, $location, $this->options['backtrace'] ? Frame::backtrace($this->helpers) : []);
    }

    /**
     * Registers a function that calls dump(), so that the location shown is where that function
     * was called.
     *
     * @param string $name Function, or method as Class::method
     */
    public function registerHelper(string $name): void
    {
        $this->helpers[] = strtolower(ltrim($name, '\\'));
    }

    /**
     * Adds an inspector, which will have priority over the built-in ones.
     *
     * If several support the same value, the first one is used.
     */
    public function addInspector(Inspector $inspector): void
    {
        $this->inspectors[] = $inspector;
    }

    /**
     * Replaces all the inspectors that were added. The built-in ones are not affected.
     */
    public function setInspectors(Inspector ...$inspectors): void
    {
        $this->inspectors = array_values($inspectors);
    }

    /**
     * @param Format|string|null $format Null to detect it from the environment
     */
    public function setFormat(Format|string|null $format): void
    {
        if (is_string($format)) {
            $format = Format::tryFrom($format) ?? throw new \InvalidArgumentException(sprintf(
                'Unknown format "%s". Available formats: %s.',
                $format,
                implode(', ', array_column(Format::cases(), 'value')),
            ));
        }

        $this->options['format'] = $format;
    }

    public function getFormat(): ?Format
    {
        return $this->options['format'];
    }

    public function setOption(string $name, mixed $value): void
    {
        switch ($name) {
            case 'format':
                if (null !== $value && !is_string($value) && !$value instanceof Format) {
                    throw $this->invalidValue($name, 'a format');
                }
                $this->setFormat($value);
                break;
            case 'array_max_nesting_level':
            case 'object_max_nesting_level':
                if (!is_int($value) || $value < 1) {
                    throw $this->invalidValue($name, 'a positive integer');
                }
                $this->options[$name] = $value;
                break;
            case 'max_string_length':
            case 'max_items':
                if (!is_int($value) || $value < 0) {
                    throw $this->invalidValue($name, 'a positive integer, or 0 for no limit');
                }
                $this->options[$name] = $value;
                break;
            case 'expanded':
            case 'silenced':
            case 'backtrace':
            case 'hide_secrets':
            case 'summaries':
                if (!is_bool($value)) {
                    throw $this->invalidValue($name, 'a boolean');
                }
                $this->options[$name] = $value;
                break;
            default:
                throw new \InvalidArgumentException(sprintf(
                    'Unknown option "%s". Available options: %s.',
                    $name,
                    implode(', ', array_keys(self::DEFAULT_OPTIONS)),
                ));
        }
    }

    public function getOption(string $name): mixed
    {
        return $this->options[$name] ?? null;
    }

    /**
     * Replaces all the options. Those not given return to their default value.
     *
     * @param array<string, mixed> $options
     */
    public function setOptions(array $options): void
    {
        $previous = $this->options;
        $this->options = self::DEFAULT_OPTIONS;

        try {
            foreach ($options as $name => $value) {
                $this->setOption($name, $value);
            }
        } catch (\InvalidArgumentException $e) {
            $this->options = $previous;

            throw $e;
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function getOptions(): array
    {
        return $this->options;
    }

    private function invalidValue(string $option, string $expected): \InvalidArgumentException
    {
        return new \InvalidArgumentException(sprintf('Option "%s" must be %s.', $option, $expected));
    }
}

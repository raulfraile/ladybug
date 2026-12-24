<?php

declare(strict_types=1);

namespace Ladybug;

/**
 * Place where a variable was dumped.
 */
final readonly class Location
{
    public function __construct(
        public string $file,
        public int $line,
    ) {}

    /**
     * Finds the outermost of the consecutive helper calls that led to the dump.
     *
     * @param list<string> $helpers Functions, or methods as Class::method
     */
    public static function detect(array $helpers): ?self
    {
        $location = null;

        foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS) as $frame) {
            $callable = (isset($frame['class']) ? $frame['class'].'::' : '').$frame['function'];

            if (in_array(strtolower($callable), $helpers, true)) {
                // Functions called by PHP itself, e.g. by array_map(), have no location
                if (isset($frame['file'], $frame['line'])) {
                    $location = new self($frame['file'], $frame['line']);
                }
            } elseif (null !== $location) {
                break;
            }
        }

        return $location;
    }

    /**
     * URL to open the file in an editor, if xdebug.file_link_format is set.
     */
    public function link(): ?string
    {
        // Without the Xdebug extension, only get_cfg_var() can read it
        $format = ini_get('xdebug.file_link_format') ?: get_cfg_var('xdebug.file_link_format');

        return is_string($format) && '' !== $format
            ? strtr($format, ['%f' => $this->file, '%l' => (string) $this->line])
            : null;
    }

    #[\Override]
    public function __toString(): string
    {
        return $this->file.':'.$this->line;
    }
}

<?php

declare(strict_types=1);

namespace Ladybug;

/**
 * Function call that led to a dump. Arguments are not kept, as they could contain secrets.
 *
 * @internal
 */
final readonly class Frame
{
    /**
     * @param Location|null $location Where it was called. Null if PHP itself did it
     */
    public function __construct(
        public string $function,
        public ?Location $location,
    ) {}

    /**
     * Calls that led to the dump, starting with the innermost one. Those of the dumper and its helpers are omitted.
     *
     * @param list<string> $helpers Functions, or methods as Class::method
     *
     * @return list<self>
     */
    public static function backtrace(array $helpers): array
    {
        $frames = [];
        $skip = [...$helpers, strtolower(self::class.'::backtrace'), strtolower(Dumper::class.'::dumpAt')];

        foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS) as $frame) {
            $class = $frame['class'] ?? '';
            $callable = ('' !== $class ? $class.'::' : '').$frame['function'];

            if ([] === $frames && in_array(strtolower($callable), $skip, true)) {
                continue;
            }

            $frames[] = new self(
                // The name of anonymous classes has a null byte followed by their location
                explode("\0", $class)[0].($frame['type'] ?? '').$frame['function'],
                isset($frame['file'], $frame['line']) ? new Location($frame['file'], $frame['line']) : null,
            );
        }

        return $frames;
    }
}

<?php

declare(strict_types=1);

namespace Ladybug\Renderer;

/**
 * Text with ANSI colours.
 *
 * @internal
 */
final class ConsoleRenderer extends TextRenderer
{
    private const array COLORS = [
        'type' => '1',
        'null' => '35',
        'bool' => '34',
        'int' => '31',
        'float' => '31',
        'string' => '32',
        'key' => '36',
        'heading' => '1;33',
        'note' => '2',
        'location' => '2',
        'public' => '32',
        'protected' => '33',
        'private' => '31',
    ];

    private readonly bool $colors;

    /**
     * @param bool|null $colors Null to use them only if the terminal supports them
     */
    public function __construct(?bool $colors = null)
    {
        $this->colors = $colors ?? self::supportsColors();
    }

    #[\Override]
    protected function style(string $style, string $text): string
    {
        if (!$this->colors || '' === $text) {
            return $text;
        }

        return "\e[".self::COLORS[$style].'m'.$text."\e[0m";
    }

    /**
     * @see https://no-color.org
     */
    private static function supportsColors(): bool
    {
        if ('' !== (string) getenv('NO_COLOR') || !defined('STDOUT') || !stream_isatty(STDOUT)) {
            return false;
        }

        return '\\' !== DIRECTORY_SEPARATOR || sapi_windows_vt100_support(STDOUT, true);
    }
}

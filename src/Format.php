<?php

declare(strict_types=1);

namespace Ladybug;

use Ladybug\Renderer\ConsoleRenderer;
use Ladybug\Renderer\HtmlRenderer;
use Ladybug\Renderer\JsonRenderer;
use Ladybug\Renderer\LlmRenderer;
use Ladybug\Renderer\Renderer;
use Ladybug\Renderer\TextRenderer;
use Ladybug\Renderer\ToonRenderer;
use Ladybug\Renderer\XmlRenderer;
use Ladybug\Renderer\YamlRenderer;

enum Format: string
{
    case Html = 'html';
    case Console = 'console';
    case Text = 'text';
    case Json = 'json';
    case Xml = 'xml';
    case Yaml = 'yaml';
    /** Plain values, in Token-Oriented Object Notation */
    case Toon = 'toon';
    /** Compact notation that keeps class names and visibility */
    case Llm = 'llm';

    /**
     * Best format for the current environment.
     *
     * @param array<mixed>|null $server Defaults to $_SERVER
     */
    public static function detect(string $sapi = PHP_SAPI, ?array $server = null): self
    {
        $server ??= $_SERVER;

        return match (true) {
            in_array($sapi, ['cli', 'phpdbg'], true) => self::Console,
            'XMLHttpRequest' === ($server['HTTP_X_REQUESTED_WITH'] ?? null) => self::Text,
            default => self::Html,
        };
    }

    public function renderer(bool $expanded = false): Renderer
    {
        return match ($this) {
            self::Html => new HtmlRenderer($expanded),
            self::Console => new ConsoleRenderer(),
            self::Text => new TextRenderer(),
            self::Json => new JsonRenderer(),
            self::Xml => new XmlRenderer(),
            self::Yaml => new YamlRenderer(),
            self::Toon => new ToonRenderer(),
            self::Llm => new LlmRenderer(),
        };
    }
}

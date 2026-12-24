<?php

declare(strict_types=1);

namespace Ladybug\Renderer;

/**
 * Editor that opens the links to files, recognised by the scheme of the URL.
 *
 * @internal
 */
final readonly class Editor
{
    /** Name, abbreviation and colour, by scheme */
    private const array EDITORS = [
        'cursor' => ['Cursor', 'Cu', '#111'],
        'emacs' => ['Emacs', 'Em', '#7f5ab6'],
        'idea' => ['IntelliJ IDEA', 'IJ', '#c2185b'],
        'jetbrains' => ['JetBrains', 'JB', '#000'],
        'mvim' => ['MacVim', 'Vi', '#117a2b'],
        'netbeans' => ['NetBeans', 'NB', '#1b6ac6'],
        'nova' => ['Nova', 'No', '#1c7a3e'],
        'phpstorm' => ['PhpStorm', 'PS', '#7b2ff2'],
        'subl' => ['Sublime Text', 'ST', '#b35c00'],
        'sublime' => ['Sublime Text', 'ST', '#b35c00'],
        'txmt' => ['TextMate', 'TM', '#7a3fa0'],
        'vscode' => ['VS Code', 'VS', '#0069ba'],
        'vscode-insiders' => ['VS Code Insiders', 'VS', '#0e7a66'],
        'vscodium' => ['VSCodium', 'VC', '#2368c4'],
        'windsurf' => ['Windsurf', 'Wi', '#0b7a75'],
        'zed' => ['Zed', 'Ze', '#084ccf'],
    ];

    private function __construct(
        public string $name,
        public string $abbreviation,
        public string $color,
    ) {}

    public static function fromUrl(string $url): self
    {
        $scheme = strtolower((string) strstr($url, '://', true));

        return new self(...self::EDITORS[$scheme] ?? ['editor', "\u{2197}", '#555']);
    }
}

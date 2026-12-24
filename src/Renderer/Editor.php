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
    /** Name, colour, and logo or initials, by scheme */
    private const array EDITORS = [
        'cursor' => ['Cursor', '#000', 'cursor.svg'],
        'emacs' => ['Emacs', '#7f5ab6', 'Em'],
        'idea' => ['IntelliJ IDEA', '#000', 'idea.svg'],
        'jetbrains' => ['JetBrains', '#000', 'jetbrains.svg'],
        'mvim' => ['MacVim', '#019733', 'vim.svg'],
        'netbeans' => ['NetBeans', '#1b6ac6', 'NB'],
        'nova' => ['Nova', '#1c7a3e', 'No'],
        'phpstorm' => ['PhpStorm', '#000', 'phpstorm.svg'],
        'subl' => ['Sublime Text', '#ff9800', 'sublime.svg'],
        'sublime' => ['Sublime Text', '#ff9800', 'sublime.svg'],
        'txmt' => ['TextMate', '#7a3fa0', 'TM'],
        'vscode' => ['VS Code', '#007acc', 'vscode.svg'],
        'vscode-insiders' => ['VS Code Insiders', '#0e7a66', 'vscode.svg'],
        'vscodium' => ['VSCodium', '#2f80ed', 'vscodium.svg'],
        'windsurf' => ['Windsurf', '#0b100f', 'windsurf.svg'],
        'zed' => ['Zed', '#084ccf', 'zed.svg'],
    ];

    private function __construct(
        public string $name,
        private string $color,
        private string $icon,
    ) {}

    public static function fromUrl(string $url): self
    {
        $scheme = strtolower((string) strstr($url, '://', true));

        return new self(...self::EDITORS[$scheme] ?? ['editor', '#555', '&#8599;']);
    }

    /**
     * HTML of the icon. Logos are in the CSS, so that they are only once in each dump.
     */
    public function icon(): string
    {
        return '<span class="lb-editor">'.($this->hasLogo() ? '' : $this->icon).'</span>';
    }

    public function css(): string
    {
        if (!$this->hasLogo()) {
            return '.ladybug .lb-editor{background:'.$this->color.'}';
        }

        $svg = str_replace('<svg ', '<svg fill="'.$this->color.'" ', (string) file_get_contents(__DIR__.'/icons/'.$this->icon));

        return '.ladybug .lb-editor{width:16px;height:16px;vertical-align:-3px;background:#fff url(data:image/svg+xml;base64,'
            .base64_encode($svg).') center/12px no-repeat}';
    }

    private function hasLogo(): bool
    {
        return str_ends_with($this->icon, '.svg');
    }
}

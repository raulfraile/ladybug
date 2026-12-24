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
    /** Name and icon, by scheme */
    private const array EDITORS = [
        'antigravity' => ['Antigravity', 'antigravity'],
        'codebuddy' => ['CodeBuddy', 'codebuddy'],
        'cursor' => ['Cursor', 'cursor'],
        'devin' => ['Devin', 'devin'],
        'emacs' => ['Emacs', 'emacs'],
        'idea' => ['IntelliJ IDEA', 'intellij'],
        'jetbrains' => ['JetBrains', 'jetbrains'],
        'kiro' => ['Kiro', 'kiro'],
        'mvim' => ['MacVim', 'vim'],
        'netbeans' => ['NetBeans', 'netbeans'],
        'nvim' => ['Neovim', 'neovim'],
        'phpstorm' => ['PhpStorm', 'phpstorm'],
        'qoder' => ['Qoder', 'qoder'],
        'subl' => ['Sublime Text', 'sublime'],
        'sublime' => ['Sublime Text', 'sublime'],
        'trae' => ['Trae', 'trae'],
        'trae-cn' => ['Trae', 'trae'],
        'vscode' => ['VS Code', 'vscode'],
        'vscode-insiders' => ['VS Code Insiders', 'vscode-insiders'],
        'vscodium' => ['VSCodium', 'vscodium'],
        'windsurf' => ['Windsurf', 'windsurf'],
        'zed' => ['Zed', 'zed'],
    ];

    private function __construct(
        public string $name,
        private string $icon,
    ) {}

    public static function fromUrl(string $url): self
    {
        $scheme = strtolower((string) strstr($url, '://', true));

        return new self(...self::EDITORS[$scheme] ?? ['editor', 'link']);
    }

    /**
     * Style of the icon, which is only once in each dump.
     */
    public function css(): string
    {
        $svg = (string) file_get_contents(__DIR__.'/icons/'.$this->icon.'.svg');

        return '.ladybug .lb-editor{background-image:url(data:image/svg+xml;base64,'.base64_encode($svg).')}';
    }
}

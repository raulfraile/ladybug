<?php

declare(strict_types=1);

namespace Ladybug\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class LocationTest extends TestCase
{
    public function testLink(): void
    {
        self::assertSame('phpstorm://open?file=/a b.php&line=12', $this->link('phpstorm://open?file=%f&line=%l'));
        self::assertSame('', $this->link(''));
    }

    #[DataProvider('editors')]
    public function testEditorIcons(string $format, string $name, string $icon): void
    {
        $html = $this->runWith($format, 'echo new Ladybug\Renderer\HtmlRenderer()->render([
            new Ladybug\Analyzer()->analyze(new Ladybug\Tests\Classes\Point(1, 2)),
            new Ladybug\Analyzer()->analyze(Ladybug\Tests\Classes\Suit::cases()[0]),
            new Ladybug\Analyzer()->analyze(new ArrayObject()),
        ], new Ladybug\Location("/a b.php", 12));');

        // Point, Suit and the location. Built-in classes have no file
        self::assertSame(3, substr_count($html, '<a '));
        self::assertSame(3, substr_count($html, ' title="Open in '.$name.'">'));
        self::assertSame(3, substr_count($html, '>'.$icon.'</span></a>'));
        $line = new \ReflectionClass(Classes\Point::class)->getStartLine();
        self::assertStringContainsString('Classes/Point.php:'.$line.'"', $html);
        self::assertStringContainsString('/a b.php:12"', $html);
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function editors(): iterable
    {
        yield 'PhpStorm' => ['phpstorm://%f:%l', 'PhpStorm', 'PS'];
        yield 'VS Code' => ['vscode://file/%f:%l', 'VS Code', 'VS'];
        yield 'uppercase' => ['ZED://file/%f:%l', 'Zed', 'Ze'];
        yield 'unknown' => ['http://localhost/%f:%l', 'editor', '&#8599;'];
    }

    public function testNoLinksWithoutTheSetting(): void
    {
        self::assertStringNotContainsString('<a ', $this->runWith('', 'echo new Ladybug\Renderer\HtmlRenderer()->render(
            [new Ladybug\Analyzer()->analyze(new Ladybug\Tests\Classes\Point(1, 2))],
            new Ladybug\Location("/a b.php", 12),
        );'));
    }

    private function link(string $format): string
    {
        return $this->runWith($format, 'echo new Ladybug\Location("/a b.php", 12)->link();');
    }

    /**
     * The setting can't be changed at runtime without the Xdebug extension, so another process is needed.
     */
    private function runWith(string $format, string $code): string
    {
        $process = proc_open([
            PHP_BINARY,
            '-d', 'xdebug.file_link_format="'.$format.'"',
            '-r', 'require $argv[1]; '.$code,
            '--', __DIR__.'/../vendor/autoload.php',
        ], [1 => ['pipe', 'w']], $pipes);
        self::assertIsResource($process);
        $output = (string) stream_get_contents($pipes[1]);
        self::assertSame(0, proc_close($process));

        return $output;
    }
}

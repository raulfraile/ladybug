<?php

declare(strict_types=1);

namespace Ladybug\Tests;

use PHPUnit\Framework\TestCase;

final class LocationTest extends TestCase
{
    public function testLink(): void
    {
        self::assertSame('phpstorm://open?file=/a b.php&line=12', $this->link('phpstorm://open?file=%f&line=%l'));
        self::assertSame('', $this->link(''));
    }

    /**
     * The setting can't be changed at runtime without the Xdebug extension, so another process is needed.
     */
    private function link(string $format): string
    {
        $process = proc_open([
            PHP_BINARY,
            '-d', 'xdebug.file_link_format="'.$format.'"',
            '-r', 'require $argv[1]; echo new Ladybug\Location("/a b.php", 12)->link();',
            '--', __DIR__.'/../vendor/autoload.php',
        ], [1 => ['pipe', 'w']], $pipes);
        self::assertIsResource($process);
        $output = (string) stream_get_contents($pipes[1]);
        self::assertSame(0, proc_close($process));

        return $output;
    }
}

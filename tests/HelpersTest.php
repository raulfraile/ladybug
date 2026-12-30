<?php

declare(strict_types=1);

namespace Ladybug\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class HelpersTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function dieHelpers(): iterable
    {
        foreach (['ladybug_dump_die', 'ldd', 'ladybug_dump_class_die', 'ldcd'] as $helper) {
            yield $helper => [$helper];
        }
    }

    #[DataProvider('dieHelpers')]
    public function testDie(string $helper): void
    {
        [$output, $code] = $this->execute($helper.'("foo"); echo "reached";');

        self::assertStringContainsString('foo', $output);
        self::assertStringNotContainsString('reached', $output);
        self::assertSame(1, $code);
    }

    #[DataProvider('dieHelpers')]
    public function testDieIsIgnoredIfSilenced(string $helper): void
    {
        self::assertSame(['reached', 0], $this->execute('ladybug_set_option("silenced", true); '.$helper.'("foo"); echo "reached";'));
    }

    /**
     * Runs the code in another process, as it may terminate it.
     *
     * @return array{string, int} Output and exit code
     */
    private function execute(string $code): array
    {
        $code = 'require '.var_export(dirname(__DIR__).'/vendor/autoload.php', true).'; '.$code;
        exec(escapeshellarg(PHP_BINARY).' -r '.escapeshellarg($code), $output, $exitCode);

        return [implode("\n", $output), $exitCode];
    }
}

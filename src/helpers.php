<?php

declare(strict_types=1);

use Ladybug\Dumper;
use Ladybug\Format;

/**
 * Dumper shared by all the helpers.
 */
function getLadybug(): Dumper
{
    static $ladybug = null;

    if (!$ladybug instanceof Dumper) {
        $ladybug = new Dumper();
        $helpers = [
            'ladybug_dump', 'ladybug_dump_die', 'ladybug_dump_class', 'ladybug_dump_class_die',
            'ld', 'ldd', 'ldc', 'ldcd',
        ];
        foreach ($helpers as $helper) {
            $ladybug->registerHelper($helper);
        }
    }

    return $ladybug;
}

function ladybug_set_format(Format|string|null $format): void
{
    getLadybug()->setFormat($format);
}

function ladybug_set_option(string $name, mixed $value): void
{
    getLadybug()->setOption($name, $value);
}

/**
 * @param array<string, mixed> $options
 */
function ladybug_set_options(array $options): void
{
    foreach ($options as $name => $value) {
        ladybug_set_option($name, $value);
    }
}

/**
 * Dumps one or more variables.
 */
function ladybug_dump(mixed ...$variables): void
{
    echo getLadybug()->dump(...$variables);
}

/**
 * Dumps one or more variables and terminates the script. If Ladybug is silenced, it does nothing.
 */
function ladybug_dump_die(mixed ...$variables): void
{
    if (true === getLadybug()->getOption('silenced')) {
        return;
    }

    ladybug_dump(...$variables);
    exit(1);
}

/**
 * Dumps one or more variables without the contents of objects.
 */
function ladybug_dump_class(mixed ...$variables): void
{
    $ladybug = getLadybug();
    $options = $ladybug->getOptions();
    $ladybug->setOption('object_max_nesting_level', 1);

    try {
        ladybug_dump(...$variables);
    } finally {
        $ladybug->setOptions($options);
    }
}

/**
 * Dumps one or more variables without the contents of objects and terminates the script. If Ladybug is silenced, it does
 * nothing.
 */
function ladybug_dump_class_die(mixed ...$variables): void
{
    if (true === getLadybug()->getOption('silenced')) {
        return;
    }

    ladybug_dump_class(...$variables);
    exit(1);
}

if (!function_exists('ld')) {
    /** Shortcut for ladybug_dump(). */
    function ld(mixed ...$variables): void
    {
        ladybug_dump(...$variables);
    }
}

if (!function_exists('ldd')) {
    /** Shortcut for ladybug_dump_die(). */
    function ldd(mixed ...$variables): void
    {
        ladybug_dump_die(...$variables);
    }
}

if (!function_exists('ldc')) {
    /** Shortcut for ladybug_dump_class(). */
    function ldc(mixed ...$variables): void
    {
        ladybug_dump_class(...$variables);
    }
}

if (!function_exists('ldcd')) {
    /** Shortcut for ladybug_dump_class_die(). */
    function ldcd(mixed ...$variables): void
    {
        ladybug_dump_class_die(...$variables);
    }
}

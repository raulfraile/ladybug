<?php

declare(strict_types=1);

$finder = PhpCsFixer\Finder::create()
    ->in(array_map(static fn(string $directory): string => __DIR__.'/'.$directory, ['src', 'tests', 'examples']))
    ->append([__FILE__]);

return new PhpCsFixer\Config()
    ->setRiskyAllowed(true)
    ->setRules([
        '@PER-CS' => true,
        '@PHP84Migration' => true,
        'declare_strict_types' => true,
        'no_unused_imports' => true,
        'ordered_imports' => true,
        // PER does not define it
        'concat_space' => ['spacing' => 'none'],
    ])
    ->setFinder($finder);

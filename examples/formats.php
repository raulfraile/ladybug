<?php

declare(strict_types=1);

require_once __DIR__.'/../vendor/autoload.php';

$users = [
    ['id' => 1, 'name' => 'Raul', 'email' => 'raul@example.com', 'active' => true],
    ['id' => 2, 'name' => 'John', 'email' => 'john@example.com', 'active' => false],
];

$dumper = new Ladybug\Dumper();

foreach (Ladybug\Format::cases() as $format) {
    $dumper->setFormat($format);
    echo "\n--- ", $format->value, " ---\n", $dumper->dump($users), "\n";
}

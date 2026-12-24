<?php

declare(strict_types=1);

require_once __DIR__.'/../vendor/autoload.php';

$users = [
    ['name' => 'Raul', 'age' => 29, 'languages' => ['Spanish', 'English']],
    ['name' => 'John', 'age' => 27, 'languages' => ['English']],
];

ladybug_dump($users);

<?php

declare(strict_types=1);

require_once __DIR__.'/../vendor/autoload.php';

ladybug_dump(fopen(__DIR__.'/../composer.json', 'rb'));

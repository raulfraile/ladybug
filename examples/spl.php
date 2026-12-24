<?php

declare(strict_types=1);

require_once __DIR__.'/../vendor/autoload.php';

$numbers = [10, 15, 1, 56, 3];

$maxHeap = new SplMaxHeap();
$minHeap = new SplMinHeap();
$stack = new SplStack();
$queue = new SplQueue();

foreach ($numbers as $number) {
    $maxHeap->insert($number);
    $minHeap->insert($number);
    $stack->push($number);
    $queue->enqueue($number);
}

ladybug_dump($maxHeap, $minHeap, $stack, $queue);

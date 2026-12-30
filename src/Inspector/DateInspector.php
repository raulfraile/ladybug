<?php

declare(strict_types=1);

namespace Ladybug\Inspector;

use Ladybug\Node\CollectionNode;
use Ladybug\Node\Item;
use Ladybug\Node\Node;

/**
 * Date and time zone, which PHP does not expose as properties.
 *
 * @internal
 */
final class DateInspector implements Inspector
{
    private const string FORMAT = 'Y-m-d\TH:i:s.uP';

    #[\Override]
    public function inspect(mixed $value, \Closure $analyze): ?Node
    {
        if ($value instanceof \DateTimeInterface) {
            // Subclasses may override format()
            $date = \DateTimeImmutable::createFromInterface($value);

            return new CollectionNode('Date', [
                new Item('date', $analyze($date->format(self::FORMAT))),
                new Item('timezone', $analyze($date->getTimezone()->getName())),
            ]);
        }

        if ($value instanceof \DateTimeZone) {
            return new CollectionNode('Time zone', [
                new Item('name', $analyze(new \DateTimeImmutable('now', $value)->getTimezone()->getName())),
            ]);
        }

        // Subclasses may have other properties
        return match (get_debug_type($value)) {
            \DateInterval::class => $this->interval($value, $analyze),
            \DatePeriod::class => $this->period($value, $analyze),
            default => null,
        };
    }

    /**
     * @param \Closure(mixed): Node $analyze
     */
    private function interval(\DateInterval $interval, \Closure $analyze): Node
    {
        $items = [new Item('interval', $analyze($this->describe($interval)))];
        if (is_int($interval->days)) {
            $items[] = new Item('total days', $analyze($interval->days));
        }

        return new CollectionNode('Interval', $items);
    }

    /**
     * @param \DatePeriod<\DateTimeInterface, \DateTimeInterface|null, int|null> $period
     * @param \Closure(mixed): Node                                            $analyze
     */
    private function period(\DatePeriod $period, \Closure $analyze): Node
    {
        $data = [
            'start' => $period->getStartDate()->format(self::FORMAT),
            'end' => $period->getEndDate()?->format(self::FORMAT),
            'recurrences' => $period->getRecurrences(),
            'interval' => $this->describe($period->getDateInterval()),
            'includes start' => $period->include_start_date,
            'includes end' => $period->include_end_date,
        ];
        $data = array_filter($data, static fn(string|int|bool|null $item): bool => null !== $item);

        return new CollectionNode('Period', array_map(
            static fn(string $key, string|int|bool $item): Item => new Item($key, $analyze($item)),
            array_keys($data),
            $data,
        ));
    }

    /**
     * For example, "1 day 2 hours".
     */
    private function describe(\DateInterval $interval): string
    {
        // Only those created from a relative text have it
        $text = get_object_vars($interval)['date_string'] ?? null;
        if (is_string($text)) {
            return $text;
        }

        $parts = [];
        foreach ([
            'year' => $interval->y,
            'month' => $interval->m,
            'day' => $interval->d,
            'hour' => $interval->h,
            'minute' => $interval->i,
            'second' => round($interval->s + $interval->f, 6),
        ] as $unit => $number) {
            if (0 !== $number && 0.0 !== $number) {
                $parts[] = $number.' '.$unit.(1.0 === abs((float) $number) ? '' : 's');
            }
        }
        $text = implode(' ', $parts);

        return match (true) {
            '' === $text => '0 seconds',
            1 === $interval->invert => '- '.$text,
            default => $text,
        };
    }
}

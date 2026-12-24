<?php

declare(strict_types=1);

namespace Ladybug;

/**
 * Encoder for Token-Oriented Object Notation, with the default options (comma, 2 spaces).
 *
 * Objects are represented by stdClass or by arrays that are not lists.
 *
 * toon-spec: 4.4
 *
 * @see https://github.com/toon-format/spec/blob/main/SPEC.md
 *
 * @internal
 */
final class Toon
{
    /**
     * @throws \InvalidArgumentException If a string is not valid UTF-8 or a value is not supported
     */
    public static function encode(mixed $value): string
    {
        $value = self::normalize($value);

        if ($value instanceof \stdClass) {
            $fields = (array) $value;
            $header = self::keyedFields($fields);

            return implode("\n", null !== $header
                ? self::keyedLines('', $header, $fields)
                : self::objectLines($fields));
        }

        if (is_array($value)) {
            return [] === $value ? '[]' : implode("\n", self::arrayLines('', $value, true));
        }

        // A leading byte-order mark would be lost
        return is_string($value) && str_starts_with($value, "\u{FEFF}") ? self::quote($value) : self::primitive($value);
    }

    /**
     * Checks the values and converts all the objects to stdClass, so that arrays are always lists.
     */
    private static function normalize(mixed $value): mixed
    {
        if (is_array($value) && array_is_list($value)) {
            return array_map(self::normalize(...), $value);
        }

        if (is_array($value) || $value instanceof \stdClass) {
            $fields = (array) $value;
            // The names only need the check
            array_map(self::normalize(...), array_keys($fields));

            return (object) array_map(self::normalize(...), $fields);
        }

        if (null !== $value && !is_scalar($value)) {
            throw new \InvalidArgumentException(sprintf('Cannot encode %s as TOON.', get_debug_type($value)));
        }

        if (is_string($value) && !mb_check_encoding($value, 'UTF-8')) {
            throw new \InvalidArgumentException('TOON strings must be valid UTF-8.');
        }

        return $value;
    }

    /**
     * @param array<mixed> $fields
     *
     * @return list<string>
     */
    private static function objectLines(array $fields): array
    {
        $lines = [];
        foreach ($fields as $name => $value) {
            $key = self::key((string) $name);

            if ($value instanceof \stdClass) {
                $nested = (array) $value;
                $header = self::keyedFields($nested);
                array_push($lines, ...null !== $header
                    ? self::keyedLines($key, $header, $nested)
                    : [$key.':', ...self::indent(self::objectLines($nested))]);
            } elseif (is_array($value)) {
                array_push($lines, ...[] === $value ? [$key.': []'] : self::arrayLines($key, $value, true));
            } else {
                $lines[] = $key.': '.self::primitive($value);
            }
        }

        return $lines;
    }

    /**
     * @param string       $key     Already encoded, empty for root arrays and arrays in lists
     * @param array<mixed> $items
     * @param bool         $tabular Whether the position allows the tabular form
     *
     * @return non-empty-list<string>
     */
    private static function arrayLines(string $key, array $items, bool $tabular): array
    {
        $header = $key.'['.count($items).']';

        if (array_all($items, static fn(mixed $item): bool => null === $item || is_scalar($item))) {
            return [rtrim($header.': '.implode(',', array_map(self::primitive(...), $items)), ' ')];
        }

        $fields = $tabular ? self::fields($items) : null;
        if (null !== $fields) {
            $rows = array_map(static fn(mixed $item): string => self::row($fields, $item), array_values($items));

            return [$header.self::fieldList($fields).':', ...self::indent($rows)];
        }

        $lines = [];
        foreach ($items as $item) {
            $itemLines = match (true) {
                $item instanceof \stdClass => self::objectLines((array) $item),
                is_array($item) => self::arrayLines('', $item, false),
                default => [self::primitive($item)],
            };

            if ([] === $itemLines) {
                $lines[] = '-';
                continue;
            }

            $lines[] = '- '.array_shift($itemLines);
            // The items of an array without key are relative to the hyphen, and the fields of an object to its content
            array_push($lines, ...is_array($item) ? $itemLines : self::indent($itemLines));
        }

        return [$header.':', ...self::indent($lines)];
    }

    /**
     * @param array<mixed> $entries
     *
     * @return array<string, mixed>|null
     */
    private static function keyedFields(array $entries): ?array
    {
        return count($entries) >= 2 ? self::fields($entries) : null;
    }

    /**
     * @param array<string, mixed> $fields
     * @param array<mixed>         $entries
     *
     * @return non-empty-list<string>
     */
    private static function keyedLines(string $key, array $fields, array $entries): array
    {
        $rows = [];
        foreach ($entries as $name => $entry) {
            $rows[] = self::key((string) $name).': '.self::row($fields, $entry);
        }

        return [$key.'['.count($entries).':]'.self::fieldList($fields).':', ...self::indent($rows)];
    }

    /**
     * Common fields of a list of uniform objects.
     *
     * @param array<mixed> $rows
     *
     * @return array<string, mixed>|null Nested fields, or null for primitives, by name.
     *                                   Null if the objects are not uniform.
     */
    private static function fields(array $rows): ?array
    {
        $rows = array_map(static fn(mixed $row): array => $row instanceof \stdClass ? (array) $row : [], $rows);
        $first = reset($rows) ?: [];

        foreach ($rows as $row) {
            if ([] === $row || count($row) !== count($first) || [] !== array_diff_key($row, $first)) {
                return null;
            }
        }

        $fields = [];
        foreach (array_keys($first) as $name) {
            $column = array_map(static fn(array $row): mixed => $row[$name], $rows);

            if (array_all($column, static fn(mixed $value): bool => null === $value || is_scalar($value))) {
                $fields['.'.$name] = null;
                continue;
            }

            $nested = self::fields($column);
            if (null === $nested) {
                return null;
            }
            $fields['.'.$name] = $nested;
        }

        return $fields;
    }

    /**
     * @param array<mixed> $fields
     */
    private static function fieldList(array $fields): string
    {
        $names = [];
        foreach ($fields as $name => $nested) {
            $names[] = self::key(substr($name, 1)).(is_array($nested) ? self::fieldList($nested) : '');
        }

        return '{'.implode(',', $names).'}';
    }

    /**
     * @param array<mixed> $fields
     */
    private static function row(array $fields, mixed $row): string
    {
        $row = (array) $row;
        $cells = [];
        foreach ($fields as $name => $nested) {
            $value = $row[substr($name, 1)];
            $cells[] = is_array($nested) ? self::row($nested, $value) : self::primitive($value);
        }

        return implode(',', $cells);
    }

    /**
     * @param list<string> $lines
     *
     * @return list<string>
     */
    private static function indent(array $lines): array
    {
        return array_map(static fn(string $line): string => '  '.$line, $lines);
    }

    private static function key(string $key): string
    {
        return preg_match('/^[A-Za-z_][A-Za-z0-9_.]*$/D', $key) ? $key : self::quote($key);
    }

    private static function primitive(mixed $value): string
    {
        return match (true) {
            is_string($value) => self::needsQuotes($value) ? self::quote($value) : $value,
            is_float($value) => self::float($value),
            default => json_encode($value, JSON_THROW_ON_ERROR),
        };
    }

    private static function needsQuotes(string $value): bool
    {
        return in_array($value, ['', 'true', 'false', 'null'], true)
            || 1 === preg_match('/^[ \t#-]|[ \t]$|[:"\\\\\[\]{},\x00-\x1F]/D', $value)
            || 1 === preg_match('/^[+-]?[0-9]+(?:\.[0-9]+)?(?:e[+-]?[0-9]+)?$/iD', $value);
    }

    private static function quote(string $value): string
    {
        $escaped = preg_replace_callback(
            '/[\\\\"\x00-\x1F]/',
            static fn(array $matches): string => match ($matches[0]) {
                '\\' => '\\\\',
                '"' => '\\"',
                "\n" => '\\n',
                "\r" => '\\r',
                "\t" => '\\t',
                default => sprintf('\\u%04x', ord($matches[0])),
            },
            $value,
        );

        return '"'.$escaped.'"';
    }

    private static function float(float $value): string
    {
        if (!is_finite($value)) {
            return 'null';
        }

        if (0.0 === $value) {
            return '0';
        }

        [$mantissa, $exponent] = explode('e', self::shortest($value));
        $exponent = (int) $exponent;
        $sign = $value < 0 ? '-' : '';
        $digits = rtrim(str_replace(['-', '.'], '', $mantissa), '0');

        if (abs($value) < 1e-6 || abs($value) >= 1e21) {
            $fraction = substr($digits, 1);

            return sprintf('%s%s%se%+d', $sign, $digits[0], '' !== $fraction ? '.'.$fraction : '', $exponent);
        }

        if ($exponent < 0) {
            return $sign.'0.'.str_repeat('0', -$exponent - 1).$digits;
        }

        $integer = str_pad(substr($digits, 0, $exponent + 1), $exponent + 1, '0');
        $fraction = substr($digits, $exponent + 1);

        return $sign.$integer.('' !== $fraction ? '.'.$fraction : '');
    }

    /**
     * Scientific notation with the fewest digits that identify the number, e.g. -1.5e-7.
     */
    private static function shortest(float $value): string
    {
        for ($precision = 0; $precision < 17; ++$precision) {
            $candidate = sprintf('%.'.$precision.'e', $value);
            if ((float) $candidate === $value) {
                return $candidate;
            }
        }

        return sprintf('%.17e', $value);
    }
}

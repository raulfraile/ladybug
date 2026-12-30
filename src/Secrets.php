<?php

declare(strict_types=1);

namespace Ladybug;

/**
 * Recognises passwords, tokens, keys... It is a safety net: secrets with other names or inside texts are not detected.
 *
 * @internal
 */
final class Secrets
{
    public const string HIDDEN = 'hidden';

    /** End of the names, in lower case and with their words separated by underscores */
    private const string NAMES = '/(?:^|_)(?:password|password_confirmation|passwd|pwd|pw|passphrase|secret|token'
        .'|(?:db|user|smtp|mail)_?pass|(?:api|access|private|secret)_?key|credentials|authorization)_?\d*$/D';

    /**
     * Whether a variable, property, array key... seems to contain a secret.
     */
    public static function isName(string $name): bool
    {
        $words = (string) preg_replace('/(?<=[a-z0-9])(?=[A-Z])|(?<=[A-Z])(?=[A-Z][a-z])|[^A-Za-z0-9]+/', '_', $name);

        return 1 === preg_match(self::NAMES, strtolower($words));
    }

    /**
     * Whether the value has to be hidden, once known that it is a secret. Seeing that it is empty is useful to debug.
     */
    public static function isValue(mixed $value): bool
    {
        return (is_string($value) || is_int($value) || is_float($value) || is_array($value))
            && '' !== $value && [] !== $value;
    }

    public static function isParameter(\ReflectionParameter $parameter): bool
    {
        return self::isName($parameter->getName()) || [] !== $parameter->getAttributes(\SensitiveParameter::class);
    }

    /**
     * Removes the passwords of URLs and the arguments of stack traces.
     */
    public static function clean(string $text): string
    {
        return (string) preg_replace(
            ['~(://[^\s/?#:@]*:)[^\s/?#]+(?=@)~', '/^(#\d+ (?:.*?\(\d+\)|\[internal function\]): [^(\n]*)\(.+\)$/m'],
            ['$1***', '$1(...)'],
            $text,
        );
    }

    /**
     * Whether a property is marked as sensitive, whatever its name.
     */
    public static function isProperty(\ReflectionProperty $property): bool
    {
        $class = $property->getDeclaringClass();
        if (\SensitiveParameterValue::class === $class->getName()) {
            return true;
        }

        // PHP does not copy #[\SensitiveParameter] to promoted properties
        return $property->isPromoted() && array_any(
            $class->getConstructor()?->getParameters() ?? [],
            static fn(\ReflectionParameter $parameter): bool => $parameter->getName() === $property->getName()
                && [] !== $parameter->getAttributes(\SensitiveParameter::class),
        );
    }
}

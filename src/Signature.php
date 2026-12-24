<?php

declare(strict_types=1);

namespace Ladybug;

/**
 * Formats functions as they would be written in PHP.
 *
 * @internal
 */
final class Signature
{
    /**
     * @param bool $hideSecrets Whether to hide the default values of passwords, tokens...
     */
    public static function of(\ReflectionFunctionAbstract $function, bool $hideSecrets = false): string
    {
        $name = $function->isClosure() ? 'function' : $function->getShortName();
        $parameters = implode(', ', array_map(
            static fn(\ReflectionParameter $parameter): string => self::parameter($parameter, $hideSecrets),
            $function->getParameters(),
        ));
        $returnType = $function->getReturnType() ?? $function->getTentativeReturnType();

        return $name.'('.$parameters.')'.(null !== $returnType ? ': '.$returnType : '');
    }

    private static function parameter(\ReflectionParameter $parameter, bool $hideSecrets): string
    {
        $result = null !== $parameter->getType() ? $parameter->getType().' ' : '';
        $result .= $parameter->isPassedByReference() ? '&' : '';
        $result .= $parameter->isVariadic() ? '...' : '';
        $result .= '$'.$parameter->getName();

        // getDefaultValue() would evaluate the expression, e.g. "new Foo()"
        if (preg_match('/ = (.*) \]$/s', (string) $parameter, $matches)) {
            $default = 'NULL' === $matches[1] ? 'null' : $matches[1];
            if ($hideSecrets) {
                // Constants, null, booleans and empty values are not secrets
                $isLiteral = 1 === preg_match("/^(?!''$|\[\]$)['\d\[-]/D", $default);
                $default = $isLiteral && Secrets::isParameter($parameter)
                    ? '('.Secrets::HIDDEN.')'
                    : Secrets::clean($default);
            }
            $result .= ' = '.$default;
        }

        return $result;
    }
}

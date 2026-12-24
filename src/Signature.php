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
    public static function of(\ReflectionFunctionAbstract $function): string
    {
        $name = $function->isClosure() ? 'function' : $function->getShortName();
        $parameters = implode(', ', array_map(self::parameter(...), $function->getParameters()));
        $returnType = $function->getReturnType() ?? $function->getTentativeReturnType();

        return $name.'('.$parameters.')'.(null !== $returnType ? ': '.$returnType : '');
    }

    private static function parameter(\ReflectionParameter $parameter): string
    {
        $result = null !== $parameter->getType() ? $parameter->getType().' ' : '';
        $result .= $parameter->isPassedByReference() ? '&' : '';
        $result .= $parameter->isVariadic() ? '...' : '';
        $result .= '$'.$parameter->getName();

        // getDefaultValue() would evaluate the expression, e.g. "new Foo()"
        if (preg_match('/ = (.*) \]$/s', (string) $parameter, $matches)) {
            $result .= ' = '.('NULL' === $matches[1] ? 'null' : $matches[1]);
        }

        return $result;
    }
}

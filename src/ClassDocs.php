<?php

declare(strict_types=1);

namespace Ladybug;

/**
 * Link to the documentation, or to the source code, of well-known classes.
 */
final readonly class ClassDocs
{
    /**
     * Namespace prefix => [icon, URL]. More specific prefixes go first.
     */
    private const array LIBRARIES = [
        'Symfony\\Component\\' => ['symfony', 'https://github.com/symfony/symfony/blob/HEAD/src/Symfony/Component/%s.php'],
        'Symfony\\Bundle\\' => ['symfony', 'https://github.com/symfony/symfony/blob/HEAD/src/Symfony/Bundle/%s.php'],
        'Symfony\\Bridge\\' => ['symfony', 'https://github.com/symfony/symfony/blob/HEAD/src/Symfony/Bridge/%s.php'],
        'Symfony\\Contracts\\' => ['symfony', 'https://github.com/symfony/symfony/blob/HEAD/src/Symfony/Contracts/%s.php'],
        'Doctrine\\ORM\\' => ['doctrine', 'https://github.com/doctrine/orm/blob/HEAD/src/%s.php'],
        'Doctrine\\DBAL\\' => ['doctrine', 'https://github.com/doctrine/dbal/blob/HEAD/src/%s.php'],
        'Doctrine\\ODM\\MongoDB\\' => ['doctrine', 'https://github.com/doctrine/mongodb-odm/blob/HEAD/src/%s.php'],
        'Doctrine\\Common\\Collections\\' => ['doctrine', 'https://github.com/doctrine/collections/blob/HEAD/src/%s.php'],
        'Twig\\' => ['twig', 'https://github.com/twigphp/Twig/blob/HEAD/src/%s.php'],
        'GuzzleHttp\\Psr7\\' => ['guzzle', 'https://github.com/guzzle/psr7/blob/HEAD/src/%s.php'],
        'GuzzleHttp\\Promise\\' => ['guzzle', 'https://github.com/guzzle/promises/blob/HEAD/src/%s.php'],
        'GuzzleHttp\\' => ['guzzle', 'https://github.com/guzzle/guzzle/blob/HEAD/src/%s.php'],
    ];

    public function __construct(
        public string $icon,
        public string $url,
    ) {
    }

    /**
     * @param \ReflectionClass<object> $class
     */
    public static function find(\ReflectionClass $class): ?self
    {
        if ($class->isAnonymous() || \__PHP_Incomplete_Class::class === $class->getName()) {
            return null;
        }

        if ($class->isInternal()) {
            $page = strtr(strtolower($class->getName()), ['\\' => '-', '_' => '-']);

            return new self('php', sprintf('https://www.php.net/manual/en/class.%s.php', $page));
        }

        foreach (self::LIBRARIES as $prefix => [$icon, $url]) {
            if (str_starts_with($class->getName(), $prefix)) {
                $path = strtr(substr($class->getName(), strlen($prefix)), '\\', '/');

                return new self($icon, sprintf($url, $path));
            }
        }

        return null;
    }
}

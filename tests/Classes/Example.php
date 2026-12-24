<?php

declare(strict_types=1);

namespace Ladybug\Tests\Classes;

/**
 * Class with one of everything. Any code executed while dumping it is recorded in $calls.
 */
final class Example extends ParentClass implements \Countable
{
    use SomeTrait;

    public const int ANSWER = 42;

    /** @var list<string> */
    public static array $calls = [];

    public readonly int $readonly;

    public string $uninitialized;

    public string $virtual {
        get {
            self::$calls[] = 'virtual';

            return 'computed';
        }
    }

    public string $hooked = 'raw' {
        get {
            self::$calls[] = 'hooked';

            return strtoupper($this->hooked);
        }
    }

    public Suit $suit = Suit::Hearts;

    private string $secret = 'own';

    public function __construct()
    {
        $this->readonly = 1;
        $this->child = $this;
    }

    public function __get(string $name): mixed
    {
        self::$calls[] = '__get';

        return null;
    }

    public function __isset(string $name): bool
    {
        self::$calls[] = '__isset';

        return true;
    }

    public function count(): int
    {
        self::$calls[] = 'count';

        return 0;
    }

    /**
     * Does several
     * things.
     *
     * Long description.
     *
     * @param int|string $id
     */
    protected static function doSomething(int|string $id, \Countable&\Traversable $list, ?Undefined $undefined = null, object $new = new \ArrayObject(), string &...$rest): ?static
    {
        return null;
    }
}

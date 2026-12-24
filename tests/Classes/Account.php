<?php

declare(strict_types=1);

namespace Ladybug\Tests\Classes;

/**
 * All the values that start with "s3cr3t" are secrets.
 */
final class Account
{
    public const string API_KEY = 's3cr3t-constant';
    public const string TOKEN_TYPE = 'visible-constant';

    public static string $defaultPassword = 's3cr3t-static';

    protected ?string $emptyToken = null;

    public function __construct(
        #[\SensitiveParameter]
        public string $pin = 's3cr3t-pin',
        private readonly string $dbPassword = 's3cr3t-property',
        public string $user = 'visible-user',
    ) {}

    /**
     * @param array<string> $credentials
     */
    public function login(string $password = 's3cr3t', array $credentials = [], string $name = 'visible'): string
    {
        throw new \LogicException($this->dbPassword === $password ? 'Same' : 'Different');
    }
}

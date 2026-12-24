<?php

declare(strict_types=1);

require_once __DIR__.'/../vendor/autoload.php';

enum Status: string
{
    case Active = 'active';
    case Banned = 'banned';
}

final class User
{
    public const int MAX_ROLES = 5;

    public ?User $manager = null;

    /** @param list<string> $roles */
    public function __construct(
        public readonly string $name,
        protected array $roles = [],
        private Status $status = Status::Active,
    ) {}

    /**
     * Prevents the user from logging in.
     */
    public function ban(): void
    {
        $this->status = Status::Banned;
    }
}

$user = new User('Raul', ['admin']);
$user->manager = $user;

$document = new DOMDocument();
$document->loadXML(<<<XML
    <books>
        <book id="1">
            <title>PHP 5 Power Programming</title>
        </book>
        <book id="2">
            <title>Clean Code</title>
        </book>
    </books>
    XML);

ladybug_dump($user, $document, new DateTimeImmutable());

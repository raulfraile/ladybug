<?php

declare(strict_types=1);

namespace Ladybug\Tests;

use Ladybug\Dumper;
use Ladybug\Format;
use Ladybug\Secrets;
use Ladybug\Tests\Classes\Account;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SecretsTest extends TestCase
{
    #[DataProvider('names')]
    public function testNames(string $name, bool $expected): void
    {
        self::assertSame($expected, Secrets::isName($name));
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function names(): iterable
    {
        $secrets = ['password', 'dbPassword', 'DB_PASSWORD', 'db_pass', 'user_pass', 'password_confirmation', 'password2',
            'PHP_AUTH_PW', 'HTTP_AUTHORIZATION', 'Authorization', 'X-Auth-Token', 'accessToken', '_token', 'apikey', 'APIKey',
            'HTTP_X_API_KEY', 'AWS_SECRET_ACCESS_KEY', 'privateKey', 'client_secret', 'credentials', 'use $token'];
        $visible = ['', 'id', '0', 'token_type', 'max_tokens', 'tokenizer', 'passwordResetAt', 'has_password_expired',
            'primary_key', 'key', 'keyboard', 'secretary', 'passes', 'bypass', 'compass', 'tests_pass', 'author'];

        foreach ($secrets as $name) {
            yield $name => [$name, true];
        }
        foreach ($visible as $name) {
            yield 'visible: '.$name => [$name, false];
        }
    }

    #[DataProvider('formats')]
    public function testSecretsAreHidden(Format $format): void
    {
        ini_set('zend.exception_ignore_args', '0');
        ini_set('zend.exception_string_param_max_len', '100');
        $account = new Account();
        $exception = null;
        try {
            $account->login('s3cr3t-argument');
        } catch (\LogicException $e) {
            $exception = $e;
        }
        self::assertStringContainsString('s3cr3t-argument', (string) $exception);

        $token = 's3cr3t-variable';
        $values = [
            ['password' => 's3cr3t', 'nested' => ['api_key' => 's3cr3t', 'credentials' => ['s3cr3t'], 'user' => 'visible']],
            'mysql://visible:s3cr3t@s3cr3t@db/visible',
            $account,
            (object) ['token' => 's3cr3t'],
            $exception?->getTrace(),
            $exception?->getTraceAsString(),
            new \ArrayObject(['secret' => 's3cr3t']),
            new \SensitiveParameterValue('s3cr3t'),
            static fn(string $password = 's3cr3t'): string => $token,
        ];

        $dumper = new Dumper();
        $dumper->setFormat($format);
        $dumper->setOption('object_max_nesting_level', 9);
        foreach ($values as $value) {
            $result = $dumper->dumpAt(null, $value);
            self::assertStringNotContainsString('s3cr3t', $result);
            self::assertStringContainsString($value === $values[1] ? '***' : (is_string($value) ? '(...)' : 'hidden'), $result);
        }

        $dumper->setOption('hide_secrets', false);
        foreach ($values as $value) {
            self::assertStringContainsString('s3cr3t', $dumper->dumpAt(null, $value));
        }
    }

    /**
     * @return iterable<string, array{Format}>
     */
    public static function formats(): iterable
    {
        foreach (Format::cases() as $format) {
            yield $format->value => [$format];
        }
    }

    public function testOtherValuesAreVisible(): void
    {
        $dumper = new Dumper();
        $dumper->setFormat('llm');

        self::assertSame(
            '{password:"",token:null,secret:false,credentials:[],pin:1234,url:"http://db:80/a@b"}',
            $dumper->dumpAt(null, [
                'password' => '',
                'token' => null,
                'secret' => false,
                'credentials' => [],
                'pin' => 1234,
                'url' => 'http://db:80/a@b',
            ]),
        );
        self::assertSame(
            Account::class.'{+static defaultPassword:(hidden),+pin:(hidden),+user:"visible-user",#emptyToken:null,-dbPassword:(hidden)}',
            $dumper->dumpAt(null, new Account()),
        );

        $dumper->setFormat('text');
        $result = $dumper->dumpAt(null, new Account());
        self::assertStringContainsString("[API_KEY]: hidden\n", $result);
        self::assertStringContainsString('[TOKEN_TYPE]: string(16) "visible-constant"', $result);
        self::assertStringContainsString(
            "login(string \$password = (hidden), array \$credentials = [], string \$name = 'visible'): string",
            $result,
        );
    }

    #[DataProvider('formats')]
    public function testSecretsOfExceptionsAreHidden(Format $format): void
    {
        ini_set('zend.exception_ignore_args', '0');
        $connect = static fn(string $dsn): \Throwable => new class ('Cannot open mysql://user:s3cr3t-message@db', 's3cr3t-token', 's3cr3t-marked', new \LogicException('mysql://user:s3cr3t-previous@db')) extends \RuntimeException {
            public string $visible = 'shown';

            public function __construct(string $message, protected string $token, #[\SensitiveParameter] private string $other, \Throwable $previous)
            {
                parent::__construct($message, 0, new \RuntimeException('middle', 7, $previous));
            }

            public function other(): string
            {
                return $this->other;
            }
        };
        $exception = $connect('s3cr3t-argument');

        $dumper = new Dumper();
        $dumper->setFormat($format);
        foreach ([true, false] as $summaries) {
            $dumper->setOption('summaries', $summaries);
            $dump = $dumper->dumpAt(null, $exception);
            self::assertStringNotContainsString('s3cr3t', $dump);
            self::assertStringContainsString('shown', $dump);
            self::assertStringContainsString('middle', $dump);
            self::assertStringContainsString('LogicException', $dump);
        }

        // Arguments are never in the summary
        $dumper->setOption('summaries', true);
        $dumper->setOption('hide_secrets', false);
        $dump = $dumper->dumpAt(null, new \RuntimeException('x', 0, $exception));
        self::assertStringNotContainsString('s3cr3t-argument', $dump);
        self::assertStringContainsString('s3cr3t-marked', $dump);
        self::assertStringContainsString('s3cr3t-previous', $dump);
    }
}

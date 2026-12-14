<?php

declare(strict_types=1);

namespace App\Tests\DependencyInjection;

use App\DependencyInjection\HostPatternEnvVarProcessor;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Exception\RuntimeException;
use Symfony\Component\HttpFoundation\Exception\SuspiciousOperationException;
use Symfony\Component\HttpFoundation\Request;

/**
 * TRUSTED_HOSTS is what keeps a visitor from choosing the host the app
 * believes it has — the one the login link used to be built from. A pattern
 * that is not anchored, or leaves its dots unescaped, accepts hosts the
 * operator never listed.
 */
#[CoversClass(HostPatternEnvVarProcessor::class)]
final class HostPatternEnvVarProcessorTest extends TestCase
{
    protected function tearDown(): void
    {
        Request::setTrustedHosts([]);
    }

    public function testEmptyTrustsEveryHost(): void
    {
        self::assertSame('', self::patterns(''));
        self::assertSame('', self::patterns(' , '));
    }

    public function testReducesAddressesAndPortsToAnchoredHosts(): void
    {
        self::assertSame(
            '^bring\.example\.de$,^app$,^127\.0\.0\.1$',
            self::patterns('https://Bring.Example.de/, app:8000 ,127.0.0.1'),
        );
    }

    #[DataProvider('hosts')]
    public function testRequestAcceptsOnlyListedHosts(string $host, bool $accepted): void
    {
        Request::setTrustedHosts(explode(',', self::patterns('https://bring.example.de,app')));

        $request = Request::create('/', server: ['HTTP_HOST' => $host]);

        if (!$accepted) {
            $this->expectException(SuspiciousOperationException::class);
        }

        $request->getHost();
        $this->addToAssertionCount(1);
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function hosts(): iterable
    {
        yield 'public name' => ['bring.example.de', true];
        yield 'public name with port' => ['bring.example.de:443', true];
        yield 'compose service' => ['app:8000', true];
        yield 'foreign host' => ['evil.example', false];
        yield 'listed name as prefix' => ['bring.example.de.evil.example', false];
        yield 'listed name as suffix' => ['evilbring.example.de', false];
        yield 'dot as wildcard' => ['bringxexample.de', false];
    }

    public function testRejectsAnEntryWithoutAHost(): void
    {
        $this->expectException(RuntimeException::class);

        self::patterns('https://');
    }

    private static function patterns(string $value): string
    {
        return new HostPatternEnvVarProcessor()->getEnv('host_patterns', 'TRUSTED_HOSTS', static fn (): string => $value);
    }
}

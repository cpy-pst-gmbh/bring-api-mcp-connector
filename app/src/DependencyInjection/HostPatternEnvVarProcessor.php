<?php

declare(strict_types=1);

namespace App\DependencyInjection;

use Closure;
use Symfony\Component\DependencyInjection\EnvVarProcessorInterface;
use Symfony\Component\DependencyInjection\Exception\RuntimeException;

use function explode;
use function implode;
use function is_string;
use function parse_url;
use function preg_quote;
use function preg_replace;
use function sprintf;
use function str_contains;
use function strtolower;
use function trim;

use const PHP_URL_HOST;

/**
 * Turns "https://bring.example.de, app, 127.0.0.1" into the anchored patterns
 * framework.trusted_hosts wants.
 *
 * Symfony wraps each trusted_hosts entry in {…}i without anchoring it, so a
 * plain "bring.example.de" would also accept "bring.example.de.evil.test" —
 * and every dot is a wildcard. Operators should not have to write regexes to
 * get this right, so the variable takes addresses or host names and this
 * processor does the escaping. An empty value trusts every host, which is what
 * a checkout without a proxy wants.
 *
 * The result is one comma-separated string because the kernel splits it that
 * way at boot; an escaped host name never contains a comma.
 */
final class HostPatternEnvVarProcessor implements EnvVarProcessorInterface
{
    public function getEnv(string $prefix, string $name, Closure $getEnv): string
    {
        $patterns = [];

        foreach (explode(',', (string) $getEnv($name)) as $entry) {
            $entry = trim($entry);

            if ('' === $entry) {
                continue;
            }

            $host = str_contains($entry, '://')
                ? parse_url($entry, PHP_URL_HOST)
                : preg_replace('/:\d+$/', '', $entry);

            if (!is_string($host) || '' === $host) {
                throw new RuntimeException(sprintf('"%s" in env var "%s" is neither a host name nor an absolute URL.', $entry, $name));
            }

            $patterns[] = '^' . preg_quote(strtolower($host)) . '$';
        }

        return implode(',', $patterns);
    }

    public static function getProvidedTypes(): array
    {
        return ['host_patterns' => 'string'];
    }
}

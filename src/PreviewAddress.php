<?php

declare(strict_types=1);

namespace Surface;

use InvalidArgumentException;

/** @internal Validate a Surface Go pairing address and token. */
final class PreviewAddress
{
    public static function endpoint(string $url, #[\SensitiveParameter] string $token): string
    {
        $parts = parse_url(trim($url));
        $host = $parts['host'] ?? '';
        if (
            !is_array($parts)
            || ($parts['scheme'] ?? '') !== 'http'
            || !self::localHost($host)
            || !array_key_exists('port', $parts)
            || !in_array($parts['path'] ?? '', ['', '/'], strict: true)
            || array_key_exists('user', $parts)
            || array_key_exists('pass', $parts)
            || array_key_exists('query', $parts)
            || array_key_exists('fragment', $parts)
        ) {
            throw new InvalidArgumentException('Enter a local HTTP server address with its port.');
        }
        if (!preg_match('/\A[A-Za-z0-9_-]{43}\z/', $token)) {
            throw new InvalidArgumentException(
                'The pairing token must contain 43 letters, digits, hyphens or underscores.',
            );
        }
        return 'http://' . $host . ':' . $parts['port'] . '/preview';
    }

    private static function localHost(string $host): bool
    {
        if ($host === 'localhost') {
            return true;
        }
        if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false) {
            return false;
        }
        [$first, $second] = array_map('intval', explode('.', $host));
        return (
            $first === 127
            || $first === 10
            || $first === 192
            && $second === 168
            || $first === 172
            && $second >= 16
            && $second <= 31
        );
    }
}

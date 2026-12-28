<?php

declare(strict_types=1);

namespace Tinywan\Mcp\Security;

final class Hs256JwtClaims
{
    /**
     * @param array<string, mixed> $payload
     */
    public static function toPrincipal(
        array $payload,
        int $now,
        int $leewaySeconds,
        ?string $audience,
        ?string $issuer,
    ): ?Principal {
        if (!is_string($payload['sub'] ?? null) || $payload['sub'] === '' || !is_int($payload['exp'] ?? null)) {
            return null;
        }
        if (!self::isWithinWindow($payload, $payload['exp'], $now, $leewaySeconds)) {
            return null;
        }
        if ($issuer !== null && ($payload['iss'] ?? null) !== $issuer) {
            return null;
        }
        if ($audience !== null && !self::matchesAudience($payload['aud'] ?? null, $audience)) {
            return null;
        }

        return new Principal($payload['sub'], self::attributes($payload));
    }

    /**
     * @param array<string, mixed> $payload
     */
    private static function isWithinWindow(array $payload, int $exp, int $now, int $leeway): bool
    {
        if ($now > ($exp + $leeway)) {
            return false;
        }
        if (array_key_exists('nbf', $payload) && (!is_int($payload['nbf']) || ($now + $leeway) < $payload['nbf'])) {
            return false;
        }

        return !array_key_exists('iat', $payload) || is_int($payload['iat']) && $payload['iat'] <= ($now + $leeway);
    }

    private static function matchesAudience(mixed $aud, string $expected): bool
    {
        if (is_string($aud)) {
            return $aud === $expected;
        }

        return is_array($aud) && in_array($expected, $aud, strict: true);
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private static function attributes(array $payload): array
    {
        $attributes = [];
        foreach (['iss', 'jti'] as $claim) {
            if (!is_string($payload[$claim] ?? null) || $payload[$claim] === '') {
                continue;
            }
            $attributes[$claim] = $payload[$claim];
        }

        $scopes = self::scopes($payload);
        if ($scopes !== []) {
            $attributes['scopes'] = $scopes;
        }

        return $attributes;
    }

    /**
     * @param array<string, mixed> $payload
     * @return list<string>
     */
    private static function scopes(array $payload): array
    {
        if (is_string($payload['scope'] ?? null) && trim($payload['scope']) !== '') {
            $parts = preg_split('/\s+/', trim($payload['scope']));

            return (
                is_array($parts)
                    ? array_values(array_filter($parts, static fn(string $item): bool => $item !== ''))
                    : []
            );
        }

        if (!is_array($payload['scopes'] ?? null)) {
            return [];
        }

        $list = [];
        foreach (array_keys($payload['scopes']) as $key) {
            if (!is_string($payload['scopes'][$key]) || $payload['scopes'][$key] === '') {
                continue;
            }
            $list[] = $payload['scopes'][$key];
        }

        return $list;
    }

    private function __construct() {}
}

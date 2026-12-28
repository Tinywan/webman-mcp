<?php

declare(strict_types=1);

namespace Tinywan\Mcp\Security;

use JsonException;

final class Base64Url
{
    public static function encode(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), from: '+/', to: '-_'), characters: '=');
    }

    public static function decode(string $segment): ?string
    {
        if (preg_match('/\A[A-Za-z0-9_-]+\z/D', $segment) !== 1) {
            return null;
        }

        $remainder = strlen($segment) % 4;
        if ($remainder === 1) {
            return null;
        }

        $padded = $remainder === 0 ? $segment : $segment . str_repeat('=', times: 4 - $remainder);
        $decoded = base64_decode(strtr($padded, from: '-_', to: '+/'), strict: true);

        return $decoded === false ? null : $decoded;
    }

    /**
     * @return null|array<string, mixed>
     */
    public static function decodeJsonObject(string $segment): ?array
    {
        $raw = self::decode($segment);
        if ($raw === null) {
            return null;
        }

        try {
            return self::asJsonObject(json_decode($raw, associative: true, flags: JSON_THROW_ON_ERROR));
        } catch (JsonException) {
            return null;
        }
    }

    /**
     * @return null|array<string, mixed>
     */
    private static function asJsonObject(mixed $decoded): ?array
    {
        if (!is_array($decoded) || array_is_list($decoded)) {
            return null;
        }

        /** @var array<string, mixed> $decoded */
        return $decoded;
    }

    private function __construct() {}
}

<?php

declare(strict_types=1);

namespace Tinywan\Mcp\Security;

use Closure;
use InvalidArgumentException;
use JsonException;
use SensitiveParameter;

final readonly class Hs256JwtSigner
{
    public const MAX_TTL_SECONDS = 31_536_000;

    /** @var Closure(): int */
    private Closure $clock;

    /**
     * @param null|Closure(): int $clock
     */
    public function __construct(
        #[SensitiveParameter]
        private string $secret,
        private ?string $issuer = null,
        ?Closure $clock = null,
    ) {
        if (strlen($secret) < Hs256JwtTokenVerifier::MIN_SECRET_BYTES) {
            throw new InvalidArgumentException('HS256 JWT secret must be at least 32 bytes.');
        }
        if ($issuer === '') {
            throw new InvalidArgumentException('HS256 JWT issuer cannot be empty.');
        }

        $this->clock = $clock ?? static fn(): int => time();
    }

    /**
     * @param array<string, mixed> $claims
     * @throws JsonException
     */
    public function issue(string $subject, int $ttlSeconds = 3600, ?string $audience = null, array $claims = []): string
    {
        if ($subject === '') {
            throw new InvalidArgumentException('HS256 JWT subject cannot be empty.');
        }
        if ($ttlSeconds < 1 || $ttlSeconds > self::MAX_TTL_SECONDS) {
            throw new InvalidArgumentException('HS256 JWT TTL must be between 1 and 31536000 seconds.');
        }
        if ($audience === '') {
            throw new InvalidArgumentException('HS256 JWT audience cannot be empty.');
        }

        $now = ($this->clock)();
        $payload = $claims;
        $payload['sub'] = $subject;
        $payload['iat'] = $now;
        $payload['nbf'] = $now;
        $payload['exp'] = $now + $ttlSeconds;
        if (!array_key_exists('jti', $payload)) {
            $payload['jti'] = bin2hex(random_bytes(16));
        }
        if ($this->issuer !== null) {
            $payload['iss'] = $this->issuer;
        }
        if ($audience !== null) {
            $payload['aud'] = $audience;
        }

        $encodedHeader = Base64Url::encode(json_encode(['alg' => 'HS256', 'typ' => 'JWT'], JSON_THROW_ON_ERROR));
        $encodedPayload = Base64Url::encode(json_encode(
            $payload,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
        ));
        $signature = hash_hmac('sha256', "{$encodedHeader}.{$encodedPayload}", $this->secret, binary: true);

        return "{$encodedHeader}.{$encodedPayload}." . Base64Url::encode($signature);
    }
}

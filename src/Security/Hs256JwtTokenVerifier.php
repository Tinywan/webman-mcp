<?php

declare(strict_types=1);

namespace Tinywan\Mcp\Security;

use Closure;
use InvalidArgumentException;
use SensitiveParameter;
use Tinywan\Mcp\Contracts\BearerTokenVerifierInterface;

final readonly class Hs256JwtTokenVerifier implements BearerTokenVerifierInterface
{
    public const MIN_SECRET_BYTES = 32;

    public const MAX_LEEWAY_SECONDS = 300;

    /** @var Closure(): int */
    private Closure $clock;

    /**
     * @param null|Closure(): int $clock
     */
    public function __construct(
        #[SensitiveParameter]
        private string $secret,
        private ?string $audience = null,
        private ?string $issuer = null,
        private int $leewaySeconds = 30,
        ?Closure $clock = null,
    ) {
        if (strlen($secret) < self::MIN_SECRET_BYTES) {
            throw new InvalidArgumentException('HS256 JWT secret must be at least 32 bytes.');
        }
        if ($audience === '' || $issuer === '') {
            throw new InvalidArgumentException('HS256 JWT audience and issuer cannot be empty.');
        }
        if ($leewaySeconds < 0 || $leewaySeconds > self::MAX_LEEWAY_SECONDS) {
            throw new InvalidArgumentException('HS256 JWT leeway must be between 0 and 300 seconds.');
        }

        $this->clock = $clock ?? static fn(): int => time();
    }

    public function verify(#[SensitiveParameter] string $token): ?Principal
    {
        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            return null;
        }

        [$encodedHeader, $encodedPayload, $encodedSignature] = $parts;
        $header = Base64Url::decodeJsonObject($encodedHeader);
        $payload = Base64Url::decodeJsonObject($encodedPayload);
        $signature = Base64Url::decode($encodedSignature);
        if ($header === null || $payload === null || $signature === null) {
            return null;
        }

        if (($header['alg'] ?? null) !== 'HS256' || array_key_exists('typ', $header) && $header['typ'] !== 'JWT') {
            return null;
        }

        $expected = hash_hmac('sha256', "{$encodedHeader}.{$encodedPayload}", $this->secret, binary: true);
        if (!hash_equals($expected, $signature)) {
            return null;
        }

        return Hs256JwtClaims::toPrincipal(
            $payload,
            ($this->clock)(),
            $this->leewaySeconds,
            $this->audience,
            $this->issuer,
        );
    }
}

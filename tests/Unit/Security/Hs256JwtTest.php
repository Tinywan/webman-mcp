<?php

declare(strict_types=1);

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Tinywan\Mcp\Command\McpTokenCommand;
use Tinywan\Mcp\McpServer;
use Tinywan\Mcp\Security\AuthenticationException;
use Tinywan\Mcp\Security\Hs256JwtSigner;
use Tinywan\Mcp\Security\Hs256JwtTokenVerifier;
use Tinywan\Mcp\Security\Principal;
use Tinywan\Mcp\Security\StaticBearerAuthenticator;
use Tinywan\Mcp\Tests\Fixtures\EchoTool;
use Tinywan\Mcp\Transport\HttpRequestContext;

function jwt_test_b64url(string $raw): string
{
    return \Tinywan\Mcp\Security\Base64Url::encode($raw);
}

/**
 * @param array<string, mixed> $header
 * @param array<string, mixed> $payload
 */
function jwt_test_forge(array $header, array $payload, string $key): string
{
    $encodedHeader = jwt_test_b64url(json_encode($header, JSON_THROW_ON_ERROR));
    $encodedPayload = jwt_test_b64url(json_encode($payload, JSON_THROW_ON_ERROR));
    $signature = hash_hmac('sha256', "{$encodedHeader}.{$encodedPayload}", $key, binary: true);

    return "{$encodedHeader}.{$encodedPayload}." . jwt_test_b64url($signature);
}

it('issues and verifies short-lived HS256 JWT tokens through StaticBearerAuthenticator and McpServer', function (): void {
    $keyMaterial = bin2hex(random_bytes(32));
    $now = 1_798_400_000;
    $clock = static fn(): int => $now;

    $signer = new Hs256JwtSigner($keyMaterial, issuer: 'xiaoxue-api', clock: $clock);
    $jwt = $signer->issue(subject: 'codex-agent', ttlSeconds: 1800, audience: 'mcp:design', claims: [
        'scope' => 'design:read models:list',
    ]);

    $verifier = new Hs256JwtTokenVerifier($keyMaterial, audience: 'mcp:design', issuer: 'xiaoxue-api', clock: $clock);
    $server = McpServer::make('design')->tools(EchoTool::class)->bearerToken($verifier)->allowAllTools()->build();

    expect($server->authenticator)->toBeInstanceOf(StaticBearerAuthenticator::class);

    $request = new HttpRequestContext('POST', '/mcp/design', ['Authorization' => "Bearer {$jwt}"], '{}');
    $principal = $server->authenticator->authenticate($request);

    expect($principal->id)
        ->toBe('codex-agent')
        ->and($principal->anonymous)
        ->toBeFalse()
        ->and($principal->attributes['iss'] ?? null)
        ->toBe('xiaoxue-api')
        ->and($principal->attributes['scopes'] ?? null)
        ->toBe(['design:read', 'models:list'])
        ->and(is_string($principal->attributes['jti'] ?? null))
        ->toBeTrue();

    $viaFactory = StaticBearerAuthenticator::hs256Jwt(
        $keyMaterial,
        audience: 'mcp:design',
        issuer: 'xiaoxue-api',
        clock: $clock,
    );
    expect($viaFactory->authenticate($request)->id)->toBe('codex-agent');
});

it('supports array audience claims and array scopes claims', function (): void {
    $keyMaterial = bin2hex(random_bytes(32));
    $now = 1_798_400_000;
    $jwt = jwt_test_forge(
        ['alg' => 'HS256', 'typ' => 'JWT'],
        [
            'sub' => 'worker-1',
            'aud' => ['mcp:other', 'mcp:design'],
            'exp' => $now + 600,
            'scopes' => ['tools:list', 'tools:call'],
        ],
        $keyMaterial,
    );

    $verifier = new Hs256JwtTokenVerifier($keyMaterial, audience: 'mcp:design', clock: static fn(): int => $now);
    $principal = $verifier->verify($jwt);

    expect($principal)
        ->toBeInstanceOf(Principal::class)
        ->and($principal?->id)
        ->toBe('worker-1')
        ->and($principal?->attributes['scopes'] ?? null)
        ->toBe(['tools:list', 'tools:call']);
});

it('rejects weak secrets and invalid configuration parameters', function (): void {
    $shortKey = str_repeat('a', times: 31);
    $validKey = bin2hex(random_bytes(32));

    expect(fn(): Hs256JwtTokenVerifier => new Hs256JwtTokenVerifier($shortKey))
        ->toThrow(InvalidArgumentException::class, 'at least 32 bytes')
        ->and(fn(): Hs256JwtSigner => new Hs256JwtSigner($shortKey))
        ->toThrow(InvalidArgumentException::class, 'at least 32 bytes')
        ->and(fn(): Hs256JwtTokenVerifier => new Hs256JwtTokenVerifier($validKey, audience: ''))
        ->toThrow(InvalidArgumentException::class, 'audience')
        ->and(fn(): Hs256JwtTokenVerifier => new Hs256JwtTokenVerifier($validKey, leewaySeconds: 301))
        ->toThrow(InvalidArgumentException::class, 'leeway');
});

it('rejects alg none, algorithm confusion, wrong signature, expired, future, and audience/issuer mismatch tokens', function (): void {
    $keyMaterial = bin2hex(random_bytes(32));
    $otherKey = bin2hex(random_bytes(32));
    $now = 1_798_400_000;
    $verifier = new Hs256JwtTokenVerifier(
        $keyMaterial,
        audience: 'mcp:design',
        issuer: 'xiaoxue-api',
        leewaySeconds: 10,
        clock: static fn(): int => $now,
    );
    $authenticator = new StaticBearerAuthenticator($verifier);

    $basePayload = [
        'sub' => 'codex',
        'iss' => 'xiaoxue-api',
        'aud' => 'mcp:design',
        'iat' => $now,
        'nbf' => $now,
        'exp' => $now + 300,
    ];

    $rejectedTokens = [
        'alg none' => jwt_test_forge(['alg' => 'none', 'typ' => 'JWT'], $basePayload, $keyMaterial),
        'alg RS256' => jwt_test_forge(['alg' => 'RS256', 'typ' => 'JWT'], $basePayload, $keyMaterial),
        'wrong typ' => jwt_test_forge(['alg' => 'HS256', 'typ' => 'at+jwt'], $basePayload, $keyMaterial),
        'wrong key' => jwt_test_forge(['alg' => 'HS256', 'typ' => 'JWT'], $basePayload, $otherKey),
        'expired' => jwt_test_forge(['alg' => 'HS256'], [...$basePayload, 'exp' => $now - 11], $keyMaterial),
        'not yet valid' => jwt_test_forge(['alg' => 'HS256'], [...$basePayload, 'nbf' => $now + 11], $keyMaterial),
        'future iat' => jwt_test_forge(['alg' => 'HS256'], [...$basePayload, 'iat' => $now + 11], $keyMaterial),
        'missing exp' => jwt_test_forge(
            ['alg' => 'HS256'],
            ['sub' => 'codex', 'iss' => 'xiaoxue-api', 'aud' => 'mcp:design'],
            $keyMaterial,
        ),
        'missing sub' => jwt_test_forge(
            ['alg' => 'HS256'],
            ['iss' => 'xiaoxue-api', 'aud' => 'mcp:design', 'exp' => $now + 300],
            $keyMaterial,
        ),
        'wrong aud' => jwt_test_forge(['alg' => 'HS256'], [...$basePayload, 'aud' => 'mcp:other'], $keyMaterial),
        'wrong iss' => jwt_test_forge(['alg' => 'HS256'], [...$basePayload, 'iss' => 'other-api'], $keyMaterial),
        'two segments' => 'abc.def',
    ];

    foreach ($rejectedTokens as $jwt) {
        expect($verifier->verify($jwt))->toBeNull();
        $request = new HttpRequestContext('POST', '/mcp/design', ['Authorization' => "Bearer {$jwt}"], '{}');
        expect(fn(): Principal => $authenticator->authenticate($request))
            ->toThrow(AuthenticationException::class, 'Bearer authentication failed.');
    }
});

it('issues verifiable tokens via mcp:token command reading secret strictly from env', function (): void {
    $keyMaterial = bin2hex(random_bytes(32));
    $now = 1_798_400_000;
    $env = ['MCP_JWT_SECRET' => $keyMaterial];

    $command = new CommandTester(new McpTokenCommand(
        envReader: static fn(string $name): string => $env[$name] ?? '',
        clock: static fn(): int => $now,
    ));

    $exit = $command->execute([
        '--sub' => 'codex-cli',
        '--aud' => 'mcp:design',
        '--iss' => 'xiaoxue-api',
        '--ttl' => '7200',
        '--scope' => 'design:read',
    ]);

    expect($exit)->toBe(Command::SUCCESS);
    $issued = trim($command->getDisplay());

    $verifier = new Hs256JwtTokenVerifier(
        $keyMaterial,
        audience: 'mcp:design',
        issuer: 'xiaoxue-api',
        clock: static fn(): int => $now,
    );
    $principal = $verifier->verify($issued);
    expect($principal?->id)
        ->toBe('codex-cli')
        ->and($principal?->attributes['scopes'] ?? null)
        ->toBe(['design:read']);

    expect($command->execute(['--sub' => 'codex-cli', '--secret-env' => 'MISSING_ENV']))
        ->toBe(Command::FAILURE)
        ->and($command->execute(['--sub' => '', '--ttl' => '60']))
        ->toBe(Command::FAILURE)
        ->and($command->execute(['--sub' => 'codex-cli', '--ttl' => '0']))
        ->toBe(Command::FAILURE);
});

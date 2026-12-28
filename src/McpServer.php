<?php

declare(strict_types=1);

namespace Tinywan\Mcp;

use InvalidArgumentException;
use SensitiveParameter;
use Tinywan\Mcp\Contracts\AuthenticatorInterface;
use Tinywan\Mcp\Contracts\AuthorizerInterface;
use Tinywan\Mcp\Contracts\BearerTokenVerifierInterface;
use Tinywan\Mcp\Contracts\ToolInterface;
use Tinywan\Mcp\Registry\RegisteredTool;
use Tinywan\Mcp\Registry\ServerDefinition;
use Tinywan\Mcp\Registry\ServerFeatures;
use Tinywan\Mcp\Registry\ServerIdentity;
use Tinywan\Mcp\Registry\ServerOptions;
use Tinywan\Mcp\Security\AllowAllAuthorizer;
use Tinywan\Mcp\Security\AllowAnonymousAuthenticator;
use Tinywan\Mcp\Security\Principal;
use Tinywan\Mcp\Security\StaticBearerAuthenticator;
use Tinywan\Mcp\Security\StaticBearerTokenVerifier;

final readonly class McpServer
{
    /**
     * @param list<RegisteredTool> $registeredTools
     */
    private function __construct(
        private string $id,
        private string $path,
        private ServerIdentity $identity,
        private array $registeredTools = [],
        private ?AuthenticatorInterface $authenticator = null,
        private ?AuthorizerInterface $authorizer = null,
        private ?ServerOptions $options = null,
        private ?ServerFeatures $features = null,
    ) {}

    public static function make(string $id, ?string $path = null): self
    {
        if ($id === '') {
            throw new InvalidArgumentException('A Server ID cannot be empty.');
        }

        $resolvedPath = $path ?? "/mcp/{$id}";

        return new self($id, $resolvedPath, new ServerIdentity($id, Version::SDK));
    }

    public function title(string $name, string $version = Version::SDK, ?string $title = null): self
    {
        return new self(
            $this->id,
            $this->path,
            new ServerIdentity($name, $version, $title),
            $this->registeredTools,
            $this->authenticator,
            $this->authorizer,
            $this->options,
            $this->features,
        );
    }

    /**
     * @param RegisteredTool|ToolInterface|class-string<ToolInterface> ...$tools
     */
    public function tools(RegisteredTool|ToolInterface|string ...$tools): self
    {
        $next = $this->registeredTools;
        foreach ($tools as $tool) {
            if ($tool instanceof RegisteredTool) {
                $next[] = $tool;
                continue;
            }
            if ($tool instanceof ToolInterface) {
                $next[] = RegisteredTool::fromInstance($tool);
                continue;
            }
            $next[] = RegisteredTool::fromClass($tool);
        }

        return new self(
            $this->id,
            $this->path,
            $this->identity,
            $next,
            $this->authenticator,
            $this->authorizer,
            $this->options,
            $this->features,
        );
    }

    public function bearerToken(
        #[SensitiveParameter]
        BearerTokenVerifierInterface|string $tokenOrVerifier,
        ?Principal $principal = null,
    ): self {
        $verifier = $tokenOrVerifier instanceof BearerTokenVerifierInterface
            ? $tokenOrVerifier
            : StaticBearerTokenVerifier::fromTokens([
                $tokenOrVerifier => $principal ?? new Principal('bearer'),
            ]);

        return $this->withSecurity(authenticator: new StaticBearerAuthenticator($verifier));
    }

    public function allowAnonymous(): self
    {
        return $this->withSecurity(authenticator: new AllowAnonymousAuthenticator());
    }

    public function allowAllTools(): self
    {
        return $this->withSecurity(authorizer: new AllowAllAuthorizer());
    }

    public function withSecurity(
        ?AuthenticatorInterface $authenticator = null,
        ?AuthorizerInterface $authorizer = null,
    ): self {
        return new self(
            $this->id,
            $this->path,
            $this->identity,
            $this->registeredTools,
            $authenticator ?? $this->authenticator,
            $authorizer ?? $this->authorizer,
            $this->options,
            $this->features,
        );
    }

    public function withOptions(?ServerOptions $options = null, ?ServerFeatures $features = null): self
    {
        return new self(
            $this->id,
            $this->path,
            $this->identity,
            $this->registeredTools,
            $this->authenticator,
            $this->authorizer,
            $options ?? $this->options,
            $features ?? $this->features,
        );
    }

    public function build(): ServerDefinition
    {
        return new ServerDefinition(
            $this->id,
            $this->path,
            $this->identity,
            $this->registeredTools,
            $this->authenticator,
            $this->authorizer,
            $this->options,
            $this->features,
        );
    }
}

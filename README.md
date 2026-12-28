# Webman MCP

[English](README.md) | [简体中文](README-zh.md)

Stateless MCP Server SDK for Webman and PHP 8.2+.

- MCP protocol: `2026-07-28`
- Methods: `server/discover`, Tools, Resources, Prompts, Completion, and Subscriptions
- Transport: stateless HTTP POST with bounded event-stream responses for `subscriptions/listen`
- Authentication and authorization: denied by default

See the official [MCP `2026-07-28` release](https://blog.modelcontextprotocol.io/posts/2026-07-28/).
Production deployments should also follow [the deployment guide](docs/DEPLOYMENT.md) for digest-only
Bearer credentials, governance controls, and redacted observability.

## Installation

Run in a Webman 2.2.5+ project:

```bash
composer require tinywan/webman-mcp
```

The package automatically publishes its configuration to
`config/plugin/tinywan/webman-mcp`.

## Quick Start

The following example exposes a `calculate` Tool that adds two numbers.

### 1. Generate the files

```bash
php webman make:mcp-server Calculator
php webman make:mcp-tool Calculator
```

This creates `app/mcp/CalculatorServer.php` and `app/mcp/CalculatorTool.php`.

### 2. Implement the Tool

```php
<?php

declare(strict_types=1);

namespace app\mcp;

use Tinywan\Mcp\Contracts\ToolInterface;
use Tinywan\Mcp\Runtime\ExecutionContext;
use Tinywan\Mcp\Tool\Schema\Schema;
use Tinywan\Mcp\Tool\ToolCall;
use Tinywan\Mcp\Tool\ToolDefinition;
use Tinywan\Mcp\Tool\ToolResult;

final class CalculatorTool implements ToolInterface
{
    public function definition(): ToolDefinition
    {
        return new ToolDefinition(
            'calculate',
            'Add two numbers.',
            Schema::object()
                ->number('left')
                ->number('right')
                ->required('left', 'right')
                ->toArray(),
            Schema::object()->number('value')->required('value')->toArray(),
        );
    }

    public function call(ToolCall $call, ExecutionContext $context): ToolResult
    {
        $value = ($call->float('left') ?? 0.0) + ($call->float('right') ?? 0.0);

        return ToolResult::json(['value' => $value], (string) $value);
    }
}
```

Save it as `app/mcp/CalculatorTool.php`. Arguments and structured output are validated against their
JSON Schemas.

### 3. Register the Tool

```php
<?php

declare(strict_types=1);

namespace app\mcp;

use Tinywan\Mcp\McpServer;
use Tinywan\Mcp\Registry\ServerDefinition;

final class CalculatorServer
{
    public static function definition(): ServerDefinition
    {
        return McpServer::make('calculator', '/mcp/calculator')
            ->title('Calculator', '1.0.0')
            ->tools(CalculatorTool::class)
            ->allowAnonymous()
            ->allowAllTools()
            ->build();
    }
}
```

Save it as `app/mcp/CalculatorServer.php`, then update
`config/plugin/tinywan/webman-mcp/servers.php`:

```php
<?php

declare(strict_types=1);

use app\mcp\CalculatorServer;

return [
    'servers' => [CalculatorServer::class],
];
```

You can also declare a server inline in `servers.php` using `McpServer::make(...)`:

```php
<?php

declare(strict_types=1);

use app\mcp\CalculatorTool;
use Tinywan\Mcp\McpServer;

return [
    'servers' => [
        McpServer::make('calculator')
            ->title('Calculator', '1.0.0')
            ->tools(CalculatorTool::class)
            ->allowAnonymous()
            ->allowAllTools(),
    ],
];
```

Anonymous access is enabled only for this local example. Production Servers should use short-lived
HS256 JWT Bearer authentication (see below) or custom `AuthenticatorInterface` /
`AuthorizerInterface` implementations.

### 4. Verify and run

```bash
php webman mcp:inspect
php webman mcp:list
php start.php start
```

Call the Tool (replace the port if needed):

```bash
curl -i http://127.0.0.1:8787/mcp/calculator \
  -X POST \
  -H 'Content-Type: application/json' \
  -H 'Accept: application/json, text/event-stream' \
  -H 'MCP-Protocol-Version: 2026-07-28' \
  -H 'Mcp-Method: tools/call' \
  -H 'Mcp-Name: calculate' \
  --data '{
    "jsonrpc":"2.0",
    "id":1,
    "method":"tools/call",
    "params":{
      "_meta":{
        "io.modelcontextprotocol/protocolVersion":"2026-07-28",
        "io.modelcontextprotocol/clientCapabilities":{}
      },
      "name":"calculate",
      "arguments":{"left":6,"right":7}
    }
  }'
```

The response contains `structuredContent.value: 13`.

## Authentication (HS256 Short-Lived JWT)

For real deployments and AI Agents, avoid shipping a long-lived static secret in every HTTP request.
The SDK includes zero-dependency native PHP HS256 JWT signing and verification
(`Hs256JwtTokenVerifier`, `Hs256JwtSigner`, and `php webman mcp:token`).

### Separation of Secrets and Tokens

| Variable | Where it lives | Purpose |
| --- | --- | --- |
| `MCP_JWT_SECRET` | **Server** `.env` (`>= 32` bytes) | Signing and verification key; **never leaves the server** |
| `MCP_JWT_ISSUER` | **Server** `.env` (optional) | Expected `iss` claim; leave empty to skip `iss` check, or set a service ID (e.g. `my-app`) and pass the same `--iss` when issuing |
| `MCP_CALCULATOR_TOKEN` (custom name) | **Client** terminal env var | Short-lived JWT (`eyJ...`) issued by `php webman mcp:token` and sent as `Authorization: Bearer ...` |

### 1. Configure the Server

```php
<?php

declare(strict_types=1);

namespace app\mcp;

use Tinywan\Mcp\McpServer;
use Tinywan\Mcp\Registry\ServerDefinition;
use Tinywan\Mcp\Security\Hs256JwtTokenVerifier;

final class CalculatorServer
{
    public const AUDIENCE = 'mcp:calculator';

    public static function definition(): ServerDefinition
    {
        $secret = trim((string) (getenv('MCP_JWT_SECRET') ?: ''));
        $issuer = trim((string) (getenv('MCP_JWT_ISSUER') ?: ''));

        $server = McpServer::make('calculator', '/mcp/calculator')
            ->title('Calculator', '1.1.0')
            ->tools(CalculatorTool::class)
            ->allowAllTools();

        // Fail closed: if MCP_JWT_SECRET is missing or < 32 bytes, default DenyAllAuthenticator applies.
        if (strlen($secret) >= Hs256JwtTokenVerifier::MIN_SECRET_BYTES) {
            $server = $server->bearerToken(
                new Hs256JwtTokenVerifier(
                    secret: $secret,
                    audience: self::AUDIENCE,
                    issuer: $issuer !== '' ? $issuer : null,
                ),
            );
        }

        return $server->build();
    }
}
```

### 2. Generate `MCP_JWT_SECRET` and Verify

Generate a 64-character random hex secret and add it to the server's `.env`:

```bash
php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
```

```dotenv
MCP_JWT_SECRET=<generated-64-char-hex-secret>
# Optional: leave empty to skip iss check, or set a fixed issuer ID
MCP_JWT_ISSUER=
```

Restart Webman and verify that Bearer authentication is active (`Bearer: 1`):

```bash
php webman mcp:inspect
# [OK] MCP configuration is valid. Servers: 1; Tools: 1; Bearer: 1; ...
```

### 3. Issue a Short-Lived JWT

```bash
php webman mcp:token \
  --sub=codex-agent \
  --aud=mcp:calculator \
  --ttl=3600 \
  --scope="calculator:read"
```

If `MCP_JWT_ISSUER` is non-empty, pass the exact same value via `--iss=<MCP_JWT_ISSUER>`, otherwise
verification returns `401`. Calling `/mcp/calculator` without a valid JWT returns `401 Unauthorized`.

## Ergonomic API Reference

| Helper | Purpose | Common Methods |
| --- | --- | --- |
| `Tinywan\Mcp\McpServer` | Fluent immutable Server builder (deny-all by default) | `make($id, $path?)`, `title($name, $version?, $title?)`, `tools(...)`, `bearerToken($tokenOrVerifier, $principal?)`, `allowAnonymous()`, `allowAllTools()`, `withSecurity($auth?, $authz?)`, `withOptions($options?, $features?)`, `build()` |
| `Tinywan\Mcp\Security\Hs256JwtTokenVerifier` | Zero-dependency native HS256 JWT Bearer verifier (enforces `alg=HS256`, `>=32B` secret, `exp`, `nbf`, `iat`, `aud`, `iss`) | `new Hs256JwtTokenVerifier($secret, $audience?, $issuer?, $leewaySeconds?)`, `StaticBearerAuthenticator::hs256Jwt(...)` |
| `Tinywan\Mcp\Security\Hs256JwtSigner` | Zero-dependency native HS256 JWT issuer for short-lived agent tokens | `issue($subject, $ttlSeconds?, $audience?, $claims?)` |
| `Tinywan\Mcp\Tool\Schema\Schema` | JSON Schema 2020-12 builder (`additionalProperties: false` by default) | `object($additionalProperties?)`, `string(...)`, `number(...)`, `integer(...)`, `boolean(...)`, `array(...)`, `property(...)`, `required(...)`, `toArray()` |
| `Tinywan\Mcp\Tool\ToolCall` | Typed argument accessors inside `call()` | `has($key)`, `get($key, $default?)`, `string(...)`, `int(...)`, `float(...)`, `bool(...)`, `array(...)` |
| `Tinywan\Mcp\Tool\ToolResult` | Concise tool result factories | `text($text, $structured?)`, `json($data, $text?)`, `fail($message, $structured?)`, `success(...)`, `error(...)` |

`config/plugin/tinywan/webman-mcp/servers.php` accepts `ServerDefinition`, `McpServer` builders, or
Server class names implementing `public static function definition()`.

## Commands

Run commands from the Webman project root:

| Command | Description |
| --- | --- |
| `php webman make:mcp-server <name>` | Generate a Server scaffold |
| `php webman make:mcp-tool <name>` | Generate a Tool scaffold |
| `php webman mcp:list` | List configured Servers and Tools |
| `php webman mcp:inspect` | Validate configuration and Schemas |
| `php webman mcp:token` | Issue a short-lived HS256 JWT using a secret from an env var |
| `php webman mcp:install` | Publish individual missing configuration files |

`mcp:install` never overwrites existing files. It is not available when the command registration
configuration itself is missing.

## Documentation

- [Protocol compatibility](docs/PROTOCOL_COMPATIBILITY.md)
- [Security](docs/SECURITY.md)
- [Architecture](docs/ARCHITECTURE.md)
- [Contributing and release checks](docs/CONTRIBUTING.md)
- [Neuron AI application integration](docs/NEURON_AI_CLIENT.md)
- [Pinned official schema](resources/schema/README.md)
- [Calculator example](examples/Calculator)
- [Library Resource example](examples/Library)
- [Assistant Prompt example](examples/Assistant)

## Calling from an Application

Applications can call a known Tool directly with the stateless HTTP contract shown in Quick Start.
Keep the MCP URL, authentication, protocol metadata, and routing Headers on the server side; expose a
separate business endpoint to browsers and mobile clients instead of forwarding arbitrary MCP URLs.

For Neuron AI 3.16, use `McpClient::callTool()` when the Tool name and arguments are already known:

```php
use app\neuron\WebmanMcpTransport;
use NeuronAI\MCP\McpClient;

$client = new McpClient([
    'transport' => new WebmanMcpTransport(
        'http://127.0.0.1:8787/mcp/calculator',
    ),
]);

$response = $client->callTool('calculate', [
    'left' => 6,
    'right' => 7,
]);

$value = $response['result']['structuredContent']['value'];
```

`WebmanMcpTransport` is an application-side adapter. It maps Neuron's initialization sequence to this
SDK's stateless `server/discover` contract and adds the required `2026-07-28` metadata and routing
Headers. Do not add it to this Server SDK. See the
[complete Neuron AI integration guide](docs/NEURON_AI_CLIENT.md) for the adapter, application Service,
HTTP endpoint, Docker networking, and `McpConnector + Agent` example.

## Using with Codex and Other Agents

Start the Webman Server first and make sure the Agent can access its URL:

```bash
php start.php start
```

### Codex CLI

Enable MCP `2026-07-28` support first if your Codex CLI has it disabled by default:

```bash
# Enable permanently (recommended), or pass `--enable mcp_2026_07_28` for a single session
codex features enable mcp_2026_07_28
```

You can also enable it under `[features]` in `~/.codex/config.toml`:

```toml
[features]
mcp_2026_07_28 = true
```

Register the HTTP endpoint:

```bash
codex mcp add calculator --url http://127.0.0.1:8787/mcp/calculator
codex mcp list
```

If the Server uses HS256 JWT Bearer authentication, register only the **environment variable name**
(no plaintext secret or token is written to `~/.codex/config.toml`):

```bash
codex mcp add calculator \
  --url http://127.0.0.1:8787/mcp/calculator \
  --bearer-token-env-var MCP_CALCULATOR_TOKEN
```

Then issue a short-lived JWT into that environment variable in the **same terminal** before starting
Codex:

```bash
# Linux / macOS (bash / zsh)
export MCP_CALCULATOR_TOKEN="$(php webman mcp:token --sub=codex-agent --aud=mcp:calculator --ttl=3600)"
codex
```

```powershell
# Windows PowerShell
$env:MCP_CALCULATOR_TOKEN = (php webman mcp:token --sub=codex-agent --aud=mcp:calculator --ttl=3600).Trim()
codex
```

Inside Codex, run `/mcp` to verify `calculator` shows `connected`, then ask:

```text
Use the calculate Tool to add 6 and 7.
```

Codex should discover the Server and call `calculate`, returning `13`. When the token expires or you
open a new terminal, simply re-run the `mcp:token` export line and start `codex` again; neither
`config.toml` nor the server's `MCP_JWT_SECRET` needs to change.

### Other Agents

In the Agent's MCP settings, add a remote HTTP Server with these values:

| Setting | Value |
| --- | --- |
| Name | `calculator` |
| URL | `http://127.0.0.1:8787/mcp/calculator` |
| Transport | HTTP / Streamable HTTP |
| Protocol version | `2026-07-28` |

Configuration field names differ between Agents. A compatible Agent must support MCP `2026-07-28`
and send the official per-request `_meta`, `MCP-Protocol-Version`, `Mcp-Method`, and conditional
`Mcp-Name` routing Headers. This SDK does not support `initialize`, sessions, protocol downgrade,
legacy GET/DELETE SSE transport, or event replay. `subscriptions/listen` uses an authorized,
bounded POST response and delivers events at most once.

If the Agent runs in Docker, a VM, or another host, `127.0.0.1` points to that environment rather than
the Webman host. Use an address reachable from the Agent, such as `host.docker.internal`, a container
service name, or the Server's LAN/domain address.

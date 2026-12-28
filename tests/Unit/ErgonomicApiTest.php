<?php

declare(strict_types=1);

use Tinywan\Mcp\McpServer;
use Tinywan\Mcp\Registry\OriginPolicy;
use Tinywan\Mcp\Registry\RegisteredTool;
use Tinywan\Mcp\Registry\ServerOptions;
use Tinywan\Mcp\Security\AllowAllAuthorizer;
use Tinywan\Mcp\Security\AllowAnonymousAuthenticator;
use Tinywan\Mcp\Security\AuthenticationException;
use Tinywan\Mcp\Security\DenyAllAuthenticator;
use Tinywan\Mcp\Security\DenyAllAuthorizer;
use Tinywan\Mcp\Security\Principal;
use Tinywan\Mcp\Security\StaticBearerAuthenticator;
use Tinywan\Mcp\Security\StaticBearerTokenVerifier;
use Tinywan\Mcp\Tests\Fixtures\EchoTool;
use Tinywan\Mcp\Tool\Schema\Schema;
use Tinywan\Mcp\Tool\ToolCall;
use Tinywan\Mcp\Tool\ToolResult;
use Tinywan\Mcp\Transport\HttpRequestContext;

it('builds immutable servers with deny-all defaults and ergonomic fluent options', function (): void {
    $default = McpServer::make('design')->build();
    expect($default->id)
        ->toBe('design')
        ->and($default->path)
        ->toBe('/mcp/design')
        ->and($default->authenticator)
        ->toBeInstanceOf(DenyAllAuthenticator::class)
        ->and($default->authorizer)
        ->toBeInstanceOf(DenyAllAuthorizer::class)
        ->and($default->tools())
        ->toBe([]);

    $configured = McpServer::make('design')
        ->title('XiaoXue Design', '1.0.0', 'Design Studio')
        ->withOptions(new ServerOptions(
            originPolicy: new OriginPolicy(['https://design.tinywan.com']),
            instructions: 'Use structured inputs.',
            bodyLimit: 1_048_576,
        ))
        ->tools(EchoTool::class)
        ->allowAnonymous()
        ->allowAllTools()
        ->build();

    expect($configured->identity->name)
        ->toBe('XiaoXue Design')
        ->and($configured->identity->version)
        ->toBe('1.0.0')
        ->and($configured->options->instructions)
        ->toBe('Use structured inputs.')
        ->and($configured->options->bodyLimit)
        ->toBe(1_048_576)
        ->and($configured->options->originPolicy->allows('https://design.tinywan.com'))
        ->toBeTrue()
        ->and($configured->options->originPolicy->allows('https://evil.example'))
        ->toBeFalse()
        ->and($configured->tools())
        ->toHaveCount(1)
        ->and($configured->authenticator)
        ->toBeInstanceOf(AllowAnonymousAuthenticator::class)
        ->and($configured->authorizer)
        ->toBeInstanceOf(AllowAllAuthorizer::class);
});

it('configures digest-verified bearer authentication through McpServer', function (): void {
    $credential = bin2hex(random_bytes(16));
    $server = McpServer::make('secure')
        ->tools(new EchoTool())
        ->bearerToken($credential, new Principal('svc-design', ['scopes' => ['mcp:call']]))
        ->allowAllTools()
        ->build();

    expect($server->authenticator)->toBeInstanceOf(StaticBearerAuthenticator::class);

    $validRequest = new HttpRequestContext('POST', '/mcp/secure', ['Authorization' => "Bearer {$credential}"], '{}');
    $principal = $server->authenticator->authenticate($validRequest);
    expect($principal->id)
        ->toBe('svc-design')
        ->and($principal->attributes)
        ->toBe(['scopes' => ['mcp:call']]);

    $invalidRequest = new HttpRequestContext('POST', '/mcp/secure', ['Authorization' => 'Bearer invalid'], '{}');
    expect(fn(): Principal => $server->authenticator->authenticate($invalidRequest))
        ->toThrow(AuthenticationException::class);

    $digestServer = McpServer::make('digest')
        ->withSecurity(authenticator: new StaticBearerAuthenticator(new StaticBearerTokenVerifier([
            hash('sha256', $credential) => new Principal('digest-client'),
        ])))
        ->build();
    expect($digestServer->authenticator->authenticate($validRequest)->id)->toBe('digest-client');
});

it('rejects non-tool classes in RegisteredTool::fromClass', function (): void {
    expect(fn(): RegisteredTool => RegisteredTool::fromClass(stdClass::class))
        ->toThrow(InvalidArgumentException::class, 'must implement ToolInterface');
});

it('provides concise ToolResult factory helpers for text, json, and failures', function (): void {
    $text = ToolResult::text('hello');
    expect($text->isError)
        ->toBeFalse()
        ->and($text->hasStructuredContent)
        ->toBeFalse()
        ->and($text->toArray()['content'])
        ->toBe([['type' => 'text', 'text' => 'hello']]);

    $json = ToolResult::json(['models' => ['gpt-image-1'], 'count' => 1]);
    expect($json->isError)
        ->toBeFalse()
        ->and($json->hasStructuredContent)
        ->toBeTrue()
        ->and($json->structuredContent)
        ->toBe(['models' => ['gpt-image-1'], 'count' => 1])
        ->and($json->content[0]->toArray())
        ->toBe(['type' => 'text', 'text' => '{"models":["gpt-image-1"],"count":1}']);

    $fail = ToolResult::fail('Model unavailable.');
    expect($fail->isError)
        ->toBeTrue()
        ->and($fail->toArray()['content'])
        ->toBe([['type' => 'text', 'text' => 'Model unavailable.']]);
});

it('extracts typed arguments safely from ToolCall', function (): void {
    $call = new ToolCall('demo', [
        'name' => 'design',
        'limit' => 20,
        'ratio' => 1.5,
        'enabled' => true,
        'tags' => ['main', 'poster'],
        'badInt' => '20',
    ]);

    expect($call->has('name'))
        ->toBeTrue()
        ->and($call->has('missing'))
        ->toBeFalse()
        ->and($call->string('name'))
        ->toBe('design')
        ->and($call->string('missing', 'fallback'))
        ->toBe('fallback')
        ->and($call->int('limit'))
        ->toBe(20)
        ->and($call->int('badInt', 10))
        ->toBe(10)
        ->and($call->float('limit'))
        ->toBe(20.0)
        ->and($call->float('ratio'))
        ->toBe(1.5)
        ->and($call->bool('enabled'))
        ->toBeTrue()
        ->and($call->array('tags'))
        ->toBe(['main', 'poster'])
        ->and($call->array('name', []))
        ->toBe([]);
});

it('builds strict JSON Schema 2020-12 objects cleanly with Schema', function (): void {
    $schema = Schema::object()
        ->string('category', 'Filter category', enum: ['image', 'video'])
        ->integer('limit', 'Max items', minimum: 1, maximum: 50)
        ->number('temperature', minimum: 0.0, maximum: 2.0)
        ->boolean('enabled', 'Only enabled models')
        ->array('tags', ['type' => 'string'], 'Tag filter')
        ->property('meta', Schema::object()->string('source')->required('source'), 'Metadata')
        ->required('category', 'limit')
        ->toArray();

    expect($schema)->toBe([
        'type' => 'object',
        'properties' => [
            'category' => ['type' => 'string', 'enum' => ['image', 'video'], 'description' => 'Filter category'],
            'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50, 'description' => 'Max items'],
            'temperature' => ['type' => 'number', 'minimum' => 0.0, 'maximum' => 2.0],
            'enabled' => ['type' => 'boolean', 'description' => 'Only enabled models'],
            'tags' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Tag filter'],
            'meta' => [
                'type' => 'object',
                'properties' => ['source' => ['type' => 'string']],
                'additionalProperties' => false,
                'required' => ['source'],
                'description' => 'Metadata',
            ],
        ],
        'additionalProperties' => false,
        'required' => ['category', 'limit'],
    ]);

    expect(Schema::object(additionalProperties: true)->toArray()['additionalProperties'])->toBeTrue();
    expect(fn(): Schema => Schema::object()->string('bad', enum: []))
        ->toThrow(InvalidArgumentException::class, 'cannot be empty');
});

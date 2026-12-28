<?php

declare(strict_types=1);

namespace Tinywan\Mcp\Webman;

use Tinywan\Mcp\McpServer;
use Tinywan\Mcp\Registry\RegistryException;
use Tinywan\Mcp\Registry\ServerDefinition;
use Tinywan\Mcp\Registry\ServerRegistry;

final class RegistryProvider
{
    public static function load(): ServerRegistry
    {
        return self::fromConfig(function_exists('config') ? config('plugin.tinywan.webman-mcp.servers', []) : []);
    }

    public static function fromConfig(mixed $configured): ServerRegistry
    {
        if (is_array($configured) && array_key_exists('servers', $configured)) {
            return new ServerRegistry(self::serverDefinitions($configured['servers']));
        }

        return new ServerRegistry(self::serverDefinitions($configured));
    }

    /**
     * @return list<ServerDefinition>
     */
    private static function serverDefinitions(mixed $configured): array
    {
        if (!is_array($configured)) {
            throw new RegistryException('MCP Server configuration must be an array.');
        }

        $servers = [];
        foreach (array_keys($configured) as $key) {
            $servers[] = self::resolveDefinition($key, $configured[$key]);
        }

        return $servers;
    }

    private static function resolveDefinition(int|string $key, mixed $entry): ServerDefinition
    {
        if ($entry instanceof ServerDefinition) {
            return $entry;
        }

        if ($entry instanceof McpServer) {
            return $entry->build();
        }

        if (is_string($entry) && class_exists($entry) && is_callable([$entry, 'definition'])) {
            return self::normalizeDefinition($key, $entry::definition());
        }

        return self::normalizeDefinition($key, $entry);
    }

    private static function normalizeDefinition(int|string $key, mixed $entry): ServerDefinition
    {
        if ($entry instanceof ServerDefinition) {
            return $entry;
        }

        if ($entry instanceof McpServer) {
            return $entry->build();
        }

        throw new RegistryException(
            "MCP Server configuration entry '{$key}' must be a ServerDefinition, McpServer, or Server class.",
        );
    }

    private function __construct() {}
}

<?php

declare(strict_types=1);

namespace Tinywan\Mcp\Webman;

use Closure;
use RuntimeException;
use support\Container as SupportContainer;
use Tinywan\Mcp\Prompt\ContainerPromptResolver;
use Tinywan\Mcp\Registry\ServerRegistry;
use Tinywan\Mcp\Resource\ContainerResourceResolver;
use Tinywan\Mcp\Runtime\ProcessCancellationCoordinator;
use Tinywan\Mcp\Subscription\ContainerSubscriptionResolver;
use Tinywan\Mcp\Subscription\SubscriptionServices;
use Tinywan\Mcp\Tool\ContainerToolResolver;
use Tinywan\Mcp\Transport\StreamableHttpTransport;
use Tinywan\Mcp\Transport\TransportServices;
use Tinywan\Mcp\Transport\WebmanHttpTransport;
use Webman\Container;
use Webman\Http\Request;
use Webman\Http\Response;
use Webman\Route;

final class McpBootstrap
{
    public static function register(mixed $configured): ServerRegistry
    {
        $registry = RegistryProvider::fromConfig($configured);
        $transport = self::transport($registry, self::container());

        foreach ($registry->servers() as $server) {
            // Exclude OPTIONS so Webman apps with a global CORS preflight catch-all route do not fail in FastRoute.
            Route::add(['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'HEAD'], $server->path, $transport->handle(...));
        }

        return $registry;
    }

    public static function transport(ServerRegistry $registry, Container $container): WebmanHttpTransport
    {
        return new WebmanHttpTransport(
            new StreamableHttpTransport(
                $registry,
                new ContainerToolResolver($container),
                new ContainerResourceResolver($container),
                new ContainerPromptResolver($container),
                services: new TransportServices(
                    new SubscriptionServices(
                        new ContainerSubscriptionResolver($container),
                        new ProcessCancellationCoordinator(),
                    ),
                ),
            ),
        );
    }

    /**
     * @return array<string, Closure(Request): Response>
     */
    public static function routeCallbacks(ServerRegistry $registry, Container $container): array
    {
        $transport = self::transport($registry, $container);
        $routes = [];
        foreach ($registry->servers() as $server) {
            $routes[$server->path] = $transport->handle(...);
        }

        return $routes;
    }

    private static function container(): Container
    {
        $container = SupportContainer::instance();
        if (!$container instanceof Container) {
            throw new RuntimeException('The Webman container must be an instance of Webman\\Container.');
        }

        return $container;
    }

    private function __construct() {}
}

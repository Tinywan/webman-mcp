<?php

declare(strict_types=1);

namespace Tinywan\Mcp\Examples\Calculator;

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

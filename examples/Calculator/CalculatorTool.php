<?php

declare(strict_types=1);

namespace Tinywan\Mcp\Examples\Calculator;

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
            'Perform one arithmetic operation on two numbers.',
            Schema::object()
                ->string('operation', enum: ['add', 'subtract', 'multiply', 'divide'])
                ->number('left')
                ->number('right')
                ->required('operation', 'left', 'right')
                ->toArray(),
            Schema::object()->number('value')->required('value')->toArray(),
            'Calculator',
        );
    }

    public function call(ToolCall $call, ExecutionContext $context): ToolResult
    {
        $operation = $call->string('operation');
        $left = $call->float('left');
        $right = $call->float('right');
        if ($operation === null || $left === null || $right === null) {
            return ToolResult::fail('Invalid calculator arguments.');
        }

        if ($operation === 'divide' && $right === 0.0) {
            return ToolResult::fail('Division by zero is not allowed.');
        }

        $value = match ($operation) {
            'add' => $left + $right,
            'subtract' => $left - $right,
            'multiply' => $left * $right,
            'divide' => $left / $right,
            default => null,
        };
        if ($value === null) {
            return ToolResult::fail('Unsupported calculator operation.');
        }

        return ToolResult::json(['value' => $value], (string) $value);
    }
}

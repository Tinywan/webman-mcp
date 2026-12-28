<?php

declare(strict_types=1);

namespace Tinywan\Mcp\Registry;

use InvalidArgumentException;
use ReflectionClass;
use Tinywan\Mcp\Contracts\ToolInterface;
use Tinywan\Mcp\Tool\ToolDefinition;

final readonly class RegisteredTool
{
    /**
     * @param class-string<ToolInterface> $handlerClass
     */
    public function __construct(
        public ToolDefinition $definition,
        public string $handlerClass,
    ) {}

    public static function fromClass(string $toolClass): self
    {
        if (!class_exists($toolClass)) {
            throw new InvalidArgumentException("MCP Tool class '{$toolClass}' does not exist.");
        }

        $reflection = new ReflectionClass($toolClass);
        if (!$reflection->isInstantiable() || !$reflection->implementsInterface(ToolInterface::class)) {
            throw new InvalidArgumentException("MCP Tool class '{$toolClass}' must implement ToolInterface.");
        }

        /** @var ToolInterface $tool */
        $tool = $reflection->newInstance();

        return new self($tool->definition(), $tool::class);
    }

    public static function fromInstance(ToolInterface $tool): self
    {
        return new self($tool->definition(), $tool::class);
    }
}

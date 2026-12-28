<?php

declare(strict_types=1);

namespace Tinywan\Mcp\Tool;

final readonly class ToolCall
{
    /**
     * @param array<string, mixed> $arguments
     */
    public function __construct(
        public string $name,
        public array $arguments,
    ) {}

    public function has(string $name): bool
    {
        return array_key_exists($name, $this->arguments);
    }

    public function get(string $name, mixed $default = null): mixed
    {
        return array_key_exists($name, $this->arguments) ? $this->arguments[$name] : $default;
    }

    public function string(string $name, ?string $default = null): ?string
    {
        if (!array_key_exists($name, $this->arguments) || !is_string($this->arguments[$name])) {
            return $default;
        }

        return $this->arguments[$name];
    }

    public function int(string $name, ?int $default = null): ?int
    {
        if (!array_key_exists($name, $this->arguments) || !is_int($this->arguments[$name])) {
            return $default;
        }

        return $this->arguments[$name];
    }

    public function float(string $name, ?float $default = null): ?float
    {
        if (
            !array_key_exists($name, $this->arguments)
            || !is_int($this->arguments[$name]) && !is_float($this->arguments[$name])
        ) {
            return $default;
        }

        return (float) $this->arguments[$name];
    }

    public function bool(string $name, ?bool $default = null): ?bool
    {
        if (!array_key_exists($name, $this->arguments) || !is_bool($this->arguments[$name])) {
            return $default;
        }

        return $this->arguments[$name];
    }

    /**
     * @param null|array<array-key, mixed> $default
     * @return null|array<array-key, mixed>
     */
    public function array(string $name, ?array $default = null): ?array
    {
        if (!array_key_exists($name, $this->arguments) || !is_array($this->arguments[$name])) {
            return $default;
        }

        return $this->arguments[$name];
    }
}

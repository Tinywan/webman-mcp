<?php

declare(strict_types=1);

namespace Tinywan\Mcp\Tool\Schema;

use InvalidArgumentException;

final readonly class Schema
{
    /**
     * @param array<string, array<string, mixed>> $properties
     * @param list<string> $requiredFields
     */
    private function __construct(
        private array $properties = [],
        private array $requiredFields = [],
        private bool $additionalProperties = false,
    ) {}

    public static function object(bool $additionalProperties = false): self
    {
        return new self(additionalProperties: $additionalProperties);
    }

    /**
     * @param null|list<string> $enum
     */
    public function string(string $name, ?string $description = null, ?array $enum = null): self
    {
        $field = ['type' => 'string'];
        if ($enum !== null) {
            if ($enum === []) {
                throw new InvalidArgumentException("Schema enum for '{$name}' cannot be empty.");
            }
            $field['enum'] = array_values($enum);
        }

        return $this->property($name, $field, $description);
    }

    public function number(
        string $name,
        ?string $description = null,
        ?float $minimum = null,
        ?float $maximum = null,
    ): self {
        $field = ['type' => 'number'];
        if ($minimum !== null) {
            $field['minimum'] = $minimum;
        }
        if ($maximum !== null) {
            $field['maximum'] = $maximum;
        }

        return $this->property($name, $field, $description);
    }

    public function integer(string $name, ?string $description = null, ?int $minimum = null, ?int $maximum = null): self
    {
        $field = ['type' => 'integer'];
        if ($minimum !== null) {
            $field['minimum'] = $minimum;
        }
        if ($maximum !== null) {
            $field['maximum'] = $maximum;
        }

        return $this->property($name, $field, $description);
    }

    public function boolean(string $name, ?string $description = null): self
    {
        return $this->property($name, ['type' => 'boolean'], $description);
    }

    /**
     * @param self|array<string, mixed> $items
     */
    public function array(string $name, self|array $items, ?string $description = null): self
    {
        return $this->property(
            $name,
            [
                'type' => 'array',
                'items' => $items instanceof self ? $items->toArray() : $items,
            ],
            $description,
        );
    }

    /**
     * @param self|array<string, mixed> $definition
     */
    public function property(string $name, self|array $definition, ?string $description = null): self
    {
        if ($name === '') {
            throw new InvalidArgumentException('Schema property name cannot be empty.');
        }

        $field = $definition instanceof self ? $definition->toArray() : $definition;
        if ($description !== null && $description !== '') {
            $field['description'] = $description;
        }

        $properties = $this->properties;
        $properties[$name] = $field;

        return new self($properties, $this->requiredFields, $this->additionalProperties);
    }

    public function required(string ...$names): self
    {
        $requiredFields = $this->requiredFields;
        foreach ($names as $name) {
            if ($name === '') {
                throw new InvalidArgumentException('Schema required property name cannot be empty.');
            }
            if (!in_array($name, $requiredFields, strict: true)) {
                $requiredFields[] = $name;
            }
        }

        return new self($this->properties, $requiredFields, $this->additionalProperties);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $schema = [
            'type' => 'object',
            'properties' => $this->properties,
            'additionalProperties' => $this->additionalProperties,
        ];

        if ($this->requiredFields !== []) {
            $schema['required'] = $this->requiredFields;
        }

        return $schema;
    }
}

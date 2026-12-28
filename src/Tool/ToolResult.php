<?php

declare(strict_types=1);

namespace Tinywan\Mcp\Tool;

use JsonException;
use Tinywan\Mcp\Tool\Content\TextContent;
use Tinywan\Mcp\Tool\Content\ToolContentInterface;

final readonly class ToolResult
{
    /**
     * @param list<ToolContentInterface> $content
     */
    public function __construct(
        public array $content,
        public mixed $structuredContent = null,
        public bool $hasStructuredContent = false,
        public bool $isError = false,
    ) {}

    /**
     * @param list<ToolContentInterface> $content
     */
    public static function success(array $content, mixed $structuredContent = null): self
    {
        return new self($content, $structuredContent, func_num_args() >= 2);
    }

    /**
     * @param list<ToolContentInterface> $content
     */
    public static function error(array $content, mixed $structuredContent = null): self
    {
        return new self($content, $structuredContent, func_num_args() >= 2, true);
    }

    public static function text(string $text, mixed $structuredContent = null): self
    {
        if (func_num_args() >= 2) {
            return self::success([new TextContent($text)], $structuredContent);
        }

        return self::success([new TextContent($text)]);
    }

    /**
     * @param array<string, mixed> $data
     * @throws JsonException
     */
    public static function json(array $data, ?string $text = null): self
    {
        $encoded = $text ?? json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        return self::success([new TextContent($encoded)], $data);
    }

    public static function fail(string $message, mixed $structuredContent = null): self
    {
        if (func_num_args() >= 2) {
            return self::error([new TextContent($message)], $structuredContent);
        }

        return self::error([new TextContent($message)]);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $data = [
            'resultType' => 'complete',
            'content' => array_map(
                static fn(ToolContentInterface $content): array => $content->toArray(),
                $this->content,
            ),
        ];

        if ($this->hasStructuredContent) {
            $data['structuredContent'] = $this->structuredContent;
        }

        if ($this->isError) {
            $data['isError'] = true;
        }

        return $data;
    }
}

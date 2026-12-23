<?php

declare(strict_types=1);

namespace SkipCap;

use SkipCap\Internal\Body;

/** Answer a question given as text. */
final readonly class TextTask implements Task
{
    public function __construct(
        public string $text,
        public ?bool $caseSensitive = null,
        public ?int $numeric = null,
        public ?bool $phrase = null,
        public ?bool $calc = null,
        public ?string $instructions = null,
        public ?string $language = null,
    ) {
    }

    public function body(): array
    {
        return Body::withOptions(
            ['type' => 'text', 'text' => $this->text],
            [
                'case_sensitive' => $this->caseSensitive,
                'numeric' => $this->numeric,
                'phrase' => $this->phrase,
                'calc' => $this->calc,
                'instructions' => $this->instructions,
                'language' => $this->language,
            ],
        );
    }
}

<?php

declare(strict_types=1);

namespace SkipCap;

use SkipCap\Internal\Body;

/**
 * Select the tiles of a grid image that match `$instructions`.
 *
 * The answer lists the tiles, such as `click:1/4/7`, or is `click:none`. Give
 * the image as exactly one of `$image`, `$imagePath` or `$imageBase64`.
 * `$instructions` is required and must not be empty.
 */
final readonly class GridTask implements Task
{
    public function __construct(
        #[\SensitiveParameter] public ?string $image = null,
        public ?string $imagePath = null,
        #[\SensitiveParameter] public ?string $imageBase64 = null,
        public ?string $instructions = null,
        public ?int $rows = null,
        public ?int $cols = null,
        public ?string $language = null,
    ) {
        Body::checkOneImage($image, $imagePath, $imageBase64);
        if ($instructions === null || trim($instructions) === '') {
            throw new \InvalidArgumentException('instructions must not be empty');
        }
    }

    public function body(): array
    {
        return Body::withOptions(
            ['type' => 'grid', 'image' => Body::encodeImage($this->image, $this->imagePath, $this->imageBase64)],
            [
                'instructions' => $this->instructions,
                'rows' => $this->rows,
                'cols' => $this->cols,
                'language' => $this->language,
            ],
        );
    }

    /** @return array<string, mixed> */
    public function __debugInfo(): array
    {
        return ['imagePath' => $this->imagePath, 'instructions' => $this->instructions];
    }
}

<?php

declare(strict_types=1);

namespace SkipCap;

use SkipCap\Internal\Body;

/**
 * Read the text in an image.
 *
 * Give the image as exactly one of `$image` (bytes), `$imagePath` (a file) or
 * `$imageBase64` (a Base64 string).
 */
final readonly class ImageTask implements Task
{
    /**
     * @param int|null $numeric 0 any characters, 1 digits only, 2 letters only,
     *                          3 only digits or only letters, 4 both digits and letters
     */
    public function __construct(
        #[\SensitiveParameter] public ?string $image = null,
        public ?string $imagePath = null,
        #[\SensitiveParameter] public ?string $imageBase64 = null,
        public ?bool $caseSensitive = null,
        public ?int $numeric = null,
        public ?bool $phrase = null,
        public ?bool $calc = null,
        public ?string $instructions = null,
        public ?string $language = null,
    ) {
        Body::checkOneImage($image, $imagePath, $imageBase64);
    }

    public function body(): array
    {
        return Body::withOptions(
            ['type' => 'image', 'image' => Body::encodeImage($this->image, $this->imagePath, $this->imageBase64)],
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

    /** @return array<string, mixed> */
    public function __debugInfo(): array
    {
        return ['imagePath' => $this->imagePath, 'language' => $this->language];
    }
}

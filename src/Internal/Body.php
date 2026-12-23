<?php

declare(strict_types=1);

namespace SkipCap\Internal;

/** @internal Helpers that build task bodies. */
final class Body
{
    public static function checkOneImage(
        #[\SensitiveParameter] ?string $image,
        ?string $imagePath,
        #[\SensitiveParameter] ?string $imageBase64,
    ): void {
        $given = count(array_filter([$image, $imagePath, $imageBase64], static fn (?string $v): bool => $v !== null));
        if ($given !== 1) {
            throw new \InvalidArgumentException('pass exactly one of image, imagePath or imageBase64');
        }
    }

    public static function encodeImage(
        #[\SensitiveParameter] ?string $image,
        ?string $imagePath,
        #[\SensitiveParameter] ?string $imageBase64,
    ): string {
        if ($image !== null) {
            return base64_encode($image);
        }
        if ($imagePath !== null) {
            $bytes = is_file($imagePath) && is_readable($imagePath) ? file_get_contents($imagePath) : false;
            if ($bytes === false) {
                throw new \InvalidArgumentException("cannot read the image file {$imagePath}");
            }

            return base64_encode($bytes);
        }

        return $imageBase64 ?? '';
    }

    /**
     * @param array<string, mixed> $body
     * @param array<string, mixed> $options
     *
     * @return array<string, mixed>
     */
    public static function withOptions(array $body, array $options): array
    {
        $options = array_filter($options, static fn (mixed $v): bool => $v !== null);
        if ($options !== []) {
            $body['options'] = $options;
        }

        return $body;
    }

    private function __construct()
    {
    }
}

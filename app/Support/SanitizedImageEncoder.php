<?php

namespace App\Support;

use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use RuntimeException;

class SanitizedImageEncoder
{
    /**
     * Re-encode an uploaded image to strip EXIF/GPS/camera metadata while preserving orientation.
     *
     * @return array{filename: string, contents: string}
     */
    public function encode(UploadedFile $photo): array
    {
        $realPath = $photo->getRealPath();

        if ($realPath === false) {
            throw new RuntimeException('Unable to locate uploaded leak photo.');
        }

        $rawBytes = file_get_contents($realPath);

        if ($rawBytes === false || $rawBytes === '') {
            throw new RuntimeException('Unable to read uploaded leak photo.');
        }

        $mimeType = $photo->getMimeType() ?? 'image/jpeg';
        $orientation = $this->readOrientation($realPath, $mimeType);

        $image = @imagecreatefromstring($rawBytes);

        if (! $image instanceof GdImage) {
            throw new RuntimeException('Unsupported or corrupted leak photo.');
        }

        $normalized = $this->applyOrientation($image, $orientation);
        $target = $this->selectOutputFormat($mimeType);

        if (in_array($target['extension'], ['png', 'webp'], true)) {
            imagealphablending($normalized, false);
            imagesavealpha($normalized, true);
        }

        ob_start();
        $encodedOk = match ($target['extension']) {
            'png' => imagepng($normalized, null, 6),
            'webp' => imagewebp($normalized, null, 85),
            default => imagejpeg($normalized, null, 85),
        };
        $encodedBytes = ob_get_clean();

        imagedestroy($normalized);

        if (! $encodedOk || ! is_string($encodedBytes) || $encodedBytes === '') {
            throw new RuntimeException('Failed to re-encode leak photo.');
        }

        return [
            'filename' => Str::uuid()->toString().'.'.$target['extension'],
            'contents' => $encodedBytes,
        ];
    }

    private function readOrientation(string $path, string $mimeType): int
    {
        if (! function_exists('exif_read_data') || ! in_array($mimeType, ['image/jpeg', 'image/jpg', 'image/tiff'], true)) {
            return 1;
        }

        $exif = @exif_read_data($path);

        if (! is_array($exif)) {
            return 1;
        }

        $orientation = $exif['Orientation'] ?? 1;

        return is_int($orientation) ? $orientation : 1;
    }

    private function applyOrientation(GdImage $image, int $orientation): GdImage
    {
        $result = match ($orientation) {
            2 => $this->flip($image, IMG_FLIP_HORIZONTAL),
            3 => $this->rotate($image, 180),
            4 => $this->flip($image, IMG_FLIP_VERTICAL),
            5 => $this->rotate($this->flip($image, IMG_FLIP_HORIZONTAL), 90),
            6 => $this->rotate($image, -90),
            7 => $this->rotate($this->flip($image, IMG_FLIP_HORIZONTAL), -90),
            8 => $this->rotate($image, 90),
            default => $image,
        };

        return $result;
    }

    private function flip(GdImage $image, int $mode): GdImage
    {
        imageflip($image, $mode);

        return $image;
    }

    private function rotate(GdImage $image, float $angle): GdImage
    {
        $rotated = imagerotate($image, $angle, 0);

        if (! $rotated instanceof GdImage) {
            return $image;
        }

        imagedestroy($image);

        return $rotated;
    }

    /**
     * @return array{extension: 'jpg'|'png'|'webp'}
     */
    private function selectOutputFormat(string $mimeType): array
    {
        return match ($mimeType) {
            'image/png' => ['extension' => 'png'],
            'image/webp' => ['extension' => 'webp'],
            default => ['extension' => 'jpg'],
        };
    }
}

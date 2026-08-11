<?php

namespace WebPOptimizer\Converter\Drivers;

final class GdDriver implements ImageDriverInterface {

    public function isAvailable(): bool {
        return extension_loaded('gd') && function_exists('imagewebp');
    }

    public function name(): string {
        return 'gd';
    }

    public function convert(string $src, string $dst, int $quality, array $options): array {
        $data = @file_get_contents($src);
        if ($data === false) {
            return ['success' => false, 'error' => 'unreadable_source'];
        }

        $image = @imagecreatefromstring($data);
        if (!$image) {
            return ['success' => false, 'error' => 'invalid_source'];
        }

        $ext = strtolower(pathinfo($src, PATHINFO_EXTENSION));

        if ($ext === 'jpeg' || $ext === 'jpg') {
            $this->applyExifOrientation($image, $src);
        }

        if ($ext === 'png' || $ext === 'gif') {
            imagealphablending($image, false);
            imagesavealpha($image, true);
        }

        $result = imagewebp($image, $dst, $quality);
        $size = $result ? (int) @filesize($dst) : 0;

        imagedestroy($image);

        if (!$result || $size === 0) {
            @unlink($dst);

            return ['success' => false, 'error' => 'webp_encode_failed'];
        }

        return ['success' => true, 'error' => '', 'size' => $size];
    }

    private function applyExifOrientation(&$image, string $src): void {
        if (!function_exists('exif_read_data')) {
            return;
        }

        $exif = @exif_read_data($src);
        if ($exif === false || empty($exif['Orientation'])) {
            return;
        }

        $orientation = (int) $exif['Orientation'];

        switch ($orientation) {
            case 3:
                $rotated = imagerotate($image, 180, 0);
                break;
            case 6:
                $rotated = imagerotate($image, -90, 0);
                break;
            case 8:
                $rotated = imagerotate($image, 90, 0);
                break;
            case 2:
                imageflip($image, IMG_FLIP_HORIZONTAL);

                return;
            case 4:
                imageflip($image, IMG_FLIP_VERTICAL);

                return;
            case 5:
                $rotated = imagerotate($image, 90, 0);
                imagedestroy($image);
                $image = $rotated;
                imageflip($image, IMG_FLIP_HORIZONTAL);

                return;
            case 7:
                $rotated = imagerotate($image, 90, 0);
                imagedestroy($image);
                $image = $rotated;
                imageflip($image, IMG_FLIP_VERTICAL);

                return;
            default:
                return;
        }

        if (isset($rotated)) {
            imagedestroy($image);
            $image = $rotated;
        }
    }
}

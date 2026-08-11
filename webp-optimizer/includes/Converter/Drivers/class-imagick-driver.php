<?php

namespace WebPOptimizer\Converter\Drivers;

use Imagick;
use ImagickException;

final class ImagickDriver implements ImageDriverInterface {

    public function isAvailable(): bool {
        return class_exists(Imagick::class) && extension_loaded('imagick');
    }

    public function name(): string {
        return 'imagick';
    }

    public function convert(string $src, string $dst, int $quality, array $options): array {
        try {
            $image = new Imagick($src);

            if (strtolower(pathinfo($src, PATHINFO_EXTENSION)) === 'gif' && $image->getNumberImages() > 1) {
                $image->coalesceImages();
            }

            $orientation = $image->getImageOrientation();
            if ($orientation !== Imagick::ORIENTATION_UNDEFINED) {
                $image->autoOrient();
            }

            $image->setImageFormat('webp');
            $image->setImageCompressionQuality($quality);
            $image->setOption('webp:lossless', 'false');

            if (!empty($options['strip_exif'])) {
                $image->stripImage();
            }

            $image->writeImage($dst);
            $image->clear();
            $image->destroy();

            if (!file_exists($dst) || (int) filesize($dst) === 0) {
                return ['success' => false, 'error' => 'no_output'];
            }

            return ['success' => true, 'error' => '', 'size' => (int) filesize($dst)];
        } catch (ImagickException $e) {
            @unlink($dst);

            return ['success' => false, 'error' => 'imagick: ' . $e->getMessage()];
        } catch (\Throwable $e) {
            @unlink($dst);

            return ['success' => false, 'error' => 'imagick: ' . $e->getMessage()];
        }
    }
}

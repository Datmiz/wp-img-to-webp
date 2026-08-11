<?php

namespace WebPOptimizer\Converter;

use WebPOptimizer\Converter\Drivers\GdDriver;
use WebPOptimizer\Converter\Drivers\ImageDriverInterface;
use WebPOptimizer\Converter\Drivers\ImagickDriver;
use WebPOptimizer\Database\DatabaseManager;

final class ImageConverter {

    private ?ImageDriverInterface $driver = null;
    private ImageValidator $validator;

    public function __construct() {
        $this->validator = new ImageValidator();
    }

    public function driver(): ?ImageDriverInterface {
        if ($this->driver !== null) {
            return $this->driver;
        }

        $drivers = [new ImagickDriver(), new GdDriver()];

        foreach ($drivers as $candidate) {
            if ($candidate->isAvailable()) {
                $this->driver = $candidate;

                return $this->driver;
            }
        }

        return null;
    }

    public function driverName(): string {
        $driver = $this->driver();

        return $driver ? $driver->name() : '';
    }

    public function isAvailable(): bool {
        return $this->driver() !== null;
    }

    public function convert(string $src, string $dst, int $quality, array $options = []): array {
        $driver = $this->driver();
        if ($driver === null) {
            return ['success' => false, 'error' => 'no_driver'];
        }

        if (!file_exists($src)) {
            return ['success' => false, 'error' => 'source_missing'];
        }
        if (!is_readable($src)) {
            return ['success' => false, 'error' => 'source_not_readable'];
        }

        $dir = dirname($dst);
        if (!is_dir($dir) || !is_writable($dir)) {
            return ['success' => false, 'error' => 'dest_not_writable'];
        }

        if (!empty($options['max_webp_mb'])) {
            $maxBytes = (int) $options['max_webp_mb'] * 1024 * 1024;
            if (@disk_free_space($dir) !== false && @disk_free_space($dir) < $maxBytes) {
                return ['success' => false, 'error' => 'disk_space_insufficient'];
            }
        }

        if (file_exists($dst) && !is_writable($dst)) {
            return ['success' => false, 'error' => 'dest_exists_not_writable'];
        }

        $result = $driver->convert($src, $dst, $quality, $options);
        if (empty($result['success'])) {
            return $result;
        }

        $validation = $this->validator->validate($dst);
        if (!$this->validator->isValid($validation)) {
            @unlink($dst);

            return ['success' => false, 'error' => 'validation_failed'];
        }

        return $result;
    }

    public function resolveWebpRelPath(string $relPath, int $fileId = 0, bool $forEstimate = false): array {
        $uploads = wp_upload_dir();
        $dir = dirname($relPath);
        $base = pathinfo($relPath, PATHINFO_FILENAME);
        $absDir = trailingslashit((string) $uploads['basedir']) . ($dir === '.' ? '' : $dir);

        $candidate = ($dir === '.' ? '' : $dir . '/') . $base . '.webp';

        if ($fileId > 0) {
            $existing = DatabaseManager::instance()->getRow(
                "SELECT webp_rel_path, status FROM " . DatabaseManager::instance()->table('files') . " WHERE id = %d",
                $fileId
            );
            if ($existing && !empty($existing->webp_rel_path) && $existing->webp_rel_path !== '') {
                $abs = trailingslashit((string) $uploads['basedir']) . $existing->webp_rel_path;
                if (file_exists($abs) || $existing->status === 'converted' || $existing->status === 'replaced') {
                    return ['rel_path' => $existing->webp_rel_path, 'conflict' => false, 'reused' => true];
                }
            }
        }

        if (!$forEstimate && file_exists(trailingslashit($absDir) . $base . '.webp')) {
            $i = 1;
            while (file_exists(trailingslashit($absDir) . $base . '-' . $i . '.webp')) {
                $i++;
            }
            $candidate = ($dir === '.' ? '' : $dir . '/') . $base . '-' . $i . '.webp';

            return ['rel_path' => $candidate, 'conflict' => true, 'reused' => false];
        }

        return ['rel_path' => $candidate, 'conflict' => false, 'reused' => false];
    }
}

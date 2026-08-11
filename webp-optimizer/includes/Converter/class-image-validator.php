<?php

namespace WebPOptimizer\Converter;

final class ImageValidator {

    public function validate(string $path): array {
        $checks = [
            'exists' => file_exists($path),
            'readable' => is_readable($path),
        ];

        if ($checks['exists'] && $checks['readable']) {
            $checks['size'] = (int) @filesize($path) > 0;

            $info = @getimagesize($path);
            $checks['image'] = $info !== false;
            $checks['dimensions'] = $info !== false && (int) $info[0] > 0 && (int) $info[1] > 0;
            $checks['webp_type'] = $info !== false && ($info[2] === IMAGETYPE_WEBP || strtolower((string) pathinfo($path, PATHINFO_EXTENSION)) === 'webp');

            $mime = $this->detectMime($path);
            $checks['mime'] = $mime === 'image/webp';
        } else {
            $checks['size'] = false;
            $checks['image'] = false;
            $checks['dimensions'] = false;
            $checks['webp_type'] = false;
            $checks['mime'] = false;
        }

        return $checks;
    }

    public function isValid(array $checks): bool {
        foreach (['exists', 'readable', 'size', 'image', 'dimensions', 'webp_type', 'mime'] as $key) {
            if (empty($checks[$key])) {
                return false;
            }
        }

        return true;
    }

    public function validateUrl(string $url): bool {
        $response = wp_remote_head($url, ['timeout' => 15, 'redirection' => 3]);
        if (is_wp_error($response)) {
            return false;
        }

        return (int) wp_remote_retrieve_response_code($response) === 200;
    }

    public function validateLocalUrl(string $url): bool {
        $uploads = wp_upload_dir();
        $path = wp_parse_url($url, PHP_URL_PATH) ?? '';
        $base = wp_parse_url($uploads['baseurl'], PHP_URL_PATH) ?? '';

        if ($path !== '' && str_starts_with($path, $base)) {
            $rel = ltrim(substr($path, strlen($base)), '/');
            $abs = trailingslashit((string) $uploads['basedir']) . $rel;

            if (file_exists($abs)) {
                return true;
            }
        }

        return $this->validateUrl($url);
    }

    private function detectMime(string $path): string {
        if (function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo !== false) {
                $mime = (string) finfo_file($finfo, $path);
                finfo_close($finfo);

                return strtolower($mime);
            }
        }

        if (function_exists('mime_content_type')) {
            return strtolower((string) mime_content_type($path));
        }

        return '';
    }
}

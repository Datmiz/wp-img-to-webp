<?php

namespace WebPOptimizer\Scanner;

final class Normalizer {

    private const RASTER_EXTS = ['jpg', 'jpeg', 'png', 'gif', 'bmp', 'tiff', 'tif', 'webp', 'avif'];

    private static ?string $uploadBasePath = null;
    private static ?array $ownHosts = null;

    public static function rasterExtensions(): array {
        return self::RASTER_EXTS;
    }

    public static function isRasterPath(string $path): bool {
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        return in_array($ext, self::RASTER_EXTS, true);
    }

    public static function isRasterExtension(string $ext): bool {
        return in_array(strtolower($ext), self::RASTER_EXTS, true);
    }

    public static function uploadBasePath(): string {
        if (self::$uploadBasePath !== null) {
            return self::$uploadBasePath;
        }

        $base = wp_upload_dir()['baseurl'] ?? '';
        $path = wp_parse_url($base, PHP_URL_PATH) ?? '';
        self::$uploadBasePath = trim((string) $path, '/');

        return self::$uploadBasePath;
    }

    public static function ownHosts(): array {
        if (self::$ownHosts !== null) {
            return self::$ownHosts;
        }

        $hosts = [];
        foreach ([home_url(), site_url()] as $url) {
            $host = wp_parse_url($url, PHP_URL_HOST);
            if ($host) {
                $hosts[] = strtolower((string) $host);
            }
        }

        self::$ownHosts = array_values(array_unique($hosts));

        return self::$ownHosts;
    }

    public static function hasForeignHost(string $url): bool {
        $host = wp_parse_url($url, PHP_URL_HOST);
        if ($host === null) {
            return false;
        }

        $host = strtolower((string) $host);

        return !in_array($host, self::ownHosts(), true);
    }

    public static function normalizeUrlPath(string $token): ?string {
        $token = trim($token);

        if ($token === '') {
            return null;
        }

        $path = null;

        if (str_starts_with($token, 'http://') || str_starts_with($token, 'https://')) {
            $path = wp_parse_url($token, PHP_URL_PATH);
        } elseif (str_starts_with($token, '//')) {
            $path = wp_parse_url('https:' . $token, PHP_URL_PATH);
        } else {
            $path = parse_url($token, PHP_URL_PATH) ?: $token;
        }

        if ($path === null) {
            return null;
        }

        $path = urldecode($path);
        $path = trim($path, '/');

        return $path === '' ? null : $path;
    }

    public static function toUploadsRelative(string $path): ?string {
        $path = trim($path, '/');
        $uploadBase = self::uploadBasePath();

        if ($uploadBase !== '' && (str_starts_with($path, $uploadBase . '/') || $path === $uploadBase)) {
            $path = ltrim(substr($path, strlen($uploadBase)), '/');
        }

        if (!self::isRasterPath($path)) {
            return null;
        }

        return $path;
    }

    public static function replaceExtensionWithWebp(string $token): string {
        return (string) preg_replace_callback(
            '~\.(jpe?g|png|gif|bmp|tiff?)(?=([?#].*)?$)~i',
            static function (array $m): string {
                return '.webp';
            },
            $token,
            1
        );
    }

    public static function stripQueryFragment(string $token): string {
        return (string) preg_replace('/[?#].*$/', '', $token);
    }
}

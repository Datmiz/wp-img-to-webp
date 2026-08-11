<?php

namespace WebPOptimizer\Runtime;

use WebPOptimizer\Database\DatabaseManager;
use WebPOptimizer\Settings\SettingsManager;

final class RuntimeRewriter {

    private ?array $map = null;

    public function __construct() {
        add_action('init', [$this, 'maybeInit']);
    }

    public function maybeInit(): void {
        if (is_admin()) {
            return;
        }

        $settings = new SettingsManager();
        if (!$settings->get('runtime_rewrite')) {
            return;
        }

        add_filter('wp_get_attachment_url', [$this, 'rewriteUrl']);
        add_filter('wp_get_attachment_image_src', [$this, 'rewriteImageSrc'], 10, 2);
        add_filter('wp_calculate_image_srcset', [$this, 'rewriteSrcset'], 10, 2);
    }

    public function rewriteUrl($url) {
        if (!is_string($url) || $url === '') {
            return $url;
        }

        return $this->rewrite($url);
    }

    public function rewriteImageSrc($image, int $attachmentId) {
        if (!is_array($image) || empty($image[0])) {
            return $image;
        }

        $image[0] = $this->rewrite((string) $image[0]);

        return $image;
    }

    public function rewriteSrcset(array $sources, array $sizeArray): array {
        foreach ($sources as $size => $source) {
            if (!empty($source['url'])) {
                $sources[$size]['url'] = $this->rewrite((string) $source['url']);
            }
        }

        return $sources;
    }

    public function rewrite(string $url): string {
        if ($url === '') {
            return $url;
        }

        $uploads = wp_upload_dir();
        $baseUrl = (string) $uploads['baseurl'];

        if (!str_contains($url, $baseUrl)) {
            return $url;
        }

        if (!preg_match('~\.(jpe?g|png|gif|bmp|tiff?)([?#].*)?$~i', $url)) {
            return $url;
        }

        $path = wp_parse_url($url, PHP_URL_PATH) ?? '';
        $basePath = wp_parse_url($baseUrl, PHP_URL_PATH) ?? '';

        if ($path === '' || $basePath === '') {
            return $url;
        }

        $rel = ltrim(substr($path, strlen($basePath)), '/');

        $map = $this->getMap();
        if (!isset($map[$rel])) {
            return $url;
        }

        $webp = preg_replace('~\.(jpe?g|png|gif|bmp|tiff?)([?#].*)?$~i', '.webp', $url);

        return (string) $webp;
    }

    private function getMap(): array {
        if ($this->map !== null) {
            return $this->map;
        }

        $this->map = [];
        $db = DatabaseManager::instance();

        $rows = $db->getResults(
            "SELECT rel_path, webp_rel_path FROM {$db->table('files')} WHERE status IN ('converted', 'replaced') AND webp_rel_path <> ''"
        );

        foreach ($rows as $row) {
            $this->map[(string) $row->rel_path] = (string) $row->webp_rel_path;
        }

        return $this->map;
    }
}

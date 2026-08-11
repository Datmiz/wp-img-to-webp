<?php

namespace WebPOptimizer\Scanner\Scanners;

use WebPOptimizer\Database\DatabaseManager;
use WebPOptimizer\Scanner\Normalizer;
use WebPOptimizer\Scanner\ReferenceFinder;

final class CssJsScanner {

    private const FILE_EXTS = ['css', 'js'];

    public function scanBatch(array $files, int $limit, array $index): array {
        $finder = new ReferenceFinder();
        $db = DatabaseManager::instance();
        $now = $db->now();

        $refs = [];
        $count = 0;

        foreach ($files as $file) {
            if ($count >= $limit) {
                break;
            }
            $count++;

            if (!is_readable($file)) {
                continue;
            }

            $content = (string) file_get_contents($file);
            $candidates = $finder->extractCandidates($content);

            foreach ($candidates as $candidate) {
                $raw = $candidate['raw'];
                $clean = $finder->cleanToken($raw);
                if ($clean === '') {
                    continue;
                }

                if ((str_starts_with($clean, 'http') || str_starts_with($clean, '//')) && Normalizer::hasForeignHost($clean)) {
                    continue;
                }

                $path = Normalizer::normalizeUrlPath($clean);
                if ($path === null) {
                    continue;
                }

                $key = Normalizer::toUploadsRelative($path);
                if ($key === null || !isset($index[$key])) {
                    continue;
                }

                $new = Normalizer::replaceExtensionWithWebp($raw);
                $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));

                $refs[] = [
                    'file_id' => $index[$key],
                    'object_type' => 'file',
                    'object_id' => 0,
                    'col_or_key' => $file,
                    'ref_type' => 'file_' . $ext,
                    'original' => $raw,
                    'new' => $new,
                    'status' => 'found',
                    'created_at' => $now,
                ];
            }
        }

        return $refs;
    }

    public function findCssJsFiles(int $limit): array {
        $themes = wp_get_theme();
        $dirs = [];
        $base = get_template_directory();
        $child = get_stylesheet_directory();

        if ($base) {
            $dirs[] = $base;
        }
        if ($child && $child !== $base) {
            $dirs[] = $child;
        }

        $files = [];
        foreach ($dirs as $dir) {
            foreach ($this->walkDir($dir) as $file) {
                $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
                if (in_array($ext, self::FILE_EXTS, true)) {
                    $files[] = $file;
                }
                if (count($files) >= $limit) {
                    break 2;
                }
            }
        }

        return $files;
    }

    private function walkDir(string $dir): \Generator {
        $entries = @scandir($dir);
        if ($entries === false) {
            return;
        }

        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..' || $entry === '') {
                continue;
            }

            $full = $dir . '/' . $entry;

            if (is_dir($full)) {
                if (in_array(strtolower($entry), ['node_modules', 'vendor', 'build', 'dist', 'cache'], true)) {
                    continue;
                }
                yield from $this->walkDir($full);
            } elseif (is_file($full)) {
                yield $full;
            }
        }
    }
}

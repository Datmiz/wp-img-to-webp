<?php

namespace WebPOptimizer\Scanner;

use WebPOptimizer\Database\DatabaseManager;
use WebPOptimizer\Logger\Logger;
use WebPOptimizer\Settings\SettingsManager;

final class ImageScanner {

    private const RASTER_MIMES = ['image/jpeg', 'image/png', 'image/gif', 'image/bmp', 'image/tiff', 'image/webp', 'image/avif'];

    private const ORIGINAL_EXTS = ['jpg', 'jpeg', 'png', 'gif', 'bmp', 'tiff', 'tif'];

    private DatabaseManager $db;
    private Logger $logger;
    private SettingsManager $settings;

    private array $knownPaths = [];

    public function __construct() {
        $this->db = DatabaseManager::instance();
        $this->logger = new Logger();
        $this->settings = new SettingsManager();
    }

    public function totalAttachments(): int {
        global $wpdb;
        $mimes = array_map(static fn (string $m): string => $wpdb->prepare('%s', $m), self::RASTER_MIMES);

        return (int) $wpdb->get_var(
            "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_mime_type IN (" . implode(',', $mimes) . ')'
        );
    }

    public function attachmentIds(int $offset, int $limit): array {
        global $wpdb;
        $mimes = array_map(static fn (string $m): string => $wpdb->prepare('%s', $m), self::RASTER_MIMES);

        return array_map(
            'intval',
            $wpdb->get_col(
                $wpdb->prepare(
                    "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_mime_type IN (" . implode(',', $mimes) . ") ORDER BY ID ASC LIMIT %d OFFSET %d",
                    $limit,
                    $offset
                )
            )
        );
    }

    public function scanAttachment(int $attachmentId): int {
        $attached = get_post_meta($attachmentId, '_wp_attached_file', true);
        $metadata = wp_get_attachment_metadata($attachmentId);

        $registered = 0;
        $originalPath = null;
        $paths = [];

        if (is_string($attached) && $attached !== '' && Normalizer::isRasterPath($attached)) {
            $paths[] = $attached;
            $originalPath = $attached;
        }

        if (is_array($metadata) && !empty($metadata['sizes']) && is_array($metadata['sizes'])) {
            foreach ($metadata['sizes'] as $size) {
                if (!empty($size['file']) && Normalizer::isRasterPath((string) $size['file'])) {
                    $paths[] = dirname($attached ?? '') . '/' . $size['file'];
                }
            }
        }

        foreach (array_unique($paths) as $relPath) {
            $registered += $this->registerFile($relPath, $attachmentId, 0, $relPath === $originalPath ? 1 : 0);
        }

        return $registered;
    }

    public function scanOrphans(array &$cursor, int $dirsPerTick): array {
        $basedir = wp_upload_dir()['basedir'];
        $stack = $cursor['dirs'] ?? [rtrim((string) $basedir, '/')];
        $excludedDirs = $this->settings->get('exclude_paths', []);

        $processed = 0;
        $scanned = 0;

        while ($stack !== [] && $processed < $dirsPerTick) {
            $dir = array_shift($stack);
            $processed++;

            if (!$this->isDirAllowed($dir, $excludedDirs)) {
                continue;
            }

            $entries = @scandir($dir);
            if ($entries === false) {
                continue;
            }

            foreach ($entries as $entry) {
                if ($entry === '.' || $entry === '..' || $entry === '') {
                    continue;
                }

                $full = $dir . '/' . $entry;

                if (is_dir($full)) {
                    if (!in_array(strtolower($entry), ['node_modules', 'cache', 'thumbs'], true)) {
                        $stack[] = $full;
                    }
                    continue;
                }

                $ext = strtolower(pathinfo($entry, PATHINFO_EXTENSION));
                if (!in_array($ext, self::ORIGINAL_EXTS, true)) {
                    continue;
                }

                $scanned++;
                $relPath = $this->toUploadsRelativePath($full);
                if ($relPath === null) {
                    continue;
                }

                if (in_array($relPath, $this->knownPaths(), true)) {
                    continue;
                }

                $this->registerFile($relPath, 0, 1, 0);
            }
        }

        $cursor['dirs'] = $stack;

        return ['processed' => $processed, 'scanned' => $scanned];
    }

    public function finalizeBatch(int $limit, int $afterId = 0): array {
        $table = $this->db->table('files');

        $rows = $this->db->getResults(
            "SELECT * FROM {$table} WHERE id > %d AND (status = 'pending' OR status = 'missing') ORDER BY id ASC LIMIT %d",
            $afterId,
            $limit
        );

        $lastId = $afterId;
        foreach ($rows as $row) {
            $this->finalizeFile((int) $row->id);
            $lastId = (int) $row->id;
        }

        return ['count' => count($rows), 'last_id' => $lastId];
    }

    public function hasPendingFinalize(): bool {
        $table = $this->db->table('files');

        return (int) $this->db->getVar(
            "SELECT COUNT(*) FROM {$table} WHERE status = 'pending' OR status = 'missing'"
        ) > 0;
    }

    public function registerFile(string $relPath, int $attachmentId, int $isOrphan, int $isOriginal = 1): int {
        $table = $this->db->table('files');
        $uploads = wp_upload_dir();

        $relPath = ltrim($relPath, '/');
        $abs = trailingslashit((string) $uploads['basedir']) . $relPath;

        if (!file_exists($abs)) {
            $ext = strtolower(pathinfo($relPath, PATHINFO_EXTENSION));
            $this->upsertFile($table, $relPath, $attachmentId, $isOrphan, $isOriginal, 0, 0, 0, 0, '', 0, $ext, 'missing', '');

            return 1;
        }

        $info = $this->inspectFile($abs);

        return $this->upsertFile(
            $table,
            $relPath,
            $attachmentId,
            $isOrphan,
            $isOriginal,
            $info['size'],
            $info['width'],
            $info['height'],
            $info['animated'] ? 1 : 0,
            $info['mime'],
            $info['alpha'] ? 1 : 0,
            $info['ext'],
            'pending',
            ''
        );
    }

    private function upsertFile(
        string $table,
        string $relPath,
        int $attachmentId,
        int $isOrphan,
        int $isOriginal,
        int $size,
        int $width,
        int $height,
        int $animated,
        string $mime,
        int $alpha,
        string $ext,
        string $status,
        string $note
    ): int {
        $uploads = wp_upload_dir();
        $existing = $this->db->getRow(
            "SELECT * FROM {$table} WHERE rel_path = %s",
            $relPath
        );

        $url = trailingslashit((string) $uploads['baseurl']) . $relPath;
        $now = $this->db->now();
        $mime = $mime !== '' ? $mime : $this->guessMime($ext);

        if ($existing) {
            if (in_array($existing->status, ['converting', 'replacing'], true)) {
                return 0;
            }

            $data = [
                'attachment_id' => $attachmentId ?: (int) $existing->attachment_id,
                'is_original' => $isOriginal ?: (int) $existing->is_original,
                'is_orphan' => $isOrphan,
                'url' => $url,
                'ext' => $ext,
                'mime' => $mime,
                'file_size' => $size,
                'width' => $width,
                'height' => $height,
                'is_animated' => $animated,
                'has_alpha' => $alpha,
                'note' => $note,
                'updated_at' => $now,
            ];

            if ((int) $size === 0 && $status === 'missing') {
                $data['status'] = 'missing';
                $data['note'] = __('Archivo no encontrado en disco', 'webp-optimizer');
            } elseif ($existing->status === 'missing') {
                $data['status'] = 'pending';
                $data['note'] = '';
            }

            $this->db->update($table, $data, ['id' => (int) $existing->id]);

            return 1;
        }

        $this->db->insert(
            $table,
            [
                'op_id' => 0,
                'attachment_id' => $attachmentId,
                'rel_path' => $relPath,
                'url' => $url,
                'ext' => $ext,
                'mime' => $mime,
                'file_size' => $size,
                'width' => $width,
                'height' => $height,
                'is_original' => $isOriginal,
                'is_orphan' => $isOrphan,
                'is_animated' => $animated,
                'has_alpha' => $alpha,
                'status' => $status,
                'note' => $note,
                'created_at' => $now,
                'updated_at' => $now,
            ]
        );

        return 1;
    }

    public function inspectFile(string $abs): array {
        $info = @getimagesize($abs);
        $size = (int) @filesize($abs);
        $ext = strtolower(pathinfo($abs, PATHINFO_EXTENSION));
        $mime = $info[2] ?? null;
        $mime = is_int($mime) ? (image_type_to_mime_type($mime) ?: $this->guessMime($ext)) : $this->guessMime($ext);

        return [
            'size' => $size,
            'width' => (int) ($info[0] ?? 0),
            'height' => (int) ($info[1] ?? 0),
            'animated' => $ext === 'gif' && $this->isAnimatedGif($abs),
            'alpha' => $this->hasAlpha($abs, $ext),
            'mime' => $mime,
            'ext' => $ext,
        ];
    }

    public function finalizeFile(int $fileId): void {
        $table = $this->db->table('files');
        $row = $this->db->getRow("SELECT * FROM {$table} WHERE id = %d", $fileId);

        if ($row === null) {
            return;
        }

        $uploads = wp_upload_dir();
        $abs = trailingslashit((string) $uploads['basedir']) . $row->rel_path;

        if (!file_exists($abs)) {
            $this->db->update($table, ['status' => 'missing', 'note' => __('Archivo no encontrado en disco', 'webp-optimizer')], ['id' => $fileId]);

            return;
        }

        if (!Normalizer::isRasterExtension((string) $row->ext)) {
            $this->db->update($table, ['status' => 'skipped', 'note' => __('Formato no soportado', 'webp-optimizer')], ['id' => $fileId]);

            return;
        }

        if ($this->isExcluded($row)) {
            $this->db->update($table, ['status' => 'skipped', 'note' => __('Excluida por regla de configuración', 'webp-optimizer')], ['id' => $fileId]);

            return;
        }

        $this->db->update($table, ['status' => 'pending', 'note' => ''], ['id' => $fileId]);
    }

    public function isEligible(object $row): bool {
        $abs = $this->absolutePath((string) $row->rel_path);

        if (!file_exists($abs)) {
            return false;
        }

        $ext = strtolower((string) $row->ext);
        $targetable = in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'bmp', 'tiff', 'tif'], true);
        if (!$targetable) {
            return false;
        }

        if ($ext === 'gif' && (int) $row->is_animated === 1 && !$this->settings->get('convert_gif_animated')) {
            return false;
        }

        $minKb = (int) $this->settings->get('min_size_kb');
        if ($minKb > 0 && (int) $row->file_size < $minKb * 1024) {
            return false;
        }

        $minDim = (int) $this->settings->get('min_dimension');
        if ($minDim > 0 && ((int) $row->width > 0 && (int) $row->height > 0)) {
            if ((int) $row->width < $minDim || (int) $row->height < $minDim) {
                return false;
            }
        }

        $excludedExts = array_map('strtolower', (array) $this->settings->get('exclude_exts', []));
        if (in_array($ext, $excludedExts, true)) {
            return false;
        }

        return $this->isPathAllowed((string) $row->rel_path, (array) $this->settings->get('exclude_paths', []));
    }

    public function isEligibleForScan(string $ext): bool {
        return in_array(strtolower($ext), self::ORIGINAL_EXTS, true);
    }

    public function absolutePath(string $relPath): string {
        $uploads = wp_upload_dir();

        return trailingslashit((string) $uploads['basedir']) . ltrim($relPath, '/');
    }

    private function isExcluded(object $row): bool {
        return !$this->isEligible($row);
    }

    private function isPathAllowed(string $relPath, array $excludePaths): bool {
        if ($excludePaths === []) {
            return true;
        }

        $rel = trim($relPath, '/');

        foreach ($excludePaths as $pattern) {
            $pattern = trim($pattern);
            if ($pattern === '') {
                continue;
            }
            $pattern = trim($pattern, '/');
            if (str_starts_with($rel, $pattern) || str_contains($rel, $pattern)) {
                return false;
            }
        }

        return true;
    }

    private function isDirAllowed(string $dir, array $excludePaths): bool {
        if ($excludePaths === []) {
            return true;
        }

        $uploads = wp_upload_dir();
        $rel = str_replace((string) $uploads['basedir'], '', $dir);
        $rel = trim($rel, '/');

        return $this->isPathAllowed($rel, $excludePaths);
    }

    private function knownPaths(): array {
        if ($this->knownPaths !== []) {
            return $this->knownPaths;
        }

        $table = $this->db->table('files');

        $this->knownPaths = array_map(
            static fn ($p): string => (string) $p->rel_path,
            $this->db->getResults("SELECT rel_path FROM {$table}") ?: []
        );

        return $this->knownPaths;
    }

    private function toUploadsRelativePath(string $abs): ?string {
        $uploads = wp_upload_dir();
        $basedir = rtrim((string) $uploads['basedir'], '/');

        if (!str_starts_with($abs, $basedir . '/')) {
            return null;
        }

        return ltrim(substr($abs, strlen($basedir)), '/');
    }

    private function isAnimatedGif(string $path): bool {
        $fh = @fopen($path, 'rb');
        if (!$fh) {
            return false;
        }

        $frameCount = 0;
        while (!feof($fh)) {
            $frameCount += substr_count((string) fread($fh, 8192), "\x00\x21\xF9\x04");
        }
        fclose($fh);

        return $frameCount > 1;
    }

    private function hasAlpha(string $path, string $ext): bool {
        if ($ext === 'png') {
            $fh = @fopen($path, 'rb');
            if (!$fh) {
                return false;
            }
            $header = (string) fread($fh, 26);
            fclose($fh);

            if (strlen($header) >= 26) {
                $colorType = ord($header[25]);
                if ($colorType === 4 || $colorType === 6) {
                    return true;
                }
            }

            return false;
        }

        return false;
    }

    private function guessMime(string $ext): string {
        return match (strtolower($ext)) {
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'gif' => 'image/gif',
            'bmp' => 'image/bmp',
            'tif', 'tiff' => 'image/tiff',
            'webp' => 'image/webp',
            'avif' => 'image/avif',
            default => 'application/octet-stream',
        };
    }
}

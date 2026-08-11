<?php

namespace WebPOptimizer\Deletion;

use WebPOptimizer\Converter\ImageValidator;
use WebPOptimizer\Database\DatabaseManager;
use WebPOptimizer\Logger\Logger;
use WebPOptimizer\Settings\SettingsManager;

final class OriginalDeletionManager {

    private DatabaseManager $db;
    private Logger $logger;
    private SettingsManager $settings;
    private ImageValidator $validator;

    public function __construct() {
        $this->db = DatabaseManager::instance();
        $this->logger = new Logger();
        $this->settings = new SettingsManager();
        $this->validator = new ImageValidator();
    }

    public function scheduleForAttachment(int $attachmentId): int {
        $table = $this->db->table('files');
        $days = (int) $this->settings->get('delete_after_days');

        $rows = $this->db->getResults(
            "SELECT id FROM {$table} WHERE attachment_id = %d AND status IN ('converted', 'replaced')",
            $attachmentId
        );

        $count = 0;
        foreach ($rows as $row) {
            if ($this->scheduleFile((int) $row->id, $days)) {
                $count++;
            }
        }

        return $count;
    }

    public function canSchedule(int $fileId): bool {
        if ($this->settings->get('keep_originals') && (int) $this->settings->get('delete_after_days') === 0) {
            return false;
        }

        return $this->preconditionsOk($fileId);
    }

    public function getFile(int $fileId): ?object {
        $row = $this->db->getRow(
            "SELECT * FROM {$this->db->table('files')} WHERE id = %d",
            $fileId
        );

        return $row ?: null;
    }

    public function scheduleFile(int $fileId, int $days): bool {
        $file = $this->getFile($fileId);
        if ($file === null) {
            return false;
        }

        if (!in_array($file->status, ['converted', 'replaced'], true)) {
            return false;
        }

        if ($this->settings->get('keep_originals') && $days === 0) {
            return false;
        }

        if (!$this->hasValidWebp($file)) {
            return false;
        }

        $pendingRefs = $this->db->count(
            $this->db->table('refs'),
            'file_id = %d AND status IN (%s, %s)',
            $fileId,
            'found',
            'failed'
        );

        if ($pendingRefs > 0) {
            return false;
        }

        $when = $days > 0 ? gmdate('Y-m-d H:i:s', time() + $days * DAY_IN_SECONDS) : null;

        $this->db->update(
            $this->db->table('files'),
            ['status' => 'scheduled', 'scheduled_delete_at' => $when, 'updated_at' => $this->db->now()],
            ['id' => $fileId]
        );

        return true;
    }

    private function hasValidWebp(object $file): bool {
        if (empty($file->webp_rel_path)) {
            return false;
        }

        $uploads = wp_upload_dir();
        $webpAbs = trailingslashit((string) $uploads['basedir']) . $file->webp_rel_path;

        if (!file_exists($webpAbs)) {
            return false;
        }

        return $this->validator->isValid($this->validator->validate($webpAbs));
    }

    public function deleteFile(int $fileId, bool $force = false): array {
        $file = $this->db->getRow(
            "SELECT * FROM {$this->db->table('files')} WHERE id = %d",
            $fileId
        );

        if ($file === null) {
            return ['success' => false, 'error' => 'file_not_found'];
        }

        if (!$force && !$this->preconditionsOk($fileId)) {
            return ['success' => false, 'error' => 'preconditions_failed'];
        }

        $uploads = wp_upload_dir();
        $abs = trailingslashit((string) $uploads['basedir']) . $file->rel_path;

        if (!file_exists($abs)) {
            $this->db->update(
                $this->db->table('files'),
                ['status' => 'deleted', 'deleted_at' => $this->db->now(), 'updated_at' => $this->db->now()],
                ['id' => $fileId]
            );

            return ['success' => true, 'error' => '', 'deleted' => 0];
        }

        if (!is_writable($abs)) {
            return ['success' => false, 'error' => 'not_writable'];
        }

        $deleted = @unlink($abs);
        if (!$deleted) {
            $this->logger->error('No se pudo eliminar el original', ['path' => $abs], (int) $file->attachment_id, $fileId);

            return ['success' => false, 'error' => 'unlink_failed'];
        }

        $this->db->update(
            $this->db->table('files'),
            ['status' => 'deleted', 'deleted_at' => $this->db->now(), 'updated_at' => $this->db->now()],
            ['id' => $fileId]
        );

        $this->logger->info('Original eliminado', ['path' => $file->rel_path], (int) $file->attachment_id, $fileId);

        return ['success' => true, 'error' => '', 'deleted' => 1];
    }

    public function manualDelete(int $fileId): array {
        $file = $this->db->getRow(
            "SELECT * FROM {$this->db->table('files')} WHERE id = %d",
            $fileId
        );

        if ($file === null) {
            return ['success' => false, 'error' => 'file_not_found'];
        }

        if (!in_array($file->status, ['converted', 'replaced', 'scheduled'], true)) {
            return ['success' => false, 'error' => 'status_not_eligible'];
        }

        if (empty($file->webp_rel_path)) {
            return ['success' => false, 'error' => 'no_webp'];
        }

        $uploads = wp_upload_dir();
        $webpAbs = trailingslashit((string) $uploads['basedir']) . $file->webp_rel_path;

        if (!file_exists($webpAbs) || !$this->validator->isValid($this->validator->validate($webpAbs))) {
            return ['success' => false, 'error' => 'webp_invalid'];
        }

        $pendingRefs = $this->db->count(
            $this->db->table('refs'),
            'file_id = %d AND status IN (%s, %s)',
            $fileId,
            'found',
            'failed'
        );

        if ($pendingRefs > 0) {
            return ['success' => false, 'error' => 'pending_references'];
        }

        return $this->deleteFile($fileId, true);
    }

    public function processDue(): array {
        $table = $this->db->table('files');

        $rows = $this->db->getResults(
            "SELECT id FROM {$table} WHERE status = 'scheduled' AND scheduled_delete_at IS NOT NULL AND scheduled_delete_at <= %s LIMIT 100",
            $this->db->now()
        );

        $summary = ['deleted' => 0, 'skipped' => 0, 'failed' => 0];
        foreach ($rows as $row) {
            if (!$this->preconditionsOk((int) $row->id)) {
                $this->db->update(
                    $table,
                    ['status' => 'failed', 'error' => 'delete_preconditions', 'updated_at' => $this->db->now()],
                    ['id' => (int) $row->id]
                );
                $summary['skipped']++;

                continue;
            }

            $result = $this->deleteFile((int) $row->id);
            if ($result['success']) {
                $summary['deleted']++;
            } else {
                $summary['failed']++;
            }
        }

        return $summary;
    }

    public function preconditionsOk(int $fileId): bool {
        $file = $this->db->getRow(
            "SELECT * FROM {$this->db->table('files')} WHERE id = %d",
            $fileId
        );

        if ($file === null) {
            return false;
        }

        if ($file->status !== 'scheduled') {
            return false;
        }

        if (empty($file->webp_rel_path) || empty($file->webp_url)) {
            return false;
        }

        $uploads = wp_upload_dir();
        $webpAbs = trailingslashit((string) $uploads['basedir']) . $file->webp_rel_path;

        if (!file_exists($webpAbs)) {
            return false;
        }

        if (!$this->validator->isValid($this->validator->validate($webpAbs))) {
            return false;
        }

        $pendingRefs = $this->db->count(
            $this->db->table('refs'),
            'file_id = %d AND status IN (%s, %s)',
            $fileId,
            'found',
            'failed'
        );

        if ($pendingRefs > 0) {
            return false;
        }

        $originalAbs = trailingslashit((string) $uploads['basedir']) . $file->rel_path;
        if (!file_exists($originalAbs)) {
            return false;
        }

        if ((int) $file->is_animated === 1) {
            return false;
        }

        return true;
    }

    public function countScheduled(): int {
        return $this->db->count(
            $this->db->table('files'),
            "status = 'scheduled' AND scheduled_delete_at IS NOT NULL"
        );
    }
}

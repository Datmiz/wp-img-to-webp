<?php

namespace WebPOptimizer\Rollback;

use WebPOptimizer\Database\DatabaseManager;
use WebPOptimizer\Logger\Logger;
use WebPOptimizer\Replace\ReferenceWriter;

final class RollbackManager {

    private DatabaseManager $db;
    private Logger $logger;
    private ReferenceWriter $writer;

    public function __construct() {
        $this->db = DatabaseManager::instance();
        $this->logger = new Logger();
        $this->writer = new ReferenceWriter();
    }

    public function rollbackFile(int $fileId): array {
        $file = $this->db->getRow(
            "SELECT * FROM {$this->db->table('files')} WHERE id = %d",
            $fileId
        );

        if ($file === null) {
            return ['success' => false, 'error' => 'file_not_found'];
        }

        if (!in_array($file->status, ['converted', 'replaced', 'scheduled'], true)) {
            return ['success' => false, 'error' => 'status_not_reversible'];
        }

        $uploads = wp_upload_dir();
        $originalAbs = trailingslashit((string) $uploads['basedir']) . $file->rel_path;

        if (!file_exists($originalAbs)) {
            return ['success' => false, 'error' => 'original_missing'];
        }

        $results = $this->writer->rollbackForFile($fileId);

        if ($results['failed'] > 0) {
            $this->db->update(
                $this->db->table('files'),
                ['status' => 'failed', 'error' => 'rollback_failed', 'updated_at' => $this->db->now()],
                ['id' => $fileId]
            );
            $this->logger->error('Rollback incompleto', $results, (int) $file->attachment_id, $fileId);

            return ['success' => false, 'error' => 'rollback_failed', ...$results];
        }

        $this->db->update(
            $this->db->table('files'),
            [
                'status' => 'rolled_back',
                'scheduled_delete_at' => null,
                'note' => '',
                'error' => null,
                'updated_at' => $this->db->now(),
            ],
            ['id' => $fileId]
        );

        $this->logger->info('Rollback completado', ['reverted' => $results['replaced']], (int) $file->attachment_id, $fileId);

        return ['success' => true, 'error' => '', ...$results];
    }

    public function rollbackAttachment(int $attachmentId): array {
        $rows = $this->db->getResults(
            "SELECT id FROM {$this->db->table('files')} WHERE attachment_id = %d AND status IN ('converted', 'replaced', 'scheduled')",
            $attachmentId
        );

        $summary = ['ok' => 0, 'fail' => 0, 'errors' => []];
        foreach ($rows as $row) {
            $result = $this->rollbackFile((int) $row->id);
            if ($result['success']) {
                $summary['ok']++;
            } else {
                $summary['fail']++;
                $summary['errors'][] = $result['error'];
            }
        }

        return $summary;
    }

    public function rollbackOp(int $opId): array {
        $rows = $this->db->getResults(
            "SELECT id FROM {$this->db->table('files')} WHERE op_id = %d AND status IN ('converted', 'replaced', 'scheduled')",
            $opId
        );

        $summary = ['ok' => 0, 'fail' => 0, 'errors' => []];
        foreach ($rows as $row) {
            $result = $this->rollbackFile((int) $row->id);
            if ($result['success']) {
                $summary['ok']++;
            } else {
                $summary['fail']++;
                $summary['errors'][] = $result['error'];
            }
        }

        return $summary;
    }

    public function isReversible(int $fileId): bool {
        $file = $this->db->getRow(
            "SELECT status, rel_path FROM {$this->db->table('files')} WHERE id = %d",
            $fileId
        );

        if ($file === null) {
            return false;
        }

        if (!in_array($file->status, ['converted', 'replaced', 'scheduled'], true)) {
            return false;
        }

        $uploads = wp_upload_dir();

        return file_exists(trailingslashit((string) $uploads['basedir']) . $file->rel_path);
    }
}

<?php

namespace WebPOptimizer\Replace;

use WebPOptimizer\Database\DatabaseManager;
use WebPOptimizer\Logger\Logger;

final class UrlReplacer {

    private DatabaseManager $db;
    private Logger $logger;
    private ReferenceWriter $writer;

    public function __construct() {
        $this->db = DatabaseManager::instance();
        $this->logger = new Logger();
        $this->writer = new ReferenceWriter();
    }

    public function replaceForFile(int $fileId): array {
        $file = $this->db->getRow(
            "SELECT * FROM {$this->db->table('files')} WHERE id = %d",
            $fileId
        );

        if ($file === null) {
            return ['success' => false, 'error' => 'file_not_found'];
        }

        $refCount = $this->db->count(
            $this->db->table('refs'),
            "file_id = %d AND status = 'found'",
            $fileId
        );

        if ($refCount === 0) {
            $this->db->update(
                $this->db->table('files'),
                ['status' => 'replaced', 'updated_at' => $this->db->now()],
                ['id' => $fileId]
            );

            return ['success' => true, 'error' => '', 'replaced' => 0, 'already' => 0, 'failed' => 0];
        }

        $results = $this->writer->replaceForFile($fileId);

        if ($results['failed'] > 0) {
            $this->db->update(
                $this->db->table('files'),
                ['status' => 'failed', 'error' => 'refs_failed', 'updated_at' => $this->db->now()],
                ['id' => $fileId]
            );
            $this->logger->error('Reemplazo incompleto', ['failed' => $results['failed'], 'replaced' => $results['replaced']], (int) $file->attachment_id, $fileId);

            return ['success' => false, 'error' => 'some_references_failed', ...$results];
        }

        $this->db->update(
            $this->db->table('files'),
            ['status' => 'replaced', 'updated_at' => $this->db->now()],
            ['id' => $fileId]
        );

        $this->logger->info('Referencias reemplazadas', ['replaced' => $results['replaced']], (int) $file->attachment_id, $fileId);

        return ['success' => true, 'error' => '', ...$results];
    }
}

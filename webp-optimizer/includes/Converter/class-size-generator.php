<?php

namespace WebPOptimizer\Converter;

use WebPOptimizer\Database\DatabaseManager;

final class SizeGenerator {

    public function rowsForAttachment(int $attachmentId): array {
        $db = DatabaseManager::instance();

        return $db->getResults(
            "SELECT * FROM {$db->table('files')} WHERE attachment_id = %d ORDER BY is_original DESC, id ASC",
            $attachmentId
        );
    }

    public function groupRowsByAttachment(array $rows): array {
        $grouped = [];
        foreach ($rows as $row) {
            $grouped[(int) $row->attachment_id][] = $row;
        }

        return $grouped;
    }

    public function originalRow(int $attachmentId): ?object {
        $db = DatabaseManager::instance();

        return $db->getRow(
            "SELECT * FROM {$db->table('files')} WHERE attachment_id = %d AND is_original = 1 LIMIT 1",
            $attachmentId
        );
    }

    public function fileRow(int $fileId): ?object {
        $db = DatabaseManager::instance();

        return $db->getRow(
            "SELECT * FROM {$db->table('files')} WHERE id = %d",
            $fileId
        );
    }
}

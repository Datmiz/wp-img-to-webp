<?php

namespace WebPOptimizer\Logger;

use WebPOptimizer\Database\DatabaseManager;

final class Logger {

    public const INFO = 'info';
    public const WARNING = 'warning';
    public const ERROR = 'error';

    public const MAX_ROWS = 10000;

    public function log(string $level, string $message, array $context = [], int $attachmentId = 0, int $fileId = 0): void {
        $db = DatabaseManager::instance();

        $db->insert(
            $db->table('logs'),
            [
                'ts' => $db->now(),
                'level' => $level,
                'message' => wp_kses($message, []),
                'attachment_id' => $attachmentId,
                'file_id' => $fileId,
                'context' => wp_json_encode($context),
            ]
        );
    }

    public function info(string $message, array $context = [], int $attachmentId = 0, int $fileId = 0): void {
        $this->log(self::INFO, $message, $context, $attachmentId, $fileId);
    }

    public function warning(string $message, array $context = [], int $attachmentId = 0, int $fileId = 0): void {
        $this->log(self::WARNING, $message, $context, $attachmentId, $fileId);
    }

    public function error(string $message, array $context = [], int $attachmentId = 0, int $fileId = 0): void {
        $this->log(self::ERROR, $message, $context, $attachmentId, $fileId);
    }

    public function query(array $filters = [], int $limit = 100, int $offset = 0): array {
        $db = DatabaseManager::instance();
        $table = $db->table('logs');

        $where = ['1=1'];
        $args = [];

        if (!empty($filters['level'])) {
            $where[] = 'level = %s';
            $args[] = $filters['level'];
        }
        if (!empty($filters['attachment_id'])) {
            $where[] = 'attachment_id = %d';
            $args[] = (int) $filters['attachment_id'];
        }
        if (!empty($filters['search'])) {
            $where[] = 'message LIKE %s';
            $args[] = '%' . $db->db()->esc_like($filters['search']) . '%';
        }

        $whereSql = implode(' AND ', $where);
        $args[] = (int) $limit;
        $args[] = (int) $offset;

        return $db->getResults(
            "SELECT * FROM {$table} WHERE {$whereSql} ORDER BY id DESC LIMIT %d OFFSET %d",
            ...$args
        );
    }

    public function count(array $filters = []): int {
        $db = DatabaseManager::instance();
        $table = $db->table('logs');

        $where = ['1=1'];
        $args = [];

        if (!empty($filters['level'])) {
            $where[] = 'level = %s';
            $args[] = $filters['level'];
        }
        if (!empty($filters['attachment_id'])) {
            $where[] = 'attachment_id = %d';
            $args[] = (int) $filters['attachment_id'];
        }

        $whereSql = implode(' AND ', $where);

        return $db->count($table, $whereSql, ...$args);
    }

    public function truncate(): void {
        $db = DatabaseManager::instance();
        $db->query("DELETE FROM {$db->table('logs')} WHERE id NOT IN (SELECT id FROM (SELECT id FROM {$db->table('logs')} ORDER BY id DESC LIMIT %d) t)", self::MAX_ROWS);
    }

    public function clear(): void {
        $db = DatabaseManager::instance();
        $db->query("TRUNCATE TABLE {$db->table('logs')}");
    }
}

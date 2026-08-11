<?php

namespace WebPOptimizer\Queue;

use WebPOptimizer\Database\DatabaseManager;
use WebPOptimizer\Settings\SettingsManager;

final class JobManager {

    public const TYPE_SCAN = 'scan';
    public const TYPE_CONVERT = 'convert';
    public const TYPE_DRYRUN = 'dryrun';
    public const TYPE_ROLLBACK = 'rollback';
    public const TYPE_DELETE = 'delete';

    private DatabaseManager $db;
    private SettingsManager $settings;

    public function __construct() {
        $this->db = DatabaseManager::instance();
        $this->settings = new SettingsManager();
    }

    public function createOp(string $type, string $mode = 'real', string $scope = 'all', int $scopeId = 0): int {
        return $this->db->insert(
            $this->db->table('ops'),
            [
                'type' => $type,
                'mode' => $mode,
                'scope' => $scope,
                'scope_id' => $scopeId,
                'total' => 0,
                'done' => 0,
                'status' => 'running',
                'settings_snapshot' => wp_json_encode($this->settings->getAll()),
                'op_cursor' => null,
                'created_at' => $this->db->now(),
                'finished_at' => null,
            ]
        );
    }

    public function updateOp(int $opId, array $data): void {
        $data['id'] = $opId;
        $this->db->update($this->db->table('ops'), $data, ['id' => $opId]);
    }

    public function getOp(int $opId): ?object {
        $op = $this->db->getRow(
            "SELECT * FROM {$this->db->table('ops')} WHERE id = %d",
            $opId
        );

        return $op ?: null;
    }

    public function getActiveOp(): ?object {
        $op = $this->db->getRow(
            "SELECT * FROM {$this->db->table('ops')} WHERE status = 'running' ORDER BY id ASC LIMIT 1"
        );

        return $op ?: null;
    }

    public function finishOp(int $opId, bool $success = true, string $error = ''): void {
        $this->db->update(
            $this->db->table('ops'),
            [
                'status' => $success ? 'completed' : 'failed',
                'error' => $error === '' ? null : $error,
                'finished_at' => $this->db->now(),
            ],
            ['id' => $opId]
        );
    }

    public function enqueueConvert(array $attachmentIds, bool $all, string $mode): int {
        $table = $this->db->table('files');
        $opId = $this->createOp($all ? self::TYPE_CONVERT : self::TYPE_CONVERT, $mode, $all ? 'all' : 'selection');

        $total = 0;

        if ($all) {
            $total = (int) $this->db->getVar(
                "SELECT COUNT(*) FROM {$table} WHERE status = 'pending'"
            );
            $this->db->query(
                "UPDATE {$table} SET op_id = %d, status = 'pending', error = NULL WHERE status = 'pending'",
                $opId
            );
        } else {
            $ids = array_map('intval', $attachmentIds);
            if ($ids === []) {
                $this->finishOp($opId, false, 'no_selection');

                return $opId;
            }

            $placeholders = implode(',', array_fill(0, count($ids), '%d'));
            $args = array_merge([$opId], $ids);
            $where = "attachment_id IN ({$placeholders}) AND status IN ('pending', 'failed')";
            $total = $this->db->count($table, $where, ...$ids);

            $sql = $this->db->db()->prepare(
                "UPDATE {$table} SET op_id = %d, status = 'pending', error = NULL WHERE {$where}",
                ...$args
            );
            $this->db->query($sql);
        }

        $this->updateOp($opId, ['total' => $total]);

        if ($total === 0) {
            $this->finishOp($opId, true);
        }

        return $opId;
    }

    public function enqueueDryRun(int $limit): int {
        $table = $this->db->table('files');
        $opId = $this->createOp(self::TYPE_DRYRUN, 'dry', 'all');

        $total = (int) $this->db->getVar(
            "SELECT COUNT(*) FROM {$table} WHERE status = 'pending'"
        );
        $this->updateOp($opId, ['total' => $total]);

        if ($total === 0) {
            $this->finishOp($opId, true);
        }

        return $opId;
    }

    public function enqueueFilesByIds(array $fileIds, string $mode): int {
        $opId = $this->createOp(self::TYPE_CONVERT, $mode, 'files');
        $ids = array_values(array_unique(array_map('intval', $fileIds)));
        $ids = array_filter($ids, static fn (int $id): bool => $id > 0);

        if ($ids === []) {
            $this->finishOp($opId, true);

            return $opId;
        }

        $table = $this->db->table('files');
        $placeholders = implode(',', array_fill(0, count($ids), '%d'));
        $args = array_merge([$opId], $ids);

        $sql = $this->db->db()->prepare(
            "UPDATE {$table} SET op_id = %d, status = 'pending', error = NULL WHERE id IN ({$placeholders}) AND status IN ('pending', 'failed')",
            ...$args
        );
        $this->db->query($sql);

        $total = $this->db->count($table, 'op_id = %d AND status = %s', $opId, 'pending');
        $this->updateOp($opId, ['total' => $total]);

        if ($total === 0) {
            $this->finishOp($opId, true);
        }

        return $opId;
    }

    public function createRollbackFilesOp(array $fileIds): int {
        $opId = $this->createOp(self::TYPE_ROLLBACK, 'real', 'files');
        $ids = array_values(array_unique(array_map('intval', $fileIds)));
        $ids = array_filter($ids, static fn (int $id): bool => $id > 0);

        $this->updateOp($opId, [
            'total' => count($ids),
            'op_cursor' => wp_json_encode(['last_id' => 0, 'file_ids' => $ids]),
        ]);

        if ($ids === []) {
            $this->finishOp($opId, true);
        }

        return $opId;
    }

    public function createRollbackOp(array $attachmentIds, bool $all): int {
        $opId = $this->createOp(self::TYPE_ROLLBACK, 'real', $all ? 'all' : 'selection');
        $table = $this->db->table('files');

        $ids = $all ? [] : array_map('intval', $attachmentIds);

        $where = "status IN ('converted', 'replaced', 'scheduled')";
        if (!$all) {
            $where .= ' AND attachment_id IN (' . implode(',', array_fill(0, count($ids), '%d')) . ')';
            $total = $ids === [] ? 0 : $this->db->count($table, $where, ...$ids);
        } else {
            $total = $this->db->count($table, $where);
        }

        $this->updateOp($opId, [
            'total' => $total,
            'op_cursor' => wp_json_encode(['last_id' => 0, 'ids' => $ids]),
        ]);

        if ($total === 0) {
            $this->finishOp($opId, true);
        }

        return $opId;
    }

    public function getFilesForOp(int $opId, string $status, int $limit): array {
        return $this->db->getResults(
            "SELECT * FROM {$this->db->table('files')} WHERE op_id = %d AND status = %s ORDER BY id ASC LIMIT %d",
            $opId,
            $status,
            $limit
        );
    }

    public function resetStaleProcessing(int $olderThanSeconds = 600): int {
        $table = $this->db->table('files');
        $threshold = gmdate('Y-m-d H:i:s', time() - $olderThanSeconds);

        return $this->db->query(
            "UPDATE {$table} SET status = 'pending', note = 'reanudado' WHERE status IN ('converting', 'replacing') AND updated_at < %s",
            $threshold
        );
    }

    public function updateFileStatus(int $fileId, string $status, string $error = '', string $note = ''): void {
        $data = ['status' => $status, 'updated_at' => $this->db->now()];

        if ($error !== '') {
            $data['error'] = $error;
        } else {
            $data['error'] = null;
        }

        if ($note !== '') {
            $data['note'] = $note;
        }

        $this->db->update($this->db->table('files'), $data, ['id' => $fileId]);
    }

    public function updateFileWebp(int $fileId, string $webpRelPath, string $webpAbsPath, int $webpSize, int $quality, string $method): void {
        $uploads = wp_upload_dir();

        $this->db->update(
            $this->db->table('files'),
            [
                'webp_rel_path' => $webpRelPath,
                'webp_url' => trailingslashit((string) $uploads['baseurl']) . $webpRelPath,
                'webp_size' => $webpSize,
                'quality' => $quality,
                'method' => $method,
                'updated_at' => $this->db->now(),
            ],
            ['id' => $fileId]
        );
    }

    public function updateFileEstimate(int $fileId, int $estimatedSize): void {
        $this->db->update(
            $this->db->table('files'),
            ['estimated_size' => $estimatedSize, 'updated_at' => $this->db->now()],
            ['id' => $fileId]
        );
    }

    public function countFilesForOp(int $opId, string $status): int {
        return $this->db->count(
            $this->db->table('files'),
            'op_id = %d AND status = %s',
            $opId,
            $status
        );
    }

    public function table(string $name): string {
        return $this->db->table($name);
    }

    public function db(): \wpdb {
        return $this->db->db();
    }

    public function latestOps(int $limit = 20): array {
        return $this->db->getResults(
            "SELECT * FROM {$this->db->table('ops')} ORDER BY id DESC LIMIT %d",
            $limit
        );
    }

    public function dashboardStats(): array {
        $db = $this->db;
        $table = $db->table('files');
        $refsTable = $db->table('refs');

        $stats = [
            'analyzed' => (int) $db->getVar("SELECT COUNT(*) FROM {$table}"),
            'non_webp' => (int) $db->getVar("SELECT COUNT(*) FROM {$table} WHERE status IN ('pending', 'converted', 'replaced', 'converting', 'replacing', 'scheduled', 'failed')"),
            'webp' => (int) $db->getVar("SELECT COUNT(*) FROM {$table} WHERE status IN ('converted', 'replaced') AND webp_rel_path <> ''"),
            'pending' => (int) $db->getVar("SELECT COUNT(*) FROM {$table} WHERE status = 'pending'"),
            'converted' => (int) $db->getVar("SELECT COUNT(*) FROM {$table} WHERE status IN ('converted', 'replaced')"),
            'errors' => (int) $db->getVar("SELECT COUNT(*) FROM {$table} WHERE status = 'failed'"),
            'missing' => (int) $db->getVar("SELECT COUNT(*) FROM {$table} WHERE status = 'missing'"),
            'orphans' => (int) $db->getVar("SELECT COUNT(*) FROM {$table} WHERE is_orphan = 1"),
            'no_usage' => (int) $db->getVar(
                "SELECT COUNT(*) FROM {$table} f WHERE f.status IN ('pending', 'converted', 'replaced', 'scheduled') AND NOT EXISTS (SELECT 1 FROM {$refsTable} r WHERE r.file_id = f.id)"
            ),
            'original_size' => (int) $db->getVar("SELECT SUM(file_size) FROM {$table}"),
            'webp_size' => (int) $db->getVar("SELECT SUM(webp_size) FROM {$table} WHERE webp_size > 0"),
            'references' => (int) $db->getVar("SELECT COUNT(*) FROM {$refsTable}"),
            'references_replaced' => (int) $db->getVar("SELECT COUNT(*) FROM {$refsTable} WHERE status = 'replaced'"),
            'references_found' => (int) $db->getVar("SELECT COUNT(*) FROM {$refsTable} WHERE status = 'found'"),
            'scheduled_delete' => (int) $db->getVar("SELECT COUNT(*) FROM {$table} WHERE status = 'scheduled'"),
        ];

        $saved = $stats['original_size'] > 0 ? $stats['original_size'] - $stats['webp_size'] : 0;
        $stats['saved'] = max(0, $saved);
        $stats['saved_pct'] = $stats['original_size'] > 0 ? round((max(0, $saved) / $stats['original_size']) * 100, 1) : 0;

        return $stats;
    }

    public function filesQuery(array $filters, int $limit, int $offset): array {
        $table = $this->db->table('files');

        $where = ['1=1'];
        $args = [];

        if (!empty($filters['status'])) {
            $where[] = 'status = %s';
            $args[] = $filters['status'];
        }
        if (!empty($filters['ext'])) {
            $where[] = 'ext = %s';
            $args[] = $filters['ext'];
        }
        if (!empty($filters['search'])) {
            $where[] = '(rel_path LIKE %s OR url LIKE %s)';
            $args[] = '%' . $this->db->db()->esc_like($filters['search']) . '%';
            $args[] = '%' . $this->db->db()->esc_like($filters['search']) . '%';
        }
        if (!empty($filters['attachment_id'])) {
            $where[] = 'attachment_id = %d';
            $args[] = (int) $filters['attachment_id'];
        }
        if (isset($filters['orphan']) && $filters['orphan'] !== '') {
            $where[] = 'is_orphan = %d';
            $args[] = (int) $filters['orphan'];
        }
        if (!empty($filters['min_size'])) {
            $where[] = 'file_size >= %d';
            $args[] = (int) $filters['min_size'];
        }
        if (!empty($filters['max_size'])) {
            $where[] = 'file_size <= %d';
            $args[] = (int) $filters['max_size'];
        }
        if (!empty($filters['min_uses'])) {
            $where[] = 'id IN (SELECT file_id FROM ' . $this->db->table('refs') . ' GROUP BY file_id HAVING COUNT(*) >= %d)';
            $args[] = (int) $filters['min_uses'];
        }

        $orderBy = $this->sanitizeOrder($filters['orderby'] ?? 'id', $filters['order'] ?? 'DESC');
        $whereSql = implode(' AND ', $where);
        $args[] = (int) $limit;
        $args[] = (int) $offset;

        return $this->db->getResults(
            "SELECT * FROM {$table} WHERE {$whereSql} ORDER BY {$orderBy} LIMIT %d OFFSET %d",
            ...$args
        );
    }

    public function filesCount(array $filters): int {
        $table = $this->db->table('files');

        $where = ['1=1'];
        $args = [];

        if (!empty($filters['status'])) {
            $where[] = 'status = %s';
            $args[] = $filters['status'];
        }
        if (!empty($filters['ext'])) {
            $where[] = 'ext = %s';
            $args[] = $filters['ext'];
        }
        if (!empty($filters['search'])) {
            $where[] = '(rel_path LIKE %s OR url LIKE %s)';
            $args[] = '%' . $this->db->db()->esc_like($filters['search']) . '%';
            $args[] = '%' . $this->db->db()->esc_like($filters['search']) . '%';
        }
        if (isset($filters['orphan']) && $filters['orphan'] !== '') {
            $where[] = 'is_orphan = %d';
            $args[] = (int) $filters['orphan'];
        }
        if (!empty($filters['attachment_id'])) {
            $where[] = 'attachment_id = %d';
            $args[] = (int) $filters['attachment_id'];
        }

        $whereSql = implode(' AND ', $where);

        return $this->db->count($table, $whereSql, ...$args);
    }

    private function sanitizeOrder(string $orderby, string $order): string {
        $allowed = ['id', 'rel_path', 'ext', 'file_size', 'width', 'status', 'attachment_id', 'updated_at'];
        if (!in_array($orderby, $allowed, true)) {
            $orderby = 'id';
        }
        $order = strtoupper($order) === 'ASC' ? 'ASC' : 'DESC';

        return "{$orderby} {$order}";
    }
}

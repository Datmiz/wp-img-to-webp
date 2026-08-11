<?php

namespace WebPOptimizer\Queue;

use WebPOptimizer\Converter\ImageConverter;
use WebPOptimizer\Converter\ImageValidator;
use WebPOptimizer\Deletion\OriginalDeletionManager;
use WebPOptimizer\Logger\Logger;
use WebPOptimizer\Rollback\RollbackManager;
use WebPOptimizer\Replace\UrlReplacer;
use WebPOptimizer\Scanner\ImageScanner;
use WebPOptimizer\Scanner\UsageScanner;

final class QueueProcessor {

    private const BUDGET_SECONDS = 25;

    private JobManager $jobManager;
    private Locks $locks;
    private Logger $logger;

    public function __construct() {
        $this->jobManager = new JobManager();
        $this->locks = new Locks();
        $this->logger = new Logger();
    }

    public static function tick(): void {
        (new self())->run();
    }

    public static function deleteTick(): void {
        (new self())->runDeletions();
    }

    public static function runNow(): void {
        (new self())->run();
        (new self())->runDeletions();
    }

    public function run(): void {
        $token = $this->locks->acquire('webpo_queue', 120);
        if ($token === null) {
            return;
        }

        try {
            $this->jobManager->resetStaleProcessing();
            $op = $this->jobManager->getActiveOp();

            if ($op === null) {
                return;
            }

            switch ($op->type) {
                case JobManager::TYPE_SCAN:
                    $this->scanStep($op);
                    break;
                case JobManager::TYPE_CONVERT:
                    $this->convertStep($op);
                    break;
                case JobManager::TYPE_DRYRUN:
                    $this->dryRunStep($op);
                    break;
                case JobManager::TYPE_ROLLBACK:
                    $this->rollbackStep($op);
                    break;
                default:
                    $this->jobManager->finishOp((int) $op->id, true);
            }
        } finally {
            $this->locks->release('webpo_queue', $token);
        }
    }

    public function runDeletions(): void {
        $token = $this->locks->acquire('webpo_delete', 120);
        if ($token === null) {
            return;
        }

        try {
            $manager = new OriginalDeletionManager();
            $summary = $manager->processDue();
            if ($summary['deleted'] > 0 || $summary['skipped'] > 0) {
                $this->logger->info('Limpieza programada ejecutada', $summary);
            }
        } finally {
            $this->locks->release('webpo_delete', $token);
        }
    }

    private function scanStep(object $op): void {
        $scanner = new ImageScanner();
        $usage = new UsageScanner();
        $settings = $op->settings_snapshot ? json_decode((string) $op->settings_snapshot, true) : [];
        $batch = (int) ($settings['batch_size'] ?? 10) * 5;

        $cursor = json_decode((string) $op->op_cursor, true) ?: [];
        $phase = $cursor['phase'] ?? 'attach';
        $done = (int) ($cursor['done'] ?? 0);
        $total = (int) ($cursor['total'] ?? 0);

        $start = microtime(true);

        while ((microtime(true) - $start) < self::BUDGET_SECONDS) {
            switch ($phase) {
                case 'attach':
                    $totalAttachments = $scanner->totalAttachments();
                    if ($total === 0) {
                        $total = $totalAttachments;
                    }
                    $offset = (int) ($cursor['attach_offset'] ?? 0);
                    $ids = $scanner->attachmentIds($offset, $batch);
                    foreach ($ids as $id) {
                        $scanner->scanAttachment($id);
                    }
                    $done += count($ids);
                    $offset += count($ids);
                    $cursor['attach_offset'] = $offset;

                    if ($offset >= $totalAttachments) {
                        $phase = 'orphan';
                        $cursor['orphan'] = $cursor['orphan'] ?? [];
                        $total += $this->orphanEstimate();
                    }
                    break;

                case 'orphan':
                    $cursor['orphan'] = $cursor['orphan'] ?? [];
                    $result = $scanner->scanOrphans($cursor['orphan'], 50);
                    $done += $result['scanned'];

                    if (empty($cursor['orphan']['dirs'])) {
                        $phase = 'finalize';
                    }
                    break;

                case 'finalize':
                    $afterId = (int) ($cursor['finalize_last_id'] ?? 0);
                    $result = $scanner->finalizeBatch(200, $afterId);
                    $done += $result['count'];
                    $cursor['finalize_last_id'] = $result['last_id'];

                    if ($result['count'] === 0) {
                        $phase = 'usage';
                        $totals = $usage->totalRows();
                        $order = array_keys($totals);
                        $cursor['usage'] = [
                            'order' => $order,
                            'last' => [],
                            'done' => 0,
                            'total' => (int) array_sum($totals),
                        ];
                        $total += (int) array_sum($totals);
                    }
                    break;

                case 'usage':
                    $usageState = $cursor['usage'] ?? [];
                    $processedThisTick = false;

                    foreach ($usageState['order'] ?? [] as $tableKey) {
                        $lastId = (int) ($usageState['last'][$tableKey] ?? 0);
                        $stats = $usage->scanBatch($tableKey, $lastId, $batch);

                        if ($stats['rows'] > 0) {
                            $usageState['last'][$tableKey] = $stats['last_id'];
                            $usageState['done'] += $stats['rows'];
                            $done += $stats['rows'];
                            $processedThisTick = true;
                            break;
                        }
                    }

                    $cursor['usage'] = $usageState;

                    if (!$processedThisTick) {
                        $phase = 'done';
                    }
                    break;

                default:
                    break 2;
            }

            if ($phase === 'done') {
                break;
            }
        }

        $this->jobManager->updateOp((int) $op->id, [
            'op_cursor' => wp_json_encode($cursor + ['phase' => $phase, 'done' => $done, 'total' => $total]),
            'done' => $done,
            'total' => $total,
        ]);

        if ($phase === 'done') {
            $this->jobManager->finishOp((int) $op->id, true);
        }
    }

    private function orphanEstimate(): int {
        $uploads = wp_upload_dir();
        $basedir = rtrim((string) $uploads['basedir'], '/');

        return (int) $this->countRasterFiles($basedir);
    }

    private function countRasterFiles(string $dir): int {
        $count = 0;
        $entries = @scandir($dir);
        if ($entries === false) {
            return 0;
        }

        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..' || $entry === '') {
                continue;
            }
            $full = $dir . '/' . $entry;
            if (is_dir($full)) {
                $count += $this->countRasterFiles($full);
            } elseif (preg_match('~\.(jpe?g|png|gif|bmp|tiff?)$~i', $entry)) {
                $count++;
            }
        }

        return $count;
    }

    private function convertStep(object $op): void {
        $converter = new ImageConverter();
        $validator = new ImageValidator();
        $scanner = new ImageScanner();
        $urlReplacer = new UrlReplacer();
        $settings = $op->settings_snapshot ? json_decode((string) $op->settings_snapshot, true) : [];

        if (!$converter->isAvailable()) {
            $this->jobManager->finishOp((int) $op->id, false, 'no_conversion_driver');

            return;
        }

        $quality = (int) ($settings['quality'] ?? 80);
        $stripExif = !empty($settings['strip_exif']);
        $maxWebpMb = (int) ($settings['max_webp_mb'] ?? 0);
        $batch = max(1, (int) ($settings['batch_size'] ?? 10));

        $done = (int) $op->done;
        $start = microtime(true);

        while ((microtime(true) - $start) < self::BUDGET_SECONDS) {
            $files = $this->jobManager->getFilesForOp((int) $op->id, 'pending', $batch);
            if ($files === []) {
                break;
            }

            foreach ($files as $file) {
                if ((microtime(true) - $start) >= self::BUDGET_SECONDS) {
                    break 2;
                }

                $fileLock = $this->locks->acquire('webpo_file_' . (int) $file->id, 600);
                if ($fileLock === null) {
                    continue;
                }

                try {
                    $this->processConvertedFile($file, $converter, $validator, $scanner, $urlReplacer, $quality, $stripExif, $maxWebpMb);
                } finally {
                    $this->locks->release('webpo_file_' . (int) $file->id, $fileLock);
                }

                $done++;
            }

            $this->jobManager->updateOp((int) $op->id, ['done' => $done]);
        }

        $remaining = $this->jobManager->countFilesForOp((int) $op->id, 'pending');
        $this->jobManager->updateOp((int) $op->id, ['done' => $done, 'total' => (int) $op->total]);

        if ($remaining === 0) {
            $this->jobManager->finishOp((int) $op->id, true);
        }
    }

    private function processConvertedFile(object $file, ImageConverter $converter, ImageValidator $validator, ImageScanner $scanner, UrlReplacer $urlReplacer, int $quality, bool $stripExif, int $maxWebpMb): void {
        $uploads = wp_upload_dir();
        $basedir = (string) $uploads['basedir'];

        $this->jobManager->updateFileStatus((int) $file->id, 'converting');

        if (!$scanner->isEligible($file)) {
            $this->jobManager->updateFileStatus((int) $file->id, 'skipped', '', 'no_eligibble');

            return;
        }

        $webpRel = (string) $file->webp_rel_path;
        $webpAbs = '';
        $needsConversion = true;

        if ($webpRel !== '') {
            $webpAbs = trailingslashit($basedir) . $webpRel;
            if (file_exists($webpAbs) && $validator->isValid($validator->validate($webpAbs))) {
                $needsConversion = false;
            }
        }

        if ($needsConversion) {
            $resolution = $converter->resolveWebpRelPath((string) $file->rel_path, (int) $file->id);
            $webpRel = $resolution['rel_path'];
            $webpAbs = trailingslashit($basedir) . $webpRel;
            $srcAbs = trailingslashit($basedir) . (string) $file->rel_path;

            $result = $converter->convert($srcAbs, $webpAbs, $quality, [
                'strip_exif' => $stripExif,
                'max_webp_mb' => $maxWebpMb,
            ]);

            if (!$result['success']) {
                $this->jobManager->updateFileStatus((int) $file->id, 'failed', (string) $result['error'], 'conversion_failed');
                $this->logger->error('Conversión fallida', ['error' => $result['error']], (int) $file->attachment_id, (int) $file->id);

                return;
            }

            $this->jobManager->updateFileWebp((int) $file->id, $webpRel, $webpAbs, (int) $result['size'], $quality, $converter->driverName());
        }

        $this->jobManager->updateFileStatus((int) $file->id, 'replacing');

        $replace = $urlReplacer->replaceForFile((int) $file->id);
        if (!$replace['success']) {
            $this->jobManager->updateFileStatus((int) $file->id, 'failed', 'replace_failed', 'replacement_failed');
            $this->logger->error('Reemplazo fallido', ['error' => $replace['error']], (int) $file->attachment_id, (int) $file->id);

            return;
        }

        $this->jobManager->updateFileStatus((int) $file->id, 'replaced');
    }

    private function dryRunStep(object $op): void {
        $converter = new ImageConverter();
        $settings = $op->settings_snapshot ? json_decode((string) $op->settings_snapshot, true) : [];
        $batch = max(1, (int) ($settings['batch_size'] ?? 10));

        if (!$converter->isAvailable()) {
            $this->jobManager->finishOp((int) $op->id, false, 'no_conversion_driver');

            return;
        }

        $quality = (int) ($settings['quality'] ?? 80);
        $uploads = wp_upload_dir();
        $tmpDir = trailingslashit((string) $uploads['basedir']) . 'webpo-tmp';
        wp_mkdir_p($tmpDir);

        $done = (int) $op->done;
        $start = microtime(true);

        while ((microtime(true) - $start) < self::BUDGET_SECONDS) {
            $files = $this->jobManager->getFilesForOp((int) $op->id, 'pending', $batch);
            if ($files === []) {
                break;
            }

            foreach ($files as $file) {
                if ((microtime(true) - $start) >= self::BUDGET_SECONDS) {
                    break 2;
                }

                $this->estimateFile($file, $converter, $quality, $tmpDir);
                $done++;
            }

            $this->jobManager->updateOp((int) $op->id, ['done' => $done]);
        }

        $remaining = $this->jobManager->countFilesForOp((int) $op->id, 'pending');
        if ($remaining === 0) {
            $this->jobManager->finishOp((int) $op->id, true);
        }
    }

    private function estimateFile(object $file, ImageConverter $converter, int $quality, string $tmpDir): void {
        $uploads = wp_upload_dir();
        $srcAbs = trailingslashit((string) $uploads['basedir']) . (string) $file->rel_path;

        if (!file_exists($srcAbs)) {
            return;
        }

        $tmp = $tmpDir . '/est-' . (int) $file->id . '.webp';
        @unlink($tmp);

        $result = $converter->convert($srcAbs, $tmp, $quality, []);
        $size = 0;

        if ($result['success']) {
            $size = (int) $result['size'];
            @unlink($tmp);
        }

        $this->jobManager->updateFileEstimate((int) $file->id, $size);
    }

    private function rollbackStep(object $op): void {
        $manager = new RollbackManager();
        $settings = $op->settings_snapshot ? json_decode((string) $op->settings_snapshot, true) : [];
        $batch = max(1, (int) ($settings['batch_size'] ?? 10));

        $cursor = json_decode((string) $op->op_cursor, true) ?: ['last_id' => 0, 'ids' => [], 'file_ids' => []];
        $ids = $cursor['ids'] ?? [];
        $fileIds = $cursor['file_ids'] ?? [];
        $lastId = (int) ($cursor['last_id'] ?? 0);

        $table = $this->jobManager->table('files');
        $where = "id > %d AND status IN ('converted', 'replaced', 'scheduled')";
        $args = [$lastId];

        if ($fileIds !== []) {
            $where .= ' AND id IN (' . implode(',', array_fill(0, count($fileIds), '%d')) . ')';
            $args = array_merge($args, array_map('intval', $fileIds));
        } elseif ($ids !== []) {
            $where .= ' AND attachment_id IN (' . implode(',', array_fill(0, count($ids), '%d')) . ')';
            $args = array_merge($args, array_map('intval', $ids));
        }

        $args[] = $batch;
        $rows = $this->jobManager->db()->getResults(
            "SELECT * FROM {$table} WHERE {$where} ORDER BY id ASC LIMIT %d",
            ...$args
        );

        $done = (int) $op->done;
        foreach ($rows as $row) {
            $result = $manager->rollbackFile((int) $row->id);
            if ($result['success']) {
                $done++;
            }
            $lastId = (int) $row->id;
        }

        $this->jobManager->updateOp((int) $op->id, [
            'done' => $done,
            'op_cursor' => wp_json_encode(['last_id' => $lastId, 'ids' => $ids, 'file_ids' => $fileIds]),
        ]);

        if ($rows === []) {
            $this->jobManager->finishOp((int) $op->id, true);
        }
    }
}

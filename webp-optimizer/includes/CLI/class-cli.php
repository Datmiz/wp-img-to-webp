<?php

namespace WebPOptimizer\CLI;

use WebPOptimizer\Deletion\OriginalDeletionManager;
use WebPOptimizer\Logger\Logger;
use WebPOptimizer\Queue\JobManager;
use WebPOptimizer\Queue\QueueProcessor;
use WebPOptimizer\Rollback\RollbackManager;

final class Cli {

    public static function register(): void {
        \WP_CLI::add_command('webp', self::class);
    }

    public function scan(array $args, array $assoc): void {
        $jobManager = new JobManager();
        $opId = $jobManager->createOp(JobManager::TYPE_SCAN, 'real', 'all');
        $jobManager->updateOp($opId, ['op_cursor' => wp_json_encode(['phase' => 'attach', 'done' => 0, 'total' => 0])]);

        $sync = \WP_CLI\Utils\get_flag_value($assoc, 'sync', false);
        if ($sync) {
            $this->processUntilDone();
            $op = $jobManager->getOp($opId);
            \WP_CLI::success(sprintf('Escaneo %s. Total procesado: %d/%d', $op->status, $op->done, $op->total));
        } else {
            \WP_CLI::success(sprintf('Escaneo iniciado (job #%d). Ejecuta "wp webp status" para ver el progreso.', $opId));
        }
    }

    public function status(array $args, array $assoc): void {
        $jobManager = new JobManager();
        $stats = $jobManager->dashboardStats();
        $op = $jobManager->getActiveOp();

        \WP_CLI::log('=== WebP Optimizer ===');
        foreach ($stats as $key => $value) {
            \WP_CLI::log(sprintf('%-22s %s', $key, is_int($value) ? number_format_i18n($value) : $value));
        }
        if ($op) {
            \WP_CLI::log(sprintf('Operación activa: #%d (%s) %d/%d [%s]', $op->id, $op->type, $op->done, $op->total, $op->status));
        } else {
            \WP_CLI::log('Sin operación activa.');
        }
    }

    public function convert(array $args, array $assoc): void {
        $jobManager = new JobManager();
        $all = \WP_CLI\Utils\get_flag_value($assoc, 'all', false);
        $id = isset($assoc['id']) ? (int) $assoc['id'] : 0;
        $fileId = isset($assoc['file-id']) ? (int) $assoc['file-id'] : 0;
        $dry = \WP_CLI\Utils\get_flag_value($assoc, 'dry-run', false);
        $mode = $dry ? 'dry' : 'real';

        if ($all) {
            $opId = $jobManager->enqueueConvert([], true, $mode);
        } elseif ($fileId > 0) {
            $opId = $jobManager->enqueueFilesByIds([$fileId], $mode);
        } elseif ($id > 0) {
            $rows = $jobManager->filesForAttachment($id);
            $ids = array_map(static fn ($r): int => (int) $r->id, $rows);
            $opId = $jobManager->enqueueFilesByIds($ids, $mode);
        } else {
            \WP_CLI::error('Usa --all, --id=<attachment_id> o --file-id=<file_id>.');
        }

        $this->processUntilDone();
        $op = $jobManager->getOp($opId);
        \WP_CLI::success(sprintf('Conversión %s (%d procesadas, %d errores).', $op->status, $op->done, $op->total - $op->done));
    }

    public function rollback(array $args, array $assoc): void {
        $jobManager = new JobManager();
        $all = \WP_CLI\Utils\get_flag_value($assoc, 'all', false);
        $fileId = isset($assoc['file-id']) ? (int) $assoc['file-id'] : 0;
        $id = isset($assoc['id']) ? (int) $assoc['id'] : 0;

        if ($all) {
            $opId = $jobManager->createRollbackOp([], true);
        } elseif ($fileId > 0) {
            $opId = $jobManager->createRollbackFilesOp([$fileId]);
        } elseif ($id > 0) {
            $rows = $jobManager->filesForAttachment($id);
            $ids = array_map(static fn ($r): int => (int) $r->id, $rows);
            $opId = $jobManager->createRollbackFilesOp($ids);
        } else {
            \WP_CLI::error('Usa --all, --id=<attachment_id> o --file-id=<file_id>.');
        }

        $this->processUntilDone();
        \WP_CLI::success('Rollback finalizado.');
    }

    public function cleanup(array $args, array $assoc): void {
        $dry = \WP_CLI\Utils\get_flag_value($assoc, 'dry-run', false);
        $deletion = new OriginalDeletionManager();
        $db = \WebPOptimizer\Database\DatabaseManager::instance();

        $rows = $db->getResults(
            "SELECT id FROM {$db->table('files')} WHERE status = 'scheduled' AND scheduled_delete_at IS NOT NULL AND scheduled_delete_at <= %s",
            $db->now()
        );

        if ($dry) {
            \WP_CLI::log(sprintf('Simulación: %d originales listos para eliminar.', count($rows)));
            foreach ($rows as $row) {
                $file = $deletion->getFile((int) $row->id);
                \WP_CLI::log('  - ' . ($file ? $file->rel_path : '#' . (int) $row->id));
            }

            return;
        }

        $summary = $deletion->processDue();
        \WP_CLI::success(sprintf('Eliminados: %d, omitidos: %d, fallidos: %d.', $summary['deleted'], $summary['skipped'], $summary['failed']));
    }

    public function logs(array $args, array $assoc): void {
        $limit = isset($assoc['limit']) ? (int) $assoc['limit'] : 20;
        $logger = new Logger();
        $logs = $logger->query([], $limit, 0);

        foreach ($logs as $log) {
            \WP_CLI::log(sprintf('[%s] [%s] %s', $log->ts, $log->level, $log->message));
        }
    }

    private function processUntilDone(): void {
        for ($i = 0; $i < 200; $i++) {
            $jobManager = new JobManager();
            $op = $jobManager->getActiveOp();
            if ($op === null) {
                break;
            }
            QueueProcessor::runNow();
            if ($i % 5 === 0) {
                \WP_CLI::log(sprintf('Procesando job #%d (%s): %d/%d', $op->id, $op->type, $op->done, $op->total));
            }
            sleep(1);
        }
    }
}

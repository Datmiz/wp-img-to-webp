<?php

namespace WebPOptimizer\Replace;

use WebPOptimizer\Database\DatabaseManager;
use WebPOptimizer\Scanner\Scanners\CssJsScanner;
use WebPOptimizer\Scanner\UsageScanner;
use WebPOptimizer\Scanner\Walkers\JsonWalker;
use WebPOptimizer\Scanner\Walkers\SerializedWalker;
use WebPOptimizer\Settings\SettingsManager;

final class ReferenceWriter {

    private DatabaseManager $db;
    private SettingsManager $settings;

    public function __construct() {
        $this->db = DatabaseManager::instance();
        $this->settings = new SettingsManager();
    }

    public function replaceForFile(int $fileId): array {
        return $this->processFile($fileId, false);
    }

    public function rollbackForFile(int $fileId): array {
        return $this->processFile($fileId, true);
    }

    private function processFile(int $fileId, bool $reverse): array {
        $refs = $this->db->getResults(
            "SELECT * FROM {$this->db->table('refs')} WHERE file_id = %d AND status = 'replaced'",
            $fileId
        );

        $results = ['replaced' => 0, 'already' => 0, 'failed' => 0, 'skipped' => 0];

        $groups = [];
        foreach ($refs as $ref) {
            $groups[$ref->object_type . '|' . $ref->object_id . '|' . $ref->col_or_key][] = $ref;
        }

        foreach ($groups as $key => $group) {
            [$type, $objectId, $col] = array_pad(explode('|', (string) $key, 3), 3, '');

            if ($type === 'file') {
                $result = $this->replaceFileReference($group, $reverse);
                foreach ($result['statuses'] as $refId => $status) {
                    $this->updateRefStatus((int) $refId, $status, $result['error'] ?? '');
                }
                $results[$result['bucket']]++;

                continue;
            }

            $fetched = $this->fetchValue($type, (int) $objectId, (string) $col);
            if ($fetched === null) {
                foreach ($group as $ref) {
                    $this->updateRefStatus((int) $ref->id, 'failed', 'row_not_found');
                    $results['failed']++;
                }

                continue;
            }

            $applied = $this->applyReplacements($fetched['value'], $group, $reverse);
            if (!$applied['write']) {
                foreach ($group as $ref) {
                    $status = $applied['statuses'][$ref->id] ?? 'failed';
                    $this->updateRefStatus((int) $ref->id, $status, $status === 'failed' ? 'data_changed' : '');
                    $results[$status === 'failed' ? 'failed' : 'skipped']++;
                }

                continue;
            }

            if ($applied['new_value'] === $fetched['value']) {
                foreach ($group as $ref) {
                    $this->updateRefStatus((int) $ref->id, $reverse ? 'rolled_back' : 'replaced', '');
                    $results['already']++;
                }

                continue;
            }

            $written = $this->writeValue($type, (int) $objectId, (string) $col, $applied['new_value']);
            if (!$written) {
                foreach ($group as $ref) {
                    $this->updateRefStatus((int) $ref->id, 'failed', 'write_failed');
                    $results['failed']++;
                }

                continue;
            }

            foreach ($group as $ref) {
                $this->updateRefStatus((int) $ref->id, $reverse ? 'rolled_back' : 'replaced', '');
                $results['replaced']++;
            }

            if ($type === 'post') {
                clean_post_cache((int) $objectId);
            }
            if ($type === 'term_taxonomy') {
                clean_term_cache($objectId);
            }
            if ($type === 'usermeta') {
                clean_user_cache($objectId);
            }
            if ($type === 'postmeta') {
                $postId = (int) $this->db->getVar(
                    "SELECT post_id FROM {$this->db->db()->postmeta} WHERE meta_id = %d",
                    (int) $objectId
                );
                if ($postId > 0) {
                    clean_post_cache($postId);
                }
            }
        }

        if ($results['replaced'] > 0 || $results['already'] > 0) {
            wp_cache_flush();
        }

        return $results;
    }

    private function fetchValue(string $type, int $objectId, string $col): ?array {
        global $wpdb;

        return match ($type) {
            'post' => $this->fetchFromTable($wpdb->posts, 'ID', $col, $objectId),
            'postmeta' => $this->fetchFromTable($wpdb->postmeta, 'meta_id', 'meta_value', $objectId),
            'option' => $this->fetchFromTable($wpdb->options, 'option_id', 'option_value', $objectId),
            'term' => $this->fetchFromTable($wpdb->terms, 'term_id', $col, $objectId),
            'term_taxonomy' => $this->fetchFromTable($wpdb->term_taxonomy, 'term_taxonomy_id', 'description', $objectId),
            'termmeta' => $this->fetchFromTable($wpdb->termmeta, 'meta_id', 'meta_value', $objectId),
            'usermeta' => $this->fetchFromTable($wpdb->usermeta, 'umeta_id', 'meta_value', $objectId),
            default => $this->fetchCustomValue($type, $objectId, $col),
        };
    }

    private function fetchFromTable(string $table, string $idColumn, string $col, int $objectId): ?array {
        $table = $this->db->db()->$table ?? $table;
        $value = $this->db->getVar(
            "SELECT {$col} FROM {$table} WHERE {$idColumn} = %d",
            $objectId
        );

        return $value === null ? null : ['value' => (string) $value];
    }

    private function fetchCustomValue(string $type, int $objectId, string $col): ?array {
        foreach ($this->customTableConfig($type) as $config) {
            $value = $this->db->getVar(
                "SELECT {$config['col']} FROM {$config['table']} WHERE {$config['id_column']} = %d",
                $objectId
            );

            return $value === null ? null : ['value' => (string) $value];
        }

        return null;
    }

    private function applyReplacements(string $value, array $refs, bool $reverse = false): array {
        if (is_serialized($value)) {
            return $this->applyViaWalker(new SerializedWalker(), $value, $refs, $reverse);
        }

        $decoded = json_decode($value, true);
        if ($decoded !== null || trim($value) === 'null') {
            return $this->applyViaWalker(new JsonWalker(), $value, $refs, $reverse);
        }

        return $this->applyPlain($value, $refs, $reverse);
    }

    private function applyPlain(string $value, array $refs, bool $reverse = false): array {
        $current = $value;
        $statuses = [];

        foreach ($refs as $ref) {
            $from = $reverse ? $ref->new_value : $ref->original;
            $to = $reverse ? $ref->original : $ref->new_value;

            $count = substr_count($current, (string) $from);
            if ($count > 0) {
                $current = str_replace((string) $from, (string) $to, $current);
                $statuses[$ref->id] = 'replaced';
            } elseif (substr_count($current, (string) $to) > 0) {
                $statuses[$ref->id] = 'already';
            } else {
                $statuses[$ref->id] = 'failed';
            }
        }

        if (in_array('failed', $statuses, true)) {
            return ['write' => false, 'new_value' => $value, 'statuses' => $statuses];
        }

        return ['write' => true, 'new_value' => $current, 'statuses' => $statuses];
    }

    private function applyViaWalker($walker, string $value, array $refs, bool $reverse = false): array {
        $applied = [];
        $statuses = [];

        $result = $walker->process(
            $value,
            function (string $leaf) use ($refs, $reverse, &$applied): array {
                $current = $leaf;
                $changed = false;

                foreach ($refs as $ref) {
                    if (isset($applied[$ref->id])) {
                        continue;
                    }
                    $from = $reverse ? $ref->new_value : $ref->original;
                    $to = $reverse ? $ref->original : $ref->new_value;

                    if (str_contains($current, (string) $from)) {
                        $current = str_replace((string) $from, (string) $to, $current);
                        $applied[$ref->id] = true;
                        $changed = true;
                    } elseif (str_contains($current, (string) $to)) {
                        $applied[$ref->id] = true;
                    }
                }

                return ['changed' => $changed, 'value' => $current, 'refs' => []];
            }
        );

        if (!empty($result['error'])) {
            foreach ($refs as $ref) {
                $statuses[$ref->id] = 'failed';
            }

            return ['write' => false, 'new_value' => $value, 'statuses' => $statuses];
        }

        $failed = false;
        foreach ($refs as $ref) {
            if (isset($applied[$ref->id])) {
                $statuses[$ref->id] = 'replaced';
            } else {
                $statuses[$ref->id] = 'failed';
                $failed = true;
            }
        }

        if ($failed) {
            return ['write' => false, 'new_value' => $value, 'statuses' => $statuses];
        }

        return ['write' => true, 'new_value' => $result['value'], 'statuses' => $statuses];
    }

    private function writeValue(string $type, int $objectId, string $col, string $value): bool {
        global $wpdb;

        return match ($type) {
            'post' => $this->db->update($wpdb->posts, [$col => $value], ['ID' => $objectId]),
            'postmeta' => $this->db->update($wpdb->postmeta, ['meta_value' => $value], ['meta_id' => $objectId]),
            'option' => $this->db->update($wpdb->options, ['option_value' => $value], ['option_id' => $objectId]),
            'term' => $this->db->update($wpdb->terms, [$col => $value], ['term_id' => $objectId]),
            'term_taxonomy' => $this->db->update($wpdb->term_taxonomy, ['description' => $value], ['term_taxonomy_id' => $objectId]),
            'termmeta' => $this->db->update($wpdb->termmeta, ['meta_value' => $value], ['meta_id' => $objectId]),
            'usermeta' => $this->db->update($wpdb->usermeta, ['meta_value' => $value], ['umeta_id' => $objectId]),
            default => $this->writeCustomValue($type, $objectId, $col, $value),
        };
    }

    private function writeCustomValue(string $type, int $objectId, string $col, string $value): bool {
        foreach ($this->customTableConfig($type) as $config) {
            return $this->db->update($config['table'], [$config['col'] => $value], [$config['id_column'] => $objectId]);
        }

        return false;
    }

    private function replaceFileReference(array $group, bool $reverse = false): array {
        $statuses = [];
        $error = '';
        $bucket = 'skipped';

        foreach ($group as $ref) {
            $file = $ref->col_or_key;

            if ($reverse) {
                $backup = (string) $file . '.webpo-backup';
                if (file_exists($backup) && is_writable((string) $file)) {
                    $restored = @copy($backup, (string) $file);
                    if ($restored) {
                        @unlink($backup);
                        $statuses[$ref->id] = 'rolled_back';
                        $bucket = 'replaced';
                    } else {
                        $statuses[$ref->id] = 'failed';
                        $bucket = 'failed';
                        $error = 'file_restore_failed';
                    }
                } else {
                    $statuses[$ref->id] = 'skipped';
                    $bucket = 'skipped';
                    $error = 'no_backup';
                }

                continue;
            }

            if ($ref->ref_type !== 'file_css' || !$this->settings->get('rewrite_css_files')) {
                $statuses[$ref->id] = 'skipped';
                $bucket = 'skipped';
                $error = 'manual_review';

                continue;
            }

            if (!is_writable((string) $file)) {
                $statuses[$ref->id] = 'failed';
                $bucket = 'failed';
                $error = 'file_not_writable';

                continue;
            }

            $content = (string) file_get_contents((string) $file);
            $count = substr_count($content, (string) $ref->original);
            if ($count === 0) {
                $statuses[$ref->id] = substr_count($content, (string) $ref->new_value) > 0 ? 'replaced' : 'failed';
                $bucket = $statuses[$ref->id] === 'failed' ? 'failed' : 'already';

                continue;
            }

            $newContent = str_replace((string) $ref->original, (string) $ref->new_value, $content);
            $backup = (string) $file . '.webpo-backup';
            $wroteBackup = @file_put_contents($backup, $content);
            $wrote = @file_put_contents((string) $file, $newContent);

            if ($wrote === false) {
                $statuses[$ref->id] = 'failed';
                $bucket = 'failed';
                $error = 'file_write_failed';

                continue;
            }

            if ($wroteBackup === false) {
                @unlink($backup);
            }

            $statuses[$ref->id] = 'replaced';
            $bucket = 'replaced';
        }

        return ['statuses' => $statuses, 'bucket' => $bucket, 'error' => $error];
    }

    private function updateRefStatus(int $refId, string $status, string $error = ''): void {
        $this->db->update(
            $this->db->table('refs'),
            ['status' => $status, 'error' => $error === '' ? null : $error],
            ['id' => $refId]
        );
    }

    private function customTableConfig(string $type): array {
        $usageScanner = new UsageScanner();
        $configs = [];
        foreach ($usageScanner->customTables() as $config) {
            if ($config['object_type'] === $type) {
                $configs[] = [
                    'table' => $config['table'],
                    'id_column' => $config['id_column'],
                    'col' => $config['columns'][0] ?? '',
                ];
            }
        }

        return $configs;
    }
}

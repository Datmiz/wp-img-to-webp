<?php

namespace WebPOptimizer\Scanner;

use WebPOptimizer\Database\DatabaseManager;
use WebPOptimizer\Logger\Logger;
use WebPOptimizer\Scanner\Walkers\JsonWalker;
use WebPOptimizer\Scanner\Walkers\SerializedWalker;
use WebPOptimizer\Settings\SettingsManager;

final class UsageScanner {

    private DatabaseManager $db;
    private Logger $logger;
    private SettingsManager $settings;
    private ReferenceFinder $finder;

    private array $index = [];
    private bool $indexLoaded = false;

    private const SKIP_OPTIONS = [
        'active_plugins',
        'active_sitewide_plugins',
        'siteurl',
        'home',
        'upload_url_path',
    ];

    private const SKIP_USERMETA = [
        'session_tokens',
        'wp_capabilities',
        'wp_user_level',
    ];

    public function __construct() {
        $this->db = DatabaseManager::instance();
        $this->logger = new Logger();
        $this->settings = new SettingsManager();
        $this->finder = new ReferenceFinder();
    }

    public function buildIndex(): array {
        if ($this->indexLoaded) {
            return $this->index;
        }

        $this->index = [];
        $rows = $this->db->getResults("SELECT id, rel_path FROM {$this->db->table('files')}");

        foreach ($rows as $row) {
            $this->index[(string) $row->rel_path] = (int) $row->id;
        }

        $this->indexLoaded = true;

        return $this->index;
    }

    public function resetReferences(): void {
        $this->db->query("TRUNCATE TABLE {$this->db->table('refs')}");
    }

    public function totalRows(): array {
        global $wpdb;

        $skip = $this->settings->get('skip_meta_keys', []);
        $skipOptions = array_merge(self::SKIP_OPTIONS, ['webpo_settings', 'webpo_db_version']);

        $counts = [];
        $counts['posts'] = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts}");
        $counts['postmeta'] = (int) $wpdb->get_var(
            $this->buildSkipQuery('postmeta', 'meta_key', $skip)
        );
        $counts['options'] = (int) $wpdb->get_var(
            $this->buildSkipQuery('options', 'option_name', $skipOptions)
        );
        $counts['terms'] = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->terms}");
        $counts['term_taxonomy'] = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->term_taxonomy}");
        $counts['termmeta'] = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->termmeta}");
        $counts['usermeta'] = (int) $wpdb->get_var(
            $this->buildSkipQuery('usermeta', 'meta_key', self::SKIP_USERMETA)
        );

        foreach ($this->customTables() as $custom) {
            $counts[$custom['id']] = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$custom['table']}");
        }

        return $counts;
    }

    public function scanBatch(string $tableKey, int $lastId, int $limit): array {
        global $wpdb;

        $index = $this->buildIndex();
        $stats = ['rows' => 0, 'refs' => 0, 'external' => 0, 'last_id' => $lastId];

        switch ($tableKey) {
            case 'posts':
                $stats = $this->scanPosts($lastId, $limit, $index, $stats);
                break;
            case 'postmeta':
                $stats = $this->scanPostmeta($lastId, $limit, $index, $stats);
                break;
            case 'options':
                $stats = $this->scanOptions($lastId, $limit, $index, $stats);
                break;
            case 'terms':
                $stats = $this->scanTerms($lastId, $limit, $index, $stats);
                break;
            case 'term_taxonomy':
                $stats = $this->scanTermTaxonomy($lastId, $limit, $index, $stats);
                break;
            case 'termmeta':
                $stats = $this->scanTermmeta($lastId, $limit, $index, $stats);
                break;
            case 'usermeta':
                $stats = $this->scanUsermeta($lastId, $limit, $index, $stats);
                break;
            default:
                foreach ($this->customTables() as $custom) {
                    if ($custom['id'] === $tableKey) {
                        $stats = $this->scanCustom($custom, $lastId, $limit, $index, $stats);
                        break;
                    }
                }
        }

        return $stats;
    }

    private function scanPosts(int $lastId, int $limit, array $index, array $stats): array {
        global $wpdb;

        $includeRevisions = (bool) $this->settings->get('include_revisions');

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT ID, post_type, post_content, post_excerpt, post_title FROM {$wpdb->posts} WHERE ID > %d ORDER BY ID ASC LIMIT %d",
                $lastId,
                $limit
            )
        );

        $refs = [];
        foreach ($rows as $row) {
            $stats['rows']++;
            $stats['last_id'] = (int) $row->ID;

            if (!$includeRevisions && $row->post_type === 'revision') {
                continue;
            }

            foreach (['post_content', 'post_excerpt', 'post_title'] as $column) {
                $value = (string) $row->{$column};
                if ($value === '') {
                    continue;
                }
                $result = $this->analyzeValue($value, $index);
                $stats['refs'] += $result['refs'];
                $stats['external'] += $result['external'];
                foreach ($result['matches'] as $match) {
                    $refs[] = $this->refRow('post', (int) $row->ID, $column, $match);
                }
            }
        }

        $this->insertReferences($refs);

        return $stats;
    }

    private function scanPostmeta(int $lastId, int $limit, array $index, array $stats): array {
        global $wpdb;

        $skip = $this->settings->get('skip_meta_keys', []);
        $where = $this->buildSkipWhere('meta_key', $skip);

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT meta_id, meta_key, meta_value FROM {$wpdb->postmeta} WHERE meta_id > %d AND {$where} ORDER BY meta_id ASC LIMIT %d",
                $lastId,
                $limit
            )
        );

        $refs = [];
        foreach ($rows as $row) {
            $stats['rows']++;
            $stats['last_id'] = (int) $row->meta_id;

            $value = (string) $row->meta_value;
            if ($value === '') {
                continue;
            }

            $result = $this->analyzeValue($value, $index);
            $stats['refs'] += $result['refs'];
            $stats['external'] += $result['external'];
            foreach ($result['matches'] as $match) {
                $refs[] = $this->refRow('postmeta', (int) $row->meta_id, (string) $row->meta_key, $match);
            }
        }

        $this->insertReferences($refs);

        return $stats;
    }

    private function scanOptions(int $lastId, int $limit, array $index, array $stats): array {
        global $wpdb;

        $skip = array_merge(self::SKIP_OPTIONS, ['webpo_settings', 'webpo_db_version']);
        $where = $this->buildSkipWhere('option_name', $skip);
        $where .= " AND option_name NOT LIKE '_transient%'";

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT option_id, option_name, option_value FROM {$wpdb->options} WHERE option_id > %d AND {$where} ORDER BY option_id ASC LIMIT %d",
                $lastId,
                $limit
            )
        );

        $refs = [];
        foreach ($rows as $row) {
            $stats['rows']++;
            $stats['last_id'] = (int) $row->option_id;

            $value = (string) $row->option_value;
            if ($value === '') {
                continue;
            }

            $result = $this->analyzeValue($value, $index);
            $stats['refs'] += $result['refs'];
            $stats['external'] += $result['external'];
            foreach ($result['matches'] as $match) {
                $refs[] = $this->refRow('option', (int) $row->option_id, (string) $row->option_name, $match);
            }
        }

        $this->insertReferences($refs);

        return $stats;
    }

    private function scanTerms(int $lastId, int $limit, array $index, array $stats): array {
        global $wpdb;

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT term_id, name, slug, description FROM {$wpdb->terms} WHERE term_id > %d ORDER BY term_id ASC LIMIT %d",
                $lastId,
                $limit
            )
        );

        $refs = [];
        foreach ($rows as $row) {
            $stats['rows']++;
            $stats['last_id'] = (int) $row->term_id;

            foreach (['name', 'slug', 'description'] as $column) {
                $value = (string) $row->{$column};
                if ($value === '') {
                    continue;
                }
                $result = $this->analyzeValue($value, $index);
                $stats['refs'] += $result['refs'];
                $stats['external'] += $result['external'];
                foreach ($result['matches'] as $match) {
                    $refs[] = $this->refRow('term', (int) $row->term_id, $column, $match);
                }
            }
        }

        $this->insertReferences($refs);

        return $stats;
    }

    private function scanTermTaxonomy(int $lastId, int $limit, array $index, array $stats): array {
        global $wpdb;

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT term_taxonomy_id, description FROM {$wpdb->term_taxonomy} WHERE term_taxonomy_id > %d ORDER BY term_taxonomy_id ASC LIMIT %d",
                $lastId,
                $limit
            )
        );

        $refs = [];
        foreach ($rows as $row) {
            $stats['rows']++;
            $stats['last_id'] = (int) $row->term_taxonomy_id;

            $value = (string) $row->description;
            if ($value === '') {
                continue;
            }

            $result = $this->analyzeValue($value, $index);
            $stats['refs'] += $result['refs'];
            $stats['external'] += $result['external'];
            foreach ($result['matches'] as $match) {
                $refs[] = $this->refRow('term_taxonomy', (int) $row->term_taxonomy_id, 'description', $match);
            }
        }

        $this->insertReferences($refs);

        return $stats;
    }

    private function scanTermmeta(int $lastId, int $limit, array $index, array $stats): array {
        global $wpdb;

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT meta_id, meta_key, meta_value FROM {$wpdb->termmeta} WHERE meta_id > %d ORDER BY meta_id ASC LIMIT %d",
                $lastId,
                $limit
            )
        );

        $refs = [];
        foreach ($rows as $row) {
            $stats['rows']++;
            $stats['last_id'] = (int) $row->meta_id;

            $value = (string) $row->meta_value;
            if ($value === '') {
                continue;
            }

            $result = $this->analyzeValue($value, $index);
            $stats['refs'] += $result['refs'];
            $stats['external'] += $result['external'];
            foreach ($result['matches'] as $match) {
                $refs[] = $this->refRow('termmeta', (int) $row->meta_id, (string) $row->meta_key, $match);
            }
        }

        $this->insertReferences($refs);

        return $stats;
    }

    private function scanUsermeta(int $lastId, int $limit, array $index, array $stats): array {
        global $wpdb;

        $where = $this->buildSkipWhere('meta_key', self::SKIP_USERMETA);

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT umeta_id, meta_key, meta_value FROM {$wpdb->usermeta} WHERE umeta_id > %d AND {$where} ORDER BY umeta_id ASC LIMIT %d",
                $lastId,
                $limit
            )
        );

        $refs = [];
        foreach ($rows as $row) {
            $stats['rows']++;
            $stats['last_id'] = (int) $row->umeta_id;

            $value = (string) $row->meta_value;
            if ($value === '') {
                continue;
            }

            $result = $this->analyzeValue($value, $index);
            $stats['refs'] += $result['refs'];
            $stats['external'] += $result['external'];
            foreach ($result['matches'] as $match) {
                $refs[] = $this->refRow('usermeta', (int) $row->umeta_id, (string) $row->meta_key, $match);
            }
        }

        $this->insertReferences($refs);

        return $stats;
    }

    private function scanCustom(array $custom, int $lastId, int $limit, array $index, array $stats): array {
        $idColumn = $custom['id_column'];
        $columns = $custom['columns'];

        $rows = $this->db->getResults(
            "SELECT * FROM {$custom['table']} WHERE {$idColumn} > %d ORDER BY {$idColumn} ASC LIMIT %d",
            $lastId,
            $limit
        );

        $refs = [];
        foreach ($rows as $row) {
            $stats['rows']++;
            $stats['last_id'] = (int) $row->{$idColumn};

            foreach ($columns as $column) {
                if (!isset($row->{$column})) {
                    continue;
                }
                $value = (string) $row->{$column};
                if ($value === '') {
                    continue;
                }
                $result = $this->analyzeValue($value, $index);
                $stats['refs'] += $result['refs'];
                $stats['external'] += $result['external'];
                foreach ($result['matches'] as $match) {
                    $refs[] = $this->refRow((string) ($custom['object_type'] ?? 'custom'), (int) $row->{$idColumn}, $column, $match);
                }
            }
        }

        $this->insertReferences($refs);

        return $stats;
    }

    public function analyzeValue(string $value, array $index): array {
        $result = ['matches' => [], 'refs' => 0, 'external' => 0];

        if (is_serialized($value)) {
            $walker = new SerializedWalker();
            $walker->process(
                $value,
                fn (string $leaf) => $this->detectInString($leaf, $index, $result)
            );

            return $result;
        }

        $decoded = json_decode($value, true);
        if ($decoded !== null || trim($value) === 'null') {
            $walker = new JsonWalker();
            $walker->process(
                $value,
                fn (string $leaf) => $this->detectInString($leaf, $index, $result)
            );

            return $result;
        }

        $this->detectInString($value, $index, $result);

        return $result;
    }

    private function detectInString(string $text, array $index, array &$result): array {
        $candidates = $this->finder->extractCandidates($text);

        foreach ($candidates as $candidate) {
            $raw = $candidate['raw'];
            $clean = $this->finder->cleanToken($raw);

            if ($clean === '') {
                continue;
            }

            if (str_starts_with($clean, 'http') || str_starts_with($clean, '//')) {
                if (Normalizer::hasForeignHost($clean)) {
                    $result['external']++;

                    continue;
                }
            }

            $path = Normalizer::normalizeUrlPath($clean);
            if ($path === null) {
                continue;
            }

            $key = Normalizer::toUploadsRelative($path);
            if ($key === null || !isset($index[$key])) {
                continue;
            }

            $new = Normalizer::replaceExtensionWithWebp($raw);
            $result['matches'][] = [
                'file_id' => $index[$key],
                'original' => $raw,
                'new' => $new,
                'ref_type' => $candidate['attr'],
            ];
            $result['refs']++;
        }

        return ['changed' => false, 'value' => $text, 'refs' => []];
    }

    private function refRow(string $objectType, int $objectId, string $colOrKey, array $match): array {
        return [
            'file_id' => $match['file_id'],
            'object_type' => $objectType,
            'object_id' => $objectId,
            'col_or_key' => $colOrKey,
            'ref_type' => $match['ref_type'],
            'original' => $match['original'],
            'new' => $match['new'],
            'status' => 'found',
            'created_at' => $this->db->now(),
        ];
    }

    private function insertReferences(array $refs): void {
        if ($refs === []) {
            return;
        }

        global $wpdb;

        $values = [];
        $args = [];
        foreach ($refs as $ref) {
            $values[] = '(%d,%d,%s,%s,%s,%s,%s,%s,%s)';
            $args[] = (int) $ref['file_id'];
            $args[] = (int) $ref['object_id'];
            $args[] = $ref['object_type'];
            $args[] = $ref['col_or_key'];
            $args[] = $ref['ref_type'];
            $args[] = $ref['original'];
            $args[] = $ref['new'];
            $args[] = $ref['status'];
            $args[] = $ref['created_at'];
        }

        $table = $this->db->table('refs');
        $sql = "INSERT INTO {$table} (file_id, object_id, object_type, col_or_key, ref_type, original, new_value, status, created_at) VALUES " . implode(',', $values);

        $wpdb->query($wpdb->prepare($sql, ...$args));
    }

    public function countReferencesForFile(int $fileId): int {
        return $this->db->count($this->db->table('refs'), 'file_id = %d', $fileId);
    }

    public function referencesForFile(int $fileId, int $limit = 500): array {
        return $this->db->getResults(
            "SELECT * FROM {$this->db->table('refs')} WHERE file_id = %d LIMIT %d",
            $fileId,
            $limit
        );
    }

    public function customTables(): array {
        $tables = apply_filters('webpo/scan/tables', []);

        $normalized = [];
        foreach ((array) $tables as $key => $config) {
            if (is_string($config)) {
                $normalized[] = [
                    'id' => 'custom_' . sanitize_key($key),
                    'table' => $config,
                    'id_column' => 'id',
                    'columns' => [],
                    'object_type' => 'custom_' . sanitize_key($key),
                ];
                continue;
            }
            $id = sanitize_key((string) ($config['id'] ?? $key));
            $normalized[] = [
                'id' => 'custom_' . $id,
                'table' => (string) ($config['table'] ?? ''),
                'id_column' => (string) ($config['id_column'] ?? 'id'),
                'columns' => (array) ($config['columns'] ?? []),
                'object_type' => (string) ($config['object_type'] ?? 'custom_' . $id),
            ];
        }

        return array_filter($normalized, static fn (array $t): bool => $t['table'] !== '');
    }

    private function buildSkipQuery(string $table, string $column, array $skip): string {
        global $wpdb;

        if ($skip === []) {
            return "SELECT COUNT(*) FROM {$wpdb->$table}";
        }

        return "SELECT COUNT(*) FROM {$wpdb->$table} WHERE " . $this->buildSkipWhere($column, $skip);
    }

    private function buildSkipWhere(string $column, array $skip): string {
        global $wpdb;

        if ($skip === []) {
            return '1=1';
        }

        $clauses = [];
        foreach ($skip as $key) {
            $clauses[] = $wpdb->prepare("{$column} <> %s", (string) $key);
        }

        return implode(' AND ', $clauses);
    }
}

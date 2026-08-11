<?php

/**
 * Harness de pruebas para WebP Optimizer.
 *
 * Proporciona un wpdb falso con un mini motor SQL (subconjunto usado por el
 * plugin), stubs de funciones de WordPress y utilidades de aserción.
 */

error_reporting(E_ALL);
ini_set('display_errors', '1');

const ABSPATH = __DIR__ . '/';
const WPEO_VERSION = '1.0.0';
const WPEO_PLUGIN_FILE = __DIR__ . '/../webp-optimizer.php';
const WPEO_PLUGIN_DIR = __DIR__ . '/../';
const WPEO_PLUGIN_URL = 'http://example.test/wp-content/plugins/webp-optimizer/';
const WPEO_TEXTDOMAIN = 'webp-optimizer';
const WPEO_TABLE_PREFIX = 'webpo_';
const DAY_IN_SECONDS = 86400;
const MINUTE_IN_SECONDS = 60;
const HOUR_IN_SECONDS = 3600;

$GLOBALS['webpo_test_uploads'] = [
    'basedir' => sys_get_temp_dir() . '/webpo-test-uploads',
    'baseurl' => 'http://example.test/wp-content/uploads',
];

$GLOBALS['webpo_test_options'] = [];

$webpoTestUpgrade = ABSPATH . 'wp-admin/includes/upgrade.php';
if (!is_file($webpoTestUpgrade)) {
    @mkdir(dirname($webpoTestUpgrade), 0777, true);
    file_put_contents(
        $webpoTestUpgrade,
        "<?php\nfunction dbDelta(\$queries, \$execute = true): array {\n    global \$wpdb;\n    foreach ((array) \$queries as \$q) {\n        \$wpdb->query(\$q);\n    }\n    return ['dbdelta_queries' => (int) \$execute];\n}\n"
    );
    register_shutdown_function(static function () use ($webpoTestUpgrade): void {
        @unlink($webpoTestUpgrade);
        @rmdir(dirname($webpoTestUpgrade));
        @rmdir(dirname(dirname($webpoTestUpgrade)));
    });
}

class wpdb {

    public string $prefix = 'wp_';
    public string $posts = 'wp_posts';
    public string $postmeta = 'wp_postmeta';
    public string $options = 'wp_options';
    public string $terms = 'wp_terms';
    public string $termmeta = 'wp_termmeta';
    public string $usermeta = 'wp_usermeta';
    public string $term_taxonomy = 'wp_term_taxonomy';
    public string $comments = 'wp_comments';
    public string $commentmeta = 'wp_commentmeta';

    public $insert_id = 0;


    private array $tables = [];
    private array $autoInc = [];

    public function __construct() {
        foreach ([$this->posts, $this->postmeta, $this->options, $this->terms, $this->termmeta, $this->usermeta, $this->term_taxonomy] as $t) {
            $this->tables[$t] = [];
            $this->autoInc[$t] = 0;
        }
    }

    public function __get(string $name) {
        return $this->{$name} ?? 'wp_' . $name;
    }

    public function __isset(string $name): bool {
        return isset($this->{$name}) || isset($this->tables['wp_' . $name]);
    }

    public function get_charset_collate(): string {
        return 'DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_520_ci';
    }

    public function seed(string $table, array $rows): void {
        $this->tables[$table] = array_merge($this->tables[$table] ?? [], $rows);
        $max = 0;
        foreach ($rows as $row) {
            if (isset($row['id']) && (int) $row['id'] > $max) {
                $max = (int) $row['id'];
            }
        }
        $this->autoInc[$table] = max($this->autoInc[$table] ?? 0, $max);
    }

    public function rawRows(string $table): array {
        return $this->tables[$table] ?? [];
    }

    public function hasTable(string $table): bool {
        return isset($this->tables[$table]);
    }

    public function prepare(string $query, ...$args): string {
        $out = '';
        $len = strlen($query);
        $i = 0;
        for ($p = 0; $p < $len; $p++) {
            $c = $query[$p];
            if ($c === '%' && $p + 1 < $len) {
                $n = $query[$p + 1];
                if ($n === 'd' || $n === 'i') {
                    $out .= (string) (int) ($args[$i++] ?? 0);
                    $p++;
                    continue;
                }
                if ($n === 's') {
                    $out .= "'" . $this->escape((string) ($args[$i++] ?? '')) . "'";
                    $p++;
                    continue;
                }
                if ($n === 'f') {
                    $out .= (string) (float) ($args[$i++] ?? 0);
                    $p++;
                    continue;
                }
                if ($n === '%') {
                    $out .= '%';
                    $p++;
                    continue;
                }
            }
            $out .= $c;
        }

        return $out;
    }

    public function esc_like(string $text): string {
        return str_replace(['%', '_'], ['\\%', '\\_'], $text);
    }

    private function escape($value) {
        if ($value === null) {
            return null;
        }

        return str_replace("'", "''", (string) $value);
    }

    public function insert(string $table, array $data): void {
        if (!isset($this->tables[$table])) {
            $this->tables[$table] = [];
            $this->autoInc[$table] = 0;
        }
        $data = array_map([$this, 'escape'], $data);
        if (!isset($data['id']) && isset($this->autoInc[$table])) {
            $this->autoInc[$table]++;
            $data['id'] = $this->autoInc[$table];
        }
        $this->tables[$table][] = $data;
        $this->insert_id = (int) ($data['id'] ?? 0);
    }

    public function update(string $table, array $data, array $where): int {
        $rows = $this->match($this->tables[$table] ?? [], $this->buildWhere($where));
        $count = 0;
        foreach ($rows as $idx) {
            $this->tables[$table][$idx] = array_merge($this->tables[$table][$idx], array_map([$this, 'escape'], $data));
            $count++;
        }

        return $count;
    }

    public function delete(string $table, array $where): int {
        $rows = $this->match($this->tables[$table] ?? [], $this->buildWhere($where));
        foreach (array_reverse($rows) as $idx) {
            array_splice($this->tables[$table], $idx, 1);
        }

        return count($rows);
    }

    private function buildWhere(array $where): array {
        $conds = [];
        foreach ($where as $col => $val) {
            if ($val === null) {
                $conds[] = "$col IS NULL";
            } else {
                $conds[] = "$col = '" . $this->escape((string) $val) . "'";
            }
        }

        return $conds;
    }

    public function query(string $query): int {
        $query = trim($query);
        $table = null;

        if (preg_match('/^TRUNCATE TABLE\s+(\S+)/i', $query, $m)) {
            $this->tables[$m[1]] = [];

            return 0;
        }

        if (preg_match('/^CREATE TABLE\s+(\S+)\s*\(.*\)\s*[^;]*;?\s*$/is', $query, $m)) {
            $this->tables[$m[1]] = [];
            $this->autoInc[$m[1]] = 0;

            return 1;
        }

        if (preg_match('/^DROP TABLE IF EXISTS\s+(\S+)/i', $query, $m)) {
            unset($this->tables[$m[1]], $this->autoInc[$m[1]]);

            return 1;
        }

        if (preg_match('/^UPDATE\s+(\S+)\s+SET\s+(.+?)(?:\s+WHERE\s+(.+))?$/is', $query, $m)) {
            $table = $m[1];
            $sets = $this->splitTopLevel($m[2]);
            $data = [];
            foreach ($sets as $set) {
                if (preg_match('/^\s*(\w+)\s*=\s*(.+?)\s*$/s', $set, $sm)) {
                    $data[$sm[1]] = $this->parseLiteral($sm[2]);
                }
            }
            $conds = isset($m[3]) ? $this->splitAnd($m[3]) : [];
            $rows = $this->match($this->tables[$table] ?? [], $conds);
            $count = 0;
            foreach ($rows as $idx) {
                foreach ($data as $col => $val) {
                    $this->tables[$table][$idx][$col] = $val;
                }
                $count++;
            }

            return $count;
        }

        if (preg_match('/^DELETE\s+FROM\s+(\S+)(?:\s+WHERE\s+(.+))?$/is', $query, $m)) {
            $table = $m[1];
            if (str_contains($query, 'NOT IN (SELECT')) {
                if (preg_match('/NOT IN \(SELECT id FROM \(SELECT id FROM \S+ ORDER BY id DESC LIMIT (\d+)\)/', $query, $lm)) {
                    $keep = (int) $lm[1];
                    $rows = $this->tables[$table] ?? [];
                    usort($rows, static fn ($a, $b): int => (int) ($b['id'] ?? 0) <=> (int) ($a['id'] ?? 0));
                    $rows = array_slice($rows, 0, $keep);
                    $this->tables[$table] = $rows;

                    return count($rows);
                }

                return 0;
            }
            $conds = isset($m[2]) ? $this->splitAnd($m[2]) : [];
            $rows = $this->match($this->tables[$table] ?? [], $conds);
            foreach (array_reverse($rows) as $idx) {
                array_splice($this->tables[$table], $idx, 1);
            }

            return count($rows);
        }

        if (preg_match('/^INSERT\s+INTO\s+(\S+)\s*\((.+?)\)\s*VALUES\s+(.+)$/is', $query, $m)) {
            $table = $m[1];
            $cols = array_map('trim', $this->splitTopLevel($m[2]));
            preg_match_all('/\(([^)]*)\)/s', $m[3], $vm);
            $count = 0;
            foreach ($vm[1] as $valuesGroup) {
                $vals = array_map([$this, 'parseLiteral'], $this->splitTopLevel($valuesGroup));
                $data = array_combine($cols, $vals);
                $this->insert($table, $data);
                $count++;
            }

            return $count;
        }

        throw new RuntimeException('wpdb: query no soportada: ' . $query);
    }

    public function get_var(string $query) {
        $rows = $this->executeSelect($query);
        if ($rows === []) {
            return null;
        }

        $first = array_values($rows[0]);

        return $first[0] ?? null;
    }

    public function get_row(string $query): ?object {
        $rows = $this->executeSelect($query);
        if ($rows === []) {
            return null;
        }

        return (object) $rows[0];
    }

    public function get_results(string $query): array {
        return array_map(static fn ($row): object => (object) $row, $this->executeSelect($query));
    }

    public function get_col(string $query): array {
        $out = [];
        foreach ($this->executeSelect($query) as $row) {
            $out[] = array_values($row)[0];
        }

        return $out;
    }

    private function executeSelect(string $query): array {
        if (preg_match('/^SELECT\s+(.+?)\s+FROM\s+(\S+)(.*)$/is', $query, $m)) {
            $cols = $m[1];
            $table = $m[2];
            $tail = $m[3];

            if (str_starts_with($cols, 'COUNT(')) {
                $conds = $this->whereFromTail($tail)['where'];
                $rows = $this->match($this->tables[$table] ?? [], $conds);

                return [['COUNT' => count($rows)]];
            }

            if (str_starts_with($cols, 'SUM(')) {
                if (preg_match('/SUM\((\w+)\)/i', $cols, $sm)) {
                    $conds = $this->whereFromTail($tail)['where'];
                    $rows = $this->match($this->tables[$table] ?? [], $conds);
                    $sum = 0;
                    foreach ($rows as $idx) {
                        $sum += (int) ($this->tables[$table][$idx][$sm[1]] ?? 0);
                    }

                    return [['SUM' => $sum]];
                }
            }

            $parsed = $this->whereFromTail($tail);
            $idxs = $this->match($this->tables[$table] ?? [], $parsed['where']);
            $rows = [];
            foreach ($idxs as $idx) {
                $rows[] = $this->tables[$table][$idx];
            }

            if ($parsed['order']) {
                $col = $parsed['order'];
                $dir = $parsed['order_dir'];
                usort($rows, static function ($a, $b) use ($col, $dir): int {
                    $va = $a[$col] ?? null;
                    $vb = $b[$col] ?? null;
                    $cmp = is_numeric($va) && is_numeric($vb) ? ((float) $va <=> (float) $vb) : strcmp((string) $va, (string) $vb);

                    return $dir === 'DESC' ? -$cmp : $cmp;
                });
            }

            $offset = $parsed['offset'];
            $limit = $parsed['limit'];
            if ($offset > 0 || $limit !== null) {
                $rows = array_slice($rows, $offset, $limit === null ? null : $limit);
            }

            $selected = [];
            foreach ($rows as $row) {
                if (trim($cols) === '*') {
                    $selected[] = $row;
                } else {
                    $sel = [];
                    foreach ($this->splitTopLevel($cols) as $colExpr) {
                        $colExpr = trim($colExpr);
                        $sel[$colExpr] = $row[$colExpr] ?? null;
                    }
                    $selected[] = $sel;
                }
            }

            return $selected;
        }

        throw new RuntimeException('wpdb: SELECT no soportado: ' . $query);
    }

    private function whereFromTail(string $tail): array {
        $where = '';
        $order = '';
        $orderDir = 'ASC';
        $limit = null;
        $offset = 0;

        if (preg_match('/\bORDER\s+BY\s+([\w.]+)\s*(ASC|DESC)?/i', $tail, $m)) {
            $order = $m[1];
            $orderDir = strtoupper($m[2] ?? 'ASC');
        }
        if (preg_match('/\bLIMIT\s+(\d+)/i', $tail, $m)) {
            $limit = (int) $m[1];
        }
        if (preg_match('/\bOFFSET\s+(\d+)/i', $tail, $m)) {
            $offset = (int) $m[1];
        }

        if (preg_match('/\bWHERE\s+(.+?)(?:\s+ORDER\s+BY|\s+LIMIT\b|\s+OFFSET\b|$)/is', $tail, $m)) {
            $where = trim($m[1]);
        }

        return [
            'where' => $where === '' ? [] : $this->splitAnd($where),
            'order' => $order,
            'order_dir' => $orderDir,
            'limit' => $limit,
            'offset' => $offset,
        ];
    }

    private function splitAnd(string $sql): array {
        $parts = [];
        $buf = '';
        $depth = 0;
        $inStr = false;
        $len = strlen($sql);
        for ($i = 0; $i < $len; $i++) {
            $c = $sql[$i];
            if ($c === "'") {
                $inStr = !$inStr;
            } elseif (!$inStr && $c === '(') {
                $depth++;
            } elseif (!$inStr && $c === ')') {
                $depth--;
            } elseif (!$inStr && $depth === 0 && preg_match('/\bAND\b/i', substr($sql, $i, 3)) && ($i === 0 || !preg_match('/\w/', $sql[$i - 1]))) {
                if (preg_match('/^AND\b/i', substr($sql, $i))) {
                    $parts[] = trim($buf);
                    $buf = '';
                    $i += 2;
                    continue;
                }
            }
            $buf .= $c;
        }
        if (trim($buf) !== '') {
            $parts[] = trim($buf);
        }

        return $parts;
    }

    private function splitTopLevel(string $sql): array {
        $parts = [];
        $buf = '';
        $depth = 0;
        $inStr = false;
        $len = strlen($sql);
        for ($i = 0; $i < $len; $i++) {
            $c = $sql[$i];
            if ($c === "'") {
                $inStr = !$inStr;
            } elseif (!$inStr && $c === '(') {
                $depth++;
            } elseif (!$inStr && $c === ')') {
                $depth--;
            }
            if (!$inStr && $depth === 0 && $c === ',') {
                $parts[] = trim($buf);
                $buf = '';
                continue;
            }
            $buf .= $c;
        }
        if (trim($buf) !== '') {
            $parts[] = trim($buf);
        }

        return $parts;
    }

    private function match(array $rows, array $conds): array {
        $found = [];
        foreach ($rows as $idx => $row) {
            $ok = true;
            foreach ($conds as $cond) {
                if (!$this->evalCond($row, $cond)) {
                    $ok = false;
                    break;
                }
            }
            if ($ok) {
                $found[] = $idx;
            }
        }

        return $found;
    }

    private function evalCond(array $row, string $cond): bool {
        $cond = trim($cond);
        if ($cond === '' || $cond === '1=1' || $cond === '1 = 1') {
            return true;
        }

        if (preg_match('/^(\(.+\))$/s', $cond)) {
            $inner = trim(substr($cond, 1, -1));

            return $this->evalCond($row, $inner);
        }

        $orParts = $this->splitOr($cond);
        if (count($orParts) > 1) {
            foreach ($orParts as $part) {
                if ($this->evalCond($row, $part)) {
                    return true;
                }
            }

            return false;
        }

        if (preg_match('/^NOT\s+EXISTS\s*\((.*)\)$/is', $cond, $m)) {
            return !$this->evalExists($row, $m[1]);
        }

        if (preg_match('/^EXISTS\s*\((.*)\)$/is', $cond, $m)) {
            return $this->evalExists($row, $m[1]);
        }

        if (preg_match('/^([\w.]+)\s+IS\s+(NOT\s+NULL|NULL)$/i', $cond, $m)) {
            $val = $this->colValue($row, $m[1]);
            if (strtoupper($m[2]) === 'NULL') {
                return $val === null;
            }

            return $val !== null;
        }

        if (preg_match('/^([\w.]+)\s+IN\s*\((.+)\)$/is', $cond, $m)) {
            $col = $m[1];
            $list = array_map([$this, 'parseLiteral'], $this->splitTopLevel($m[2]));
            $val = $this->colValue($row, $col);
            if ($val === null) {
                return false;
            }

            foreach ($list as $item) {
                if ($this->equalValues($val, $item)) {
                    return true;
                }
            }

            return false;
        }

        if (preg_match('/^([\w.]+)\s*NOT\s+IN\s*\((.+)\)$/is', $cond, $m)) {
            $col = $m[1];
            $list = array_map([$this, 'parseLiteral'], $this->splitTopLevel($m[2]));
            $val = $this->colValue($row, $col);
            if ($val === null) {
                return true;
            }

            foreach ($list as $item) {
                if ($this->equalValues($val, $item)) {
                    return false;
                }
            }

            return true;
        }

        if (preg_match('/^([\w.]+)\s*(<>|!=|<=|>=|=|<|>|LIKE)\s*(.+)$/is', $cond, $m)) {
            $col = $m[1];
            $op = strtoupper($m[2]);
            $literal = $this->parseLiteral($m[3]);
            $val = $this->colValue($row, $col);

            if ($op === 'LIKE') {
                if ($val === null) {
                    return false;
                }
                $pattern = '/^' . str_replace(['%', '_'], ['.*', '.'], preg_quote($literal, '/')) . '$/i';

                return (bool) preg_match($pattern, (string) $val);
            }

            if ($val === null) {
                return false;
            }

            $cmp = $this->compareValues($val, $literal);

            return match ($op) {
                '=' => $cmp === 0,
                '<>' , '!=' => $cmp !== 0,
                '<' => $cmp < 0,
                '>' => $cmp > 0,
                '<=' => $cmp <= 0,
                '>=' => $cmp >= 0,
                default => false,
            };
        }

        throw new RuntimeException('wpdb: condición no soportada: ' . $cond);
    }

    private function evalExists(array $outerRow, string $subquery): bool {
        if (preg_match('/^SELECT\s+\d+\s+FROM\s+(\S+)\s+(\S+)(?:\s+WHERE\s+(.+))?$/is', $subquery, $m)) {
            $table = $m[1];
            $alias = $m[2];
            $where = trim($m[3] ?? '');

            if ($where !== '') {
                $where = preg_replace_callback('/\b([\w.]+)\.(\w+)\b/', static function (array $mm) use ($alias, $outerRow): string {
                    if (strcasecmp($mm[1], $alias) === 0) {
                        return $mm[0];
                    }

                    return "'" . str_replace("'", "''", (string) ($outerRow[$mm[2]] ?? '')) . "'";
                }, $where);
            }

            $rows = $this->match($this->tables[$table] ?? [], $where === '' ? [] : $this->splitAnd($where));

            return $rows !== [];
        }

        return false;
    }

    private function splitOr(string $cond): array {
        $parts = [];
        $buf = '';
        $depth = 0;
        $inStr = false;
        $len = strlen($cond);
        for ($i = 0; $i < $len; $i++) {
            $c = $cond[$i];
            if ($c === "'") {
                $inStr = !$inStr;
            } elseif (!$inStr && $c === '(') {
                $depth++;
            } elseif (!$inStr && $c === ')') {
                $depth--;
            }
            if (!$inStr && $depth === 0 && substr($cond, $i, 2) === 'OR' && ($i === 0 || !preg_match('/\w/', $cond[$i - 1]))) {
                $parts[] = trim($buf);
                $buf = '';
                $i += 1;
                continue;
            }
            $buf .= $c;
        }
        if (trim($buf) !== '') {
            $parts[] = trim($buf);
        }

        return $parts;
    }

    private function colValue(array $row, string $colExpr) {
        if (isset($row[$colExpr])) {
            return $row[$colExpr];
        }
        $dot = strrpos($colExpr, '.');
        if ($dot !== false) {
            $col = substr($colExpr, $dot + 1);

            return $row[$col] ?? null;
        }

        return $row[$colExpr] ?? null;
    }

    private function parseLiteral(string $lit): string {
        $lit = trim($lit);
        if ($lit === '') {
            return '';
        }
        if ($lit[0] === "'") {
            $lit = substr($lit, 1, strlen($lit) - 2);
            $lit = str_replace("''", "'", $lit);

            return $lit;
        }
        if (preg_match('/^[-\d.]+$/', $lit)) {
            return $lit;
        }

        return $lit;
    }

    private function equalValues($a, $b): bool {
        return $this->compareValues($a, $b) === 0;
    }

    private function compareValues($a, $b): int {
        $a = is_numeric($a) && is_numeric($b) ? (float) $a : (string) $a;
        $b = is_numeric($a) && is_numeric($b) ? (float) $b : (string) $b;

        return $a <=> $b;
    }
}

function wp_upload_dir(): array {
    return $GLOBALS['webpo_test_uploads'];
}

function trailingslashit(string $path): string {
    return rtrim($path, '/\\') . '/';
}

function untrailingslashit(string $path): string {
    return rtrim($path, '/\\');
}

function wp_json_encode($data, int $options = 0, int $depth = 512): string {
    return json_encode($data, $options, $depth);
}

function wp_kses($string): string {
    return (string) $string;
}

function wp_generate_password(int $length = 12, bool $specialChars = true): string {
    return substr(str_shuffle('abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789-_'), 0, $length);
}

function current_time(string $type): string {
    return gmdate('Y-m-d H:i:s');
}

function get_option(string $key, $default = false) {
    return $GLOBALS['webpo_test_options'][$key] ?? $default;
}

function update_option(string $key, $value): bool {
    $GLOBALS['webpo_test_options'][$key] = $value;

    return true;
}

function add_option(string $key, $value): bool {
    if (isset($GLOBALS['webpo_test_options'][$key])) {
        return false;
    }
    $GLOBALS['webpo_test_options'][$key] = $value;

    return true;
}

function wp_parse_args($args, $defaults = []): array {
    if (is_object($args)) {
        $args = get_object_vars($args);
    }
    $args = (array) $args;

    return array_merge($defaults, $args);
}

function sanitize_text_field(string $str): string {
    return trim(wp_strip_all_tags($str));
}

function wp_strip_all_tags(string $str): string {
    return trim(preg_replace('/\s+/', ' ', strip_tags((string) $str)));
}

function get_post_meta(int $postId, string $key, bool $single = false) {
    global $wpdb;
    $val = null;
    foreach ($wpdb->rawRows($wpdb->postmeta) as $row) {
        if ((int) $row['post_id'] === $postId && $row['meta_key'] === $key) {
            $val = $row['meta_value'];
            break;
        }
    }

    return $single ? maybe_unserialize($val) : ($val === null ? [] : [maybe_unserialize($val)]);
}

function wp_get_attachment_metadata(int $attachmentId) {
    return get_post_meta($attachmentId, '_wp_attachment_metadata', true);
}

function maybe_unserialize($data) {
    if (is_serialized($data)) {
        $un = @unserialize($data);
        return $un === false && $data !== 'b:0;' ? $data : $un;
    }

    return $data;
}

function home_url(string $path = ''): string {
    return 'http://example.test' . ($path !== '' ? '/' . ltrim($path, '/') : '');
}

function site_url(string $path = ''): string {
    return home_url($path);
}

function content_url(string $path = ''): string {
    return 'http://example.test/wp-content' . ($path !== '' ? '/' . ltrim($path, '/') : '');
}

function is_serialized($data): bool {
    if (!is_string($data) || $data === '') {
        return false;
    }

    $len = strlen($data);
    if ($len < 2 || strpos($data, ':') === false) {
        return false;
    }

    $h = $data[0];
    if ($h === 's') {
        return $data[$len - 1] === ';' && strpos($data, '"') !== false;
    }
    if ($h === 'a' || $h === 'O' || $h === 'i' || $h === 'd' || $h === 'b') {
        return $data[$len - 1] === ';' || $data[$len - 1] === '}';
    }

    return false;
}

function clean_post_cache($id): void {}
function clean_term_cache($id): void {}
function clean_user_cache($id): void {}
function wp_cache_flush(): void {}
function wp_cache_delete($key): void {}
function wp_cache_set($key, $value): void {}

function wp_mkdir_p(string $dir): bool {
    return is_dir($dir) || @mkdir($dir, 0755, true);
}

function wp_delete_file(string $path): bool {
    return @unlink($path);
}

function wp_parse_url(string $url, int $component = -1) {
    return parse_url($url, $component);
}

function __(string $text, string $domain = 'webp-optimizer'): string {
    return $text;
}

function apply_filters(string $hook, $value) {
    return $value;
}

function sanitize_key(string $key): string {
    return preg_replace('/[^a-z0-9_\-]/', '', strtolower($key));
}

function esc_html(string $text): string {
    return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
}

function esc_url(string $url): string {
    return $url;
}

function is_wp_error($thing): bool {
    return false;
}

function wp_reset_query(): void {}
function wp_is_serving_rest_request(): bool {
    return false;
}

function plugin_dir_path(string $file): string {
    return dirname($file) . '/';
}

function plugin_dir_url(string $file): string {
    return 'http://example.test/wp-content/plugins/webp-optimizer/';
}

function register_activation_hook($file, $cb): void {}
function register_deactivation_hook($file, $cb): void {}

$GLOBALS['webpo_test_cron'] = [];

function wp_next_scheduled(string $hook) {
    foreach ($GLOBALS['webpo_test_cron'] as $event) {
        if ($event['hook'] === $hook) {
            return $event['ts'];
        }
    }

    return false;
}

function wp_schedule_event(int $ts, string $recurrence, string $hook): void {
    $GLOBALS['webpo_test_cron'][] = ['ts' => $ts, 'recurrence' => $recurrence, 'hook' => $hook];
}

function wp_unschedule_event(int $ts, string $hook): void {
    $GLOBALS['webpo_test_cron'] = array_values(array_filter(
        $GLOBALS['webpo_test_cron'],
        static fn (array $e): bool => !($e['hook'] === $hook && $e['ts'] === $ts)
    ));
}

class WP_Role {

    public string $name;
    public array $capabilities = [];

    public function __construct(string $name, array $capabilities = []) {
        $this->name = $name;
        $this->capabilities = $capabilities;
    }

    public function add_cap(string $cap, bool $grant = true): void {
        $this->capabilities[$cap] = $grant;
    }

    public function remove_cap(string $cap): void {
        unset($this->capabilities[$cap]);
    }

    public function has_cap(string $cap): bool {
        return !empty($this->capabilities[$cap]);
    }
}

$GLOBALS['webpo_test_roles'] = [
    'administrator' => new WP_Role('administrator', ['manage_options' => true]),
];

function get_role(string $role): ?WP_Role {
    return $GLOBALS['webpo_test_roles'][$role] ?? null;
}

function current_user_can(string $cap): bool {
    $admin = get_role('administrator');

    return $admin instanceof WP_Role && $admin->has_cap($cap);
}

function flush_rewrite_rules(): void {}

function delete_option(string $key): bool {
    unset($GLOBALS['webpo_test_options'][$key]);

    return true;
}

function add_filter(string $hook, $cb, int $priority = 10, int $acceptedArgs = 1): void {}
function add_action(string $hook, $cb, int $priority = 10, int $acceptedArgs = 1): void {}

function is_admin(): bool {
    return true;
}

function wp_die($msg = '', $title = '', $args = []): void {
    throw new RuntimeException('wp_die: ' . (string) $msg);
}

require_once WPEO_PLUGIN_DIR . 'includes/bootstrap.php';

class FakeDatabaseManager extends WebPOptimizer\Database\DatabaseManager {

    public function __construct(wpdb $wpdb) {
        $this->db = $wpdb;
    }
}

function webpo_test_uploads_setup(): array {
    $base = sys_get_temp_dir() . '/webpo-test-uploads';
    if (is_dir($base)) {
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($it as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
    }
    wp_mkdir_p($base);
    $GLOBALS['webpo_test_uploads']['basedir'] = $base;

    return $GLOBALS['webpo_test_uploads'];
}

function webpo_test_write_jpg(string $abs, int $width = 80, int $height = 60): void {
    $d = "\xFF\xD8";
    $d .= "\xFF\xE0\x00\x10JFIF\x00\x01\x01\x00\x00\x01\x00\x01\x00\x00";
    $d .= "\xFF\xDB\x00\x43\x00" . str_repeat("\x00", 64);
    $d .= "\xFF\xC0\x00\x0D\x08" . pack('n', $height) . pack('n', $width) . "\x01\x01\x11\x00";
    $d .= "\xFF\xD9";
    file_put_contents($abs, $d);
}

function webpo_test_write_webp(string $abs, int $width = 90, int $height = 70): void {
    $le3 = static fn (int $v): string => chr($v & 0xFF) . chr(($v >> 8) & 0xFF) . chr(($v >> 16) & 0xFF);
    $body = "\x00\x00\x00\x00" . $le3($width - 1) . $le3($height - 1);
    $chunk = 'VP8X' . pack('N', strlen($body)) . $body;
    file_put_contents($abs, 'RIFF' . pack('V', strlen($chunk) + 4) . 'WEBP' . $chunk);
}

function webpo_test_write_png(string $abs, int $width = 8, int $height = 8): void {
    if (!function_exists('imagecreatetruecolor')) {
        file_put_contents($abs, pack('H*', '89504e470d0a1a0a0000000d4948445200000001000000010804000000'));
        return;
    }
    $im = imagecreatetruecolor($width, $height);
    imagefill($im, 0, 0, imagecolorallocate($im, 255, 0, 0));
    imagepng($im, $abs);
    imagedestroy($im);
}

$GLOBALS['webpo_tests_run'] = function (string $name, callable $fn): void {
    $GLOBALS['webpo_tests_passed'] = ($GLOBALS['webpo_tests_passed'] ?? 0) + 1;
    try {
        $fn();
        echo "PASS  {$name}\n";
    } catch (Throwable $e) {
        $GLOBALS['webpo_tests_passed']--;
        $GLOBALS['webpo_tests_failed'] = true;
        echo "FAIL  {$name}: {$e->getMessage()} (en {$e->getFile()}:{$e->getLine()})\n";
    }
};

register_shutdown_function(static function (): void {
    if (!empty($GLOBALS['webpo_tests_failed'])) {
        exit(1);
    }
});

function webpo_assert(bool $cond, string $message): void {
    if (!$cond) {
        throw new RuntimeException($message);
    }
}

function webpo_assert_eq($expected, $actual, string $message): void {
    if ($expected !== $actual) {
        throw new RuntimeException($message . ' — esperado: ' . var_export($expected, true) . ', obtenido: ' . var_export($actual, true));
    }
}

function webpo_test_db(): wpdb {
    global $wpdb;
    $wpdb = new wpdb();

    $fake = new FakeDatabaseManager($wpdb);
    WebPOptimizer\Database\DatabaseManager::setInstance($fake);

    return $wpdb;
}

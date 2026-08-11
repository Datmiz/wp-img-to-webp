<?php

namespace WebPOptimizer\Database;

use wpdb;

class DatabaseManager {

    private static ?DatabaseManager $instance = null;

    protected wpdb $db;

    protected function __construct() {
        global $wpdb;
        $this->db = $wpdb;
    }

    public static function instance(): DatabaseManager {
        if (self::$instance === null) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    /**
     * Permite inyectar una implementación alternativa (tests).
     *
     * @internal
     */
    public static function setInstance(self $db): void {
        self::$instance = $db;
    }

    public static function resetInstance(): void {
        self::$instance = null;
    }

    public function table(string $name): string {
        return $this->db->prefix . WPEO_TABLE_PREFIX . $name;
    }

    public function db(): wpdb {
        return $this->db;
    }

    public function getVar(string $query, ...$args) {
        if ($args) {
            return $this->db->get_var($this->db->prepare($query, ...$args));
        }

        return $this->db->get_var($query);
    }

    public function getRow(string $query, ...$args) {
        if ($args) {
            return $this->db->get_row($this->db->prepare($query, ...$args));
        }

        return $this->db->get_row($query);
    }

    public function getResults(string $query, ...$args): array {
        if ($args) {
            return (array) $this->db->get_results($this->db->prepare($query, ...$args));
        }

        return (array) $this->db->get_results($query);
    }

    public function insert(string $table, array $data): int {
        $this->db->insert($table, $data);

        return (int) $this->db->insert_id;
    }

    public function update(string $table, array $data, array $where): bool {
        return false !== $this->db->update($table, $data, $where);
    }

    public function delete(string $table, array $where): bool {
        return false !== $this->db->delete($table, $where);
    }

    public function query(string $query, ...$args): int {
        if ($args) {
            return (int) $this->db->query($this->db->prepare($query, ...$args));
        }

        return (int) $this->db->query($query);
    }

    public function count(string $table, string $where = '1=1', ...$args): int {
        return (int) $this->getVar("SELECT COUNT(*) FROM {$table} WHERE {$where}", ...$args);
    }

    public function now(): string {
        return current_time('mysql');
    }
}

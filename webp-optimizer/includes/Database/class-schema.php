<?php

namespace WebPOptimizer\Database;

final class Schema {

    public const DB_VERSION_KEY = 'webpo_db_version';
    public const DB_VERSION = '1.0.0';

    private static ?Schema $instance = null;

    public static function instance(): Schema {
        if (self::$instance === null) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    public function create(): void {
        global $wpdb;

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $db = DatabaseManager::instance();
        $charset = $wpdb->get_charset_collate();
        $prefix = $db->table('');

        $files = "CREATE TABLE {$prefix}files (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            op_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            attachment_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            rel_path VARCHAR(767) NOT NULL,
            url TEXT NOT NULL,
            ext VARCHAR(16) NOT NULL DEFAULT '',
            mime VARCHAR(64) NOT NULL DEFAULT '',
            file_size BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            width INT UNSIGNED NOT NULL DEFAULT 0,
            height INT UNSIGNED NOT NULL DEFAULT 0,
            is_original TINYINT(1) NOT NULL DEFAULT 0,
            is_orphan TINYINT(1) NOT NULL DEFAULT 0,
            is_animated TINYINT(1) NOT NULL DEFAULT 0,
            has_alpha TINYINT(1) NOT NULL DEFAULT 0,
            quality INT UNSIGNED NOT NULL DEFAULT 0,
            method VARCHAR(32) NOT NULL DEFAULT '',
            status VARCHAR(32) NOT NULL DEFAULT 'pending',
            note VARCHAR(255) NOT NULL DEFAULT '',
            webp_rel_path VARCHAR(767) NOT NULL DEFAULT '',
            webp_url TEXT NULL,
            webp_size BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            estimated_size BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            error TEXT NULL,
            scheduled_delete_at DATETIME NULL,
            deleted_at DATETIME NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY  (id),
            KEY op_id (op_id),
            KEY attachment_id (attachment_id),
            KEY status (status),
            KEY rel_path (rel_path(191)),
            KEY scheduled_delete_at (scheduled_delete_at)
        ) {$charset};";

        $references = "CREATE TABLE {$prefix}refs (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            file_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            object_type VARCHAR(32) NOT NULL DEFAULT '',
            object_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            col_or_key VARCHAR(255) NOT NULL DEFAULT '',
            ref_type VARCHAR(32) NOT NULL DEFAULT 'html',
            original TEXT NOT NULL,
            new_value TEXT NOT NULL,
            status VARCHAR(32) NOT NULL DEFAULT 'found',
            error TEXT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY  (id),
            KEY file_id (file_id),
            KEY status (status),
            KEY object_id (object_id)
        ) {$charset};";

        $ops = "CREATE TABLE {$prefix}ops (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            type VARCHAR(32) NOT NULL DEFAULT 'scan',
            mode VARCHAR(16) NOT NULL DEFAULT 'real',
            scope VARCHAR(16) NOT NULL DEFAULT 'all',
            scope_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            total INT UNSIGNED NOT NULL DEFAULT 0,
            done INT UNSIGNED NOT NULL DEFAULT 0,
            status VARCHAR(32) NOT NULL DEFAULT 'running',
            settings_snapshot TEXT NULL,
            error TEXT NULL,
            op_cursor TEXT NULL,
            created_at DATETIME NOT NULL,
            finished_at DATETIME NULL,
            PRIMARY KEY  (id),
            KEY status (status)
        ) {$charset};";

        $logs = "CREATE TABLE {$prefix}logs (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            ts DATETIME NOT NULL,
            level VARCHAR(16) NOT NULL DEFAULT 'info',
            message TEXT NOT NULL,
            attachment_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            file_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            context TEXT NULL,
            PRIMARY KEY  (id),
            KEY level (level),
            KEY attachment_id (attachment_id)
        ) {$charset};";

        $locks = "CREATE TABLE {$prefix}locks (
            lock_key VARCHAR(191) NOT NULL,
            token VARCHAR(64) NOT NULL,
            expires_at DATETIME NOT NULL,
            context TEXT NULL,
            PRIMARY KEY  (lock_key)
        ) {$charset};";

        dbDelta($files);
        dbDelta($references);
        dbDelta($ops);
        dbDelta($logs);
        dbDelta($locks);

        update_option(self::DB_VERSION_KEY, self::DB_VERSION);
    }

    public function drop(): void {
        $db = DatabaseManager::instance();
        $prefix = $db->table('');

        $db->query("DROP TABLE IF EXISTS {$prefix}files");
        $db->query("DROP TABLE IF EXISTS {$prefix}refs");
        $db->query("DROP TABLE IF EXISTS {$prefix}ops");
        $db->query("DROP TABLE IF EXISTS {$prefix}logs");
        $db->query("DROP TABLE IF EXISTS {$prefix}locks");

        delete_option(self::DB_VERSION_KEY);
    }
}

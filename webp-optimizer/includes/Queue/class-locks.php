<?php

namespace WebPOptimizer\Queue;

use WebPOptimizer\Database\DatabaseManager;

final class Locks {

    private const DEFAULT_TTL = 600;

    public function acquire(string $key, int $ttl = self::DEFAULT_TTL): ?string {
        $db = DatabaseManager::instance();
        $table = $db->table('locks');

        $this->clearExpired();

        $existing = $db->getRow(
            "SELECT * FROM {$table} WHERE lock_key = %s",
            $key
        );

        if ($existing && strtotime((string) $existing->expires_at) > time()) {
            return null;
        }

        $token = wp_generate_password(32, false);
        $expires = $this->expires($ttl);

        if ($existing) {
            $db->update(
                $table,
                ['token' => $token, 'expires_at' => $expires],
                ['lock_key' => $key]
            );
        } else {
            $db->insert(
                $table,
                ['lock_key' => $key, 'token' => $token, 'expires_at' => $expires, 'context' => '']
            );
        }

        return $token;
    }

    public function release(string $key, ?string $token = null): void {
        $db = DatabaseManager::instance();
        $table = $db->table('locks');

        if ($token === null) {
            $db->delete($table, ['lock_key' => $key]);

            return;
        }

        $db->delete($table, ['lock_key' => $key, 'token' => $token]);
    }

    public function isLocked(string $key): bool {
        $db = DatabaseManager::instance();
        $table = $db->table('locks');

        $row = $db->getRow(
            "SELECT expires_at FROM {$table} WHERE lock_key = %s",
            $key
        );

        return $row !== null && strtotime((string) $row->expires_at) > time();
    }

    public function extend(string $key, string $token, int $ttl = self::DEFAULT_TTL): bool {
        $db = DatabaseManager::instance();
        $table = $db->table('locks');

        return $db->update(
            $table,
            ['expires_at' => $this->expires($ttl)],
            ['lock_key' => $key, 'token' => $token]
        );
    }

    public function clearExpired(): void {
        $db = DatabaseManager::instance();
        $table = $db->table('locks');

        $db->query("DELETE FROM {$table} WHERE expires_at < %s", $db->now());
    }

    public function clearAll(): void {
        $db = DatabaseManager::instance();
        $db->query("TRUNCATE TABLE {$db->table('locks')}");
    }

    private function expires(int $ttl): string {
        return gmdate('Y-m-d H:i:s', time() + $ttl);
    }
}

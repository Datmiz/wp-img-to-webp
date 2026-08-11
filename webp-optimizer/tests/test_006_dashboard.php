<?php

require_once __DIR__ . '/harness.php';

use WebPOptimizer\Queue\JobManager;

$uploads = webpo_test_uploads_setup();
$wpdb = webpo_test_db();

$db = WebPOptimizer\Database\DatabaseManager::instance();
$table = $db->table('files');
$refsTable = $db->table('refs');
$now = $db->now();

$rows = [
    ['op_id' => 0, 'attachment_id' => 1, 'rel_path' => '2026/05/a.jpg', 'url' => 'http://example.test/wp-content/uploads/2026/05/a.jpg', 'ext' => 'jpg', 'mime' => 'image/jpeg', 'file_size' => 10000, 'width' => 100, 'height' => 100, 'is_original' => 1, 'is_orphan' => 0, 'is_animated' => 0, 'has_alpha' => 0, 'status' => 'replaced', 'note' => '', 'webp_rel_path' => '2026/05/a.webp', 'webp_url' => 'http://example.test/wp-content/uploads/2026/05/a.webp', 'webp_size' => 3000, 'quality' => 80, 'method' => 'gd', 'created_at' => $now, 'updated_at' => $now],
    ['op_id' => 0, 'attachment_id' => 2, 'rel_path' => '2026/05/b.jpg', 'url' => 'http://example.test/wp-content/uploads/2026/05/b.jpg', 'ext' => 'jpg', 'mime' => 'image/jpeg', 'file_size' => 5000, 'width' => 50, 'height' => 50, 'is_original' => 1, 'is_orphan' => 0, 'is_animated' => 0, 'has_alpha' => 0, 'status' => 'pending', 'note' => '', 'webp_rel_path' => '', 'webp_url' => '', 'webp_size' => 0, 'quality' => 80, 'method' => '', 'created_at' => $now, 'updated_at' => $now],
    ['op_id' => 0, 'attachment_id' => 3, 'rel_path' => '2026/05/c.jpg', 'url' => 'http://example.test/wp-content/uploads/2026/05/c.jpg', 'ext' => 'jpg', 'mime' => 'image/jpeg', 'file_size' => 4000, 'width' => 40, 'height' => 40, 'is_original' => 1, 'is_orphan' => 1, 'is_animated' => 0, 'has_alpha' => 0, 'status' => 'failed', 'note' => '', 'webp_rel_path' => '', 'webp_url' => '', 'webp_size' => 0, 'quality' => 80, 'method' => '', 'created_at' => $now, 'updated_at' => $now],
];

foreach ($rows as $row) {
    $db->insert($table, $row);
}

$db->insert($refsTable, [
    'file_id' => 1,
    'object_id' => 10,
    'object_type' => 'post',
    'col_or_key' => 'post_content',
    'ref_type' => 'url',
    'original' => 'http://example.test/wp-content/uploads/2026/05/a.jpg',
    'new_value' => 'http://example.test/wp-content/uploads/2026/05/a.webp',
    'status' => 'replaced',
    'created_at' => $now,
]);

$GLOBALS['webpo_tests_run']('Dashboard: métricas agregadas', function (): void {
    $jm = new JobManager();
    $stats = $jm->dashboardStats();

    webpo_assert_eq(3, $stats['analyzed'], '3 archivos analizados');
    webpo_assert_eq(1, $stats['converted'], '1 convertido (replaced)');
    webpo_assert_eq(1, $stats['pending'], '1 pendiente');
    webpo_assert_eq(1, $stats['errors'], '1 error');
    webpo_assert_eq(1, $stats['orphans'], '1 huérfano');
    webpo_assert_eq(19000, $stats['original_size'], 'Suma de originales');
    webpo_assert_eq(3000, $stats['webp_size'], 'Suma de webp');
    webpo_assert_eq(1, $stats['references'], '1 referencia');
    webpo_assert_eq(1, $stats['references_replaced'], '1 referencia reemplazada');
    webpo_assert_eq(3, $stats['non_webp'], '3 en el lote sin webp (pending+failed+replaced)');
    webpo_assert_eq(1, $stats['webp'], '1 con webp');
});

$GLOBALS['webpo_tests_run']('Dashboard: listado filtrado', function (): void {
    $jm = new JobManager();
    $files = $jm->filesQuery(['status' => 'pending'], 10, 0);
    webpo_assert_eq(1, count($files), 'Solo 1 pendiente');
    webpo_assert_eq('2026/05/b.jpg', $files[0]->rel_path, 'Es el archivo b');
});

echo "\nTests ejecutados: " . ($GLOBALS['webpo_tests_passed'] ?? 0) . " aprobados\n";

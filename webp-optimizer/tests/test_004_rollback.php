<?php

require_once __DIR__ . '/harness.php';

use WebPOptimizer\Rollback\RollbackManager;

$uploads = webpo_test_uploads_setup();
$wpdb = webpo_test_db();

$db = WebPOptimizer\Database\DatabaseManager::instance();

wp_mkdir_p($uploads['basedir'] . '/2026/04');
webpo_test_write_jpg($uploads['basedir'] . '/2026/04/roll.jpg', 70, 50);

function webpo_seed_rollback_file(string $status): int {
    global $db, $uploads;
    $rel = '2026/04/roll-' . $status . '.jpg';
    $fileId = $db->insert($db->table('files'), [
        'op_id' => 0,
        'attachment_id' => 70,
        'rel_path' => $rel,
        'url' => 'http://example.test/wp-content/uploads/' . $rel,
        'ext' => 'jpg',
        'mime' => 'image/jpeg',
        'file_size' => 1000,
        'width' => 70,
        'height' => 50,
        'is_original' => 1,
        'is_orphan' => 0,
        'is_animated' => 0,
        'has_alpha' => 0,
        'status' => $status,
        'note' => '',
        'webp_rel_path' => '2026/04/roll-' . $status . '.webp',
        'webp_url' => 'http://example.test/wp-content/uploads/2026/04/roll-' . $status . '.webp',
        'webp_size' => 400,
        'quality' => 80,
        'method' => 'test',
        'created_at' => $db->now(),
        'updated_at' => $db->now(),
    ]);

    return $fileId;
}

$GLOBALS['webpo_tests_run']('Rollback: archivo inexistente', function (): void {
    $manager = new RollbackManager();
    $result = $manager->rollbackFile(99999);
    webpo_assert_eq(false, $result['success'], 'Falla');
    webpo_assert_eq('file_not_found', $result['error'], 'Error file_not_found');
});

$GLOBALS['webpo_tests_run']('Rollback: estado no reversible', function (): void {
    $fileId = webpo_seed_rollback_file('pending');
    $manager = new RollbackManager();
    $result = $manager->rollbackFile($fileId);
    webpo_assert_eq(false, $result['success'], 'Falla');
    webpo_assert_eq('status_not_reversible', $result['error'], 'Error status_not_reversible');
});

$GLOBALS['webpo_tests_run']('Rollback: original ausente en disco', function (): void {
    $fileId = webpo_seed_rollback_file('converted');
    $manager = new RollbackManager();
    $result = $manager->rollbackFile($fileId);
    webpo_assert_eq(false, $result['success'], 'Falla');
    webpo_assert_eq('original_missing', $result['error'], 'Error original_missing');
});

$GLOBALS['webpo_tests_run']('Rollback: reversible y no reversible', function (): void {
    $converted = webpo_seed_rollback_file('converted');
    $fileRow = (new RollbackManager())->rollbackFile($converted);
    webpo_assert_eq(false, $fileRow['success'], 'converted sin archivo no es reversible');

    $pending = webpo_seed_rollback_file('pending');
    $manager = new RollbackManager();
    webpo_assert_eq(false, $manager->isReversible($pending), 'pending no reversible');
});

echo "\nTests ejecutados: " . ($GLOBALS['webpo_tests_passed'] ?? 0) . " aprobados\n";

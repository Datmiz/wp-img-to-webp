<?php

require_once __DIR__ . '/harness.php';

use WebPOptimizer\Deletion\OriginalDeletionManager;
use WebPOptimizer\Queue\JobManager;
use WebPOptimizer\Settings\SettingsManager;

$uploads = webpo_test_uploads_setup();
$wpdb = webpo_test_db();

function webpo_seed_deletion_state(): array {
    global $uploads;
    $db = \WebPOptimizer\Database\DatabaseManager::instance();

    wp_mkdir_p($uploads['basedir'] . '/2026/03');

    $original = '2026/03/foto.jpg';
    $webp = '2026/03/foto.webp';
    webpo_test_write_jpg($uploads['basedir'] . '/' . $original, 90, 70);
    webpo_test_write_webp($uploads['basedir'] . '/' . $webp, 90, 70);

    $fileId = $db->insert($db->table('files'), [
        'op_id' => 0,
        'attachment_id' => 55,
        'rel_path' => $original,
        'url' => 'http://example.test/wp-content/uploads/' . $original,
        'ext' => 'jpg',
        'mime' => 'image/jpeg',
        'file_size' => 2000,
        'width' => 90,
        'height' => 70,
        'is_original' => 1,
        'is_orphan' => 0,
        'is_animated' => 0,
        'has_alpha' => 0,
        'status' => 'replaced',
        'note' => '',
        'webp_rel_path' => $webp,
        'webp_url' => 'http://example.test/wp-content/uploads/' . $webp,
        'webp_size' => 900,
        'quality' => 80,
        'method' => 'test',
        'created_at' => $db->now(),
        'updated_at' => $db->now(),
    ]);

    return ['fileId' => $fileId, 'original' => $uploads['basedir'] . '/' . $original, 'webp' => $uploads['basedir'] . '/' . $webp];
}

$GLOBALS['webpo_tests_run']('Eliminación: programar con keep_originals y 0 días', function () use ($wpdb): void {
    $defaults = (new SettingsManager())->defaults();
    $defaults['keep_originals'] = false;
    $defaults['delete_after_days'] = 0;
    update_option('webpo_settings', $defaults);

    $state = webpo_seed_deletion_state();
    $manager = new OriginalDeletionManager();

    $ok = $manager->scheduleFile($state['fileId'], 0);
    webpo_assert_eq(true, $ok, 'Programa la eliminación');

    $row = $manager->getFile($state['fileId']);
    webpo_assert_eq('scheduled', $row->status, 'Status scheduled');
    webpo_assert_eq(null, $row->scheduled_delete_at, 'Eliminación inmediata (sin fecha)');
});

$GLOBALS['webpo_tests_run']('Eliminación: programar con keep_originals bloquea', function () use ($wpdb): void {
    $state = webpo_seed_deletion_state();
    update_option('webpo_settings', (new SettingsManager())->defaults());

    $manager = new OriginalDeletionManager();
    webpo_assert_eq(false, $manager->canSchedule($state['fileId']), 'canSchedule false sin eliminar originales');
    webpo_assert_eq(false, $manager->scheduleFile($state['fileId'], 0), 'No programa si keep_originals');
});

$GLOBALS['webpo_tests_run']('Eliminación: manualDelete requiere webp válido', function () use ($wpdb): void {
    $state = webpo_seed_deletion_state();
    $db = \WebPOptimizer\Database\DatabaseManager::instance();
    $db->update($db->table('files'), ['webp_rel_path' => ''], ['id' => $state['fileId']]);

    $manager = new OriginalDeletionManager();
    $result = $manager->manualDelete($state['fileId']);
    webpo_assert_eq(false, $result['success'], 'Falla sin webp');
    webpo_assert_eq('no_webp', $result['error'], 'Error no_webp');
});

$GLOBALS['webpo_tests_run']('Eliminación: manualDelete borra el original', function () use ($uploads, $wpdb): void {
    $state = webpo_seed_deletion_state();

    $manager = new OriginalDeletionManager();
    $result = $manager->manualDelete($state['fileId']);
    webpo_assert_eq(true, $result['success'], 'Borra el original');
    webpo_assert_eq(1, $result['deleted'], '1 archivo borrado');
    webpo_assert_eq(false, file_exists($state['original']), 'El original ya no existe');

    $row = $manager->getFile($state['fileId']);
    webpo_assert_eq('deleted', $row->status, 'Status deleted');
});

echo "\nTests ejecutados: " . ($GLOBALS['webpo_tests_passed'] ?? 0) . " aprobados\n";

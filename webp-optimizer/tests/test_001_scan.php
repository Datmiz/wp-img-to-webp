<?php

require_once __DIR__ . '/harness.php';

use WebPOptimizer\Queue\JobManager;
use WebPOptimizer\Queue\QueueProcessor;

$uploads = webpo_test_uploads_setup();
$wpdb = webpo_test_db();

$imageA = '2026/01/photo.jpg';
$imageB = '2026/01/logo.png';

$wpdb->seed($wpdb->posts, [
    ['ID' => 1, 'post_type' => 'attachment', 'post_mime_type' => 'image/jpeg', 'post_content' => '', 'post_title' => 'Foto'],
    ['ID' => 2, 'post_type' => 'attachment', 'post_mime_type' => 'image/png', 'post_content' => '', 'post_title' => 'Logo'],
    ['ID' => 3, 'post_type' => 'post', 'post_mime_type' => '', 'post_content' => '<img src="http://example.test/wp-content/uploads/2026/01/photo.jpg" />', 'post_title' => 'Post'],
]);

$wpdb->seed($wpdb->postmeta, [
    ['post_id' => 1, 'meta_key' => '_wp_attached_file', 'meta_value' => $imageA],
    ['post_id' => 2, 'meta_key' => '_wp_attached_file', 'meta_value' => $imageB],
]);

$metadataA = serialize([
    'width' => 800,
    'height' => 600,
    'file' => $imageA,
    'sizes' => ['medium' => ['file' => 'photo-300x225.jpg', 'width' => 300, 'height' => 225]],
]);
$wpdb->seed($wpdb->postmeta, [
    ['post_id' => 1, 'meta_key' => '_wp_attachment_metadata', 'meta_value' => $metadataA],
]);

wp_mkdir_p($uploads['basedir'] . '/2026/01');
webpo_test_write_jpg($uploads['basedir'] . '/2026/01/photo.jpg', 80, 60);
webpo_test_write_jpg($uploads['basedir'] . '/2026/01/photo-300x225.jpg', 30, 22);
webpo_test_write_png($uploads['basedir'] . '/2026/01/logo.png', 64, 64);

$GLOBALS['webpo_tests_run']('Escaneo: registra adjuntos y tamaños', function () use ($wpdb): void {
    $scanner = new \WebPOptimizer\Scanner\ImageScanner();
    $n = $scanner->scanAttachment(1);
    webpo_assert_eq(2, $n, 'Debe registrar original + tamaño');
    $n = $scanner->scanAttachment(2);
    webpo_assert_eq(1, $n, 'Debe registrar el logo');

    $rows = $wpdb->rawRows($wpdb->prefix . 'webpo_' . 'files');
    webpo_assert_eq(3, count($rows), 'Debe haber 3 archivos registrados');

    $photo = null;
    foreach ($rows as $r) {
        if ($r['rel_path'] === '2026/01/photo.jpg') {
            $photo = $r;
        }
    }
    webpo_assert($photo !== null, 'photo.jpg registrado');
    webpo_assert_eq(1, (int) $photo['is_original'], 'photo.jpg es original');
    webpo_assert_eq('pending', $photo['status'], 'photo.jpg pendiente de convertir');
    webpo_assert_eq('image/jpeg', $photo['mime'], 'mime correcto');
    webpo_assert($photo['width'] > 0, 'ancho detectado');
});

$GLOBALS['webpo_tests_run']('Escaneo: op completa en varias ticks', function () use ($uploads, $wpdb): void {
    $defaults = (new \WebPOptimizer\Settings\SettingsManager())->defaults();
    $defaults['min_size_kb'] = 0;
    update_option('webpo_settings', $defaults);

    $jm = new JobManager();
    $opId = $jm->createOp(JobManager::TYPE_SCAN, 'real', 'all');
    $jm->updateOp($opId, ['op_cursor' => wp_json_encode(['phase' => 'attach', 'done' => 0, 'total' => 0])]);

    $processor = new QueueProcessor();
    $guard = 0;
    while ($jm->getActiveOp() !== null && $guard++ < 30) {
        $processor->run();
    }

    $op = $jm->getOp($opId);
    webpo_assert_eq('completed', $op->status, 'Op de escaneo finalizada');
    webpo_assert($op->total > 0, 'Total procesado > 0');

    $rows = $wpdb->rawRows($wpdb->prefix . 'webpo_' . 'files');
    $pending = 0;
    foreach ($rows as $r) {
        if ($r['status'] === 'pending') {
            $pending++;
        }
    }
    webpo_assert_eq(3, $pending, 'Todas las imágenes quedan pendientes de convertir');
});

echo "\nTests ejecutados: " . ($GLOBALS['webpo_tests_passed'] ?? 0) . " aprobados\n";
if (($GLOBALS['webpo_tests_failed'] ?? 0) > 0) {
    exit(1);
}

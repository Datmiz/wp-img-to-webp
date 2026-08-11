<?php

require_once __DIR__ . '/harness.php';

use WebPOptimizer\Queue\JobManager;
use WebPOptimizer\Queue\QueueProcessor;

$uploads = webpo_test_uploads_setup();
$wpdb = webpo_test_db();

$wpdb->seed($wpdb->posts, [
    ['ID' => 10, 'post_type' => 'attachment', 'post_mime_type' => 'image/jpeg', 'post_content' => '', 'post_title' => 'A'],
]);

$wpdb->seed($wpdb->postmeta, [
    ['post_id' => 10, 'meta_key' => '_wp_attached_file', 'meta_value' => '2026/02/a.jpg'],
]);

wp_mkdir_p($uploads['basedir'] . '/2026/02');
webpo_test_write_jpg($uploads['basedir'] . '/2026/02/a.jpg', 100, 80);

$scanner = new \WebPOptimizer\Scanner\ImageScanner();
$scanner->scanAttachment(10);

$GLOBALS['webpo_tests_run']('Conversión: sin driver webp termina con error', function () use ($wpdb): void {
    $converter = new \WebPOptimizer\Converter\ImageConverter();
    webpo_assert_eq(false, $converter->isAvailable(), 'El entorno de tests no debe tener driver webp');

    $jm = new JobManager();
    $opId = $jm->enqueueConvert([], true, 'real');

    $processor = new QueueProcessor();
    $processor->run();

    $op = $jm->getOp($opId);
    webpo_assert_eq('failed', $op->status, 'Op falla por falta de driver');
    webpo_assert_eq('no_conversion_driver', $op->error, 'Error es no_conversion_driver');

    $files = $wpdb->rawRows($wpdb->prefix . 'webpo_' . 'files');
    webpo_assert_eq(1, count($files), 'Hay 1 archivo registrado');
    webpo_assert_eq('pending', $files[0]['status'], 'El archivo sigue pendiente');
});

$GLOBALS['webpo_tests_run']('Conversión: enqueue sin selección falla limpio', function (): void {
    $jm = new JobManager();
    $opId = $jm->enqueueConvert([], false, 'real');
    $op = $jm->getOp($opId);
    webpo_assert_eq('failed', $op->status, 'Sin selección la op falla');
    webpo_assert_eq('no_selection', $op->error, 'Error no_selection');
});

echo "\nTests ejecutados: " . ($GLOBALS['webpo_tests_passed'] ?? 0) . " aprobados\n";

<?php

require_once __DIR__ . '/harness.php';

use WebPOptimizer\Database\DatabaseManager;
use WebPOptimizer\Runtime\RuntimeRewriter;

webpo_test_db();

$db = DatabaseManager::instance();
$table = $db->table('files');
$db->insert($table, [
    'rel_path' => '2026/05/a.jpg',
    'url' => 'http://example.test/wp-content/uploads/2026/05/a.jpg',
    'ext' => 'jpg',
    'webp_rel_path' => '2026/05/a.webp',
    'webp_url' => 'http://example.test/wp-content/uploads/2026/05/a.webp',
    'status' => 'replaced',
]);

$rewriter = new RuntimeRewriter();
$uploads = 'http://example.test/wp-content/uploads/2026/05/a.jpg';
$other = 'https://cdn.example.com/logo.png';

$GLOBALS['webpo_tests_run']('Runtime: wp_get_attachment_image_src con false no revienta', function () use ($rewriter): void {
    $out = $rewriter->rewriteImageSrc(false, 123);
    webpo_assert(false === $out, 'false pasa de largo sin TypeError');
});

$GLOBALS['webpo_tests_run']('Runtime: reescribe src de imagen de uploads', function () use ($rewriter, $uploads): void {
    $src = [$uploads, 300, 200, false];
    $out = $rewriter->rewriteImageSrc($src, 1);
    webpo_assert_eq('http://example.test/wp-content/uploads/2026/05/a.webp', $out[0], 'Src reescrito a webp');
    webpo_assert_eq(300, $out[1], 'El resto del array se conserva');
});

$GLOBALS['webpo_tests_run']('Runtime: wp_get_attachment_url con false no revienta', function () use ($rewriter): void {
    webpo_assert(false === $rewriter->rewriteUrl(false), 'false pasa de largo');
});

$GLOBALS['webpo_tests_run']('Runtime: reescribe URL de uploads y deja las demás', function () use ($rewriter, $uploads, $other): void {
    webpo_assert_eq('http://example.test/wp-content/uploads/2026/05/a.webp', $rewriter->rewriteUrl($uploads), 'URL reescrita');
    webpo_assert_eq($other, $rewriter->rewriteUrl($other), 'URL externa intacta');
    webpo_assert_eq('', $rewriter->rewriteUrl(''), 'URL vacía intacta');
});

echo "\nTests ejecutados: " . ($GLOBALS['webpo_tests_passed'] ?? 0) . " aprobados\n";

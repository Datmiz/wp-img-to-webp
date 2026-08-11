<?php

require_once __DIR__ . '/harness.php';

use WebPOptimizer\Scanner\Walkers\JsonWalker;
use WebPOptimizer\Scanner\Walkers\SerializedWalker;

function webpo_replacer(array $refs): callable {
    return static function (string $leaf) use ($refs): array {
        $changed = false;
        foreach ($refs as $from => $to) {
            if (str_contains($leaf, $from)) {
                $leaf = str_replace($from, $to, $leaf);
                $changed = true;
            }
        }

        return ['changed' => $changed, 'value' => $leaf, 'refs' => []];
    };
}

$GLOBALS['webpo_tests_run']('Walker JSON: reemplaza en valores y claves', function (): void {
    $json = json_encode([
        'imagen' => 'http://site.test/old/foto.jpg',
        'nested' => ['srcset' => 'http://site.test/old/foto.jpg 800w'],
        'ok' => true,
    ]);

    $walker = new JsonWalker();
    $result = $walker->process($json, webpo_replacer(['http://site.test/old/' => 'http://site.test/new/']));

    webpo_assert_eq(true, $result['changed'], 'Cambió');
    $decoded = json_decode($result['value'], true);
    webpo_assert_eq('http://site.test/new/foto.jpg', $decoded['imagen'], 'Valor reemplazado');
    webpo_assert_eq('http://site.test/new/foto.jpg 800w', $decoded['nested']['srcset'], 'Nested reemplazado');
    webpo_assert_eq('imagen', array_key_first($decoded), 'Clave "imagen" reemplazada a "imagen"');

    $unchanged = $walker->process($json, webpo_replacer(['http://other.test/x/' => 'http://other.test/y/']));
    webpo_assert_eq(false, $unchanged['changed'], 'Sin coincidencias no cambia');
    webpo_assert_eq($json, $unchanged['value'], 'Devuelve el mismo JSON');
});

$GLOBALS['webpo_tests_run']('Walker JSON: inválido devuelve error', function (): void {
    $walker = new JsonWalker();
    $result = $walker->process('{esto no es json', webpo_replacer([]));
    webpo_assert_eq('json_decode_failed', $result['error'] ?? '', 'Error json_decode_failed');
});

$GLOBALS['webpo_tests_run']('Walker Serialized: reemplaza dentro de arrays serializados', function (): void {
    $data = [
        'image' => 'http://site.test/old/img.png',
        'list' => ['a' => 'http://site.test/old/img.png'],
        'num' => 42,
    ];
    $ser = serialize($data);

    $walker = new SerializedWalker();
    $result = $walker->process($ser, webpo_replacer(['http://site.test/old/' => 'http://site.test/new/']));

    webpo_assert_eq(true, $result['changed'], 'Cambió');
    $decoded = unserialize($result['value']);
    webpo_assert_eq('http://site.test/new/img.png', $decoded['image'], 'Valor reemplazado');
    webpo_assert_eq('http://site.test/new/img.png', $decoded['list']['a'], 'Nested reemplazado');
    webpo_assert_eq(42, $decoded['num'], 'Tipos intactos');

    $unchanged = $walker->process('no serializado', webpo_replacer([]));
    webpo_assert_eq(false, $unchanged['changed'], 'String plano no cambia');
});

$GLOBALS['webpo_tests_run']('Walker Serialized: no corrompe al no tocar', function (): void {
    $data = ['title' => 'Hola', 'n' => 7];
    $ser = serialize($data);
    $walker = new SerializedWalker();
    $result = $walker->process($ser, webpo_replacer(['http://nomatch/' => 'http://x/']));
    webpo_assert_eq(false, $result['changed'], 'Sin coincidencias no cambia');
    webpo_assert_eq($ser, $result['value'], 'Serialización intacta');
});

echo "\nTests ejecutados: " . ($GLOBALS['webpo_tests_passed'] ?? 0) . " aprobados\n";

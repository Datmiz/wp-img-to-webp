<?php

require_once __DIR__ . '/harness.php';

use WebPOptimizer\Core\Activation;
use WebPOptimizer\Core\Deactivation;

webpo_test_db();
$GLOBALS['webpo_test_cron'] = [];

$GLOBALS['webpo_tests_run']('Activación: crea tablas, ajustes, cron y capacidades', function (): void {
    Activation::activate();

    $wpdb = $GLOBALS['wpdb'];
    foreach (['files', 'refs', 'ops', 'logs', 'locks'] as $table) {
        webpo_assert($wpdb->hasTable('wp_webpo_' . $table), "Tabla webpo_{$table} creada");
    }

    webpo_assert_eq('1.0.0', get_option('webpo_db_version'), 'Versión de BD registrada');
    webpo_assert(is_array(get_option('webpo_settings')), 'Ajustes por defecto instalados');

    webpo_assert(false !== wp_next_scheduled('webpo_cron_tick'), 'Cron tick programado');
    webpo_assert(false !== wp_next_scheduled('webpo_cron_delete'), 'Cron de borrado programado');

    webpo_assert(get_role('administrator')->has_cap('webpo_manage'), 'Capacidad webpo_manage otorgada');
});

$GLOBALS['webpo_tests_run']('Desactivación: libera el cron y quita la capacidad', function (): void {
    Deactivation::deactivate();

    webpo_assert(false === wp_next_scheduled('webpo_cron_tick'), 'Cron tick eliminado');
    webpo_assert(false === wp_next_scheduled('webpo_cron_delete'), 'Cron de borrado eliminado');
    webpo_assert(!get_role('administrator')->has_cap('webpo_manage'), 'Capacidad webpo_manage eliminada');
});

echo "\nTests ejecutados: " . ($GLOBALS['webpo_tests_passed'] ?? 0) . " aprobados\n";

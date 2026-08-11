<?php
/**
 * Plugin Name: WebP Optimizer
 * Plugin URI: https://example.com/webp-optimizer
 * Description: Convierte, optimiza y reemplaza de forma segura las imágenes del sitio a WebP. Escaneo completo, detección de usos, rollback, eliminación diferida y procesamiento por lotes en segundo plano.
 * Version: 1.0.0
 * Requires at least: 6.0
 * Requires PHP: 8.0
 * Author: WebP Optimizer
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: webp-optimizer
 * Domain Path: /languages
 */

defined('ABSPATH') || exit;

define('WPEO_VERSION', '1.0.0');
define('WPEO_PLUGIN_FILE', __FILE__);
define('WPEO_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('WPEO_PLUGIN_URL', plugin_dir_url(__FILE__));
define('WPEO_TEXTDOMAIN', 'webp-optimizer');
define('WPEO_TABLE_PREFIX', 'webpo_');

require_once WPEO_PLUGIN_DIR . 'includes/bootstrap.php';

register_activation_hook(__FILE__, ['WebPOptimizer\Core\Activation', 'activate']);
register_deactivation_hook(__FILE__, ['WebPOptimizer\Core\Deactivation', 'deactivate']);

function wpeo(): WebPOptimizer\Core\Plugin {
    return WebPOptimizer\Core\Plugin::instance();
}

add_action('plugins_loaded', function (): void {
    wpeo()->boot();
});

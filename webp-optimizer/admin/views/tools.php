<?php
defined('ABSPATH') || exit;

$imagesUrl = admin_url('admin.php?page=' . \WebPOptimizer\Admin\Admin::MENU_SLUG . '&tab=images');
?>

<div class="webpo-tools">
    <div class="webpo-grid webpo-grid-2">
        <div class="webpo-card webpo-card-wide">
            <h3><?php esc_html_e('Rollback (revertir conversiones)', 'webp-optimizer'); ?></h3>
            <p><?php esc_html_e('Revertir una conversión restaura las URLs originales (.jpg/.png/…) en las referencias registradas y conserva el WebP. Solo es posible mientras exista la imagen original.', 'webp-optimizer'); ?></p>
            <p><strong><?php echo esc_html(sprintf(__('Conversiones reversibles: %d', 'webp-optimizer'), $reversible)); ?></strong></p>
            <p>
                <button type="button" class="button webpo-tool-rollback-all" data-confirm="<?php echo esc_attr(__('¿Revertir TODAS las conversiones reversibles?', 'webp-optimizer')); ?>"><?php esc_html_e('Revertir todas las conversiones', 'webp-optimizer'); ?></button>
            </p>
        </div>

        <div class="webpo-card webpo-card-wide">
            <h3><?php esc_html_e('Eliminación de originales', 'webp-optimizer'); ?></h3>
            <p><?php esc_html_e('Esta acción eliminará permanentemente los archivos originales. El sistema verifica previamente que el WebP sea válido y que todas las referencias conocidas apunten al WebP. Nunca se eliminan originales con conversión incompleta o referencias pendientes.', 'webp-optimizer'); ?></p>
            <p><strong><?php echo esc_html(sprintf(__('Eliminaciones programadas: %d', 'webp-optimizer'), $scheduled)); ?></strong></p>
            <p>
                <button type="button" class="button button-link-delete webpo-tool-delete-all" data-confirm="<?php echo esc_attr(__('¿Eliminar permanentemente TODOS los originales con WebP válido?', 'webp-optimizer')); ?>"><?php esc_html_e('Eliminar todos los originales elegibles', 'webp-optimizer'); ?></button>
            </p>
        </div>

        <div class="webpo-card webpo-card-wide">
            <h3><?php esc_html_e('Simulación (dry-run)', 'webp-optimizer'); ?></h3>
            <p><?php esc_html_e('Convierte temporalmente las imágenes a WebP en un directorio temporal para estimar el ahorro real. No modifica archivos ni URLs.', 'webp-optimizer'); ?></p>
            <p><button type="button" class="button webpo-tool-dryrun"><?php esc_html_e('Estimar ahorro de todas las pendientes', 'webp-optimizer'); ?></button></p>
        </div>

        <div class="webpo-card webpo-card-wide">
            <h3><?php esc_html_e('Mantenimiento', 'webp-optimizer'); ?></h3>
            <p><button type="button" class="button webpo-tool-retry-failed"><?php esc_html_e('Reintentar imágenes con error', 'webp-optimizer'); ?></button></p>
            <div class="notice notice-warning inline">
                <p><?php esc_html_e('Antes de la primera operación masiva se recomienda hacer backup completo de la base de datos y de wp-content/uploads.', 'webp-optimizer'); ?></p>
            </div>
            <p><a class="button" href="<?php echo esc_url($imagesUrl); ?>"><?php esc_html_e('Ir a la lista de imágenes', 'webp-optimizer'); ?></a></p>
        </div>
    </div>
</div>

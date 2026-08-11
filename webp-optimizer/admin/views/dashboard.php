<?php
defined('ABSPATH') || exit;

use WebPOptimizer\Queue\QueueProcessor;
?>

<div class="webpo-dashboard">
    <div class="webpo-grid webpo-grid-4">
        <div class="webpo-card">
            <span class="webpo-card-label"><?php esc_html_e('Imágenes analizadas', 'webp-optimizer'); ?></span>
            <span class="webpo-card-value"><?php echo esc_html(number_format_i18n($stats['analyzed'])); ?></span>
        </div>
        <div class="webpo-card">
            <span class="webpo-card-label"><?php esc_html_e('No WebP', 'webp-optimizer'); ?></span>
            <span class="webpo-card-value"><?php echo esc_html(number_format_i18n($stats['non_webp'])); ?></span>
        </div>
        <div class="webpo-card">
            <span class="webpo-card-label"><?php esc_html_e('Convertidas', 'webp-optimizer'); ?></span>
            <span class="webpo-card-value"><?php echo esc_html(number_format_i18n($stats['converted'])); ?></span>
        </div>
        <div class="webpo-card">
            <span class="webpo-card-label"><?php esc_html_e('Errores', 'webp-optimizer'); ?></span>
            <span class="webpo-card-value"><?php echo esc_html(number_format_i18n($stats['errors'])); ?></span>
        </div>
        <div class="webpo-card">
            <span class="webpo-card-label"><?php esc_html_e('Pendientes', 'webp-optimizer'); ?></span>
            <span class="webpo-card-value"><?php echo esc_html(number_format_i18n($stats['pending'])); ?></span>
        </div>
        <div class="webpo-card">
            <span class="webpo-card-label"><?php esc_html_e('Huérfanas', 'webp-optimizer'); ?></span>
            <span class="webpo-card-value"><?php echo esc_html(number_format_i18n($stats['orphans'])); ?></span>
        </div>
        <div class="webpo-card">
            <span class="webpo-card-label"><?php esc_html_e('Pendientes de borrado', 'webp-optimizer'); ?></span>
            <span class="webpo-card-value"><?php echo esc_html(number_format_i18n($stats['scheduled_delete'])); ?></span>
        </div>
        <div class="webpo-card">
            <span class="webpo-card-label"><?php esc_html_e('Referencias', 'webp-optimizer'); ?></span>
            <span class="webpo-card-value"><?php echo esc_html(number_format_i18n($stats['references'])); ?></span>
        </div>
    </div>

    <div class="webpo-grid webpo-grid-2">
        <div class="webpo-card webpo-card-wide">
            <h3><?php esc_html_e('Espacio', 'webp-optimizer'); ?></h3>
            <table class="webpo-stats-table">
                <tr><td><?php esc_html_e('Tamaño original', 'webp-optimizer'); ?></td><td><?php echo esc_html(size_format($stats['original_size'])); ?></td></tr>
                <tr><td><?php esc_html_e('Tamaño WebP', 'webp-optimizer'); ?></td><td><?php echo esc_html(size_format($stats['webp_size'])); ?></td></tr>
                <tr><td><?php esc_html_e('Espacio ahorrado', 'webp-optimizer'); ?></td><td class="webpo-pos"><?php echo esc_html(size_format($stats['saved'])); ?></td></tr>
                <tr><td><?php esc_html_e('Porcentaje de ahorro', 'webp-optimizer'); ?></td><td class="webpo-pos"><?php echo esc_html($stats['saved_pct']); ?>%</td></tr>
            </table>
        </div>

        <div class="webpo-card webpo-card-wide">
            <h3><?php esc_html_e('Estado del sistema', 'webp-optimizer'); ?></h3>
            <table class="webpo-stats-table">
                <tr><td><?php esc_html_e('Motor de conversión', 'webp-optimizer'); ?></td><td><?php echo $driver ? esc_html($driver) : esc_html__('No disponible', 'webp-optimizer'); ?></td></tr>
                <tr><td><?php esc_html_e('Calidad WebP', 'webp-optimizer'); ?></td><td><?php echo esc_html($this->settings->get('quality')); ?></td></tr>
                <tr><td><?php esc_html_e('Modo seguro', 'webp-optimizer'); ?></td><td><?php echo $this->settings->isSafeMode() ? esc_html__('Activado', 'webp-optimizer') : esc_html__('Desactivado', 'webp-optimizer'); ?></td></tr>
                <tr><td><?php esc_html_e('Conservar originales', 'webp-optimizer'); ?></td><td><?php echo $this->settings->get('keep_originals') ? esc_html__('Sí', 'webp-optimizer') : esc_html__('No', 'webp-optimizer'); ?></td></tr>
                <tr><td><?php esc_html_e('Cron programado', 'webp-optimizer'); ?></td><td><?php echo wp_next_scheduled(\WebPOptimizer\Queue\Scheduler::CRON_TICK) ? esc_html__('Activo', 'webp-optimizer') : esc_html__('Inactivo', 'webp-optimizer'); ?></td></tr>
            </table>
        </div>
    </div>

    <?php if ($op) : ?>
        <div class="webpo-card webpo-op-status" data-op="<?php echo esc_attr((int) $op->id); ?>">
            <h3>
                <?php esc_html_e('Operación en curso', 'webp-optimizer'); ?> #<?php echo esc_html((int) $op->id); ?>
                <button type="button" class="button button-link webpo-cancel-op" data-confirm="<?php echo esc_attr(__('¿Cancelar la operación en curso?', 'webp-optimizer')); ?>"><?php esc_html_e('Cancelar', 'webp-optimizer'); ?></button>
            </h3>
            <div class="webpo-progress"><div class="webpo-progress-bar" style="width:0%"></div></div>
            <p class="webpo-progress-text"><?php esc_html_e('Procesando…', 'webp-optimizer'); ?></p>
        </div>
    <?php endif; ?>
</div>

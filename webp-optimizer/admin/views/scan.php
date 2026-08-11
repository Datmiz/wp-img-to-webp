<?php
defined('ABSPATH') || exit;
?>

<div class="webpo-scan">
    <div class="webpo-card">
        <h3><?php esc_html_e('Escanear sitio', 'webp-optimizer'); ?></h3>
        <p><?php esc_html_e('El escaneo detecta todas las imágenes del sitio (biblioteca y archivos en uploads), analiza dónde se utilizan y clasifica cada archivo. No modifica nada.', 'webp-optimizer'); ?></p>
        <button type="button" class="button button-primary webpo-start-scan"><?php esc_html_e('Iniciar escaneo completo', 'webp-optimizer'); ?></button>
        <span class="webpo-scan-result"></span>
    </div>

    <div id="webpo-scan-progress" style="display:none;" class="webpo-card">
        <h3><?php esc_html_e('Escaneo en curso', 'webp-optimizer'); ?></h3>
        <div class="webpo-progress"><div class="webpo-progress-bar" style="width:0%"></div></div>
        <p class="webpo-progress-text"></p>
        <p class="webpo-progress-detail"></p>
    </div>

    <div class="webpo-card">
        <h3><?php esc_html_e('Últimas operaciones', 'webp-optimizer'); ?></h3>
        <?php if (!$lastOps) : ?>
            <p><?php esc_html_e('Aún no hay operaciones.', 'webp-optimizer'); ?></p>
        <?php else : ?>
            <table class="widefat striped">
                <thead><tr><th>#</th><th><?php esc_html_e('Tipo', 'webp-optimizer'); ?></th><th><?php esc_html_e('Progreso', 'webp-optimizer'); ?></th><th><?php esc_html_e('Estado', 'webp-optimizer'); ?></th><th><?php esc_html_e('Creada', 'webp-optimizer'); ?></th></tr></thead>
                <tbody>
                    <?php foreach ($lastOps as $op) : ?>
                        <tr>
                            <td><?php echo esc_html((int) $op->id); ?></td>
                            <td><?php echo esc_html((string) $op->type); ?></td>
                            <td><?php echo esc_html((int) $op->done . ' / ' . (int) $op->total); ?></td>
                            <td><?php echo esc_html((string) $op->status); ?></td>
                            <td><?php echo esc_html((string) $op->created_at); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>

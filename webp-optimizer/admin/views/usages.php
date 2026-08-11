<?php
defined('ABSPATH') || exit;

$imagesUrl = admin_url('admin.php?page=' . \WebPOptimizer\Admin\Admin::MENU_SLUG . '&tab=images');
?>

<div class="webpo-usages">
    <?php if (!$file) : ?>
        <div class="webpo-card">
            <h3><?php esc_html_e('Usos por imagen', 'webp-optimizer'); ?></h3>
            <p><?php esc_html_e('Selecciona "Ver usos" en la tabla de imágenes para consultar todas las ubicaciones donde se utiliza cada archivo.', 'webp-optimizer'); ?></p>
            <p><a class="button" href="<?php echo esc_url($imagesUrl); ?>"><?php esc_html_e('Ir a la lista de imágenes', 'webp-optimizer'); ?></a></p>
        </div>
    <?php else : ?>
        <div class="webpo-card">
            <h3><?php echo esc_html(basename((string) $file->rel_path)); ?></h3>
            <table class="widefat striped webpo-stats-table">
                <tr><td><?php esc_html_e('Ruta', 'webp-optimizer'); ?></td><td><?php echo esc_html((string) $file->rel_path); ?></td></tr>
                <tr><td><?php esc_html_e('Tamaño', 'webp-optimizer'); ?></td><td><?php echo esc_html(size_format((int) $file->file_size)); ?></td></tr>
                <tr><td><?php esc_html_e('Dimensiones', 'webp-optimizer'); ?></td><td><?php echo (int) $file->width > 0 ? esc_html((int) $file->width . ' × ' . (int) $file->height) : '—'; ?></td></tr>
                <tr><td><?php esc_html_e('WebP', 'webp-optimizer'); ?></td><td><?php echo $file->webp_rel_path !== '' ? esc_html((string) $file->webp_rel_path) . ' (' . esc_html(size_format((int) $file->webp_size)) . ')' : esc_html__('No generado', 'webp-optimizer'); ?></td></tr>
                <tr><td><?php esc_html_e('Estado', 'webp-optimizer'); ?></td><td><?php echo esc_html((string) $file->status); ?></td></tr>
            </table>
        </div>

        <div class="webpo-card">
            <h3><?php esc_html_e('Usos detectados', 'webp-optimizer'); ?> (<?php echo esc_html(count($refs)); ?>)</h3>
            <?php if (!$refs) : ?>
                <div class="notice notice-warning inline">
                    <p><strong><?php esc_html_e('Sin usos detectados.', 'webp-optimizer'); ?></strong> <?php esc_html_e('Esto NO significa que sea seguro eliminarla: puede utilizarse externamente, mediante código dinámico, API o CDN.', 'webp-optimizer'); ?></p>
                </div>
            <?php else : ?>
                <table class="widefat striped">
                    <thead><tr><th><?php esc_html_e('Ubicación', 'webp-optimizer'); ?></th><th><?php esc_html_e('Campo', 'webp-optimizer'); ?></th><th><?php esc_html_e('Tipo', 'webp-optimizer'); ?></th><th><?php esc_html_e('Referencia original', 'webp-optimizer'); ?></th><th><?php esc_html_e('Nueva', 'webp-optimizer'); ?></th><th><?php esc_html_e('Estado', 'webp-optimizer'); ?></th></tr></thead>
                    <tbody>
                        <?php foreach ($refs as $ref) : ?>
                            <?php $described = $this->describeReference($ref); ?>
                            <tr>
                                <td><?php echo $described['link'] ? '<a href="' . esc_url($described['link']) . '" target="_blank">' . esc_html($described['label']) . '</a>' : esc_html($described['label']); ?></td>
                                <td><?php echo esc_html($described['field']); ?></td>
                                <td><?php echo esc_html($described['type']); ?></td>
                                <td><code><?php echo esc_html((string) $ref->original); ?></code></td>
                                <td><code><?php echo esc_html((string) $ref->new_value); ?></code></td>
                                <td><?php echo esc_html((string) $ref->status); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>

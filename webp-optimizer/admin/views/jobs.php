<?php
defined('ABSPATH') || exit;

$opTypes = [
    'scan' => __('Escaneo', 'webp-optimizer'),
    'convert' => __('Conversión', 'webp-optimizer'),
    'dryrun' => __('Simulación', 'webp-optimizer'),
    'rollback' => __('Rollback', 'webp-optimizer'),
];
?>

<div class="webpo-jobs">
    <div class="webpo-card">
        <h3><?php esc_html_e('Operaciones (jobs)', 'webp-optimizer'); ?></h3>
        <?php if (!$ops) : ?>
            <p><?php esc_html_e('No hay operaciones registradas todavía.', 'webp-optimizer'); ?></p>
        <?php else : ?>
            <table class="widefat striped">
                <thead>
                    <tr>
                        <th>#</th>
                        <th><?php esc_html_e('Tipo', 'webp-optimizer'); ?></th>
                        <th><?php esc_html_e('Modo', 'webp-optimizer'); ?></th>
                        <th><?php esc_html_e('Alcance', 'webp-optimizer'); ?></th>
                        <th><?php esc_html_e('Progreso', 'webp-optimizer'); ?></th>
                        <th><?php esc_html_e('Estado', 'webp-optimizer'); ?></th>
                        <th><?php esc_html_e('Creada', 'webp-optimizer'); ?></th>
                        <th><?php esc_html_e('Finalizada', 'webp-optimizer'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($ops as $op) : ?>
                        <tr>
                            <td><?php echo esc_html((int) $op->id); ?></td>
                            <td><?php echo esc_html($opTypes[$op->type] ?? (string) $op->type); ?></td>
                            <td><?php echo esc_html((string) $op->mode); ?></td>
                            <td><?php echo esc_html((string) $op->scope . ($op->scope_id ? ' #' . (int) $op->scope_id : '')); ?></td>
                            <td><?php echo esc_html((int) $op->done . ' / ' . (int) $op->total); ?></td>
                            <td><?php echo esc_html((string) $op->status); ?></td>
                            <td><?php echo esc_html((string) $op->created_at); ?></td>
                            <td><?php echo esc_html((string) ($op->finished_at ?? '')); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>

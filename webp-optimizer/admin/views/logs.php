<?php
defined('ABSPATH') || exit;

$baseUrl = admin_url('admin.php?page=' . \WebPOptimizer\Admin\Admin::MENU_SLUG . '&tab=logs');
?>

<div class="webpo-toolbar">
    <form method="get" class="webpo-filters">
        <input type="hidden" name="page" value="<?php echo esc_attr(\WebPOptimizer\Admin\Admin::MENU_SLUG); ?>" />
        <input type="hidden" name="tab" value="logs" />
        <input type="search" name="s" value="<?php echo esc_attr($search); ?>" placeholder="<?php esc_attr_e('Buscar…', 'webp-optimizer'); ?>" />
        <select name="level">
            <option value=""><?php esc_html_e('Nivel', 'webp-optimizer'); ?></option>
            <?php foreach (['info', 'warning', 'error'] as $lv) : ?>
                <option value="<?php echo esc_attr($lv); ?>" <?php selected($level, $lv); ?>><?php echo esc_html($lv); ?></option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="button"><?php esc_html_e('Filtrar', 'webp-optimizer'); ?></button>
        <a class="button" href="<?php echo esc_url($baseUrl); ?>"><?php esc_html_e('Limpiar filtros', 'webp-optimizer'); ?></a>
        <button type="button" class="button webpo-clear-logs"><?php esc_html_e('Vaciar logs', 'webp-optimizer'); ?></button>
    </form>
</div>

<table class="widefat striped">
    <thead>
        <tr>
            <th><?php esc_html_e('Fecha', 'webp-optimizer'); ?></th>
            <th><?php esc_html_e('Nivel', 'webp-optimizer'); ?></th>
            <th><?php esc_html_e('Mensaje', 'webp-optimizer'); ?></th>
        </tr>
    </thead>
    <tbody>
        <?php foreach ($logs as $log) : ?>
            <tr class="webpo-log-level-<?php echo esc_attr((string) $log->level); ?>">
                <td><?php echo esc_html((string) $log->ts); ?></td>
                <td><?php echo esc_html((string) $log->level); ?></td>
                <td>
                    <?php echo esc_html((string) $log->message); ?>
                    <?php if (!empty($log->context)) : ?>
                        <details><summary><?php esc_html_e('Contexto', 'webp-optimizer'); ?></summary><pre><?php echo esc_html((string) $log->context); ?></pre></details>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$logs) : ?>
            <tr><td colspan="3"><?php esc_html_e('Sin registros.', 'webp-optimizer'); ?></td></tr>
        <?php endif; ?>
    </tbody>
</table>

<div class="webpo-pagination">
    <?php for ($i = 1; $i <= $pages; $i++) : ?>
        <a class="button <?php echo $i === $paged ? 'button-primary' : ''; ?>" href="<?php echo esc_url(add_query_arg(['paged' => $i], $baseUrl)); ?>"><?php echo esc_html($i); ?></a>
    <?php endfor; ?>
</div>

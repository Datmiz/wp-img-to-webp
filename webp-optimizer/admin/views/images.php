<?php
defined('ABSPATH') || exit;

$baseUrl = admin_url('admin.php?page=' . \WebPOptimizer\Admin\Admin::MENU_SLUG . '&tab=images');
$usagesLink = admin_url('admin.php?page=' . \WebPOptimizer\Admin\Admin::MENU_SLUG . '&tab=usages');
?>

<div class="webpo-toolbar">
    <form method="get" class="webpo-filters">
        <input type="hidden" name="page" value="<?php echo esc_attr(\WebPOptimizer\Admin\Admin::MENU_SLUG); ?>" />
        <input type="hidden" name="tab" value="images" />
        <input type="hidden" name="sizes" value="<?php echo $filters['include_sizes'] ? '1' : '0'; ?>" />
        <input type="search" name="s" value="<?php echo esc_attr($filters['search']); ?>" placeholder="<?php esc_attr_e('Buscar…', 'webp-optimizer'); ?>" />
        <select name="status">
            <option value=""><?php esc_html_e('Estado', 'webp-optimizer'); ?></option>
            <?php foreach ($statuses as $key => $label) : ?>
                <option value="<?php echo esc_attr($key); ?>" <?php selected($filters['status'], $key); ?>><?php echo esc_html($label); ?></option>
            <?php endforeach; ?>
        </select>
        <select name="ext">
            <option value=""><?php esc_html_e('Extensión', 'webp-optimizer'); ?></option>
            <?php foreach (['jpg', 'jpeg', 'png', 'gif', 'bmp', 'tiff'] as $ext) : ?>
                <option value="<?php echo esc_attr($ext); ?>" <?php selected($filters['ext'], $ext); ?>><?php echo esc_html($ext); ?></option>
            <?php endforeach; ?>
        </select>
        <select name="orphan">
            <option value=""><?php esc_html_e('Todas', 'webp-optimizer'); ?></option>
            <option value="0" <?php selected($filters['orphan'], '0'); ?>><?php esc_html_e('Biblioteca', 'webp-optimizer'); ?></option>
            <option value="1" <?php selected($filters['orphan'], '1'); ?>><?php esc_html_e('Huérfanas', 'webp-optimizer'); ?></option>
        </select>
        <input type="number" name="min_size" value="<?php echo esc_attr($filters['min_size']); ?>" placeholder="<?php esc_attr_e('Mín KB', 'webp-optimizer'); ?>" />
        <input type="number" name="max_size" value="<?php echo esc_attr($filters['max_size']); ?>" placeholder="<?php esc_attr_e('Máx KB', 'webp-optimizer'); ?>" />
        <input type="number" name="min_uses" value="<?php echo esc_attr($filters['min_uses']); ?>" placeholder="<?php esc_attr_e('Usos mín', 'webp-optimizer'); ?>" />
        <button type="submit" class="button"><?php esc_html_e('Filtrar', 'webp-optimizer'); ?></button>
        <a class="button" href="<?php echo esc_url($baseUrl); ?>"><?php esc_html_e('Limpiar', 'webp-optimizer'); ?></a>
        <label class="webpo-toggle"><input type="checkbox" <?php checked($filters['include_sizes']); ?> onchange="location.href='<?php echo esc_url($baseUrl); ?>&sizes=' + (this.checked?1:0)"> <?php esc_html_e('Incluir tamaños', 'webp-optimizer'); ?></label>
    </form>
</div>

<div class="webpo-bulk">
    <select id="webpo-bulk-action">
        <option value=""><?php esc_html_e('Acciones masivas…', 'webp-optimizer'); ?></option>
        <option value="convert"><?php esc_html_e('Convertir y reemplazar', 'webp-optimizer'); ?></option>
        <option value="dryrun"><?php esc_html_e('Simular (estimar ahorro)', 'webp-optimizer'); ?></option>
        <option value="rollback"><?php esc_html_e('Revertir conversión', 'webp-optimizer'); ?></option>
        <option value="schedule_delete"><?php esc_html_e('Programar eliminación del original', 'webp-optimizer'); ?></option>
        <option value="delete_now"><?php esc_html_e('Eliminar originales ahora', 'webp-optimizer'); ?></option>
    </select>
    <button type="button" class="button button-primary webpo-bulk-apply"><?php esc_html_e('Aplicar', 'webp-optimizer'); ?></button>
    <span class="webpo-bulk-note"></span>
</div>

<table class="widefat striped webpo-table">
    <thead>
        <tr>
            <td><input type="checkbox" class="webpo-select-all" /></td>
            <th><?php esc_html_e('Imagen', 'webp-optimizer'); ?></th>
            <th><?php esc_html_e('Tipo', 'webp-optimizer'); ?></th>
            <th><?php esc_html_e('Tamaño', 'webp-optimizer'); ?></th>
            <th><?php esc_html_e('Dimensiones', 'webp-optimizer'); ?></th>
            <th><?php esc_html_e('Usos', 'webp-optimizer'); ?></th>
            <th><?php esc_html_e('Ahorro estimado', 'webp-optimizer'); ?></th>
            <th><?php esc_html_e('Estado', 'webp-optimizer'); ?></th>
        </tr>
    </thead>
    <tbody>
        <?php if (!$rows) : ?>
            <tr><td colspan="8"><?php esc_html_e('No se encontraron imágenes. Ejecuta un escaneo.', 'webp-optimizer'); ?></td></tr>
        <?php endif; ?>
        <?php foreach ($rows as $row) :
            $thumb = '';
            if ((int) $row->attachment_id > 0) {
                $thumb = wp_get_attachment_image_url((int) $row->attachment_id, [60, 60]);
            }
            if (!$thumb) {
                $thumb = $row->url;
            }
            $estimate = (int) $row->webp_size > 0 ? (int) $row->webp_size : (int) $row->estimated_size;
            $savings = (int) $row->file_size > 0 && $estimate > 0 ? round((((int) $row->file_size - $estimate) / (int) $row->file_size) * 100, 1) : 0;
        ?>
            <tr data-file-id="<?php echo esc_attr((int) $row->id); ?>">
                <td><input type="checkbox" class="webpo-select" value="<?php echo esc_attr((int) $row->id); ?>" /></td>
                <td>
                    <div class="webpo-file-cell">
                        <img src="<?php echo esc_url($thumb); ?>" class="webpo-thumb" alt="" />
                        <div>
                            <span class="webpo-filename"><?php echo esc_html(basename((string) $row->rel_path)); ?></span>
                            <br />
                            <span class="webpo-sub"><?php echo esc_html((string) $row->rel_path); ?></span>
                            <br />
                            <a href="#" class="webpo-view-usages" data-file-id="<?php echo esc_attr((int) $row->id); ?>"><?php esc_html_e('Ver usos', 'webp-optimizer'); ?></a> ·
                            <a href="#" class="webpo-preview" data-file-id="<?php echo esc_attr((int) $row->id); ?>"><?php esc_html_e('Previsualizar', 'webp-optimizer'); ?></a>
                        </div>
                    </div>
                </td>
                <td><?php echo esc_html(strtoupper((string) $row->ext)); ?><?php echo (int) $row->is_animated === 1 ? ' <span class="webpo-warn">GIF animado</span>' : ''; ?><?php echo (int) $row->is_orphan === 1 ? ' <span class="webpo-tag">huérfana</span>' : ''; ?></td>
                <td><?php echo esc_html(size_format((int) $row->file_size)); ?></td>
                <td><?php echo (int) $row->width > 0 ? esc_html((int) $row->width . ' × ' . (int) $row->height) : '—'; ?></td>
                <td><span class="webpo-uses"><?php echo esc_html((int) ($usageCounts[(int) $row->id] ?? 0)); ?></span></td>
                <td><?php echo $estimate > 0 ? esc_html($savings . '%') : '—'; ?></td>
                <td><span class="webpo-status status-<?php echo esc_attr((string) $row->status); ?>"><?php echo esc_html($statuses[(string) $row->status] ?? (string) $row->status); ?></span></td>
            </tr>
        <?php endforeach; ?>
    </tbody>
</table>

<div class="webpo-pagination">
    <?php for ($i = 1; $i <= $pages; $i++) : ?>
        <a class="button <?php echo $i === $paged ? 'button-primary' : ''; ?>" href="<?php echo esc_url(add_query_arg(['paged' => $i], $baseUrl)); ?>"><?php echo esc_html($i); ?></a>
    <?php endfor; ?>
</div>

<div id="webpo-modal" class="webpo-modal" style="display:none;">
    <div class="webpo-modal-box">
        <button type="button" class="webpo-modal-close">×</button>
        <div class="webpo-modal-content"></div>
    </div>
</div>

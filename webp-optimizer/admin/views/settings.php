<?php
defined('ABSPATH') || exit;
?>

<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
    <input type="hidden" name="action" value="webpo_save_settings" />
    <?php wp_nonce_field(\WebPOptimizer\Admin\Admin::NONCE); ?>

    <div class="webpo-grid webpo-grid-2">
        <div class="webpo-card webpo-card-wide">
            <h3><?php esc_html_e('Conversión', 'webp-optimizer'); ?></h3>
            <table class="form-table">
                <tr>
                    <th><label for="webpo-quality"><?php esc_html_e('Calidad WebP', 'webp-optimizer'); ?></label></th>
                    <td>
                        <select name="webpo[quality]" id="webpo-quality">
                            <?php foreach ([50, 60, 70, 75, 80, 85, 90, 95] as $q) : ?>
                                <option value="<?php echo esc_attr($q); ?>" <?php selected((int) $settings['quality'], $q); ?>><?php echo esc_html($q); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <p class="description"><?php esc_html_e('Valor recomendado: 80.', 'webp-optimizer'); ?></p>
                    </td>
                </tr>
                <tr>
                    <th><label for="webpo-scope"><?php esc_html_e('Alcance', 'webp-optimizer'); ?></label></th>
                    <td>
                        <select name="webpo[scope]" id="webpo-scope">
                            <option value="conservative" <?php selected($settings['scope'], 'conservative'); ?>><?php esc_html_e('Conservador (JPG/JPEG/PNG estáticos)', 'webp-optimizer'); ?></option>
                            <option value="normal" <?php selected($settings['scope'], 'normal'); ?>><?php esc_html_e('Normal (formatos compatibles y thumbnails)', 'webp-optimizer'); ?></option>
                            <option value="aggressive" <?php selected($settings['scope'], 'aggressive'); ?>><?php esc_html_e('Agresivo (todos los casos compatibles)', 'webp-optimizer'); ?></option>
                        </select>
                    </td>
                </tr>
                <tr>
                    <th><label for="webpo-min-size"><?php esc_html_e('No convertir imágenes menores a', 'webp-optimizer'); ?></label></th>
                    <td>
                        <input type="number" name="webpo[min_size_kb]" id="webpo-min-size" value="<?php echo esc_attr((int) $settings['min_size_kb']); ?>" /> KB
                        <p class="description"><?php esc_html_e('Evita conversiones innecesarias. Por defecto: 50 KB.', 'webp-optimizer'); ?></p>
                    </td>
                </tr>
                <tr>
                    <th><label for="webpo-min-dim"><?php esc_html_e('Tamaño mínimo (px)', 'webp-optimizer'); ?></label></th>
                    <td>
                        <input type="number" name="webpo[min_dimension]" id="webpo-min-dim" value="<?php echo esc_attr((int) $settings['min_dimension']); ?>" />
                        <p class="description"><?php esc_html_e('Ignora imágenes más pequeñas en cualquiera de sus dimensiones. 0 = sin límite.', 'webp-optimizer'); ?></p>
                    </td>
                </tr>
                <tr>
                    <th><label for="webpo-max-mb"><?php esc_html_e('Límite de espacio para WebP (MB)', 'webp-optimizer'); ?></label></th>
                    <td>
                        <input type="number" name="webpo[max_webp_mb]" id="webpo-max-mb" value="<?php echo esc_attr((int) $settings['max_webp_mb']); ?>" />
                        <p class="description"><?php esc_html_e('Aborta la conversión si no hay espacio en disco. 0 = sin límite.', 'webp-optimizer'); ?></p>
                    </td>
                </tr>
                <tr>
                    <th><?php esc_html_e('Opciones de formato', 'webp-optimizer'); ?></th>
                    <td>
                        <label><input type="checkbox" name="webpo[strip_exif]" value="1" <?php checked($settings['strip_exif']); ?> /> <?php esc_html_e('Eliminar metadata EXIF (por defecto desactivado)', 'webp-optimizer'); ?></label>
                        <br />
                        <label><input type="checkbox" name="webpo[convert_gif_animated]" value="1" <?php checked($settings['convert_gif_animated']); ?> /> <?php esc_html_e('Permitir convertir GIF animados (puede perder animación)', 'webp-optimizer'); ?></label>
                    </td>
                </tr>
            </table>
        </div>

        <div class="webpo-card webpo-card-wide">
            <h3><?php esc_html_e('Procesamiento', 'webp-optimizer'); ?></h3>
            <table class="form-table">
                <tr>
                    <th><label for="webpo-batch"><?php esc_html_e('Imágenes por lote', 'webp-optimizer'); ?></label></th>
                    <td>
                        <input type="number" name="webpo[batch_size]" id="webpo-batch" value="<?php echo esc_attr((int) $settings['batch_size']); ?>" min="1" max="500" />
                        <p class="description"><?php esc_html_e('Imágenes procesadas por tick de WP-Cron.', 'webp-optimizer'); ?></p>
                    </td>
                </tr>
                <tr>
                    <th><label for="webpo-mode"><?php esc_html_e('Modo', 'webp-optimizer'); ?></label></th>
                    <td>
                        <select name="webpo[mode]" id="webpo-mode">
                            <option value="safe" <?php selected($settings['mode'], 'safe'); ?>><?php esc_html_e('Seguro (conservar originales, validación estricta, rollback)', 'webp-optimizer'); ?></option>
                            <option value="normal" <?php selected($settings['mode'], 'normal'); ?>><?php esc_html_e('Normal', 'webp-optimizer'); ?></option>
                        </select>
                        <p class="description"><?php esc_html_e('El modo seguro es el recomendado para producción.', 'webp-optimizer'); ?></p>
                    </td>
                </tr>
                <tr>
                    <th><?php esc_html_e('Conservar originales', 'webp-optimizer'); ?></th>
                    <td>
                        <label><input type="checkbox" name="webpo[keep_originals]" value="1" <?php checked($settings['keep_originals']); ?> /> <?php esc_html_e('Nunca eliminar automáticamente los originales', 'webp-optimizer'); ?></label>
                    </td>
                </tr>
                <tr>
                    <th><label for="webpo-delete-days"><?php esc_html_e('Eliminar originales después de', 'webp-optimizer'); ?></label></th>
                    <td>
                        <select name="webpo[delete_after_days]" id="webpo-delete-days">
                            <?php
                            $options = [
                                0 => __('Nunca', 'webp-optimizer'),
                                7 => __('7 días', 'webp-optimizer'),
                                30 => __('30 días', 'webp-optimizer'),
                                90 => __('90 días', 'webp-optimizer'),
                                180 => __('180 días', 'webp-optimizer'),
                                365 => __('1 año', 'webp-optimizer'),
                            ];
                            foreach ($options as $days => $label) : ?>
                                <option value="<?php echo esc_attr($days); ?>" <?php selected((int) $settings['delete_after_days'], $days); ?>><?php echo esc_html($label); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </td>
                </tr>
                <tr>
                    <th><?php esc_html_e('Sistema', 'webp-optimizer'); ?></th>
                    <td>
                        <label><input type="checkbox" name="webpo[runtime_rewrite]" value="1" <?php checked($settings['runtime_rewrite']); ?> /> <?php esc_html_e('Reescritura dinámica de URLs generadas por WordPress (srcset, galerías, attachment URLs)', 'webp-optimizer'); ?></label>
                        <br />
                        <label><input type="checkbox" name="webpo[include_revisions]" value="1" <?php checked($settings['include_revisions']); ?> /> <?php esc_html_e('Incluir revisiones de contenido en el escaneo', 'webp-optimizer'); ?></label>
                    </td>
                </tr>
            </table>
        </div>

        <div class="webpo-card webpo-card-wide">
            <h3><?php esc_html_e('Exclusiones', 'webp-optimizer'); ?></h3>
            <table class="form-table">
                <tr>
                    <th><label for="webpo-exclude-paths"><?php esc_html_e('Rutas excluidas', 'webp-optimizer'); ?></label></th>
                    <td>
                        <textarea name="webpo[exclude_paths]" id="webpo-exclude-paths" rows="4" class="large-text" placeholder="/wp-content/uploads/2026/08/"><?php echo esc_textarea(implode("\n", (array) $settings['exclude_paths'])); ?></textarea>
                        <p class="description"><?php esc_html_e('Una ruta por línea (directorio, archivo o patrón relativo a uploads).', 'webp-optimizer'); ?></p>
                    </td>
                </tr>
                <tr>
                    <th><label for="webpo-exclude-exts"><?php esc_html_e('Extensiones excluidas', 'webp-optimizer'); ?></label></th>
                    <td>
                        <input type="text" name="webpo[exclude_exts]" id="webpo-exclude-exts" value="<?php echo esc_attr(implode(',', (array) $settings['exclude_exts'])); ?>" class="regular-text" />
                        <p class="description"><?php esc_html_e('Separadas por comas, sin punto (p. ej. gif,bmp).', 'webp-optimizer'); ?></p>
                    </td>
                </tr>
            </table>
        </div>
    </div>

    <?php if ($driver === '') : ?>
        <div class="notice notice-error inline"><p><?php esc_html_e('No se detectó ningún motor de conversión (GD o Imagick). Verifica la configuración de PHP.', 'webp-optimizer'); ?></p></div>
    <?php else : ?>
        <div class="notice notice-info inline"><p><?php echo esc_html(sprintf(__('Motor de conversión activo: %s', 'webp-optimizer'), $driver)); ?></p></div>
    <?php endif; ?>

    <?php submit_button(__('Guardar ajustes', 'webp-optimizer')); ?>
</form>

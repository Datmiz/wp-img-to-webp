<?php

namespace WebPOptimizer\Settings;

final class SettingsManager {

    public const OPTION = 'webpo_settings';

    public const MODE_SAFE = 'safe';
    public const MODE_NORMAL = 'normal';

    public const SCOPE_CONSERVATIVE = 'conservative';
    public const SCOPE_NORMAL = 'normal';
    public const SCOPE_AGGRESSIVE = 'aggressive';

    public function defaults(): array {
        return [
            'quality' => 80,
            'mode' => self::MODE_SAFE,
            'scope' => self::SCOPE_CONSERVATIVE,
            'batch_size' => 10,
            'min_size_kb' => 50,
            'keep_originals' => true,
            'delete_after_days' => 0,
            'strip_exif' => false,
            'convert_gif_animated' => false,
            'include_revisions' => false,
            'runtime_rewrite' => true,
            'rewrite_css_files' => false,
            'skip_meta_keys' => [
                '_wp_attached_file',
                '_wp_attachment_metadata',
                '_edit_lock',
                '_edit_last',
                '_wp_page_template',
                '_thumbnail_id',
                '_elementor_template_type',
            ],
            'exclude_paths' => [],
            'exclude_exts' => [],
            'min_dimension' => 0,
            'max_webp_mb' => 0,
        ];
    }

    public function get(string $key, $default = null) {
        $all = $this->getAll();

        if (array_key_exists($key, $all)) {
            return $all[$key];
        }

        $defaults = $this->defaults();

        return array_key_exists($key, $defaults) ? $defaults[$key] : $default;
    }

    public function getAll(): array {
        $stored = get_option(self::OPTION, []);
        if (!is_array($stored)) {
            $stored = [];
        }

        return wp_parse_args($stored, $this->defaults());
    }

    public function installDefaults(): void {
        if (get_option(self::OPTION, null) === null) {
            update_option(self::OPTION, $this->defaults());
        }
    }

    public function sanitize(array $input): array {
        $defaults = $this->defaults();

        $output = [];
        $output['quality'] = isset($input['quality']) ? max(1, min(100, (int) $input['quality'])) : $defaults['quality'];
        $output['mode'] = in_array($input['mode'] ?? '', [self::MODE_SAFE, self::MODE_NORMAL], true) ? $input['mode'] : self::MODE_SAFE;
        $output['scope'] = in_array($input['scope'] ?? '', [self::SCOPE_CONSERVATIVE, self::SCOPE_NORMAL, self::SCOPE_AGGRESSIVE], true) ? $input['scope'] : self::SCOPE_CONSERVATIVE;
        $output['batch_size'] = max(1, min(500, (int) ($input['batch_size'] ?? $defaults['batch_size'])));
        $output['min_size_kb'] = max(0, (int) ($input['min_size_kb'] ?? $defaults['min_size_kb']));
        $output['min_dimension'] = max(0, (int) ($input['min_dimension'] ?? $defaults['min_dimension']));
        $output['max_webp_mb'] = max(0, (int) ($input['max_webp_mb'] ?? $defaults['max_webp_mb']));
        $output['keep_originals'] = !empty($input['keep_originals']);
        $output['delete_after_days'] = in_array((int) ($input['delete_after_days'] ?? 0), [0, 7, 30, 90, 180, 365], true) ? (int) $input['delete_after_days'] : 0;
        $output['strip_exif'] = !empty($input['strip_exif']);
        $output['convert_gif_animated'] = !empty($input['convert_gif_animated']);
        $output['include_revisions'] = !empty($input['include_revisions']);
        $output['runtime_rewrite'] = !empty($input['runtime_rewrite']);
        $output['rewrite_css_files'] = !empty($input['rewrite_css_files']);

        $output['skip_meta_keys'] = [];
        if (!empty($input['skip_meta_keys']) && is_array($input['skip_meta_keys'])) {
            foreach ($input['skip_meta_keys'] as $key) {
                $key = sanitize_text_field((string) $key);
                if ($key !== '') {
                    $output['skip_meta_keys'][] = $key;
                }
            }
        }

        $output['exclude_paths'] = [];
        if (!empty($input['exclude_paths'])) {
            $raw = is_array($input['exclude_paths']) ? $input['exclude_paths'] : explode("\n", (string) $input['exclude_paths']);
            foreach ($raw as $path) {
                $path = trim(sanitize_text_field((string) $path));
                if ($path !== '') {
                    $output['exclude_paths'][] = $path;
                }
            }
        }

        $output['exclude_exts'] = [];
        if (!empty($input['exclude_exts'])) {
            $raw = is_array($input['exclude_exts']) ? $input['exclude_exts'] : explode(',', (string) $input['exclude_exts']);
            foreach ($raw as $ext) {
                $ext = strtolower(trim(preg_replace('/[^a-zA-Z0-9]/', '', (string) $ext)));
                if ($ext !== '') {
                    $output['exclude_exts'][] = $ext;
                }
            }
        }

        return $output;
    }

    public function save(array $input): void {
        update_option(self::OPTION, $this->sanitize($input));
    }

    public function isSafeMode(): bool {
        return $this->get('mode') === self::MODE_SAFE;
    }
}

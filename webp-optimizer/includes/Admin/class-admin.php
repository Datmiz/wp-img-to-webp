<?php

namespace WebPOptimizer\Admin;

use WebPOptimizer\Core\Capabilities;
use WebPOptimizer\Deletion\OriginalDeletionManager;
use WebPOptimizer\Queue\JobManager;
use WebPOptimizer\Queue\QueueProcessor;
use WebPOptimizer\Queue\Locks;
use WebPOptimizer\Rollback\RollbackManager;
use WebPOptimizer\Scanner\UsageScanner;
use WebPOptimizer\Settings\SettingsManager;

final class Admin {

    public const MENU_SLUG = 'webp-optimizer';
    public const NONCE = 'webpo_nonce';
    public const PAGE = 'webp-optimizer';

    private JobManager $jobManager;
    private SettingsManager $settings;

    public function __construct() {
        $this->jobManager = new JobManager();
        $this->settings = new SettingsManager();

        add_action('admin_menu', [$this, 'registerMenu']);
        add_action('admin_enqueue_scripts', [$this, 'enqueueAssets']);
        add_action('admin_post_webpo_save_settings', [$this, 'saveSettings']);
        add_action('wp_ajax_webpo_start_scan', [$this, 'ajaxStartScan']);
        add_action('wp_ajax_webpo_status', [$this, 'ajaxStatus']);
        add_action('wp_ajax_webpo_cancel_op', [$this, 'ajaxCancelOp']);
        add_action('wp_ajax_webpo_convert', [$this, 'ajaxConvert']);
        add_action('wp_ajax_webpo_dryrun', [$this, 'ajaxDryRun']);
        add_action('wp_ajax_webpo_rollback', [$this, 'ajaxRollback']);
        add_action('wp_ajax_webpo_schedule_delete', [$this, 'ajaxScheduleDelete']);
        add_action('wp_ajax_webpo_delete_now', [$this, 'ajaxDeleteNow']);
        add_action('wp_ajax_webpo_usages', [$this, 'ajaxUsages']);
        add_action('wp_ajax_webpo_preview', [$this, 'ajaxPreview']);
        add_action('wp_ajax_webpo_clear_logs', [$this, 'ajaxClearLogs']);
        add_action('wp_ajax_webpo_retry_failed', [$this, 'ajaxRetryFailed']);
        add_action('wp_ajax_webpo_delete_all', [$this, 'ajaxDeleteAll']);
    }

    public function registerMenu(): void {
        add_submenu_page(
            'upload.php',
            __('WebP Optimizer', 'webp-optimizer'),
            __('WebP Optimizer', 'webp-optimizer'),
            Capabilities::CAP,
            self::MENU_SLUG,
            [$this, 'renderPage']
        );
    }

    public function enqueueAssets(string $hook): void {
        if (strpos($hook, self::MENU_SLUG) === false) {
            return;
        }

        wp_enqueue_style('webpo-admin', WPEO_PLUGIN_URL . 'admin/css/admin.css', [], WPEO_VERSION);
        wp_enqueue_script('webpo-admin', WPEO_PLUGIN_URL . 'admin/js/admin.js', ['jquery'], WPEO_VERSION, true);

        wp_localize_script('webpo-admin', 'webpo', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce(self::NONCE),
            'i18n' => [
                'confirmConvert' => __('¿Convertir y reemplazar las imágenes seleccionadas?', 'webp-optimizer'),
                'confirmRollback' => __('¿Revertir la conversión de las imágenes seleccionadas?', 'webp-optimizer'),
                'confirmDelete' => __('Esta acción eliminará permanentemente los archivos originales seleccionados. Los WebP conservan su validez. ¿Continuar?', 'webp-optimizer'),
                'confirmCancel' => __('¿Cancelar la operación en curso?', 'webp-optimizer'),
                'started' => __('Operación iniciada', 'webp-optimizer'),
                'error' => __('Error', 'webp-optimizer'),
                'selectFirst' => __('Selecciona al menos una imagen.', 'webp-optimizer'),
            ],
        ]);
    }

    public function renderPage(): void {
        if (!Capabilities::currentUserCan()) {
            wp_die(esc_html__('No tienes permisos suficientes.', 'webp-optimizer'));
        }

        $tab = isset($_GET['tab']) ? sanitize_key($_GET['tab']) : 'dashboard';
        $allowed = ['dashboard', 'images', 'scan', 'usages', 'jobs', 'logs', 'settings', 'tools'];

        if (!in_array($tab, $allowed, true)) {
            $tab = 'dashboard';
        }

        $this->renderHeader($tab);

        switch ($tab) {
            case 'images':
                $this->renderImages();
                break;
            case 'scan':
                $this->renderScan();
                break;
            case 'usages':
                $this->renderUsages();
                break;
            case 'jobs':
                $this->renderJobs();
                break;
            case 'logs':
                $this->renderLogs();
                break;
            case 'settings':
                $this->renderSettings();
                break;
            case 'tools':
                $this->renderTools();
                break;
            default:
                $this->renderDashboard();
        }

        $this->renderFooter();
    }

    private function renderHeader(string $current): void {
        $tabs = [
            'dashboard' => __('Dashboard', 'webp-optimizer'),
            'images' => __('Imágenes', 'webp-optimizer'),
            'scan' => __('Escanear', 'webp-optimizer'),
            'usages' => __('Usos', 'webp-optimizer'),
            'jobs' => __('Operaciones', 'webp-optimizer'),
            'logs' => __('Logs', 'webp-optimizer'),
            'settings' => __('Ajustes', 'webp-optimizer'),
            'tools' => __('Herramientas', 'webp-optimizer'),
        ];

        $menuUrl = admin_url('admin.php?page=' . self::MENU_SLUG);
        ?>
        <div class="wrap webpo-wrap">
            <h1><?php esc_html_e('WebP Optimizer', 'webp-optimizer'); ?></h1>
            <h2 class="nav-tab-wrapper">
                <?php foreach ($tabs as $key => $label) : ?>
                    <a class="nav-tab <?php echo $current === $key ? 'nav-tab-active' : ''; ?>" href="<?php echo esc_url($menuUrl . '&tab=' . $key); ?>"><?php echo esc_html($label); ?></a>
                <?php endforeach; ?>
            </h2>
        <?php
    }

    private function renderFooter(): void {
        echo '</div>';
    }

    private function renderDashboard(): void {
        $stats = $this->jobManager->dashboardStats();
        $op = $this->jobManager->getActiveOp();
        $driver = (new \WebPOptimizer\Converter\ImageConverter())->driverName();

        require WPEO_PLUGIN_DIR . 'admin/views/dashboard.php';
    }

    private function renderImages(): void {
        $db = \WebPOptimizer\Database\DatabaseManager::instance();

        $filters = [
            'status' => isset($_GET['status']) ? sanitize_key($_GET['status']) : '',
            'ext' => isset($_GET['ext']) ? sanitize_key($_GET['ext']) : '',
            'search' => isset($_GET['s']) ? sanitize_text_field($_GET['s']) : '',
            'orphan' => isset($_GET['orphan']) ? (string) $_GET['orphan'] : '',
            'min_size' => isset($_GET['min_size']) ? (int) $_GET['min_size'] : 0,
            'max_size' => isset($_GET['max_size']) ? (int) $_GET['max_size'] : 0,
            'min_uses' => isset($_GET['min_uses']) ? (int) $_GET['min_uses'] : 0,
            'orderby' => isset($_GET['orderby']) ? sanitize_key($_GET['orderby']) : 'id',
            'order' => isset($_GET['order']) ? strtoupper(sanitize_key($_GET['order'])) : 'DESC',
            'include_sizes' => isset($_GET['sizes']) && $_GET['sizes'] === '1',
        ];

        $perPage = 25;
        $paged = isset($_GET['paged']) ? max(1, (int) $_GET['paged']) : 1;
        $offset = ($paged - 1) * $perPage;

        $rows = $this->jobManager->filesQuery($filters, $perPage, $offset);
        $total = $this->jobManager->filesCount($filters);
        $pages = (int) ceil($total / $perPage);

        $statuses = [
            'pending' => __('Pendiente', 'webp-optimizer'),
            'skipped' => __('Omitida', 'webp-optimizer'),
            'converted' => __('Convertida', 'webp-optimizer'),
            'replaced' => __('Reemplazo realizado', 'webp-optimizer'),
            'converting' => __('Procesando', 'webp-optimizer'),
            'replacing' => __('Reemplazando', 'webp-optimizer'),
            'failed' => __('Error', 'webp-optimizer'),
            'missing' => __('Inexistente', 'webp-optimizer'),
            'scheduled' => __('Pendiente de eliminación', 'webp-optimizer'),
            'deleted' => __('Original eliminada', 'webp-optimizer'),
            'rolled_back' => __('Revertida', 'webp-optimizer'),
        ];

        $usages = new UsageScanner();
        $usageCounts = [];
        $attachNames = [];

        foreach ($rows as $row) {
            $usageCounts[(int) $row->id] = $usages->countReferencesForFile((int) $row->id);
        }

        require WPEO_PLUGIN_DIR . 'admin/views/images.php';
    }

    private function renderScan(): void {
        $op = $this->jobManager->getActiveOp();
        $lastOps = $this->jobManager->latestOps(5);

        require WPEO_PLUGIN_DIR . 'admin/views/scan.php';
    }

    private function renderUsages(): void {
        $fileId = isset($_GET['file_id']) ? (int) $_GET['file_id'] : 0;
        $usages = new UsageScanner();
        $file = null;
        $refs = [];

        if ($fileId > 0) {
            $db = \WebPOptimizer\Database\DatabaseManager::instance();
            $file = $db->getRow("SELECT * FROM {$db->table('files')} WHERE id = %d", $fileId);
            $refs = $usages->referencesForFile($fileId, 1000);
        }

        require WPEO_PLUGIN_DIR . 'admin/views/usages.php';
    }

    private function renderJobs(): void {
        $ops = $this->jobManager->latestOps(50);

        require WPEO_PLUGIN_DIR . 'admin/views/jobs.php';
    }

    private function renderLogs(): void {
        $logger = new \WebPOptimizer\Logger\Logger();
        $level = isset($_GET['level']) ? sanitize_key($_GET['level']) : '';
        $search = isset($_GET['s']) ? sanitize_text_field($_GET['s']) : '';
        $paged = isset($_GET['paged']) ? max(1, (int) $_GET['paged']) : 1;
        $perPage = 50;
        $offset = ($paged - 1) * $perPage;

        $filters = [];
        if ($level !== '') {
            $filters['level'] = $level;
        }
        if ($search !== '') {
            $filters['search'] = $search;
        }

        $logs = $logger->query($filters, $perPage, $offset);
        $total = $logger->count($filters);
        $pages = (int) ceil($total / $perPage);

        require WPEO_PLUGIN_DIR . 'admin/views/logs.php';
    }

    private function renderSettings(): void {
        $settings = $this->settings->getAll();
        $driver = (new \WebPOptimizer\Converter\ImageConverter())->driverName();

        require WPEO_PLUGIN_DIR . 'admin/views/settings.php';
    }

    private function renderTools(): void {
        $deletion = new OriginalDeletionManager();
        $rollback = new RollbackManager();
        $db = \WebPOptimizer\Database\DatabaseManager::instance();

        $scheduled = $deletion->countScheduled();
        $reversible = (int) $db->getVar(
            "SELECT COUNT(*) FROM {$db->table('files')} WHERE status IN ('converted', 'replaced', 'scheduled')"
        );

        require WPEO_PLUGIN_DIR . 'admin/views/tools.php';
    }

    private function checkRequest(): void {
        check_ajax_referer(self::NONCE, 'nonce');

        if (!Capabilities::currentUserCan()) {
            wp_send_json_error(['message' => __('Sin permisos', 'webp-optimizer')], 403);
        }
    }

    public function ajaxStartScan(): void {
        $this->checkRequest();
        $opId = $this->jobManager->createOp(JobManager::TYPE_SCAN, 'real', 'all');
        $this->jobManager->updateOp($opId, ['op_cursor' => wp_json_encode(['phase' => 'attach', 'done' => 0, 'total' => 0])]);
        QueueProcessor::runNow();

        wp_send_json_success(['op_id' => $opId]);
    }

    public function ajaxStatus(): void {
        $this->checkRequest();
        $op = $this->jobManager->getActiveOp();
        $stats = $this->jobManager->dashboardStats();

        wp_send_json_success([
            'op' => $op,
            'stats' => $stats,
        ]);
    }

    public function ajaxCancelOp(): void {
        $this->checkRequest();
        $op = $this->jobManager->getActiveOp();
        if ($op) {
            $this->jobManager->updateOp((int) $op->id, [
                'status' => 'cancelled',
                'error' => 'cancelled_by_user',
                'finished_at' => \WebPOptimizer\Database\DatabaseManager::instance()->now(),
            ]);
        }

        wp_send_json_success();
    }

    public function ajaxConvert(): void {
        $this->checkRequest();

        $fileIds = isset($_POST['file_ids']) ? array_map('intval', (array) $_POST['file_ids']) : [];
        $all = !empty($_POST['all']);
        $mode = !empty($_POST['mode']) && $_POST['mode'] === 'dry' ? 'dry' : 'real';

        if ($all) {
            $opId = $this->jobManager->enqueueConvert([], true, $mode);
        } else {
            $opId = $this->jobManager->enqueueFilesByIds($fileIds, $mode);
        }

        QueueProcessor::runNow();

        wp_send_json_success(['op_id' => $opId]);
    }

    public function ajaxDryRun(): void {
        $this->checkRequest();
        $opId = $this->jobManager->enqueueDryRun(0);
        QueueProcessor::runNow();

        wp_send_json_success(['op_id' => $opId]);
    }

    public function ajaxRollback(): void {
        $this->checkRequest();

        $fileIds = isset($_POST['file_ids']) ? array_map('intval', (array) $_POST['file_ids']) : [];
        $all = !empty($_POST['all']);

        if ($all) {
            $opId = $this->jobManager->createRollbackOp([], true);
        } else {
            $opId = $this->jobManager->createRollbackFilesOp($fileIds);
        }

        QueueProcessor::runNow();

        wp_send_json_success(['op_id' => $opId]);
    }

    public function ajaxScheduleDelete(): void {
        $this->checkRequest();

        $fileIds = isset($_POST['file_ids']) ? array_map('intval', (array) $_POST['file_ids']) : [];
        $days = (int) $this->settings->get('delete_after_days');

        if ($this->settings->get('keep_originals') && $days === 0) {
            wp_send_json_error(['message' => __('La eliminación automática está desactivada. Actívala en Ajustes.', 'webp-optimizer')], 400);
        }

        $deletion = new OriginalDeletionManager();
        $scheduled = 0;
        foreach ($fileIds as $fileId) {
            $file = $deletion->getFile($fileId);
            if ($file) {
                $scheduled += $deletion->scheduleFile($fileId, $days);
            }
        }

        wp_send_json_success(['scheduled' => $scheduled]);
    }

    public function ajaxDeleteNow(): void {
        $this->checkRequest();

        $fileIds = isset($_POST['file_ids']) ? array_map('intval', (array) $_POST['file_ids']) : [];
        $deletion = new OriginalDeletionManager();
        $summary = ['deleted' => 0, 'failed' => 0, 'errors' => []];

        foreach ($fileIds as $fileId) {
            $result = $deletion->manualDelete($fileId);
            if ($result['success']) {
                $summary['deleted']++;
            } else {
                $summary['failed']++;
                $summary['errors'][] = $result['error'];
            }
        }

        if ($summary['failed'] > 0) {
            wp_send_json_success(['summary' => $summary, 'partial' => true]);
        } else {
            wp_send_json_success(['summary' => $summary]);
        }
    }

    public function ajaxUsages(): void {
        $this->checkRequest();

        $fileId = isset($_POST['file_id']) ? (int) $_POST['file_id'] : 0;
        $usages = new UsageScanner();
        $refs = $usages->referencesForFile($fileId, 1000);

        $grouped = [];
        foreach ($refs as $ref) {
            $grouped[] = $this->describeReference($ref);
        }

        wp_send_json_success(['usages' => $grouped]);
    }

    public function ajaxPreview(): void {
        $this->checkRequest();

        $fileId = isset($_POST['file_id']) ? (int) $_POST['file_id'] : 0;
        $db = \WebPOptimizer\Database\DatabaseManager::instance();
        $file = $db->getRow("SELECT * FROM {$db->table('files')} WHERE id = %d", $fileId);

        if (!$file) {
            wp_send_json_error(['message' => 'not_found']);
        }

        $uploads = wp_upload_dir();
        $srcAbs = trailingslashit((string) $uploads['basedir']) . $file->rel_path;
        $originalSize = (int) $file->file_size;

        $quality = (int) $this->settings->get('quality');

        if (!empty($file->webp_rel_path) && file_exists(trailingslashit((string) $uploads['basedir']) . $file->webp_rel_path)) {
            $webpAbs = trailingslashit((string) $uploads['basedir']) . $file->webp_rel_path;
            $webpSize = (int) @filesize($webpAbs);
            $webpData = $this->thumbnailDataUri($webpAbs);
        } else {
            $converter = new \WebPOptimizer\Converter\ImageConverter();
            $tmp = trailingslashit((string) $uploads['basedir']) . 'webpo-tmp';
            wp_mkdir_p($tmp);
            $tmpWebp = $tmp . '/preview-' . $fileId . '.webp';
            @unlink($tmpWebp);

            $result = $converter->convert($srcAbs, $tmpWebp, $quality, []);
            $webpSize = $result['success'] ? (int) $result['size'] : 0;
            $webpData = $result['success'] ? $this->thumbnailDataUri($tmpWebp) : '';
            @unlink($tmpWebp);
        }

        $pct = $originalSize > 0 && $webpSize > 0 ? round((($originalSize - $webpSize) / $originalSize) * 100, 1) : 0;

        wp_send_json_success([
            'original_url' => $file->url,
            'original_size' => $originalSize,
            'original_width' => (int) $file->width,
            'original_height' => (int) $file->height,
            'webp_size' => $webpSize,
            'webp_data' => $webpData,
            'savings_pct' => max(0, $pct),
            'quality' => $quality,
        ]);
    }

    private function thumbnailDataUri(string $abs): string {
        $info = @getimagesize($abs);
        if ($info === false) {
            return '';
        }

        $maxW = 400;
        $w = (int) $info[0];
        $h = (int) $info[1];

        if ($w === 0) {
            return '';
        }

        $scale = min(1, $maxW / $w);
        $nw = (int) ($w * $scale);
        $nh = (int) ($h * $scale);

        $src = @imagecreatefromstring((string) file_get_contents($abs));
        if (!$src) {
            return '';
        }

        $thumb = imagecreatetruecolor($nw, $nh);
        imagealphablending($thumb, false);
        imagesavealpha($thumb, true);
        imagecopyresampled($thumb, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
        imagedestroy($src);

        ob_start();
        imagewebp($thumb, null, 70);
        $data = ob_get_clean();
        imagedestroy($thumb);

        return $data !== false ? 'data:image/webp;base64,' . base64_encode($data) : '';
    }

    public function ajaxClearLogs(): void {
        $this->checkRequest();
        (new \WebPOptimizer\Logger\Logger())->clear();

        wp_send_json_success();
    }

    public function ajaxRetryFailed(): void {
        $this->checkRequest();
        $db = \WebPOptimizer\Database\DatabaseManager::instance();
        $n = $db->query(
            "UPDATE {$db->table('files')} SET status = 'pending', error = NULL, note = 'reintento' WHERE status = 'failed'"
        );

        wp_send_json_success(['retried' => $n]);
    }

    public function ajaxDeleteAll(): void {
        $this->checkRequest();

        $deletion = new OriginalDeletionManager();
        $db = \WebPOptimizer\Database\DatabaseManager::instance();

        $rows = $db->getResults(
            "SELECT id FROM {$db->table('files')} WHERE status IN ('converted', 'replaced', 'scheduled')"
        );

        $summary = ['deleted' => 0, 'failed' => 0, 'errors' => []];
        foreach ($rows as $row) {
            $result = $deletion->manualDelete((int) $row->id);
            if ($result['success']) {
                $summary['deleted']++;
            } else {
                $summary['failed']++;
                $summary['errors'][] = $result['error'];
            }
        }

        wp_send_json_success(['summary' => $summary]);
    }

    public function saveSettings(): void {
        if (!wp_verify_nonce($_POST['_wpnonce'] ?? '', self::NONCE) || !Capabilities::currentUserCan()) {
            wp_die(esc_html__('Verificación de seguridad fallida.', 'webp-optimizer'));
        }

        $this->settings->save((array) ($_POST['webpo'] ?? []));
        $this->locks()->clearAll();

        wp_safe_redirect(add_query_arg(['page' => self::MENU_SLUG, 'tab' => 'settings', 'updated' => '1'], admin_url('admin.php')));
        exit;
    }

    private function locks(): Locks {
        return new Locks();
    }

    private function describeReference(object $ref): array {
        $label = '';
        $link = '';

        switch ($ref->object_type) {
            case 'post':
                $post = get_post((int) $ref->object_id);
                $label = $post ? $post->post_title : '';
                $label = $label !== '' ? $label : ('#' . (int) $ref->object_id);
                $label .= ' [' . ($post ? $post->post_type : '') . ']';
                $link = $post ? get_edit_post_link((int) $ref->object_id) : '';
                break;
            case 'postmeta':
                $meta = get_post_meta_by_id((int) $ref->object_id);
                $postId = $meta ? $meta->post_id : 0;
                $post = $postId ? get_post($postId) : null;
                $label = ($post ? $post->post_title : '#post ' . $postId) . ' → meta: ' . $ref->col_or_key;
                $link = $postId ? get_edit_post_link($postId) : '';
                break;
            case 'option':
                $label = __('Opción', 'webp-optimizer') . ': ' . $ref->col_or_key;
                break;
            case 'term':
                $label = __('Término', 'webp-optimizer') . ': ' . $ref->col_or_key;
                break;
            case 'term_taxonomy':
                $label = __('Term taxonomía', 'webp-optimizer') . ': #' . (int) $ref->object_id;
                break;
            case 'termmeta':
                $label = __('Term meta', 'webp-optimizer') . ': ' . $ref->col_or_key;
                break;
            case 'usermeta':
                $label = __('User meta', 'webp-optimizer') . ': ' . $ref->col_or_key;
                break;
            case 'file':
                $label = __('Archivo en disco', 'webp-optimizer') . ': ' . basename((string) $ref->col_or_key);
                break;
            default:
                $label = $ref->object_type . ' #' . (int) $ref->object_id;
        }

        return [
            'label' => $label,
            'link' => $link,
            'field' => $ref->col_or_key,
            'type' => $ref->ref_type,
            'original' => $ref->original,
            'new' => $ref->new_value,
            'status' => $ref->status,
        ];
    }
}

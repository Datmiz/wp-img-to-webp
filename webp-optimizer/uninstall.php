<?php

defined('WP_UNINSTALL_PLUGIN') || exit;

require_once ABSPATH . 'wp-admin/includes/plugin.php';

if (!current_user_can('activate_plugins')) {
    return;
}

require_once __DIR__ . '/includes/bootstrap.php';

\WebPOptimizer\Database\Schema::instance()->drop();
\WebPOptimizer\Core\Capabilities::unregister();

delete_option(\WebPOptimizer\Settings\SettingsManager::OPTION);
delete_option(\WebPOptimizer\Database\Schema::DB_VERSION_KEY);

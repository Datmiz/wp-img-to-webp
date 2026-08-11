<?php

namespace WebPOptimizer\Core;

use WebPOptimizer\Admin\Admin;
use WebPOptimizer\CLI\Cli;
use WebPOptimizer\Queue\Scheduler;
use WebPOptimizer\Runtime\RuntimeRewriter;

final class Plugin {

    private static ?Plugin $instance = null;

    private bool $booted = false;

    public static function instance(): Plugin {
        if (self::$instance === null) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    public function boot(): void {
        if ($this->booted) {
            return;
        }
        $this->booted = true;

        load_plugin_textdomain(WPEO_TEXTDOMAIN, false, dirname(plugin_basename(WPEO_PLUGIN_FILE)) . '/languages');

        if (is_admin()) {
            new Admin();
        }

        $scheduler = new Scheduler();
        $scheduler->register();

        new RuntimeRewriter();

        if (defined('WP_CLI') && WP_CLI) {
            Cli::register();
        }
    }
}

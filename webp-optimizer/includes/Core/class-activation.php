<?php

namespace WebPOptimizer\Core;

use WebPOptimizer\Database\Schema;
use WebPOptimizer\Queue\Scheduler;
use WebPOptimizer\Settings\SettingsManager;

final class Activation {

    public static function activate(): void {
        Schema::instance()->create();
        Capabilities::register();

        $settings = new SettingsManager();
        $settings->installDefaults();

        Scheduler::scheduleCron();
        flush_rewrite_rules();
    }
}

<?php

namespace WebPOptimizer\Core;

use WebPOptimizer\Queue\Scheduler;

final class Deactivation {

    public static function deactivate(): void {
        Scheduler::clearCron();
        Capabilities::unregister();
    }
}

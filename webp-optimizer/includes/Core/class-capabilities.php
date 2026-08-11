<?php

namespace WebPOptimizer\Core;

final class Capabilities {

    public const CAP = 'webpo_manage';

    public static function register(): void {
        $admin = get_role('administrator');
        if ($admin instanceof \WP_Role) {
            $admin->add_cap(self::CAP);
        }
    }

    public static function currentUserCan(): bool {
        return current_user_can(self::CAP);
    }

    public static function unregister(): void {
        $admin = get_role('administrator');
        if ($admin instanceof \WP_Role) {
            $admin->remove_cap(self::CAP);
        }
    }
}

<?php

namespace WebPOptimizer\Queue;

final class Scheduler {

    public const CRON_TICK = 'webpo_cron_tick';
    public const CRON_DELETE = 'webpo_cron_delete';

    public function register(): void {
        add_filter('cron_schedules', [$this, 'addSchedules']);
        add_action(self::CRON_TICK, [QueueProcessor::class, 'tick']);
        add_action(self::CRON_DELETE, [QueueProcessor::class, 'deleteTick']);
    }

    public function addSchedules(array $schedules): array {
        $schedules['webpo_every_minute'] = [
            'interval' => MINUTE_IN_SECONDS,
            'display' => __('Cada minuto', 'webp-optimizer'),
        ];

        return $schedules;
    }

    public static function scheduleCron(): void {
        if (!wp_next_scheduled(self::CRON_TICK)) {
            wp_schedule_event(time(), 'webpo_every_minute', self::CRON_TICK);
        }
        if (!wp_next_scheduled(self::CRON_DELETE)) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', self::CRON_DELETE);
        }
    }

    public static function clearCron(): void {
        $tick = wp_next_scheduled(self::CRON_TICK);
        if ($tick) {
            wp_unschedule_event($tick, self::CRON_TICK);
        }
        $delete = wp_next_scheduled(self::CRON_DELETE);
        if ($delete) {
            wp_unschedule_event($delete, self::CRON_DELETE);
        }
    }
}

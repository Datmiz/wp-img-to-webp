<?php
/**
 * Autoloader PSR-4 para el namespace WebPOptimizer.
 */

defined('ABSPATH') || exit;

spl_autoload_register(
    static function (string $class): void {
        $prefix = 'WebPOptimizer\\';
        if (strncmp($prefix, $class, strlen($prefix)) !== 0) {
            return;
        }

        static $dirCache = [];

        $relative = substr($class, strlen($prefix));
        $parts = explode('\\', $relative);
        $last = array_pop($parts);

        $dir = WPEO_PLUGIN_DIR . 'includes/';

        foreach ($parts as $part) {
            if (!isset($dirCache[$dir])) {
                $dirCache[$dir] = @scandir($dir) ?: [];
            }

            $match = null;
            foreach ($dirCache[$dir] as $entry) {
                if ($entry === $part || strcasecmp($entry, $part) === 0) {
                    $match = $entry;
                    break;
                }
            }

            $dir .= ($match ?? $part) . '/';
        }

        $last = str_replace('_', '-', $last);
        $last = preg_replace('/([a-z0-9])([A-Z])/', '$1-$2', $last);
        $file = 'class-' . strtolower($last) . '.php';

        if (is_readable($dir . $file)) {
            require_once $dir . $file;
        }
    }
);

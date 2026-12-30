<?php

/**
 * Plugin Name: AAuth QQ
 * Description: QQ social login provider addon for AAuth.
 * Plugin URI: https://github.com/ddhq-projects/aauth
 * Version: 0.1.0
 * Requires at least: 6.4
 * Requires PHP: 8.2
 * Author: aauth contributors
 * License: GPL-2.0-or-later
 * Text Domain: aauth-qq
 *
 * @package AAuthQq
 */

declare(strict_types=1);

if (! defined('ABSPATH')) {
    exit;
}

define('AAUTH_QQ_VERSION', '0.1.0');
define('AAUTH_QQ_FILE', __FILE__);
define('AAUTH_QQ_PATH', plugin_dir_path(__FILE__));
define('AAUTH_QQ_URL', plugin_dir_url(__FILE__));

if (version_compare(PHP_VERSION, '8.2', '<')) {
    add_action('admin_notices', static function (): void {
        if (function_exists('current_user_can') && ! current_user_can('manage_options')) {
            return;
        }

        echo '<div class="notice notice-error"><p>' . esc_html__('AAuth QQ requires PHP 8.2 or newer. The addon was not loaded; AAuth core keeps working.', 'aauth-qq') . '</p></div>';
    });

    return;
}

spl_autoload_register(
    static function (string $class): void {
        $prefix = 'AAuthQq\\';

        if (! str_starts_with($class, $prefix)) {
            return;
        }

        $relative = substr($class, strlen($prefix));
        $file = AAUTH_QQ_PATH . 'src/' . str_replace('\\', '/', $relative) . '.php';

        if (is_readable($file)) {
            require $file;
        }
    }
);

\AAuthQq\Plugin::boot();

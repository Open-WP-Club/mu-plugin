<?php
/**
 * Minimal WordPress stand-ins so the pure logic of the MU plugins can be unit tested
 * without a WordPress install.
 */

define('ABSPATH', __DIR__ . '/');
define('MINUTE_IN_SECONDS', 60);
define('HOUR_IN_SECONDS', 3600);
define('DAY_IN_SECONDS', 86400);
define('WP_CONTENT_DIR', sys_get_temp_dir() . '/mu-tests-content');

$GLOBALS['mu_test_filters']    = [];
$GLOBALS['mu_test_transients'] = [];

function add_filter($hook, $callback = null, $priority = 10, $args = 1)
{
    $GLOBALS['mu_test_filters'][$hook][] = $callback;
    return true;
}

function add_action($hook, $callback = null, $priority = 10, $args = 1)
{
    return add_filter($hook, $callback, $priority, $args);
}

function apply_filters($hook, $value, ...$args)
{
    foreach ($GLOBALS['mu_test_filters'][$hook] ?? [] as $callback) {
        $value = $callback($value, ...$args);
    }
    return $value;
}

function get_transient($key)
{
    return $GLOBALS['mu_test_transients'][$key] ?? false;
}

function set_transient($key, $value, $ttl = 0)
{
    $GLOBALS['mu_test_transients'][$key] = $value;
    return true;
}

require_once dirname(__DIR__) . '/mu-plugins/000-helpers.php';

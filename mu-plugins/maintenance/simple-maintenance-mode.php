<?php

/**
 * A simple maintenance mode toggle with company branding
 *
 * Plugin name:       Simple Maintenance Mode
 * Plugin URI:        https://openwpclub.com
 * Description:       Simple maintenance mode that shows a branded page. Toggle by creating/deleting a .maintenance file in wp-content. Admins, wp-admin, wp-login, AJAX, WP-Cron and WP-CLI are never blocked. Drop a maintenance.php in wp-content to use your own template.
 * Requires at least: 6.6
 * Requires PHP:      7.4
 * Version:           1.1.0
 * Author:            OpenWP Club
 * License:           Apache-2.0
 * Text Domain:       simple-maintenance-mode
 */

defined('ABSPATH') or die();

add_action('init', 'mu_check_maintenance_mode', 1);

function mu_maintenance_mode_active(): bool
{
    return file_exists(WP_CONTENT_DIR . '/.maintenance');
}

/**
 * Requests that must keep working during maintenance.
 */
function mu_maintenance_request_is_exempt(): bool
{
    if (mu_is_cli_or_cron() || (defined('WP_INSTALLING') && WP_INSTALLING)) {
        return true;
    }

    if (is_admin() || wp_doing_ajax() || current_user_can('manage_options')) {
        return true;
    }

    $path = (string) wp_parse_url(isset($_SERVER['REQUEST_URI']) ? wp_unslash($_SERVER['REQUEST_URI']) : '', PHP_URL_PATH);
    $path = '/' . ltrim($path, '/');

    foreach (['/wp-login.php', '/wp-admin/', '/wp-cron.php'] as $prefix) {
        if (0 === strpos($path, $prefix) || (substr($prefix, -1) !== '/' && $path === $prefix)) {
            return true;
        }
    }

    return false;
}

function mu_check_maintenance_mode()
{
    if (!mu_maintenance_mode_active() || mu_maintenance_request_is_exempt()) {
        return;
    }

    mu_show_maintenance_page();
    exit;
}

function mu_show_maintenance_page()
{
    status_header(503);
    nocache_headers();
    header('Content-Type: text/html; charset=utf-8');
    header('Retry-After: ' . (int) apply_filters('mu_maintenance_retry_after', HOUR_IN_SECONDS));

    $custom = WP_CONTENT_DIR . '/maintenance.php';
    if (is_readable($custom)) {
        include $custom;
        return;
    }

    $site_name = get_bloginfo('name');
    $site_logo = get_site_icon_url(180) ?: 'data:image/svg+xml;base64,PHN2ZyB3aWR0aD0iNjQiIGhlaWdodD0iNjQiIHZpZXdCb3g9IjAgMCA2NCA2NCIgZmlsbD0ibm9uZSIgeG1sbnM9Imh0dHA6Ly93d3cudzMub3JnLzIwMDAvc3ZnIj4KPGNpcmNsZSBjeD0iMzIiIGN5PSIzMiIgcj0iMzIiIGZpbGw9IiMwMDczQUEiLz4KPHN2ZyB4PSIxNiIgeT0iMTYiIHdpZHRoPSIzMiIgaGVpZ2h0PSIzMiIgdmlld0JveD0iMCAwIDI0IDI0IiBmaWxsPSJ3aGl0ZSI+CjxwYXRoIGQ9Ik0yMC41IDExSDE5VjdDMTkgNS44OSAxOC4xIDUgMTcgNUgxMy41VjMuNUMxMy41IDIuNjcgMTIuODMgMiAxMiAyUzEwLjUgMi42NyAxMC41IDMuNVY1SDdDNS45IDUgNSA1Ljg5IDUgN1YxMUgzLjVDMi42NyAxMSAyIDExLjY3IDIgMTIuNVMyLjY3IDE0IDMuNSAxNEg1VjE4QzUgMTkuMTEgNS45IDIwIDcgMjBIMTcuNUMxOC4zMyAyMCAxOSAxOS4zMyAxOSAxOC41UzE4LjMzIDE3IDE3LjUgMTdIN1YxMUgyMC41QzIxLjMzIDExIDIyIDEwLjMzIDIyIDkuNVMyMS4zMyA4IDIwLjUgOFoiLz4KPC9zdmc+Cg==';
    $message   = apply_filters(
        'mu_maintenance_message',
        __("We're currently performing scheduled maintenance to improve your experience. We'll be back online shortly!", 'simple-maintenance-mode')
    );
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>

<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex,nofollow">
  <title><?php echo esc_html(sprintf(__('Maintenance - %s', 'simple-maintenance-mode'), $site_name)); ?></title>
  <style>
    * { box-sizing: border-box; margin: 0; padding: 0; }
    body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: #333; line-height: 1.6; min-height: 100vh; display: flex; align-items: center; justify-content: center; }
    .container { background: #fff; padding: 3rem; border-radius: 10px; box-shadow: 0 20px 40px rgba(0, 0, 0, .1); text-align: center; max-width: 500px; width: 90%; }
    .logo { width: 80px; height: 80px; margin: 0 auto 1.5rem; border-radius: 50%; }
    h1 { color: #2c3e50; margin-bottom: 1rem; font-size: 2rem; font-weight: 600; }
    .subtitle { color: #7f8c8d; margin-bottom: 2rem; font-size: 1.1rem; }
    .message { color: #34495e; margin-bottom: 2rem; }
    .spinner { margin: 2rem auto; width: 40px; height: 40px; border: 4px solid #f3f3f3; border-top: 4px solid #3498db; border-radius: 50%; animation: spin 1s linear infinite; }
    @keyframes spin { to { transform: rotate(360deg); } }
    @media (prefers-reduced-motion: reduce) { .spinner { animation: none; } }
  </style>
</head>

<body>
  <div class="container">
    <img src="<?php echo esc_url($site_logo); ?>" alt="<?php echo esc_attr($site_name); ?>" class="logo">
    <h1><?php echo esc_html($site_name); ?></h1>
    <div class="subtitle"><?php esc_html_e('Under Maintenance', 'simple-maintenance-mode'); ?></div>
    <div class="message"><?php echo esc_html($message); ?></div>
    <div class="spinner" aria-hidden="true"></div>
  </div>
</body>

</html>
<?php
}

// Admin notice while maintenance mode is active
add_action('admin_notices', 'mu_maintenance_mode_admin_notice');

function mu_maintenance_mode_admin_notice()
{
    if (!mu_maintenance_mode_active() || !current_user_can('manage_options')) {
        return;
    }

    echo '<div class="notice notice-warning"><p>';
    echo '<strong>Maintenance Mode is ACTIVE</strong> - Your site shows a maintenance page to visitors. ';
    echo 'To disable: delete the <code>.maintenance</code> file from <code>wp-content/</code>';
    echo '</p></div>';
}

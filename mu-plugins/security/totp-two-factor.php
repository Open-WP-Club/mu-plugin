<?php

/**
 * Authenticator-app (TOTP) two-factor authentication
 *
 * Plugin name:       TOTP Two-Factor Authentication
 * Plugin URI:        https://openwpclub.com
 * Description:       Lets users enrol an authenticator app (Google Authenticator, Aegis, 1Password...) from their profile. Enrolled users must enter a 6-digit code at login; 8 one-time recovery codes are provided. Replaces the e-mail OTP for enrolled users. No third-party services are contacted.
 * Requires at least: 6.6
 * Requires PHP:      8.2
 * Version:           1.0.0
 * Author:            OpenWP Club
 * License:           Apache-2.0
 * Text Domain:       totp-two-factor
 */

defined('ABSPATH') or die();

const MU_TOTP_SECRET_META   = 'mu_totp_secret';
const MU_TOTP_PENDING_META  = 'mu_totp_pending';
const MU_TOTP_LAST_META     = 'mu_totp_last_step';
const MU_TOTP_RECOVERY_META = 'mu_totp_recovery';

function mu_totp_base32_encode(string $bytes): string
{
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $bits     = '';
    foreach (str_split($bytes) as $char) {
        $bits .= str_pad(decbin(ord($char)), 8, '0', STR_PAD_LEFT);
    }

    $out = '';
    foreach (str_split($bits, 5) as $chunk) {
        $out .= $alphabet[bindec(str_pad($chunk, 5, '0'))];
    }

    return $out;
}

function mu_totp_base32_decode(string $encoded): string
{
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $bits     = '';
    foreach (str_split(strtoupper(preg_replace('/[^A-Za-z2-7]/', '', $encoded))) as $char) {
        $bits .= str_pad(decbin(strpos($alphabet, $char)), 5, '0', STR_PAD_LEFT);
    }

    $out = '';
    foreach (str_split($bits, 8) as $byte) {
        if (8 === strlen($byte)) {
            $out .= chr(bindec($byte));
        }
    }

    return $out;
}

function mu_totp_code(string $secret, int $step): string
{
    $hash   = hash_hmac('sha1', pack('N*', 0) . pack('N*', $step), mu_totp_base32_decode($secret), true);
    $offset = ord($hash[19]) & 0xf;
    $value  = (
        ((ord($hash[$offset]) & 0x7f) << 24)
        | ((ord($hash[$offset + 1]) & 0xff) << 16)
        | ((ord($hash[$offset + 2]) & 0xff) << 8)
        | (ord($hash[$offset + 3]) & 0xff)
    ) % 1000000;

    return str_pad((string) $value, 6, '0', STR_PAD_LEFT);
}

/**
 * Check a code against the secret (±1 step of clock drift).
 *
 * @return int|false The matched time step, or false.
 */
function mu_totp_match(string $secret, string $code)
{
    $code    = preg_replace('/\s+/', '', $code);
    $current = (int) floor(time() / 30);

    if (!preg_match('/^\d{6}$/', $code)) {
        return false;
    }

    for ($i = -1; $i <= 1; $i++) {
        if (hash_equals(mu_totp_code($secret, $current + $i), $code)) {
            return $current + $i;
        }
    }

    return false;
}

function mu_totp_enabled(int $user_id): bool
{
    return '' !== (string) get_user_meta($user_id, MU_TOTP_SECRET_META, true);
}

// Enrolled users use the app instead of the e-mailed code.
add_filter(
    'mu_2fa_required',
    static function ($required, $user) {
        return ($user instanceof WP_User && mu_totp_enabled((int) $user->ID)) ? false : $required;
    },
    10,
    2
);

/**
 * Verify the code at login. WordPress runs this filter before it checks the
 * password, so the password is verified here first.
 */
add_filter(
    'wp_authenticate_user',
    static function ($user, string $password) {
        if (is_wp_error($user) || !mu_totp_enabled((int) $user->ID)) {
            return $user;
        }

        if (!wp_check_password($password, $user->user_pass, $user->ID)) {
            return $user;
        }

        $code = isset($_POST['mu_totp_code']) ? trim((string) wp_unslash($_POST['mu_totp_code'])) : '';
        if ('' === $code) {
            return new WP_Error('mu_totp_required', __('<strong>Error:</strong> Enter the code from your authenticator app.', 'totp-two-factor'));
        }

        $secret = (string) get_user_meta($user->ID, MU_TOTP_SECRET_META, true);
        $step   = mu_totp_match($secret, $code);

        if (false !== $step && $step > (int) get_user_meta($user->ID, MU_TOTP_LAST_META, true)) {
            update_user_meta($user->ID, MU_TOTP_LAST_META, $step); // A code works only once.
            return $user;
        }

        // Recovery code (single use).
        $normalized = strtolower(preg_replace('/[^a-z0-9]/i', '', $code));
        $hashes     = (array) get_user_meta($user->ID, MU_TOTP_RECOVERY_META, true);
        foreach ($hashes as $i => $hash) {
            if (is_string($hash) && 8 === strlen($normalized) && wp_check_password($normalized, $hash)) {
                unset($hashes[$i]);
                update_user_meta($user->ID, MU_TOTP_RECOVERY_META, array_values($hashes));
                return $user;
            }
        }

        return new WP_Error('mu_totp_invalid', __('<strong>Error:</strong> Invalid authentication code.', 'totp-two-factor'));
    },
    15,
    2
);

add_action(
    'login_form',
    static function () {
        echo '<p><label for="mu_totp_code">' . esc_html__('Authentication code (only if you enabled an authenticator app)', 'totp-two-factor')
            . '<br><input class="input" type="text" id="mu_totp_code" name="mu_totp_code" autocomplete="one-time-code" inputmode="numeric" maxlength="12" size="20"></label></p>';
    }
);

/* ---------- Profile UI ---------- */

function mu_totp_recovery_codes(): array
{
    $codes = [];
    for ($i = 0; $i < 8; $i++) {
        $codes[] = strtolower(bin2hex(random_bytes(4)));
    }

    return $codes;
}

function mu_totp_render_profile(WP_User $user): void
{
    $own = get_current_user_id() === $user->ID;
    if (!$own) {
        // Administrators may reset another user's 2FA but never see secrets.
        if (!current_user_can('edit_user', $user->ID) || !mu_totp_enabled($user->ID)) {
            return;
        }
    }

    echo '<h2>' . esc_html__('Authenticator app (2FA)', 'totp-two-factor') . '</h2><table class="form-table"><tr><th>' . esc_html__('Status', 'totp-two-factor') . '</th><td>';
    wp_nonce_field('mu_totp_profile', 'mu_totp_nonce');

    if (mu_totp_enabled($user->ID)) {
        echo '<p><strong>' . esc_html__('Enabled', 'totp-two-factor') . '</strong> &mdash; '
            . esc_html(sprintf(__('%d recovery codes left.', 'totp-two-factor'), count(array_filter((array) get_user_meta($user->ID, MU_TOTP_RECOVERY_META, true))))) . '</p>';
        echo '<label><input type="checkbox" name="mu_totp_disable" value="1"> ' . esc_html__('Disable the authenticator app', 'totp-two-factor') . '</label>';
    } elseif ($own) {
        $pending = (string) get_user_meta($user->ID, MU_TOTP_PENDING_META, true);
        if (!$pending) {
            $pending = mu_totp_base32_encode(random_bytes(20));
            update_user_meta($user->ID, MU_TOTP_PENDING_META, $pending);
        }

        $uri = sprintf(
            'otpauth://totp/%s:%s?secret=%s&issuer=%s&digits=6&period=30',
            rawurlencode(get_bloginfo('name')),
            rawurlencode($user->user_login),
            $pending,
            rawurlencode(get_bloginfo('name'))
        );

        echo '<p>' . esc_html__('Add this key to your authenticator app, then enter the 6-digit code it shows.', 'totp-two-factor') . '</p>';
        echo '<p><code style="font-size:1.2em;letter-spacing:.1em">' . esc_html(implode(' ', str_split($pending, 4))) . '</code></p>';
        echo '<p><a href="' . esc_url($uri, ['otpauth']) . '">' . esc_html__('Open in authenticator app', 'totp-two-factor') . '</a></p>';
        echo '<p><input type="text" name="mu_totp_verify" inputmode="numeric" maxlength="6" autocomplete="off" placeholder="123456"></p>';
    }

    $fresh = get_transient('mu_totp_fresh_' . $user->ID);
    if ($own && is_array($fresh)) {
        delete_transient('mu_totp_fresh_' . $user->ID);
        echo '<div class="notice notice-warning inline"><p><strong>' . esc_html__('Recovery codes (shown once):', 'totp-two-factor') . '</strong></p><p><code>'
            . esc_html(implode('  ', $fresh)) . '</code></p></div>';
    }

    echo '</td></tr></table>';
}

add_action('show_user_profile', 'mu_totp_render_profile');
add_action('edit_user_profile', 'mu_totp_render_profile');

function mu_totp_save_profile(int $user_id): void
{
    if (
        !current_user_can('edit_user', $user_id)
        || empty($_POST['mu_totp_nonce'])
        || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['mu_totp_nonce'])), 'mu_totp_profile')
    ) {
        return;
    }

    if (!empty($_POST['mu_totp_disable'])) {
        delete_user_meta($user_id, MU_TOTP_SECRET_META);
        delete_user_meta($user_id, MU_TOTP_RECOVERY_META);
        delete_user_meta($user_id, MU_TOTP_LAST_META);
        return;
    }

    if (get_current_user_id() !== $user_id || empty($_POST['mu_totp_verify'])) {
        return;
    }

    $pending = (string) get_user_meta($user_id, MU_TOTP_PENDING_META, true);
    $step    = $pending ? mu_totp_match($pending, sanitize_text_field(wp_unslash($_POST['mu_totp_verify']))) : false;

    if (false === $step) {
        add_filter('user_profile_update_errors', static function ($errors) {
            $errors->add('mu_totp_bad_code', __('The authenticator code was not valid. Scan the key again and retry.', 'totp-two-factor'));
        });
        return;
    }

    $codes = mu_totp_recovery_codes();
    update_user_meta($user_id, MU_TOTP_SECRET_META, $pending);
    update_user_meta($user_id, MU_TOTP_LAST_META, $step);
    update_user_meta($user_id, MU_TOTP_RECOVERY_META, array_map('wp_hash_password', $codes));
    delete_user_meta($user_id, MU_TOTP_PENDING_META);
    set_transient('mu_totp_fresh_' . $user_id, $codes, 5 * MINUTE_IN_SECONDS);
}

add_action('personal_options_update', 'mu_totp_save_profile');
add_action('edit_user_profile_update', 'mu_totp_save_profile');

<?php

/**
 * Two-factor authentication via email OTP
 *
 * Plugin name:       Two-Factor Email OTP
 * Plugin URI:        https://openwpclub.com
 * Description:       Adds a second authentication step after a successful password login. A 6-digit code is emailed to the user; the session is not created until the code is verified. Codes are stored hashed, limited to 5 attempts, and work with both username and e-mail logins.
 * Requires at least: 6.6
 * Requires PHP:      7.4
 * Version:           1.3.0
 * Author:            OpenWP Club
 * License:           Apache-2.0
 * Text Domain:       two-factor-email-otp
 */

defined('ABSPATH') or die();

const MU_2FA_MAX_ATTEMPTS = 5;
const MU_2FA_TTL          = 10 * MINUTE_IN_SECONDS;

/**
 * Obfuscate an email address for display (e.g. "ab***@example.com").
 */
function mu_2fa_obfuscate_email(string $email): string
{
    $parts = explode('@', $email, 2);
    return substr($parts[0], 0, 2) . '***@' . ($parts[1] ?? '');
}

/**
 * Resolve a login form identifier (username or e-mail) to a user.
 */
function mu_2fa_resolve_user(string $identifier)
{
    $identifier = trim($identifier);
    if ('' === $identifier) {
        return false;
    }

    $user = get_user_by('login', $identifier);
    if (!$user && is_email($identifier)) {
        $user = get_user_by('email', $identifier);
    }

    return $user;
}

function mu_2fa_key(int $user_id): string
{
    return 'mu_2fa_' . $user_id;
}

function mu_2fa_hash(string $value): string
{
    return hash_hmac('sha256', $value, wp_salt('auth'));
}

/**
 * Remember (for this request only) which user passed the OTP check, so step 2
 * can tell a verified code from a merely submitted one.
 */
function mu_2fa_verified(?int $set = null): ?int
{
    static $verified = null;
    if (null !== $set) {
        $verified = $set;
    }

    return $verified;
}

function mu_2fa_clear_cookie(): void
{
    setcookie('mu_otp_tok', '', time() - 3600, COOKIEPATH, COOKIE_DOMAIN, is_ssl(), true);
}

/**
 * Step 1 (early authenticate filter): If an OTP token cookie + code are present,
 * verify them and return the user, bypassing password re-entry.
 */
add_filter(
    'authenticate',
    static function ($user, $username, $password) {
        if (empty($username) || empty($_POST['mu_otp_code']) || empty($_COOKIE['mu_otp_tok'])) {
            return $user;
        }

        $error = new WP_Error(
            'mu_otp_invalid',
            __('<strong>Error:</strong> Invalid or expired verification code. Please log in again.', 'two-factor-email-otp')
        );

        $account = mu_2fa_resolve_user((string) $username);
        if (!$account) {
            return $error;
        }

        $key    = mu_2fa_key((int) $account->ID);
        $stored = get_transient($key);

        if (!is_array($stored) || !isset($stored['token'], $stored['otp'])) {
            return $error;
        }

        $token = sanitize_text_field(wp_unslash($_COOKIE['mu_otp_tok']));
        $code  = trim((string) wp_unslash($_POST['mu_otp_code']));

        if (
            hash_equals($stored['token'], mu_2fa_hash($token))
            && hash_equals($stored['otp'], mu_2fa_hash($code))
        ) {
            delete_transient($key);
            mu_2fa_clear_cookie();
            mu_2fa_verified((int) $account->ID);
            return $account;
        }

        // Wrong code: count the attempt and burn the code after too many.
        $stored['attempts'] = (int) ($stored['attempts'] ?? 0) + 1;
        if ($stored['attempts'] >= MU_2FA_MAX_ATTEMPTS) {
            delete_transient($key);
            mu_2fa_clear_cookie();
        } else {
            set_transient($key, $stored, MU_2FA_TTL);
        }

        return $error;
    },
    5,
    3
);

/**
 * Step 2: After password is verified, generate and email the OTP instead of completing the login.
 */
add_filter(
    'wp_authenticate_user',
    static function ($user, string $password) {
        if (is_wp_error($user)) {
            return $user;
        }

        // Allow bypassing 2FA for specific users via filter
        if (!apply_filters('mu_2fa_required', true, $user)) {
            return $user;
        }

        // Step 1 verified the code for this very user: let the login through.
        if (mu_2fa_verified() === (int) $user->ID) {
            return $user;
        }

        // WordPress runs this filter BEFORE it checks the password. Only continue
        // when the password is right, otherwise anyone could trigger OTP e-mails
        // (and wrong passwords must keep producing core's normal error).
        if (!wp_check_password($password, $user->user_pass, $user->ID)) {
            return $user;
        }

        // A code was submitted but did not verify: never fall through to issuing
        // a fresh code, which would reset the attempt counter.
        if (!empty($_POST['mu_otp_code'])) {
            return new WP_Error(
                'mu_otp_invalid',
                __('<strong>Error:</strong> Invalid or expired verification code. Please log in again.', 'two-factor-email-otp')
            );
        }

        // Do not let a password-guessing client turn this into a mail bomb.
        if (mu_rate_limit_hit('2fa_mail', (string) $user->ID, MU_2FA_TTL) > 5) {
            return new WP_Error(
                'mu_otp_throttled',
                __('<strong>Error:</strong> Too many verification codes requested. Please wait a few minutes.', 'two-factor-email-otp')
            );
        }

        $otp   = sprintf('%06d', random_int(0, 999999));
        $token = bin2hex(random_bytes(16));

        set_transient(mu_2fa_key((int) $user->ID), [
            'otp'      => mu_2fa_hash($otp),
            'token'    => mu_2fa_hash($token),
            'attempts' => 0,
        ], MU_2FA_TTL);

        setcookie('mu_otp_tok', $token, time() + MU_2FA_TTL, COOKIEPATH, COOKIE_DOMAIN, is_ssl(), true);

        wp_mail(
            $user->user_email,
            sprintf('[%s] %s', get_bloginfo('name'), __('Login verification code', 'two-factor-email-otp')),
            sprintf(
                "%s\n\n%s\n\n%s",
                __('Your verification code is:', 'two-factor-email-otp'),
                $otp,
                __('This code expires in 10 minutes. If you did not attempt to log in, please ignore this email.', 'two-factor-email-otp')
            )
        );

        return new WP_Error(
            'mu_otp_sent',
            sprintf(
                __('<strong>Check your email.</strong> A 6-digit code was sent to %s. Enter it below.', 'two-factor-email-otp'),
                esc_html(mu_2fa_obfuscate_email($user->user_email))
            )
        );
    },
    20,
    2
);

/**
 * Inject the OTP input field into the login form when a token cookie is present.
 */
add_action(
    'login_form',
    static function () {
        if (empty($_COOKIE['mu_otp_tok'])) {
            return;
        }
        echo '<p>
            <label for="mu_otp_code">'
            . esc_html__('Verification Code', 'two-factor-email-otp')
            . '<br><input class="input" type="text" id="mu_otp_code" name="mu_otp_code"
                autocomplete="one-time-code" inputmode="numeric" pattern="[0-9]{6}"
                maxlength="6" size="20" placeholder="' . esc_attr__('6-digit code', 'two-factor-email-otp') . '">
            </label>
        </p>';
    },
    10,
    0
);

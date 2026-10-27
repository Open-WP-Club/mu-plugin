# OpenWPClub's MU Plugins

**MU (Must-Use) Plugins** are a special type of WordPress plugin that:

- **Always active** - Cannot be deactivated from the WordPress admin
- **Load automatically** - No activation required
- **Load early** - Before regular plugins and themes
- **No built-in updates** - WordPress does not update them by itself (see [Automatic updates](#automatic-updates) below)
- **Single files only** - Each plugin must be a single PHP file (no subdirectories)

## Two ways to use it

**You do not need to install everything.** Pick the approach that fits you:

1. **Pick only what you need (recommended).** Copy just the plugin files you want straight into `wp-content/mu-plugins/` (flat, no sub-folders). WordPress loads every `.php` file in that folder by itself, so **the autoloader is not needed**.
2. **Use the whole collection.** Copy the entire `mu-plugins/` folder, including `000-autoloader.php`, and switch off what you do not want with `MU_DISABLED_PLUGINS` in `wp-config.php` (see [Configuration](#configuration)). WordPress only reads files at the top level of `mu-plugins/`, so the autoloader is what makes the category sub-folders work.

**About `000-helpers.php`:** about 100 plugins are fully standalone. The rest (security logging, alerts, rate limits, the new monitoring plugins) call shared functions from `000-helpers.php`, so copy that file too if you use any of them. If a plugin needs it and it is missing, you will get a "call to undefined function `mu_...`" error. It loads on its own from the top level, no autoloader required.

## ⚠️ Important: Read Before Using

Every plugin loads automatically, and each one changes WordPress behavior in a specific way. If you take the whole collection, some plugins will change things you may not expect, for example blocking plugin installs, disabling comments, RSS or search, or blocking e-mail on non-production sites. Before going live:

1. **Skim the plugin list below** and disable what does not apply to you
2. **Only keep plugins that solve problems you actually have**
3. **Test on a staging site first** before deploying to production
4. **Consider your specific use case** - what works for one site may break another

## Installation Instructions

Upload your chosen files to `wp-content/mu-plugins/` (see above). **Zero configuration is required.** With the autoloader, every PHP file in the sub-folders is loaded; to skip some, delete them or list them in `MU_DISABLED_PLUGINS` (which only works with the autoloader).

## How It Works

1. The autoloader scans all subdirectories
2. Loads every `.php` file it finds (except those you disabled)
3. No configuration needed

**Don't want a plugin?** Delete it, or list it in `MU_DISABLED_PLUGINS` (below) so updates do not bring it back.
**Don't want a category?** Delete the folder, or list the folder name in `MU_DISABLED_PLUGINS`.

A plugin that throws an error while loading is skipped and reported in the admin instead of taking the whole site down.

## Automatic updates

WordPress never updates MU-plugins, so normally you would have to copy new versions by hand. Our own [**plugin-hub**](https://github.com/Open-WP-Club/plugin-hub/) plugin takes care of this: it automatically keeps the MU plugins from this collection up to date, so you do not have to renew them manually.

## Updating the Plugin List

Run `node scripts/update-plugin-list.mjs` after changing plugin headers. Pull requests verify that the generated table is current; pushes to `main` or `master` update and commit it automatically.

## Security.txt Configuration

The Security.txt Provider is intentionally inactive until a public security contact is configured in `wp-config.php`:

```php
define('MU_SECURITY_CONTACT', 'mailto:security@example.com');
define('MU_SECURITY_EXPIRES', '2027-08-01T00:00:00Z'); // Optional; defaults to 180 days ahead.
define('MU_SECURITY_POLICY', 'https://example.com/security-policy'); // Optional.
define('MU_SECURITY_LANGUAGES', 'en, bg'); // Optional; defaults to en.
```

`MU_SECURITY_CONTACT` may also be an array of `mailto:` and HTTPS contacts. The resulting file is available at `/.well-known/security.txt`.

## Configuration

Everything is configured from `wp-config.php`; nothing is stored in the database except reports and logs.

```php
// Skip plugins without deleting files (file name without .php, or a whole category).
define('MU_DISABLED_PLUGINS', ['security/two-factor-email-otp', 'performance']);

// One place for most settings. Keys are lowercase; each also works as a MU_<KEY> constant.
define('MU_CONFIG', [
    'cleanup_mode'          => 'report',             // report | trash | delete (cleanup plugins)
    'trusted_proxies'       => ['10.0.0.5'],         // addresses of YOUR reverse proxy / load balancer
    'trusted_proxy_header'  => 'HTTP_CF_CONNECTING_IP',
    'alert_email_to'        => 'ops@example.com',
    'alert_webhook'         => 'https://hooks.slack.com/services/...', // Slack, Mattermost or Discord
    'smtp_host'             => 'smtp.example.com',   // see smtp-config
    'wc_min_order'          => 20,                   // see wc-minimum-order-amount
]);
```

The visitor IP always comes from `REMOTE_ADDR`. A proxy header such as `X-Forwarded-For` is trusted **only** when `REMOTE_ADDR` is listed in `trusted_proxies`, so it cannot be forged by visitors.

### Settings reference

| Key / constant | Used by | Default |
|---|---|---|
| `cleanup_mode` / `MU_CLEANUP_MODE` | all cleanup plugins | `report` |
| `trusted_proxies`, `trusted_proxy_header` | every IP-based plugin | none |
| `alert_email`, `alert_email_to`, `alert_webhook` | file monitor, checksum verifier, card-testing, login alerts, ... | admin e-mail |
| `private_dir` | 404 logger, slow query log, DB backups | `wp-content/mu-private` |
| `login_spike_threshold`, `login_spike_window` | failed-login-notifier | 20 failures / 10 min |
| `csp_policy` | csp-report-only | permissive baseline |
| `card_test_attempts`, `card_test_failures`, `card_test_block_seconds` | wc-card-testing-protection | 8 / 3 / 3600 |
| `hosting_blocklist_mode`, `hosting_allowed_plugins` | hosting-disallowed-plugins | `enforce`, none |
| `slow_query_log`, `slow_query_ms` | slow-query-logger | off, 100 |
| `staging_email`, `staging_email_allow` | staging-email-interception | block mail |
| `backup_max_mb`, `backup_keep` | backup-before-update | 512, 3 |
| `as_retention_days`, `as_time_limit`, `as_batch_size`, `as_concurrent_batches` | tune-action-scheduler | 7, 30, 50, 2 |
| `smtp_host`, `smtp_port`, `smtp_secure`, `smtp_user`, `smtp_pass`, `smtp_from`, `smtp_from_name` | smtp-config | inactive until `smtp_host` is set |
| `wc_min_order` | wc-minimum-order-amount | inactive (0) |
| `login_success_after_failures` | failed-login-notifier | 3 |
| `preload_assets` | preload-critical-assets | none |
| `debug_bar` | debug-bar-lite | on outside production |

**Web server note:** log and backup folders are protected with `.htaccess`/`web.config`. nginx ignores both, so deny `/wp-content/mu-private/` in the server config or point `private_dir` outside the web root.

### Plugins that need `000-helpers.php`

All other plugins are standalone. These 27 call the shared helpers, so copy `000-helpers.php` with them:

- **admin:** smtp-config
- **development:** debug-bar-lite, slow-query-logger, staging-email-interception
- **maintenance:** backup-before-update, hosting-disallowed-plugins, simple-maintenance-mode
- **performance:** object-cache-health, preload-critical-assets
- **security:** 404-logger, core-checksum-verifier, csp-report-only, debug-exposure-check, disable-user-enumeration, failed-login-notifier, file-integrity-monitor, limit-login-attempts, limit-password-reset-attempts, login-honeypot, rest-api-rate-limiting, trusted-ip-allowlist, two-factor-email-otp
- **woocommerce:** tune-action-scheduler, wc-card-testing-protection, wc-minimum-order-amount, wc-session-cleaner, wc-stock-sync-alert

### Plugins that do nothing until configured

smtp-config (`smtp_host`), wc-minimum-order-amount (`wc_min_order`), preload-critical-assets (`preload_assets`), slow-query-logger (`slow_query_log` = true), security-txt (`MU_SECURITY_CONTACT`, see below).

### Plugins that overlap

These pairs are intentionally separate, with different scope; pick what fits:

| Plugins | How they relate |
|---|---|
| Simple Maintenance Mode / Scheduled Maintenance Window | Manual toggle via `.maintenance` file vs. automatic time window. |
| Disable RSS Feeds / Clean Head Output | The first redirects feed URLs; the second only removes the discovery tags. Safe together. |
| Disable User Enumeration / REST API Rate Limiting | Different surfaces (author archives and `?author=` vs. REST traffic). |
| Two-Factor Email OTP / TOTP Two-Factor | Users with an authenticator app skip the e-mail code automatically. |
| File Integrity Monitor / Core & Plugin Checksum Verifier | The monitor sees *changes*; the verifier compares with official checksums and also catches files that were already modified. |
| Block PHP Execution in Uploads / Block Dangerous Uploads | Server rule for files already there vs. rejecting bad files on upload. |

## Development

```bash
composer install
composer test      # PHPUnit (helpers, TOTP against the RFC 6238 vectors)
composer cs        # PHPCS safety checks
composer headers   # every plugin needs valid headers, an Apache-2.0 license and an ABSPATH guard
```

<!-- PLUGIN_LIST_START -->
| Plugin Name | Description | Version | WP | PHP |
|---|---|---:|---:|---:|
| [404 Logger](mu-plugins/security/404-logger.php) | Logs 404 errors to a protected file for security monitoring and broken link detection. IP addresses are anonymized for GDPR compliance, writes are rate-limited per IP and log files are size-capped and rotated. | 1.1.0 | 6.6+ | 7.4+ |
| [Activity Audit Log](mu-plugins/security/activity-audit-log.php) | Keeps a small privacy-aware audit trail of critical user, settings, login, and software update events. | 1.0.0 | 6.6+ | 7.4+ |
| [Add Footer Signature](mu-plugins/admin/add-footer-signature.php) | Adds a developer signature comment to the website footer for attribution and contact purposes. | 1.0.0 | 6.6+ | 7.4+ |
| [Admin Bar Cleanup](mu-plugins/admin/admin-bar-cleanup.php) | Removes the WordPress logo menu, the comments bubble, the Customize link and the "Howdy" greeting from the admin bar. Hides the admin bar on the frontend for users without edit capabilities (customers, subscribers). | 1.0.0 | 6.6+ | 7.4+ |
| [Admin Color Scheme Lockdown](mu-plugins/admin/admin-color-scheme-lockdown.php) | Forces a single admin colour scheme for all users. Useful for white-label admin panels. Set MU_ADMIN_COLOR_SCHEME to any built-in slug (default, light, blue, coffee, ectoplasm, midnight, ocean, sunrise). | 1.0.0 | 6.6+ | 7.4+ |
| [Admin Footer Info](mu-plugins/admin/admin-footer-info.php) | Shows PHP version, MySQL version, WordPress version, and memory usage in the admin footer. | 1.0.0 | 6.6+ | 7.4+ |
| [Admin Session Timeout](mu-plugins/security/admin-session-timeout.php) | Automatically logs out inactive admin users. Default timeout is 60 minutes. Override with the 'mu_session_timeout' filter (value in seconds). | 1.0.0 | 6.6+ | 7.4+ |
| [Auto-Deactivate on Error](mu-plugins/maintenance/auto-deactivate-on-error.php) | Tracks which plugin is being activated via a short-lived transient. If a fatal error prevents wp_loaded from firing, the next admin request detects the stale transient and deactivates the offending plugin. | 1.0.0 | 6.6+ | 7.4+ |
| [Backup Before Update](mu-plugins/maintenance/backup-before-update.php) | Writes a gzip-compressed SQL export of the WordPress tables to a protected folder right before any core/plugin/theme update runs, keeps the last 3, and never blocks the update if the export fails. Skips databases larger than MU_BACKUP_MAX_MB (default 512). Not a replacement for off-site backups. | 1.0.0 | 6.6+ | 7.4+ |
| [Block Dangerous Uploads](mu-plugins/security/block-dangerous-uploads.php) | Rejects uploads whose name contains a server-side script extension anywhere in the name (shell.php.jpg, x.phtml, .phar, .htaccess, .user.ini), and image uploads whose content starts with PHP code. Complements Block PHP Execution in Uploads. | 1.0.0 | 6.6+ | 7.4+ |
| [Block PHP Execution in Uploads](mu-plugins/security/block-uploads-php-execution.php) | Writes and maintains an .htaccess file in wp-content/uploads that denies execution of PHP and other server-side script files. Mitigates malware droppers that plant a disguised script through a vulnerable plugin, theme, or upload form. Apache/LiteSpeed only — nginx needs an equivalent rule in the server config. | 1.0.0 | 6.6+ | 7.4+ |
| [Clean Head Output](mu-plugins/performance/clean-head-output.php) | Removes legacy and discovery tags from the frontend head, including generator, RSD, WLW, shortlink, adjacent-post, REST API, oEmbed, and feed links. | 1.1.0 | 6.6+ | 7.4+ |
| [Core & Plugin Checksum Verifier](mu-plugins/security/core-checksum-verifier.php) | Daily check of WordPress core files and wordpress.org-hosted plugins against the official checksums from api.wordpress.org. Unlike a plain hash diff it detects files that were already modified when the monitor was installed. Alerts by e-mail/webhook and reports in the Operations Center. | 1.0.0 | 6.6+ | 7.4+ |
| [Cron Monitor](mu-plugins/cleanup/cron-monitor.php) | Tracks WP-Cron runs and scheduling errors, and reports overdue or orphaned scheduled hooks without deleting them. | 2.0.0 | 6.6+ | 7.4+ |
| [CSP Report-Only](mu-plugins/security/csp-report-only.php) | Sends a Content-Security-Policy-Report-Only header on the frontend and collects violation reports at /wp-json/mu/v1/csp-report so a real policy can be built without breaking the site. Nothing is blocked. Configure the policy with the mu_csp_report_only_policy filter or MU_CSP_POLICY. | 1.0.0 | 6.6+ | 7.4+ |
| [Custom Login Logo](mu-plugins/admin/custom-login-logo.php) | Replaces the WordPress logo on the login page with your site logo, icon, or name. Links to your homepage instead of wordpress.org. | 1.0.0 | 6.6+ | 7.4+ |
| [Debug Bar Lite](mu-plugins/development/debug-bar-lite.php) | Shows page generation time, database query count and peak memory in the admin bar for administrators on non-production environments (or when MU_DEBUG_BAR is true). No extra queries, no JavaScript, no external requests. | 1.0.0 | 6.6+ | 7.4+ |
| [Debug Exposure Check](mu-plugins/security/debug-exposure-check.php) | Weekly (and on demand) requests debug.log, wp-config backups, .env, .git/HEAD and SQL dumps over HTTP and warns administrators when any of them is publicly readable. Uses only HEAD/GET requests to your own site. | 1.0.0 | 6.6+ | 7.4+ |
| [Defer Non-Critical Scripts](mu-plugins/performance/defer-non-critical-scripts.php) | Adds the defer attribute to enqueued scripts not in the exclude list. Improves Time to Interactive without editing theme files. Extend the exclude list via the 'mu_defer_exclude_handles' filter. | 1.0.0 | 6.6+ | 7.4+ |
| [Disable Admin Email Confirmation](mu-plugins/admin/disable-admin-email-confirmation.php) | Disables the periodic admin email confirmation prompt that WordPress shows every 6 months. | 1.0.0 | 6.6+ | 7.4+ |
| [Disable Admin New User Email](mu-plugins/admin/disable-admin-new-user-email.php) | Prevents admin from receiving email notifications when new users register. Users still receive their welcome email. | 1.0.0 | 6.6+ | 7.4+ |
| [Disable AI Crawlers](mu-plugins/disable/disable-all-ai.php) | Blocks all known AI crawlers and bots from accessing your site content via robots.txt. | 1.0.0 | 6.6+ | 7.4+ |
| [Disable Application Passwords](mu-plugins/security/disable-application-passwords.php) | Disables the Application Passwords feature introduced in WP 5.6 to reduce attack surface for sites not using it. | 1.1.0 | 6.6+ | 7.4+ |
| [Disable Autosave](mu-plugins/performance/disable-autosave.php) | Disables WordPress autosave functionality to improve performance and prevent unwanted draft saves. | 1.0.0 | 6.6+ | 7.4+ |
| [Disable Block Library CSS](mu-plugins/performance/disable-block-library-css.php) | Removes Gutenberg block library CSS from frontend if not using blocks, reducing page weight. | 1.0.0 | 6.6+ | 7.4+ |
| [Disable Block Notes](mu-plugins/disable/disable-block-notes.php) | Disables the collaboration notes feature in the block editor introduced in WordPress 6.9. | 1.0.0 | 6.9+ | 7.4+ |
| [Disable Command Palette](mu-plugins/disable/disable-command-palette.php) | Disables the Command Palette (Ctrl+K / Cmd+K) feature in the WordPress admin. | 1.0.0 | 6.3+ | 7.4+ |
| [Disable Comments Globally](mu-plugins/disable/disable-comments.php) | Completely disables comments, trackbacks, and pingbacks across the entire site. Removes all comment-related functionality from admin. | 1.0.0 | 6.6+ | 7.4+ |
| [Disable Core XML Sitemap](mu-plugins/disable/disable-core-sitemap.php) | Disables the auto-generated /sitemap.xml introduced in WordPress 5.5 to prevent duplicate sitemaps when Rank Math, Yoast SEO, or another sitemap plugin is active. | 1.0.0 | 6.6+ | 7.4+ |
| [Disable Dashicons Frontend](mu-plugins/performance/disable-dashicons-frontend.php) | Remove Dashicons CSS from frontend for non-logged-in users to improve performance (saves ~40KB) | 1.0.0 | 6.6+ | 7.4+ |
| [Disable Emoji Support](mu-plugins/performance/disable-emoji-support.php) | A utility plugin to disable emoji support. | 1.0.0 | 6.6+ | 7.4+ |
| [Disable File Editing](mu-plugins/security/disable-file-editing.php) | Prevents editing of theme/plugin files from admin | 1.0.0 | 6.6+ | 7.4+ |
| [Disable FloC](mu-plugins/disable/disable-floc.php) | A utility plugin to disable FLoC. | 1.0.0 | 6.6+ | 7.4+ |
| [Disable Google Fonts](mu-plugins/privacy/disable-google-fonts.php) | Dequeues all Google Fonts stylesheets and removes preconnect hints to fonts.googleapis.com. EU courts have ruled that loading Google Fonts without prior consent violates GDPR. | 1.0.0 | 6.6+ | 7.4+ |
| [Disable Gravatar](mu-plugins/privacy/disable-gravatar.php) | Replaces all Gravatar avatar requests with the local mystery-person image so no request is sent to gravatar.com. Prevents commenter/user emails being hashed and sent to a third party without consent (GDPR). | 1.0.0 | 6.6+ | 7.4+ |
| [Disable Heartbeat API](mu-plugins/performance/disable-heartbeat-api.php) | Disables or limits the Heartbeat API to reduce server load. Keeps it active only in the post editor where it's needed. | 1.0.0 | 6.6+ | 7.4+ |
| [Disable oEmbed](mu-plugins/performance/disable-oembed.php) | Disables WordPress oEmbed functionality to reduce HTTP requests and improve performance. Use if you don't embed external content. | 1.0.0 | 6.6+ | 7.4+ |
| [Disable Pattern Directory](mu-plugins/disable/disable-pattern-directory.php) | Prevents the block editor from fetching block patterns from api.wordpress.org on every editor load. Eliminates the external HTTP request and brief pattern-loading delay. | 1.0.0 | 6.6+ | 7.4+ |
| [Disable Pingback](mu-plugins/security/disable-pingback.php) | Disables pingback XML-RPC method and removes the X-Pingback HTTP header to prevent IP disclosure attacks behind firewalls/proxies. | 1.0.0 | 6.6+ | 7.4+ |
| [Disable Plugin & Theme Install](mu-plugins/admin/disable-plugin-theme-install.php) | Removes the capabilities to install, delete and upload plugins and themes, while still allowing activation and updates. Meant for client sites where code changes go through version control. Narrower than DISALLOW_FILE_MODS, which also blocks updates. | 1.0.0 | 6.6+ | 7.4+ |
| [Disable Plugin Update Checks](mu-plugins/disable/disable-plugin-update-checks.php) | Hides plugin updates and turns off plugin auto-updates. Useful for managed/frozen environments where updates are deployed through version control. WARNING: security patches are hidden too, so only use it when updates are applied some other way. | 1.1.0 | 6.6+ | 7.4+ |
| [Disable Post by Email](mu-plugins/disable/disable-post-by-email.php) | Disables WordPress post-by-email functionality to improve security and reduce attack surface. | 1.0.0 | 6.6+ | 7.4+ |
| [Disable Query String Versioning](mu-plugins/performance/disable-query-string-versioning.php) | Strips ?ver= query strings from enqueued script and style URLs so CDN and proxy caches can cache assets without per-version cache misses. | 1.0.0 | 6.6+ | 7.4+ |
| [Disable REST API for Guests](mu-plugins/security/disable-rest-api-guests.php) | Blocks REST API access for unauthenticated users. Whitelisted routes (oEmbed) remain public. Use the 'mu_rest_guest_whitelist' filter to customise. | 1.0.0 | 6.6+ | 7.4+ |
| [Disable RSS Feeds](mu-plugins/performance/disable-rss-feeds.php) | Redirects all RSS and Atom feed URLs to the homepage. Use only on sites that have no blog or do not need syndication. | 1.0.0 | 6.6+ | 7.4+ |
| [Disable Scaled Image Generation](mu-plugins/media/disable-scaled-images.php) | Prevents WordPress from creating a -scaled copy of large images (added in WP 5.3). Keeps original dimensions intact for sites that do not require server-side downscaling. | 1.0.0 | 6.6+ | 7.4+ |
| [Disable Site Health](mu-plugins/disable/disable-site-health.php) | Removes the Site Health admin page, dashboard widget, and its background cron check. For production sites managed externally where Site Health output is noise rather than signal. | 1.0.0 | 6.6+ | 7.4+ |
| [Disable Theme Update Checks](mu-plugins/disable/disable-theme-update-checks.php) | Prevents WordPress from checking for theme updates on wordpress.org. For fully managed environments where themes are updated via CI/CD. Complements the existing plugin update disabler. | 1.0.0 | 6.6+ | 7.4+ |
| [Disable User Enumeration](mu-plugins/security/disable-user-enumeration.php) | Prevents user enumeration via author archives and REST API to protect usernames from discovery. | 1.0.0 | 6.6+ | 7.4+ |
| [Disable User Registration](mu-plugins/security/disable-user-registration.php) | Disables public WordPress self-registration through wp-login.php and the REST API without blocking users created by administrators, WooCommerce, or trusted integrations. | 1.1.0 | 6.6+ | 7.4+ |
| [Disable WC Coupon Field](mu-plugins/woocommerce/disable-wc-coupon-field.php) | Hides the coupon field on cart and checkout pages. Prevents customers from abandoning checkout to search for discount codes on stores that don't use coupons. | 1.0.1 | 6.6+ | 7.4+ |
| [Disable WC Guest Checkout](mu-plugins/woocommerce/disable-wc-guest-checkout.php) | Forces account registration at checkout. Required for subscription or membership stores where an account is needed to manage orders. | 1.0.1 | 6.6+ | 7.4+ |
| [Disable Welcome Panel](mu-plugins/admin/disable-welcome-panel.php) | Removes the welcome panel from the WordPress dashboard for a cleaner admin experience. | 1.0.0 | 6.6+ | 7.4+ |
| [Disable WooCommerce Cart Fragments](mu-plugins/woocommerce/disable-wc-cart-fragments.php) | Prevents WooCommerce from enqueuing the cart-fragments AJAX script on pages where no cart interaction is possible, reducing unnecessary AJAX requests on every page load. | 1.0.1 | 6.6+ | 7.4+ |
| [Disable WooCommerce Marketing Hub](mu-plugins/woocommerce/disable-wc-marketing-hub.php) | Removes the WooCommerce Marketing admin menu and disables marketing-related background cron events and HTTP calls to woocommerce.com. For stores that do not use Mailchimp or other WooCommerce marketing integrations. | 1.0.1 | 6.6+ | 7.4+ |
| [Disable WooCommerce Reviews](mu-plugins/woocommerce/disable-wc-reviews.php) | Disables product reviews and star ratings: removes the Reviews tab, rating output, and closes comments on all products. Existing reviews stay in the database untouched. | 1.0.0 | 6.6+ | 7.4+ |
| [Disable WooCommerce Status Dashboard Widget](mu-plugins/woocommerce/disable-wc-status-widget.php) | Removes the WooCommerce status dashboard widget from the WordPress admin dashboard, reducing noise for sites that use WooCommerce Analytics or a custom overview instead. | 1.0.1 | 6.6+ | 7.4+ |
| [Disable WordPress Search](mu-plugins/disable/disable-wp-search.php) | Redirects /?s= search queries to the homepage, eliminating unnecessary database queries on sites without search functionality. | 1.0.0 | 6.6+ | 7.4+ |
| [Disable XML-RPC](mu-plugins/security/disable-xml-rpc.php) | A utility plugin to disable XML-RPC. | 1.0.0 | 6.6+ | 7.4+ |
| [Disallow Weak Usernames](mu-plugins/security/disallow-weak-usernames.php) | Blocks creation of accounts with usernames commonly targeted by credential-stuffing attacks (admin, test, wordpress, etc.). | 1.0.0 | 6.6+ | 7.4+ |
| [Enable SVG Upload](mu-plugins/media/enable-svg-upload.php) | Enables sanitized SVG uploads and Media Library previews. Still required on WordPress 7.1+, whose SVG Icon API does not enable SVG media uploads. | 1.2.0 | 6.6+ | 7.4+ |
| [Environment Indicator](mu-plugins/development/environment-indicator.php) | Displays a visual indicator in the admin bar showing the current environment (Development/Staging/Production) to prevent editing the wrong site. | 1.0.0 | 6.6+ | 7.4+ |
| [Failed Login Notifier](mu-plugins/security/failed-login-notifier.php) | Counts failed logins across all IPs and sends an e-mail/webhook alert when a spike suggests a distributed brute-force attack, and when an administrator logs in right after failed attempts. Stores a short event log shown in the Operations Center. | 1.0.0 | 6.6+ | 7.4+ |
| [File Integrity Monitor](mu-plugins/security/file-integrity-monitor.php) | Daily cron job that SHA-256 hashes every .php file under wp-admin, wp-includes, wp-content/plugins, themes, mu-plugins and uploads (plus wp-config.php and .htaccess) and compares against the previous run. Alerts when files change; after a WordPress core/plugin/theme update the baseline is refreshed silently. Detects malware droppers and unauthorized file edits. | 1.1.0 | 6.6+ | 7.4+ |
| [Force HTTPS](mu-plugins/security/force-https.php) | Redirects any HTTP request to HTTPS with a 301, covering the frontend, wp-admin, and wp-login.php. Only activates when the site's home URL is already configured for https, so an intentionally HTTP-only environment is left untouched. Behind a reverse proxy that terminates TLS, enable the 'mu_force_https_trust_proxy' filter to trust the X-Forwarded-Proto header. | 1.0.0 | 6.6+ | 7.4+ |
| [Force Strong Passwords](mu-plugins/security/force-strong-passwords.php) | Rejects passwords shorter than 12 characters or missing uppercase, lowercase, number, and special character. Applied to profile updates and registration. | 1.0.0 | 6.6+ | 7.4+ |
| [Force WooCommerce Strong Passwords](mu-plugins/woocommerce/force-wc-strong-passwords.php) | Applies password strength validation to WooCommerce registration and checkout forms. WooCommerce skips WordPress's default strength rules for customers; this closes that gap. | 1.0.1 | 6.6+ | 7.4+ |
| [Harden Cookie Flags](mu-plugins/security/harden-cookie-flags.php) | Adds a SameSite attribute (default Lax) and the Secure flag over HTTPS to every cookie set during the request, including WordPress's auth and logged-in cookies, without touching core's auth cookie logic. Configure via the 'mu_cookie_samesite' filter. | 1.0.0 | 6.6+ | 7.4+ |
| [Hosting Disallowed Plugins](mu-plugins/maintenance/hosting-disallowed-plugins.php) | Disallows plugins known to cause issues on managed hosting platforms. Based on popular hosting platforms. | 1.1.0 | 6.6+ | 7.4+ |
| [HTTP API Failure Monitor](mu-plugins/maintenance/http-api-failure-monitor.php) | Tracks outbound WordPress HTTP API failures by host without storing URL paths, request bodies, headers, or credentials. | 1.0.0 | 6.6+ | 7.4+ |
| [Lazy Load Gravatars](mu-plugins/performance/lazy-load-gravatars.php) | Defers loading of Gravatar images until they're needed, reducing initial page load time and external HTTP requests. | 1.0.0 | 6.6+ | 7.4+ |
| [Limit Autoload Bloat](mu-plugins/cleanup/limit-autoload-bloat.php) | Runs daily to detect wp_options rows with autoload=yes that exceed a configurable byte threshold. Logs offenders and optionally sets them to autoload=no. Configure threshold via 'mu_autoload_size_threshold' filter (default 10 000 bytes). | 1.0.0 | 6.6+ | 7.4+ |
| [Limit Cron Concurrency](mu-plugins/performance/limit-cron-concurrency.php) | Uses a transient-based lock to prevent multiple simultaneous wp-cron.php processes from running the same scheduled hook, reducing database contention on busy sites. | 1.0.0 | 6.6+ | 7.4+ |
| [Limit Image Sizes](mu-plugins/media/limit-image-sizes.php) | Removes unnecessary intermediate image sizes (medium_large, 1536x1536, 2048x2048) that WordPress generates by default. Reduces disk usage and upload processing time. Keep list via 'mu_allowed_image_sizes' filter. | 1.0.0 | 6.6+ | 7.4+ |
| [Limit Login Attempts](mu-plugins/security/limit-login-attempts.php) | Blocks IP addresses after 4 failed login attempts for 24 hours to prevent brute force attacks. | 1.0.0 | 6.6+ | 7.4+ |
| [Limit Password Reset Attempts](mu-plugins/security/limit-password-reset-attempts.php) | Blocks an IP address after 5 password reset requests within an hour, preventing reset-form spam and mail-bombing of targeted accounts. Independent of Limit Login Attempts, which only covers failed logins. Reuses its 'mu_get_user_ip' filter for sites behind a trusted reverse proxy. | 1.0.0 | 6.6+ | 7.4+ |
| [Limit Post Revisions](mu-plugins/performance/limit-post-revisions.php) | Limits the number of post revisions stored in the database to reduce bloat and improve performance. | 1.0.0 | 6.6+ | 7.4+ |
| [Limit Upload Size by Role](mu-plugins/media/limit-upload-size-by-role.php) | Sets different maximum upload file size limits for different user roles to prevent large uploads from non-admin users. | 1.0.0 | 6.6+ | 7.4+ |
| [Login Honeypot](mu-plugins/security/login-honeypot.php) | Adds a hidden field and a form-render timestamp to wp-login.php. Bots that fill the hidden field or submit faster than 2 seconds are rejected before the password is checked, cutting brute-force noise without CAPTCHAs. | 1.0.0 | 6.6+ | 7.4+ |
| [Mail Delivery Monitor](mu-plugins/maintenance/mail-delivery-monitor.php) | Records bounded, privacy-safe wp_mail failures and shows administrators the latest sending status. | 1.0.0 | 6.6+ | 7.4+ |
| [Media Accessibility Check](mu-plugins/media/media-accessibility-check.php) | Flags images that need alt-text review while allowing editors to mark intentionally decorative images. | 1.0.0 | 6.6+ | 7.4+ |
| [Object Cache Health](mu-plugins/performance/object-cache-health.php) | Checks daily whether a persistent object cache (Redis/Memcached) is installed and actually round-trips values, and shows the result in the Operations Center. Catches the common case of a drop-in that silently fell back to non-persistent mode. | 1.0.0 | 6.6+ | 7.4+ |
| [OpenWP Club Core](mu-plugins/admin/openwpclub-message.php) | Core functionality and branding for OpenWP Club managed WordPress sites. | 1.0.0 | 6.6+ | 7.4+ |
| [OpenWP Operations Center](mu-plugins/admin/openwp-operations-center.php) | Consolidates operational health, alerts, privacy-safe logs, retention controls, exports, and safe cleanup reports. | 1.0.0 | 6.6+ | 7.4+ |
| [Optimize Database Tables](mu-plugins/cleanup/optimize-database-tables.php) | Runs OPTIMIZE TABLE weekly on core WordPress tables to reclaim fragmented space and maintain query performance. | 1.0.0 | 6.6+ | 7.4+ |
| [Optimize WooCommerce Assets](mu-plugins/performance/optimize-woocommerce-assets.php) | Only loads WooCommerce scripts and styles on shop-related pages to improve site performance. | 1.0.0 | 6.6+ | 7.4+ |
| [Preconnect Resource Hints](mu-plugins/performance/preconnect-resource-hints.php) | Outputs <link rel="preconnect"> tags for configurable external origins. Reduces round-trip latency before the first byte of external resources. Configure via the 'mu_preconnect_origins' filter. | 1.0.0 | 6.6+ | 7.4+ |
| [Preload Critical Assets](mu-plugins/performance/preload-critical-assets.php) | Emits rel=preload hints for assets you list (usually the LCP image and the main web font) from the mu_preload_assets filter or the MU_PRELOAD_ASSETS constant, to improve Largest Contentful Paint. Uses same-origin URLs by default and never preloads on the admin. | 1.0.0 | 6.6+ | 7.4+ |
| [Remove Author Metabox](mu-plugins/admin/remove-author-metabox.php) | Removes the author meta box from post and page edit screens in WordPress admin. | 1.0.0 | 6.6+ | 7.4+ |
| [Remove H1 Editor](mu-plugins/admin/disable-h1-editor.php) | Removes H1 heading option from both Classic Editor (TinyMCE) and Block Editor (Gutenberg) to improve SEO structure. | 1.1.0 | 6.6+ | 7.4+ |
| [Remove jQuery Migrate](mu-plugins/performance/remove-jquery-migrate.php) | Removes jQuery Migrate script from WordPress to reduce page weight. Only use if your theme and plugins don't require legacy jQuery support. | 1.0.0 | 6.6+ | 7.4+ |
| [Remove Plugin Bloat](mu-plugins/admin/remove-plugin-bloat.php) | Removes admin bar items and source code footprints from popular plugins like WP Rocket, Redis Cache, etc. | 1.0.0 | 6.6+ | 7.4+ |
| [Remove Unused Admin Menus](mu-plugins/admin/remove-unused-admin-menus.php) | Removes admin menu items defined in MU_REMOVE_ADMIN_MENUS. Useful for client sites where certain sections are irrelevant. | 1.0.0 | 6.6+ | 7.4+ |
| [Remove WordPress Branding](mu-plugins/admin/remove-wordpress-branding.php) | Removes WordPress logo, admin footer text, and blocks access to WordPress about pages for white-label admin experience. | 1.0.0 | 6.6+ | 7.4+ |
| [REST API Rate Limiting](mu-plugins/security/rest-api-rate-limiting.php) | Limits REST API requests per IP to prevent abuse. 60 requests/minute for guests, 200 for authenticated users. | 1.1.0 | 6.6+ | 7.4+ |
| [Restrict REST API Blocks](mu-plugins/security/restrict-rest-api-blocks.php) | Limits access to block-related REST API endpoints to authenticated users only. | 1.0.0 | 6.6+ | 7.4+ |
| [Restrict Search to Titles](mu-plugins/performance/restrict-search-to-titles.php) | Rewrites the frontend search WHERE clause to match post_title only, instead of scanning post_content and excerpt with LIKE. Reduces query cost on large catalogs/archives that don't need full-text search. Skip on sites where searching body content is required. | 1.0.0 | 6.6+ | 7.4+ |
| [Safe Orphaned Post Meta Cleaner](mu-plugins/cleanup/orphaned-post-meta-cleaner.php) | Reports orphaned post metadata weekly and deletes it in bounded batches only when MU_CLEANUP_MODE is set to delete. | 2.0.0 | 6.6+ | 7.4+ |
| [Safe Unattached Media Cleanup](mu-plugins/cleanup/auto-delete-unattached-media.php) | Reports old unattached media weekly and only trashes or deletes it when the cleanup mode is explicitly changed. | 2.0.0 | 6.6+ | 7.4+ |
| [Safe WooCommerce Order Data Retention](mu-plugins/woocommerce/wc-order-data-retention.php) | Reports old terminal WooCommerce orders monthly and only trashes or deletes them when the cleanup mode is explicitly changed. | 2.0.0 | 6.6+ | 7.4+ |
| [Safe WooCommerce Stale Order Cleanup](mu-plugins/woocommerce/wc-stale-order-cleanup.php) | Reports abandoned pending/on-hold WooCommerce orders weekly and only trashes or deletes them when the cleanup mode is explicitly changed. Complements Safe WooCommerce Order Data Retention, which only covers terminal-status orders. Supports both HPOS and legacy post-based orders. | 1.0.0 | 6.6+ | 7.4+ |
| [Sanitize File Name](mu-plugins/media/sanitize-file-names.php) | Automatically removes accents and special characters from uploaded file names for better compatibility. | 1.0.0 | 6.6+ | 7.4+ |
| [Scheduled Maintenance Window](mu-plugins/maintenance/scheduled-maintenance-window.php) | Shows a maintenance page automatically during a recurring time window. Define MU_MAINTENANCE_WINDOWS as an array of windows with 'start', 'end' (HH:MM), and optional 'days' (array of day names). Uses server time. | 1.0.0 | 6.6+ | 7.4+ |
| [Security Headers](mu-plugins/security/security-headers.php) | Sends X-Content-Type-Options, X-Frame-Options, Referrer-Policy, Permissions-Policy, and (over HTTPS) Strict-Transport-Security headers on every response. Never overwrites a header that the web server or another plugin already set. HSTS defaults to one year without includeSubDomains; opt in with the 'mu_hsts_header' filter. | 1.2.0 | 6.6+ | 7.4+ |
| [Security.txt Provider](mu-plugins/security/security-txt.php) | Serves an RFC 9116 security.txt file when MU_SECURITY_CONTACT is configured in wp-config.php. | 1.0.0 | 6.6+ | 7.4+ |
| [Simple Maintenance Mode](mu-plugins/maintenance/simple-maintenance-mode.php) | Simple maintenance mode that shows a branded page. Toggle by creating/deleting a .maintenance file in wp-content. Admins, wp-admin, wp-login, AJAX, WP-Cron and WP-CLI are never blocked. Drop a maintenance.php in wp-content to use your own template. | 1.1.0 | 6.6+ | 7.4+ |
| [Site Health Score](mu-plugins/admin/health-score.php) | Dashboard widget that scores the site 0-100 from practical checks: HTTPS, debug mode, file editing, PHP version, object cache, pending updates, default "admin" user, 2FA coverage, exposed files and open operational alerts. Each failed check explains how to fix it. | 1.0.0 | 6.6+ | 7.4+ |
| [Slow Query Logger](mu-plugins/development/slow-query-logger.php) | Opt-in (define MU_SLOW_QUERY_LOG as true) logger that records database queries slower than a threshold (default 100 ms) together with the calling code path, to a protected file. Enables the query log only while active, so it is meant for short diagnosis sessions. | 1.0.0 | 6.6+ | 7.4+ |
| [SMTP Config](mu-plugins/admin/smtp-config.php) | Sends all WordPress mail through an SMTP server defined by constants (MU_SMTP_HOST, MU_SMTP_PORT, MU_SMTP_USER, MU_SMTP_PASS, MU_SMTP_SECURE, MU_SMTP_FROM, MU_SMTP_FROM_NAME). Does nothing until MU_SMTP_HOST is defined, keeps credentials out of the database, and works with the Mail Delivery Monitor. | 1.0.0 | 6.6+ | 7.4+ |
| [Staging Email Interception](mu-plugins/development/staging-email-interception.php) | On any environment that is not "production" (wp_get_environment_type), redirects every outgoing e-mail to MU_STAGING_EMAIL, or blocks it when none is set. Original recipients are kept in the subject line and a header so testing remains possible. Prevents staging copies from mailing customers. | 1.0.0 | 6.6+ | 7.4+ |
| [Staging Robots Noindex](mu-plugins/development/staging-noindex.php) | Outputs X-Robots-Tag: noindex HTTP header and adds noindex to wp_robots on any environment that is not 'production'. Prevents staging or local sites from being indexed without editing wp-config.php. | 1.0.0 | 6.6+ | 7.4+ |
| [Strip EXIF Metadata](mu-plugins/media/strip-exif-metadata.php) | Removes GPS coordinates, camera model, and other EXIF data from uploaded JPEG images at save time using GD, reducing privacy exposure. | 1.0.0 | 6.6+ | 7.4+ |
| [TOTP Two-Factor Authentication](mu-plugins/security/totp-two-factor.php) | Lets users enrol an authenticator app (Google Authenticator, Aegis, 1Password...) from their profile. Enrolled users must enter a 6-digit code at login; 8 one-time recovery codes are provided. Replaces the e-mail OTP for enrolled users. No third-party services are contacted. | 1.0.0 | 6.6+ | 7.4+ |
| [Transient Cleaner](mu-plugins/cleanup/transient-cleaner.php) | Runs a daily WP-Cron job to delete expired transients from wp_options. Keeps the database tidy on sites that accumulate plugin transients over time. | 1.0.0 | 6.6+ | 7.4+ |
| [Trusted IP Allowlist](mu-plugins/security/trusted-ip-allowlist.php) | Blocks access to wp-admin and wp-login.php for IPs not in the allowlist. Define MU_TRUSTED_IPS as an array of allowed CIDR ranges or exact IPs. Only use on sites with a static management IP. | 1.0.0 | 6.6+ | 7.4+ |
| [Tune Action Scheduler](mu-plugins/woocommerce/tune-action-scheduler.php) | Shortens how long finished Action Scheduler rows are kept (default 7 days instead of 31), keeps the queue runner within safe time limits, and raises batch size moderately. All values can be overridden with MU_AS_RETENTION_DAYS, MU_AS_TIME_LIMIT, MU_AS_BATCH_SIZE and MU_AS_CONCURRENT_BATCHES. | 1.0.0 | 6.6+ | 7.4+ |
| [Two-Factor Email OTP](mu-plugins/security/two-factor-email-otp.php) | Adds a second authentication step after a successful password login. A 6-digit code is emailed to the user; the session is not created until the code is verified. Codes are stored hashed, limited to 5 attempts, and work with both username and e-mail logins. | 1.3.0 | 6.6+ | 7.4+ |
| [Update Policy Controller](mu-plugins/maintenance/update-policy-controller.php) | Keeps update checks visible while applying balanced, automatic, manual, or frozen update policies; frozen also locks file modifications. | 1.0.0 | 6.6+ | 7.4+ |
| [WooCommerce Action Scheduler Monitor](mu-plugins/woocommerce/action-scheduler-monitor.php) | Warns administrators about failed or overdue Action Scheduler jobs used by WooCommerce and its extensions. | 1.0.0 | 6.6+ | 7.4+ |
| [WooCommerce Card Testing Protection](mu-plugins/woocommerce/wc-card-testing-protection.php) | Stops card-testing bots by limiting checkout attempts and failed payments per IP (classic and block checkout/Store API). After 8 attempts in 10 minutes or 3 failed payments in an hour an IP is blocked for an hour, an alert is sent, and the events appear in the Operations Center. Thresholds: MU_CARD_TEST_ATTEMPTS, MU_CARD_TEST_FAILURES, MU_CARD_TEST_BLOCK_SECONDS. | 1.0.0 | 6.6+ | 7.4+ |
| [WooCommerce Low Stock Notice](mu-plugins/woocommerce/wc-low-stock-notice.php) | Adds a dashboard widget listing stock-managed products at or below their low-stock threshold, so store admins see restock needs without opening WooCommerce reports. Override the fallback threshold (used when a product has no threshold set) via the 'mu_wc_low_stock_fallback' filter (default 5). | 1.0.1 | 6.6+ | 7.4+ |
| [WooCommerce Minimum Order Amount](mu-plugins/woocommerce/wc-minimum-order-amount.php) | Blocks checkout below a minimum cart subtotal set with MU_WC_MIN_ORDER (store currency). Does nothing when the constant is not defined. Works with the classic cart/checkout and shows a clear notice. | 1.0.0 | 6.6+ | 7.4+ |
| [WooCommerce Order Auto-Complete](mu-plugins/woocommerce/wc-order-auto-complete.php) | Automatically transitions orders containing only virtual or downloadable products from 'processing' to 'completed' immediately after payment. Eliminates manual order management for digital-goods stores. | 1.0.1 | 6.6+ | 7.4+ |
| [WooCommerce Order Number Format](mu-plugins/woocommerce/wc-order-number-format.php) | Adds a configurable prefix and/or suffix to the order number shown in admin, emails, and the customer account area. Define MU_WC_ORDER_NUMBER_PREFIX and/or MU_WC_ORDER_NUMBER_SUFFIX in wp-config.php. The underlying order ID is unchanged. | 1.0.1 | 6.6+ | 7.4+ |
| [WooCommerce Payment Health Monitor](mu-plugins/woocommerce/wc-payment-health-monitor.php) | Tracks failed orders and webhook deliveries, and reports stale pending or on-hold orders without storing customer or payload data. | 1.0.0 | 6.6+ | 7.4+ |
| [WooCommerce Session Cleaner](mu-plugins/woocommerce/wc-session-cleaner.php) | Deletes expired rows from the woocommerce_sessions table (and the matching wc_session transients) in bounded daily batches. The table can grow to millions of rows on sites hit by bots. Only counts expired rows (report mode) unless MU_CLEANUP_MODE is set to "delete". | 1.0.0 | 6.6+ | 7.4+ |
| [WooCommerce Stock Sync Alert](mu-plugins/woocommerce/wc-stock-sync-alert.php) | Daily check that finds managed-stock products with negative quantity, or with a status that contradicts the quantity (in stock at 0, out of stock above 0) - the typical symptom of a failed ERP/marketplace sync. Sends an alert listing up to 20 products and never edits stock. | 1.0.0 | 6.6+ | 7.4+ |
| [WooCommerce Store Manager Mode](mu-plugins/woocommerce/store-manager.php) | Provides a simplified "Store Manager" view for WooCommerce users. Toggle between full WordPress admin and a decluttered, WooCommerce-focused interface via the admin bar. | 1.1.0 | 6.6+ | 7.4+ |
<!-- PLUGIN_LIST_END -->

<?php

/**
 * Global admin notice (Google authentication) for GSheetConnector WPforms .
 *
 * Shows on every admin screen except the plugin's own page, until the Google
 * account is authenticated. Closing it hides it for 3 days.
 *
 * @since 1.1.3
 */

if (! defined('ABSPATH')) {
    exit;
}

add_action('admin_notices', 'gscwpff_free_global_notices');
add_action('admin_enqueue_scripts', 'gscwpff_free_global_enqueue_assets');
add_action('wp_ajax_gscwpff_free_global_notice_action', 'gscwpff_free_global_notice_ajax');

/**
 * Clear the cached auth state whenever an auth-related option changes.
 */
function gscwpff_free_global_clear_auth_cache()
{
    delete_transient('gscwpff_free_global_auth_state');
}

$gscwpff_free_global_auth_options = array(
    'gs_wpforms_manual_setting',
    'wpform_gs_token',
    'wpform_gs_verify',
    'gs_wpformspro_service_account_json',
    'wpform_gs_verify_service'
);

foreach ($gscwpff_free_global_auth_options as $gscwpff_free_global_opt) {
    add_action('add_option_' . $gscwpff_free_global_opt, 'gscwpff_free_global_clear_auth_cache');
    add_action('update_option_' . $gscwpff_free_global_opt, 'gscwpff_free_global_clear_auth_cache');
    add_action('delete_option_' . $gscwpff_free_global_opt, 'gscwpff_free_global_clear_auth_cache');
}

/**
 * Same logic as the plugin's own settings page, cached so Google
 * is not called on every admin page load.
 */
function gscwpff_free_global_is_authenticated()
{
    $cached = get_transient('gscwpff_free_global_auth_state');
    if ($cached !== false) {
        return $cached === 'yes';
    }

    $method           = (string) get_option('gs_wpforms_manual_setting');
    $verify           = get_option('wpform_gs_verify');
    $service_json     = get_option('gs_wpformspro_service_account_json');
    $verify_service   = get_option('wpform_gs_verify_service');
    $is_authenticated = false;

    if (('' === $method || '0' === $method) && 'valid' === $verify && class_exists('wpfgsc_googlesheet')) {
        $google_sheet     = new wpfgsc_googlesheet();
        $email            = $google_sheet->gsheet_print_google_account_email();
        $is_authenticated = ! empty($email);
    } elseif ($method === '2' && ! empty($service_json) && $verify_service !== 'invalid') {
        $is_authenticated = true;
    }

    set_transient('gscwpff_free_global_auth_state', $is_authenticated ? 'yes' : 'no', 10 * MINUTE_IN_SECONDS);

    return $is_authenticated;
}

function gscwpff_free_global_is_snoozed($key, $days = 3)
{
    $time = get_option('gscwpff_free_notice_' . $key . '_time');
    return $time && (time() - (int) $time < absint($days) * DAY_IN_SECONDS);
}

/**
 * Whether the GSheetConnector for WPForms PRO plugin is active
 * (site-wide or network-wide). The Pro plugin has its own notices.
 */
function gscwpff_free_global_is_pro_active()
{
    if (! function_exists('is_plugin_active')) {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
    }

    $pro_plugin = 'gsheetconnector-wpforms-pro/gsheetconnector-wpforms-pro.php';

    return is_plugin_active($pro_plugin) || (is_multisite() && is_plugin_active_for_network($pro_plugin));
}

/**
 * Whether the auth notice must show on this request.
 */
function gscwpff_free_global_should_show()
{
    // Pro plugin active: never show the free plugin's global notice.
    if (gscwpff_free_global_is_pro_active()) {
        return false;
    }

    if (! current_user_can('manage_options')) {
        return false;
    }

    // The plugin shows its own notices on its settings page.
    $page = isset($_GET['page']) ? sanitize_text_field(wp_unslash($_GET['page'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    if ('wpform-google-sheet-config' === $page) {
        return false;
    }

    if (gscwpff_free_global_is_authenticated()) {
        delete_option('gscwpff_free_notice_auth_time');
        return false;
    }

    return ! gscwpff_free_global_is_snoozed('auth');
}

/**
 * Load CSS and JS only when the notice is going to be printed.
 */
function gscwpff_free_global_enqueue_assets()
{
    if (! gscwpff_free_global_should_show()) {
        return;
    }

    $css_path = WPFORMS_GOOGLESHEET_PATH . 'assets/css/wpform-free-gs-notices.css';
    $js_path  = WPFORMS_GOOGLESHEET_PATH . 'assets/js/wpform-free-gs-notices.js';

    wp_enqueue_style(
        'gscwpff-free-global-notices',
        WPFORMS_GOOGLESHEET_URL . 'assets/css/wpform-free-gs-notices.css',
        array(),
        WPFORMS_GOOGLESHEET_VERSION . (file_exists($css_path) ? '.' . filemtime($css_path) : '')
    );

    wp_enqueue_script(
        'gscwpff-free-global-notices',
        WPFORMS_GOOGLESHEET_URL . 'assets/js/wpform-free-gs-notices.js',
        array(),
        WPFORMS_GOOGLESHEET_VERSION . (file_exists($js_path) ? '.' . filemtime($js_path) : ''),
        true
    );

    wp_localize_script(
        'gscwpff-free-global-notices',
        'gscwpffFreeGlobal',
        array(
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce'    => wp_create_nonce('gscwpff_free_global_notice'),
        )
    );
}

/**
 * Print the auth notice.
 */
function gscwpff_free_global_notices()
{
    if (! gscwpff_free_global_should_show()) {
        return;
    }
?>
    <div class="gscwpff-activate-banner">
        <div class="gscwpff-activate-logo">
            <img
                src="<?php echo esc_url(WPFORMS_GOOGLESHEET_URL); ?>assets/img/pro-wpf-gsc.webp"
                alt="<?php esc_attr_e('GSheetConnector', 'gsheetconnector-wpforms'); ?>" />
        </div>
        <div class="gscwpff-activate-content">
            <div class="gscwpff-activate-content-header">
                <?php esc_html_e('Authenticate with Your Google Account', 'gsheetconnector-wpforms'); ?>
            </div>
            <p><?php esc_html_e('Your connection has expired or hasn’t been set up yet.', 'gsheetconnector-wpforms'); ?></p>
            <p>
                <?php
                echo wp_kses_post(
                    __('Your Google connection for <strong>GSheetConnector for WPForms</strong> is missing or expired. Please authenticate to continue syncing data without interruptions.', 'gsheetconnector-wpforms')
                );
                ?>
            </p>
            <div class="gscwpff-activate-actions">
                <a href="<?php echo esc_url(admin_url('admin.php?page=wpform-google-sheet-config&tab=integration')); ?>" class="gscwpff-btn-activate">
                    <?php esc_html_e('Authenticate Now', 'gsheetconnector-wpforms'); ?>
                </a>
                <a href="<?php echo esc_url('https://www.gsheetconnector.com/docs/gsheetconnnector-for-wpforms'); ?>" target="_blank" rel="noopener noreferrer" class="gscwpff-btn-secondary">
                    <?php esc_html_e('Learn How', 'gsheetconnector-wpforms'); ?>
                </a>
            </div>
        </div>
        <button type="button" class="gscwpff-upgrade-close" data-do="snooze" data-notice="auth">✕</button>
    </div>
<?php
}

/**
 * AJAX: snooze the auth notice for 3 days.
 */
function gscwpff_free_global_notice_ajax()
{
    check_ajax_referer('gscwpff_free_global_notice', 'nonce');

    if (! current_user_can('manage_options')) {
        wp_send_json_error();
    }

    $notice = isset($_POST['notice']) ? sanitize_key(wp_unslash($_POST['notice'])) : '';

    if ('auth' !== $notice) {
        wp_send_json_error();
    }

    update_option('gscwpff_free_notice_' . $notice . '_time', time());

    wp_send_json_success();
}

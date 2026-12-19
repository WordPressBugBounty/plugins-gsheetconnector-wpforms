<?php
// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit();
}
?>

<div class="gswpf-free">
    <?php

    $mask_webhook_url = function ($url) {// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
        $len = strlen($url);
        return $len <= 24 ? $url : substr($url, 0, 16) . '••••••' . substr($url, -4);
    };

    $webhooks = array();// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

    if (function_exists('wpforms')) {
        // WPForms 1.8+ uses obj(); older versions expose ->form directly.
        $form_api = method_exists(wpforms(), 'obj') ? wpforms()->obj('form') : wpforms()->form;// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
        $wpf_forms = $form_api ? $form_api->get('', array('orderby' => 'title', 'order' => 'ASC')) : array();// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

        // get() returns false when there are no forms yet (fresh install).
        foreach (array_filter((array) $wpf_forms) as $wpf_form) {// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
            $form_data = wpforms_decode($wpf_form->post_content);// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
            $feeds     = $form_data['settings']['gsc_wpforms_webhook_feed'] ?? array();

            foreach ((array) $feeds as $feed_id => $feed) {// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
                $webhooks[] = array(// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
                    'webhook_id'   => absint($feed_id),
                    'form_id'      => absint($wpf_form->ID),
                    'form_title'   => $wpf_form->post_title,
                    'webhook_name' => $feed['feedName'] ?? '',
                    'webhook_url'  => $feed['webhookURL'] ?? '',
                    'format'       => $feed['format'] ?? 'json',
                    'is_enabled'   => ! empty($feed['enabled']),
                );
            }
        }
    }

    $webhook_count = count($webhooks);// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

    // The free version allows one webhook feed;
    $webhook_limit_reached = $webhook_count >= GSC_WPForms_Free_Webhook_AddOn::FREE_FEED_LIMIT;// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
    ?>


    <div class="gsc-wpforms-free-webhook-list"
        data-nonce="<?php echo esc_attr(wp_create_nonce('gsc-wpforms-free-webhook-list-nonce')); ?>"
        data-error="<?php esc_attr_e('Something went wrong. Please reload the page and try again.', 'gsheetconnector-wpforms'); ?>">

        <div class="gsc-wpforms-free-webhook-list__header">
            <div>
                <div class="heading mt-0"><?php esc_html_e('Webhooks Integrations', 'gsheetconnector-wpforms'); ?></div>
                <p><?php esc_html_e('Configure webhook feeds to send your WPForms submissions', 'gsheetconnector-wpforms'); ?></p>
            </div>
            <div>
                <button type="button" class="btn btn-primary gsc-wpforms-webhook-list__add" id="add-gscwpff-new-webhook"
                    data-limit-reached="<?php echo $webhook_limit_reached ? '1' : '0'; ?>">
                    +<?php esc_html_e('Add Webhook Feed', 'gsheetconnector-wpforms'); ?>
                </button>
                <button type="button" class="btn btn-primary gsc-wpforms-webhook-list__add" id="wpf-free-close-feed" style="display:none">
                    - <?php esc_html_e('Close', 'gsheetconnector-wpforms'); ?>
                </button>
            </div>
        </div>

        <div class="wpf-free-webhook shadow-box mb-30 p-30" style="display:none">
            <p><?php esc_html_e('Create a webhook by entering a webhook name and selecting the WPForms you want to connect.', 'gsheetconnector-wpforms'); ?></p>
            <div class="add-feed-form">
                <div class="row">
                    <div class="col-4">
                        <div class="mr-10">
                            <label for="WPForms_web_hook"><?php esc_html_e('Webhook Name', 'gsheetconnector-wpforms'); ?></label><br />
                            <input type="text" id="wpforms_web_hook" class="wpforms_free_webhookname form-control mt-5" name="web_hook" placeholder="Enter Webhook Name" />
                            <div class="input-msg d-none"><?php esc_html_e('Please fill out this field', 'gsheetconnector-wpforms'); ?></div>
                        </div>
                    </div>
                    <div class="col-4">
                        <div class="mr-10">
                            <label for="gsc_wpforms_free_webhook_form_ids"><?php esc_html_e('Select Form', 'gsheetconnector-wpforms'); ?></label><br />
                            <div class="auto-select mt-5 w-100">
                                <?php
                                $wpforms = get_posts(array(
                                    'post_type' => 'wpforms',
                                    'numberposts' => -1
                                ));
                                ?>
                                <select id="gsc_wpforms_free_webhook_form_ids" name="gsc_wpforms_free_webhook_form_ids" class="gsc_wpforms_free_webhook_form_ids">
                                    <option value=""><?php esc_html_e('Select WPForms Form', 'gsheetconnector-wpforms'); ?></option>
                                    <?php foreach ($wpforms as $form) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound  ?>
                                        <option value="<?php echo esc_attr($form->ID); ?>"><?php echo esc_html($form->post_title); ?> </option>

                                    <?php } ?>
                                </select>
                                <div class="input-msg d-none"><?php esc_html_e('Please select this field', 'gsheetconnector-wpforms'); ?></div>
                            </div>
                        </div>
                    </div>
                    <div class="col-4 mt-25">
                        <div class="mr-10">
                            <input type="button" name="execute-submit-webhook-WPForms" class="gsc-wpforms-free-webhook-btn btn btn-primary" value="Submit">
                            <input type="hidden" name="wpf-webhook-ajax-nonce" id="wpf-webhook-ajax-nonce" value="<?php echo esc_attr(wp_create_nonce('wpf-webhook-ajax-nonce')); ?>" />
                            <span class="wpforms-free-fetch-load">&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;</span>
                        </div>
                    </div>
                </div>
                <div class="wpf-free-webhook-success-message gsc-msg gsc-success fw-400 text-dark text-center pt-10 pb-10 manual-margin" style="display:none"></div>
                <div class="wpf-free-webhook-error-message gsc-msg gsc-error fw-400 text-dark text-center pt-10 pb-10 manual-margin" style="display:none"></div>
            </div>
        </div>

        <div class="gsc-wpforms-free-webhook-list__message" role="status" aria-live="polite"></div>

        <div class="gsc-wpforms-free-webhook-list__table-wrap">
            <table class="gsc-wpforms-free-webhook-list__table">
                <thead>
                    <tr>
                        <th class="gsc-wpforms-free-webhook-list__col-name"><?php esc_html_e('Webhook Name', 'gsheetconnector-wpforms'); ?></th>
                        <th class="gsc-wpforms-free-webhook-list__col-url"><?php esc_html_e('Webhook URL', 'gsheetconnector-wpforms'); ?></th>
                        <th class="gsc-wpforms-free-webhook-list__col-form"><?php esc_html_e('WPForms Form', 'gsheetconnector-wpforms'); ?></th>
                        <th class="gsc-wpforms-free-webhook-list__col-format"><?php esc_html_e('Format', 'gsheetconnector-wpforms'); ?></th>
                        <th class="gsc-wpforms-free-webhook-list__col-status"><?php esc_html_e('Status', 'gsheetconnector-wpforms'); ?></th>
                        <th><?php esc_html_e('Actions', 'gsheetconnector-wpforms'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($webhooks)) : ?>
                        <tr>
                            <td colspan="6" class="gsc-wpforms-free-webhook-list__empty"><?php esc_html_e('No webhook Feeds found.', 'gsheetconnector-wpforms'); ?></td>
                        </tr>
                    <?php endif; ?>

                    <?php foreach ($webhooks as $webhook) :// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
                        // Both IDs are needed: feed IDs repeat across forms.
                        $edit_url = add_query_arg(// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
                            array(
                                'page'       => 'wpform-google-sheet-config',
                                'tab'        => 'inner-settings',
                                'sub_tab'    => 'webhook',
                                'webhook_id' => $webhook['webhook_id'],
                                'form_id'    => $webhook['form_id'],
                            ),
                            admin_url('admin.php')
                        );
                        $has_url = '' !== $webhook['webhook_url'];// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
                    ?>
                        <tr>
                            <td class="gsc-wpforms-free-webhook-list__name">
                                <?php if ('' !== $webhook['webhook_name']) : ?>
                                    <?php echo esc_html($webhook['webhook_name']); ?>
                                <?php else : ?>
                                    <span class="gsc-wpforms-free-webhook-list__muted">&mdash;</span>
                                <?php endif; ?>
                            </td>
                            <td class="gsc-wpforms-free-webhook-list__url" <?php echo $has_url ? ' data-full-url="' . esc_attr($webhook['webhook_url']) . '"' : ''; ?>>
                                <?php if ($has_url) : ?>
                                    <?php echo esc_html($mask_webhook_url($webhook['webhook_url'])); ?>
                                <?php else : ?>
                                    <span class="gsc-wpforms-free-webhook-list__muted"><?php esc_html_e('URL not set', 'gsheetconnector-wpforms'); ?></span>
                                <?php endif; ?>
                            </td>
                            <td><?php echo esc_html($webhook['form_title']); ?></td>
                            <td><span class="gsc-wpforms-free-webhook-list__badge"><?php echo esc_html($webhook['format']); ?></span></td>
                            <td>
                                <div class="gsc-wpforms-free-webhook-list__status-wrap">
                                    <label class="gsc-wpforms-free-webhook-list__switch<?php echo $has_url ? '' : ' is-locked'; ?>"
                                        <?php if (! $has_url) : ?>
                                        hover-tooltip="<?php esc_attr_e('Set the webhook URL to enable this webhook.', 'gsheetconnector-wpforms'); ?>"
                                        <?php endif; ?>>
                                        <input type="checkbox" class="gsc-wpforms-free-webhook-list__toggle"
                                            data-webhook-id="<?php echo esc_attr($webhook['webhook_id']); ?>"
                                            data-form-id="<?php echo esc_attr($webhook['form_id']); ?>"
                                            aria-label="<?php esc_attr_e('Enable or disable this webhook', 'gsheetconnector-wpforms'); ?>"
                                            <?php checked($webhook['is_enabled']); ?>
                                            <?php disabled(! $has_url); ?>>
                                        <span class="gsc-wpforms-free-webhook-list__slider" aria-hidden="true"></span>
                                    </label>
                                </div>
                            </td>
                            <td>
                                <div class="gsc-wpforms-free-webhook-list__actions">
                                    <a class="gsc-wpforms-free-webhook-list__button gsc-wpforms-webhook-list__button--edit" href="<?php echo esc_url($edit_url); ?>"
                                        title="<?php esc_attr_e('Edit', 'gsheetconnector-wpforms'); ?>"
                                        aria-label="<?php esc_attr_e('Edit', 'gsheetconnector-wpforms'); ?>">
                                        <i class="fa-regular fa-pen-to-square" aria-hidden="true"></i>
                                    </a>
                                    <button type="button" class="gsc-wpforms-free-webhook-list__button gsc-wpforms-free-webhook-list__button--delete"
                                        data-webhook-id="<?php echo esc_attr($webhook['webhook_id']); ?>"
                                        data-form-id="<?php echo esc_attr($webhook['form_id']); ?>"
                                        title="<?php esc_attr_e('Delete', 'gsheetconnector-wpforms'); ?>"
                                        aria-label="<?php esc_attr_e('Delete', 'gsheetconnector-wpforms'); ?>">
                                        <i class="fa-regular fa-trash-can" aria-hidden="true"></i>
                                    </button>
                                    <span class="gscwpfp-loading-webhook"></span>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="gsc-wpforms-free-webhook-list__count">
            <?php
            /* translators: %d: number of webhooks. */
            echo esc_html(sprintf(_n('%d webhook', '%d webhooks', $webhook_count, 'gsheetconnector-wpforms'), $webhook_count));
            ?>
        </div>

        <!-- Free version limit popup: shown when "Add Webhook Feed" is clicked and a webhook already exists -->
        <div class="gsc-wpforms-free-webhook-list__limit-popup gscwpff-popup-overlay d-none">
            <div class="gscwpff-popup text-center" role="dialog" aria-modal="true" aria-labelledby="gsc-wpforms-free-webhook-limit-title">

                <div class="gsc-modal-icon">
                    <svg width="30px" height="30px" viewBox="0 0 24 24" fill="none" stroke="#d97706" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <rect x="5" y="11" width="14" height="9" rx="2"></rect>
                        <path d="M8 11V8a4 4 0 0 1 8 0v3"></path>
                    </svg>
                </div>

                <div class="gsc-modal-title" id="gsc-wpforms-free-webhook-limit-title"><?php esc_html_e('Unlock multiple webhook feeds', 'gsheetconnector-wpforms'); ?></div>

                <p class="gsc-modal-text"><?php esc_html_e('The free version includes one webhook feed. Upgrade to Pro to connect more forms and send entries to multiple integrations services.', 'gsheetconnector-wpforms'); ?></p>

                <div class="popup-actions d-flex justify-center gap-10">
                    <button type="button" class="btn deactivate-btn gsc-wpforms-free-webhook-list__limit-close"><?php esc_html_e('Cancel', 'gsheetconnector-wpforms'); ?></button>
                    <a href="https://www.gsheetconnector.com/wpforms-google-sheet-connector-pro" target="_blank" rel="noopener"
                        class="btn btn-primary text-decoration-none link-hover-white"><?php esc_html_e('Upgrade to Pro', 'gsheetconnector-wpforms'); ?></a>
                </div>

            </div>
        </div>

        <!-- Delete confirmation popup -->
        <div class="gsc-wpforms-free-webhook-list__popup gscwpff-popup-overlay d-none">
            <div class="gscwpff-popup text-center" role="dialog" aria-modal="true" aria-labelledby="gsc-wpforms-free-webhook-popup-title">

                <div class="gsc-modal-icon">
                    <svg width="30px" height="30px" viewBox="-0.5 0 25 25" fill="none" aria-hidden="true"
                        xmlns="http://www.w3.org/2000/svg">
                        <path
                            d="M18.2202 21.25H5.78015C5.14217 21.2775 4.50834 21.1347 3.94373 20.8364C3.37911 20.5381 2.90402 20.095 2.56714 19.5526C2.23026 19.0101 2.04372 18.3877 2.02667 17.7494C2.00963 17.111 2.1627 16.4797 2.47015 15.92L8.69013 5.10999C9.03495 4.54078 9.52077 4.07013 10.1006 3.74347C10.6804 3.41681 11.3346 3.24518 12.0001 3.24518C12.6656 3.24518 13.3199 3.41681 13.8997 3.74347C14.4795 4.07013 14.9654 4.54078 15.3102 5.10999L21.5302 15.92C21.8376 16.4797 21.9907 17.111 21.9736 17.7494C21.9566 18.3877 21.7701 19.0101 21.4332 19.5526C21.0963 20.095 20.6211 20.5381 20.0565 20.8364C19.4919 21.1347 18.8581 21.2775 18.2202 21.25V21.25Z"
                            stroke="#d97706" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                        </path>
                        <path
                            d="M10.8809 17.15C10.8809 17.0021 10.9102 16.8556 10.9671 16.7191C11.024 16.5825 11.1074 16.4586 11.2125 16.3545C11.3175 16.2504 11.4422 16.1681 11.5792 16.1124C11.7163 16.0567 11.8629 16.0287 12.0109 16.03C12.2291 16.034 12.4413 16.1021 12.621 16.226C12.8006 16.3499 12.9398 16.5241 13.0211 16.7266C13.1023 16.9292 13.122 17.1512 13.0778 17.3649C13.0335 17.5786 12.9272 17.7745 12.7722 17.9282C12.6172 18.0818 12.4203 18.1863 12.2062 18.2287C11.9921 18.2711 11.7703 18.2494 11.5685 18.1663C11.3666 18.0833 11.1938 17.9426 11.0715 17.7618C10.9492 17.5811 10.8829 17.3683 10.8809 17.15ZM11.2409 14.42L11.1009 9.20001C11.0876 9.07453 11.1008 8.94766 11.1398 8.82764C11.1787 8.70761 11.2424 8.5971 11.3268 8.5033C11.4112 8.40949 11.5144 8.33449 11.6296 8.28314C11.7449 8.2318 11.8697 8.20526 11.9959 8.20526C12.1221 8.20526 12.2469 8.2318 12.3621 8.28314C12.4774 8.33449 12.5805 8.40949 12.6649 8.5033C12.7493 8.5971 12.8131 8.70761 12.852 8.82764C12.8909 8.94766 12.9042 9.07453 12.8909 9.20001L12.7609 14.42C12.7609 14.6215 12.6808 14.8149 12.5383 14.9574C12.3957 15.0999 12.2024 15.18 12.0009 15.18C11.7993 15.18 11.606 15.0999 11.4635 14.9574C11.321 14.8149 11.2409 14.6215 11.2409 14.42Z"
                            fill="#d97706"></path>
                    </svg>
                </div>

                <div class="gsc-modal-title" id="gsc-wpforms-free-webhook-popup-title"><?php esc_html_e('Delete Webhook Feed', 'gsheetconnector-wpforms'); ?></div>

                <p class="gsc-modal-text"><?php esc_html_e('Are you sure you want to delete this webhook Feed?', 'gsheetconnector-wpforms'); ?></p>

                <div class="popup-actions d-flex justify-center gap-10">
                    <button type="button" class="btn deactivate-btn gsc-wpforms-webhook-list__popup-cancel"><?php esc_html_e('Cancel', 'gsheetconnector-wpforms'); ?></button>
                    <button type="button" class="btn btn-primary gsc-wpforms-webhook-list__popup-confirm"><?php esc_html_e('Delete', 'gsheetconnector-wpforms'); ?></button>
                </div>

            </div>
        </div>
    </div>
</div>
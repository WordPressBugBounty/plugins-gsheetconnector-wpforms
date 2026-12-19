<?php
defined('ABSPATH') || exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only IDs used to display a webhook; no state change.
$webhook_id = isset($_GET['webhook_id']) ? absint(wp_unslash($_GET['webhook_id'])) : 0;
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only IDs used to display a webhook; no state change.
$webhook_form_id = isset($_GET['form_id']) ? absint(wp_unslash($_GET['form_id'])) : 0;

$webhook_list_url = admin_url('admin.php?page=wpform-google-sheet-config&tab=inner-settings&sub_tab=webhook');

$webhook_feed      = null;
$webhook_forms     = array();
$webhook_form_data = array();

if (function_exists('wpforms')) {
    // WPForms 1.8+ uses obj(); older versions expose ->form directly.
    $webhook_form_api = method_exists(wpforms(), 'obj') ? wpforms()->obj('form') : wpforms()->form;
    $webhook_forms    = (array) $webhook_form_api->get('', array('orderby' => 'title', 'order' => 'ASC'));

    if ($webhook_form_id) {
        $webhook_form_data = $webhook_form_api->get($webhook_form_id, array('content_only' => true));
        $webhook_feed      = $webhook_form_data['settings']['gsc_wpforms_webhook_feed'][$webhook_id] ?? null;
    }
}

if (! is_array($webhook_feed)) : ?>
    <div class="gswpf-free">
        <div class="gsc-webhook-editor">
            <div class="gsc-webhook-editor__card">
                <p><?php esc_html_e('Webhook feed not found.', 'gsheetconnector-wpforms'); ?></p>
                <a href="<?php echo esc_url($webhook_list_url); ?>"><?php esc_html_e('Back to List', 'gsheetconnector-wpforms'); ?></a>
            </div>
        </div>
    </div>
    <?php
    return;
endif;

$webhook_name   = $webhook_feed['feedName'] ?? '';
$webhook_url    = $webhook_feed['webhookURL'] ?? '';
$webhook_format = $webhook_feed['format'] ?? 'json';

// Rows of every form, so the mapping can follow the "Select WPForms Form" choice.
$webhook_forms      = array_filter($webhook_forms); // get() returns false when there are no forms.
$webhook_forms_data = array();
foreach ($webhook_forms as $webhook_form) {
    $webhook_forms_data[$webhook_form->ID] = GSC_WPForms_Free_Webhook_AddOn::get_default_mapping(wpforms_decode($webhook_form->post_content));
}
$webhook_mapping = GSC_WPForms_Free_Webhook_AddOn::get_default_mapping($webhook_form_data);
$webhook_empty   = __('This form has no fields to send.', 'gsheetconnector-wpforms');

// Read only: the mapping cannot be changed.
$webhook_render_row = function ($row) {
    ?>
    <tr class="gsc-webhook-editor__mapping-row">
        <td>
            <select class="gsc-webhook-editor__field-select" aria-label="<?php esc_attr_e('Form Field', 'gsheetconnector-wpforms'); ?>" disabled>
                <?php if (isset($row['field_id'])) : ?>
                    <option value="<?php echo esc_attr($row['field_id']); ?>"><?php echo esc_html($row['label']); ?></option>
                <?php endif; ?>
            </select>
        </td>
        <td class="gsc-webhook-editor__arrow" aria-hidden="true">&rarr;</td>
        <td>
            <input type="text" aria-label="<?php esc_attr_e('Webhook Key', 'gsheetconnector-wpforms'); ?>" value="<?php echo esc_attr($row['key'] ?? ''); ?>" disabled>
        </td>
    </tr>
    <?php
};
?>
<div class="gswpf-free">
<div class="gsc-webhook-editor">
    <form method="post" class="gsc-webhook-editor__card" novalidate
        data-forms="<?php echo esc_attr(wp_json_encode((object) $webhook_forms_data)); ?>"
        data-error="<?php esc_attr_e('Something went wrong. Please reload the page and try again.', 'gsheetconnector-wpforms'); ?>">
        <input type="hidden" name="webhook_id" value="<?php echo esc_attr($webhook_id); ?>">
        <input type="hidden" name="source_form_id" value="<?php echo esc_attr($webhook_form_id); ?>">
        <input type="hidden" name="gsc_webhook_nonce" value="<?php echo esc_attr(wp_create_nonce('gsc_edit_webhook_' . $webhook_form_id . '_' . $webhook_id)); ?>">

        <div class="gsc-webhook-editor__heading">
            <a class="gsc-webhook-editor__back" href="<?php echo esc_url($webhook_list_url); ?>"><svg width="12" height="12" viewBox="0 0 12 12" fill="none" aria-hidden="true" focusable="false">
                    <path d="M8 1.5 3.5 6 8 10.5" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                </svg>Back to List</a>
            <div class="mb-10 d-flex flex-wrap justify-between align-center w-100">
                <div>
                    <div class="heading mt-0 mb-0"><?php esc_html_e('Edit Webhook Feed', 'gsheetconnector-wpforms'); ?></div>
                    <p><?php esc_html_e('Choose a form and set where its entries are sent.', 'gsheetconnector-wpforms'); ?></p>
                </div>
                <div>
                    <a href="https://www.gsheetconnector.com/docs/general/gsheetconnector-webhooks" target="_blank" class="btn import-form-feed-table d-flex align-center gap-5"><svg viewBox="0 0 24 24" fill="none" width="18" height="18"
                            stroke="currentColor" stroke-width="1.8"
                            stroke-linecap="round" stroke-linejoin="round"
                            aria-hidden="true">
                            <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" />
                            <path d="M14 2v6h6M8 13h8M8 17h8" />
                        </svg><?php esc_html_e('Documentation', 'gsheetconnector-wpforms'); ?></a>
                </div>
            </div>
        </div>

        <div class="gsc-webhook-editor__columns">
            <div class="gsc-webhook-editor__main">

                <label class="gsc-webhook-editor__enable<?php echo '' === $webhook_url ? ' is-locked' : ''; ?>" data-locked-title="Enter the webhook name and URL to enable this webhook.">
                    <span class="gsc-webhook-editor__enable-text">
                        <span class="systemifo fw-600 text-dark"><?php esc_html_e('Enable Webhook Feed', 'gsheetconnector-wpforms'); ?></span>
                        <small><?php esc_html_e('Turn on to send form data to the webhook URL.', 'gsheetconnector-wpforms'); ?></small>
                    </span>
                    <input type="checkbox" name="enabled" value="1" <?php checked(! empty($webhook_feed['enabled'])); ?> <?php disabled('' === $webhook_url); ?>>
                    <span class="gsc-webhook-editor__switch" aria-hidden="true"></span>
                </label>

                <div class="gsc-webhook-editor__field">
                    <label for="gsc-webhook-name"><?php esc_html_e('Webhook Name', 'gsheetconnector-wpforms'); ?></label>
                    <input type="text" id="gsc-webhook-name" name="feed_name" placeholder="Enter webhook name" value="<?php echo esc_attr($webhook_name); ?>" required>
                    <div class="input-msg d-none"><?php esc_html_e('Please fill out this field', 'gsheetconnector-wpforms'); ?></div>
                </div>

                <div class="gsc-webhook-editor__field">
                    <div class="gsc-url-label">
                        <label for="gsc-webhook-url"><?php esc_html_e('Webhook URL', 'gsheetconnector-wpforms'); ?></label>
                    </div>
                    <input type="url" id="gsc-webhook-url" name="webhook_url" placeholder="https://example.com/webhook" value="<?php echo esc_attr($webhook_url); ?>">
                    <div class="input-msg d-none"><?php esc_html_e('Please fill out this field', 'gsheetconnector-wpforms'); ?></div>
                </div>

                <div class="gsc-webhook-editor__method">
                    <span class="gsc-webhook-editor__method-label"><?php esc_html_e('Method', 'gsheetconnector-wpforms'); ?></span>
                    <span class="gsc-webhook-editor__method-value"><?php esc_html_e('POST', 'gsheetconnector-wpforms'); ?></span>
                </div>

                <div class="gsc-webhook-editor__field">
                    <label for="gsc-webhook-form"><?php esc_html_e('Select WPForms Form', 'gsheetconnector-wpforms'); ?></label>
                    <select id="gsc-webhook-form" name="form_id">
                        <?php foreach ($webhook_forms as $webhook_form) : ?>
                            <option value="<?php echo esc_attr($webhook_form->ID); ?>" <?php selected($webhook_form_id, $webhook_form->ID); ?>><?php echo esc_html($webhook_form->post_title); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="gsc-webhook-editor__mapping">
                    <h3><?php esc_html_e('Form Field Mapping', 'gsheetconnector-wpforms'); ?><span class="webhook-pro-ver-tag"><?php esc_html_e('PRO', 'gsheetconnector-wpforms'); ?></span></h3>
                    <p><?php esc_html_e('Every field of the selected form is sent, using its label as the webhook key.', 'gsheetconnector-wpforms'); ?></p>
                    <div class="gsc-webhook-editor__table-box">
                        <table>
                            <thead>
                                <tr>
                                    <th><?php esc_html_e('Form Field', 'gsheetconnector-wpforms'); ?></th>
                                    <th aria-label="Maps to"></th>
                                    <th><?php esc_html_e('Webhook Key', 'gsheetconnector-wpforms'); ?></th>
                                </tr>
                            </thead>
                            <tbody class="gsc-webhook-editor__mapping-rows" data-empty="<?php echo esc_attr($webhook_empty); ?>">
                                <?php
                                foreach ($webhook_mapping as $webhook_row) {
                                    $webhook_render_row($webhook_row);
                                }
                                ?>
                                <?php if (empty($webhook_mapping)) : ?>
                                    <tr><td colspan="3"><?php echo esc_html($webhook_empty); ?></td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                          <div class="gsc-webhook-editor__table-footer">
                            <button type="button" class="gsc-webhook-editor__add">+ <?php esc_html_e('Add Field', 'gsheetconnector-wpforms'); ?></button><span class="webhook-pro-ver-tag"><?php esc_html_e('PRO', 'gsheetconnector-wpforms'); ?></span>
                        </div>
                    </div>

                    <template id="gsc-webhook-editor__row-template">
                        <?php $webhook_render_row(array()); ?>
                    </template>
                </div>

                <fieldset class="gsc-webhook-editor__format">
                    <legend><?php esc_html_e('Format', 'gsheetconnector-wpforms'); ?></legend>
                    <label><input type="radio" name="format" value="json" <?php checked($webhook_format, 'json'); ?>> <?php esc_html_e('JSON', 'gsheetconnector-wpforms'); ?></label>
                    <label><input type="radio" name="format" value="wordwrap" <?php checked($webhook_format, 'wordwrap'); ?>> <?php esc_html_e('WordWrap', 'gsheetconnector-wpforms'); ?></label>
                </fieldset>

                <div class="gsc-webhook-editor__ajax-message gsc-msg fw-400 text-dark text-center pt-10 pb-10 manual-margin" role="status" aria-live="polite"></div>

            </div>

            <aside class="gsc-webhook-editor__notes">
                <h3><?php esc_html_e('Webhook Notes', 'gsheetconnector-wpforms'); ?></h3>
                <ul>
                    <li><?php esc_html_e('Send WPForms data to external services with webhooks.', 'gsheetconnector-wpforms'); ?></li>
                    <li><?php esc_html_e('Keep your webhook URL private.', 'gsheetconnector-wpforms'); ?></li>
                    <li><?php esc_html_e('The webhook URL must start with https://', 'gsheetconnector-wpforms'); ?></li>
                    <li><?php esc_html_e('Repeater fields are sent as a list of rows, with field labels as keys.', 'gsheetconnector-wpforms'); ?></li>
                    <li><?php esc_html_e('Turn on Enable Webhook, or entries will not be sent. Make sure the Webhook URL is not blank, otherwise you can not turn it on.', 'gsheetconnector-wpforms'); ?></li>
                    <li>
                        <strong><?php esc_html_e('JSON:', 'gsheetconnector-wpforms'); ?></strong>
                        <?php esc_html_e('Sends the entry as structured data in JSON format. Use it for automation tools and CRM platforms. Do not use WordWrap with these, because the data will be sent blank.', 'gsheetconnector-wpforms'); ?>
                    </li>
                    <li>
                        <strong><?php esc_html_e('WordWrap:', 'gsheetconnector-wpforms'); ?></strong>
                        <?php esc_html_e('Breaks long text into shorter lines, so it is easier to read. Use it for text messages in messaging platforms.', 'gsheetconnector-wpforms'); ?>
                    </li>
                    <li>
                        <strong>To Test:<?php esc_html_e('Webhook', 'gsheetconnector-wpforms'); ?></strong>
                         <?php esc_html_e('Paste a URL from', 'gsheetconnector-wpforms'); ?> <a href="https://webhook.site/" target="_blank" rel="noopener noreferrer"><?php esc_html_e('webhook.site', 'gsheetconnector-wpforms'); ?></a><?php esc_html_e(', then submit the form.', 'gsheetconnector-wpforms'); ?>
                    </li>
                </ul>
            </aside>
        </div>

        <div class="gsc-webhook-editor__actions">
            <span class="wpforms-fetch-load mt-10">&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;</span>
            <button type="button" class="gsc-webhook-editor__button gsc-free-webhook-editor__test" data-busy-label="<?php esc_attr_e('Sending...', 'gsheetconnector-wpforms'); ?>">
                <?php esc_html_e('Send Test Data', 'gsheetconnector-wpforms'); ?>
            </button>
            <button type="button" class="gsc-webhook-editor__button gsc-free-edit-webhook" data-busy-label="<?php esc_attr_e('Saving...', 'gsheetconnector-wpforms'); ?>">
               <?php esc_html_e(' Save Settings', 'gsheetconnector-wpforms'); ?>
            </button>
        </div>
    </form>
</div>
</div>

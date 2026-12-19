<?php
/**
 * Webhook feeds: building the data and sending it on form submission.
 * The editor's AJAX requests are handled in WPforms_Googlesheet_Services.
 * The feed format is shared with the Pro plugin, so feeds carry over on upgrade.
 *
 * Feeds are stored in the form itself: settings > gsc_wpforms_webhook_feed > {webhook ID}.
 *
 * @since 4.2.7
 */
defined('ABSPATH') || exit;

class GSC_WPForms_Free_Webhook_AddOn
{
    const FEEDS_KEY = 'gsc_wpforms_webhook_feed';

    /** The free version allows this many webhook feeds in total; more need the Pro version. */
    const FREE_FEED_LIMIT = 1;

    /**
     * Number of webhook feeds across all forms.
     *
     * @return int
     */
    public static function count_feeds()
    {
        if (!function_exists('wpforms')) {
            return 0;
        }

        // WPForms 1.8+ uses obj(); older versions expose ->form directly.
        $form_api = method_exists(wpforms(), 'obj') ? wpforms()->obj('form') : wpforms()->form;
        // get() returns false when there are no forms yet.
        $forms = $form_api ? array_filter((array) $form_api->get('', array('orderby' => 'title', 'order' => 'ASC'))) : array();
        $count = 0;

        foreach ($forms as $form) {
            $form_data = wpforms_decode($form->post_content);
            $feeds     = $form_data['settings'][self::FEEDS_KEY] ?? array();
            $count    += is_array($feeds) ? count($feeds) : 0;
        }

        return $count;
    }

    /** Field types that hold no value to send, or hold sensitive data. */
    const EXCLUDED_TYPES = array('divider', 'html', 'content', 'pagebreak', 'captcha', 'entry-preview', 'layout', 'internal-information', 'password', 'credit-card', 'stripe-credit-card', 'square', 'paypal-commerce', 'authorize_net');

    private static $instance = null;

    public static function get_instance()
    {
        if (null === self::$instance) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    private function __construct()
    {
        /* After the Google Sheets feeds (priority 10), so a slow webhook never delays them. */
        add_action('wpforms_process_complete', array($this, 'send_on_submission'), 20, 3);
    }

    /**
     * Fields that can be mapped. Repeater child fields are left out: a repeater is mapped as a whole.
     *
     * @param array $form_data Form data.
     * @return array Field ID => label.
     */
    public static function get_mappable_fields($form_data)
    {
        $form_fields = (array) ($form_data['fields'] ?? array());
        $children    = array();

        foreach ($form_fields as $field) {
            if ('repeater' === ($field['type'] ?? '')) {
                $children = array_merge($children, self::get_repeater_child_ids($field));
            }
        }

        $fields = array();
        foreach ($form_fields as $field) {
            if (!isset($field['id']) || in_array($field['type'] ?? '', self::EXCLUDED_TYPES, true) || in_array((string) (int) $field['id'], $children, true)) {
                continue;
            }
            $fields[(string) $field['id']] = self::get_field_label($field);
        }

        return $fields;
    }

    /**
     * The mapping is fixed: every field of the form, with its label as the webhook key.
     *
     * @param array $form_data Form data.
     * @return array List of rows: "field_id", "label", "key".
     */
    public static function get_default_mapping($form_data)
    {
        $mapping = array();
        $used    = array();

        foreach (self::get_mappable_fields($form_data) as $id => $label) {
            $base = strtolower(trim(preg_replace('/[^a-zA-Z0-9]+/', '_', $label), '_'));
            // Labels without latin letters or digits still get a key.
            $base = '' !== $base ? $base : 'field_' . $id;
            $key  = $base;
            for ($i = 1; isset($used[$key]); $i++) {
                $key = $base . '_' . $id . ($i > 1 ? '_' . $i : '');
            }
            $used[$key] = true;
            $mapping[]  = array('field_id' => (string) $id, 'label' => $label, 'key' => $key);
        }

        return $mapping;
    }

    public static function get_field_label($field)
    {
        if (isset($field['label']) && '' !== (string) $field['label']) {
            return (string) $field['label'];
        }

        /* translators: %s: field ID. */
        return sprintf(__('Field #%s', 'gsheetconnector-wpforms'), $field['id']);
    }

    /** Original child IDs: during a submission WPForms also lists the row clones ("6_2") in the columns. */
    private static function get_repeater_child_ids($field)
    {
        $ids = array();
        foreach ((array) ($field['columns'] ?? array()) as $column) {
            foreach ((array) ($column['fields'] ?? array()) as $child_id) {
                $ids[] = (string) (int) $child_id;
            }
        }

        return array_unique($ids);
    }

    private static function clean_value($value)
    {
        if (is_array($value)) {
            $value = implode(', ', array_filter($value, 'is_scalar'));
        }

        return html_entity_decode((string) $value, ENT_QUOTES, 'UTF-8');
    }

    /**
     * A repeater's rows as a list of label => value. Submitted rows are keyed "{id}" (first row), then "{id}_{n}".
     */
    private static function get_repeater_rows($repeater, $form_data, $fields)
    {
        $rows = array();

        foreach (self::get_repeater_child_ids($repeater) as $child_id) {
            $child = $form_data['fields'][$child_id] ?? array();
            if (empty($child) || in_array($child['type'] ?? '', self::EXCLUDED_TYPES, true)) {
                continue;
            }
            $label = self::get_field_label($child);

            foreach ($fields as $key => $field) {
                if (!preg_match('/^' . preg_quote($child_id, '/') . '(?:_(\d+))?$/', (string) $key, $match)) {
                    continue;
                }
                $index = isset($match[1]) ? (int) $match[1] : 0;
                $name  = isset($rows[$index][$label]) ? $label . '_' . $child_id : $label;

                $rows[$index][$name] = self::clean_value($field['value'] ?? '');
            }
        }

        ksort($rows);

        return array_values($rows);
    }

    /**
     * The data sent to the webhook: one item per form field.
     */
    public static function build_json_body($form_data, $fields)
    {
        $body = array();

        foreach (self::get_default_mapping($form_data) as $row) {
            $field_id = $row['field_id'];

            $body[$row['key']] = 'repeater' === ($form_data['fields'][$field_id]['type'] ?? '')
                ? self::get_repeater_rows($form_data['fields'][$field_id], $form_data, $fields)
                : self::clean_value($fields[$field_id]['value'] ?? '');
        }

        return $body;
    }

    /** "key: value" lines; repeater rows are numbered below their key. */
    public static function build_wordwrap_body($body)
    {
        $lines = array();

        foreach ($body as $key => $value) {
            if (!is_array($value)) {
                $lines[] = $key . ': ' . $value;
                continue;
            }

            $lines[] = $key . ':';
            foreach ($value as $number => $row) {
                $parts = array();
                foreach ($row as $label => $child_value) {
                    $parts[] = $label . ': ' . $child_value;
                }
                $lines[] = ($number + 1) . ') ' . implode(' | ', $parts);
            }
        }

        return implode("\n", $lines);
    }

    /**
     * Used for submissions and for "Send Test Data".
     *
     * @return true|WP_Error
     */
    public static function send_webhook($feed, $body, $form_data)
    {
        $url     = (string) $feed['webhookURL'];
        $as_text = 'wordwrap' === ($feed['format'] ?? 'json');

        // Slack incoming webhooks only accept a "text" message, whichever format is selected.
        if (0 === strpos($url, 'https://hooks.slack.com/services/')) {
            $text    = 'New submission: ' . ($form_data['settings']['form_title'] ?? '') . "\n" . self::build_wordwrap_body($body);
            // Escape Slack control characters so visitors cannot inject mentions such as <!channel>.
            $body    = array('text' => str_replace(array('&', '<', '>'), array('&amp;', '&lt;', '&gt;'), $text));
            $as_text = false;
        }

        $response = wp_safe_remote_post($url, array(
            'headers' => array('Content-Type' => $as_text ? 'text/plain; charset=utf-8' : 'application/json; charset=utf-8'),
            'body'    => $as_text ? self::build_wordwrap_body($body) : wp_json_encode((object) $body),
            'timeout' => 15,
        ));

        if (is_wp_error($response)) {
            return $response;
        }

        $code = (int) wp_remote_retrieve_response_code($response);

        if ($code < 200 || $code >= 300) {
            /* translators: %d: HTTP status code. */
            return new WP_Error('webhook_http_error', sprintf(__('The webhook URL returned HTTP status %d.', 'gsheetconnector-wpforms'), $code));
        }

        return true;
    }

    /**
     * Send every enabled webhook of the submitted form. A failure is logged and never stops the submission.
     */
    public function send_on_submission($fields, $entry, $form_data)
    {
        $feeds = $form_data['settings'][self::FEEDS_KEY] ?? array();

        if (empty($feeds) || !is_array($feeds)) {
            return;
        }

        foreach ($feeds as $webhook_id => $feed) {
            if (empty($feed['enabled']) || empty($feed['webhookURL'])) {
                continue;
            }

            try {
                $body   = self::build_json_body($form_data, (array) $fields);
                $result = self::send_webhook($feed, $body, $form_data);
                $error  = is_wp_error($result) ? $result->get_error_message() : '';
            } catch (\Throwable $e) {
                $error = $e->getMessage();
            }

            if ('' !== $error) {
                Wpform_gs_Connector_Utility::gs_debug_log(sprintf('Webhook failed for form %d, feed %d: %s', absint($form_data['id'] ?? 0), absint($webhook_id), $error));
            }
        }
    }

    private static function form_handler()
    {
        // WPForms 1.8+ uses obj(); older versions expose ->form directly.
        return method_exists(wpforms(), 'obj') ? wpforms()->obj('form') : wpforms()->form;
    }

    /**
     * Form data exactly as stored, for changing and saving it back with save_form().
     * wpforms_decode() and get(content_only) remove backslashes, which saving would then make permanent.
     *
     * @return array|false
     */
    public static function read_form($form_id)
    {
        $form = $form_id ? self::form_handler()->get($form_id) : false;
        $data = $form ? json_decode($form->post_content, true) : false;

        return is_array($data) ? $data : false;
    }

    /** True while save_form() is running. */
    private static $saving = false;

    /**
     * A webhook save changes no Google Sheet setting, so the sheet sync of a form save is skipped.
     */
    public static function is_saving()
    {
        return self::$saving;
    }

    /**
     * Save form data from read_form(). Values added to it must be wp_slash()'d.
     * Returns false when WPForms could not save it.
     */
    public static function save_form($form_id, $form_data)
    {
        // WPForms unslashes the data on save unless form data slashing is enabled.
        $slashing = function_exists('wpforms_is_form_data_slashing_enabled') && wpforms_is_form_data_slashing_enabled();

        /* Keep notices printed by other save hooks out of the JSON response. */
        ob_start();
        self::$saving = true;
        try {
            $saved = self::form_handler()->update($form_id, $slashing ? $form_data : wp_slash($form_data));
        } finally {
            self::$saving = false;
            ob_end_clean();
        }

        return (bool) $saved;
    }
}

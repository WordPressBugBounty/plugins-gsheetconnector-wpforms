<?php
/* Exit if accessed directly */
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Export a feed to a JSON file and import it back into a form.
 *
 * Used by WPGS_FormBuilder. A feed is part of the form settings, so an imported feed is saved with
 * the WPForms form update: the header row, formatting and Cron Schedule are handled by the same
 * code as the builder's Save button.
 *
 * @since 4.0.6
 */
trait WPGS_Feed_Transfer
{
    /**
     * Hooks.
     *
     * @since 4.0.6
     */
    protected function feed_transfer_hooks()
    {
        add_action('wp_ajax_gscwpff_export_feed', [$this, 'ajax_export_feed']);
        add_action('wp_ajax_gscwpff_import_feed', [$this, 'ajax_import_feed']);
        add_action('wpforms_builder_enqueues', [$this, 'enqueue_feed_transfer_assets'], 11);
    }

    /**
     * Script of the Export and Import buttons.
     *
     * @since 4.0.6
     */
    public function enqueue_feed_transfer_assets()
    {
      

        wp_enqueue_script(
            'gscwpff-feed-transfer',
            WPFORMS_GOOGLESHEET_URL . 'assets/js/wpform-gs-feed-export-import.js',
            ['wpforms-builder'],
            (string) filemtime(WPFORMS_GOOGLESHEET_PATH . 'assets/js/wpform-gs-feed-export-import.js'),
            true
        );

        wp_localize_script(
            'gscwpff-feed-transfer',
            'wpgsFeedTransfer',
            [
                'nonce'         => wp_create_nonce('gscwpff_feed_transfer'),
                'exportTitle'   => __('Export Feed', 'gsheetconnector-wpforms'),
                'importTitle'   => __('Import Feed', 'gsheetconnector-wpforms'),
                'importHelp'    => __('Upload a GSheetConnector for WPForms feed file to import.', 'gsheetconnector-wpforms'),
                'importWarning' => __('Importing will replace the current feed settings for this form. This cannot be undone.', 'gsheetconnector-wpforms'),
                'import'        => __('Import', 'gsheetconnector-wpforms'),
                'uploadLabel'   => __('Upload JSON File', 'gsheetconnector-wpforms'),
                'uploadHint'    => __('Click to select your .json file', 'gsheetconnector-wpforms'),
                'cancel'        => __('Cancel', 'gsheetconnector-wpforms'),
                'ok'            => __('OK', 'gsheetconnector-wpforms'),
                'chooseFile'    => __('Please choose a .json file.', 'gsheetconnector-wpforms'),
                'saveFirst'     => __('You have unsaved changes. Save the form first, then import the feed.', 'gsheetconnector-wpforms'),
                'exportUnsaved' => __('You have unsaved changes. The export contains the last saved settings of this feed.', 'gsheetconnector-wpforms'),
                'exportSaved'   => __('Export last saved', 'gsheetconnector-wpforms'),
                'error'         => __('Something went wrong. Reload the page and try again.', 'gsheetconnector-wpforms'),
            ]
        );
    }

    /**
     * "Import Feed" button, shown in the title of the feed settings.
     *
     * @since 4.0.6
     * @param \WPForms_Builder_Panel_Settings $builder_panel_settings Panel.
     */
    protected function render_import_feed_button($builder_panel_settings)
    {

        $classes = $this->get_html_class(['gscwpff-import-feed'], $builder_panel_settings);

        printf(
            '<button type="button" class="%1$s" style="margin-left:auto;">%2$s</button>',
            esc_attr($classes),
            esc_html__('Import Feed', 'gsheetconnector-wpforms')
        );
    }

    /**
     * "Export Feed" icon, shown next to the pencil icon of a feed.
     *
     * @since 4.0.6
     */
    protected function render_export_feed_button()
    {
       

        printf(
            '<button type="button" class="gscwpff-export-feed" title="%1$s" aria-label="%1$s"><i class="fa fa-upload"></i></button>',
            esc_attr__('Export Feed', 'gsheetconnector-wpforms')
        );
    }

    /**
     * Checks shared by export and import; ends the request when one fails.
     *
     * @since 4.0.6
     * @return array Form ID and decoded form data.
     */
    private function feed_transfer_request()
    {
        if (!check_ajax_referer('gscwpff_feed_transfer', 'security', false)) {
            wp_send_json_error(__('Invalid security token. Reload the page and try again.', 'gsheetconnector-wpforms'), 403);
        }

        $form_id = isset($_POST['form_id']) ? absint($_POST['form_id']) : 0;

        if (!$form_id || !wpforms_current_user_can('edit_form_single', $form_id)) {
            wp_send_json_error(__('You do not have permission to edit this form.', 'gsheetconnector-wpforms'), 403);
        }

        

        $form = get_post($form_id);
        /* Not wpforms_decode(): it removes backslashes, which breaks a column order with quotes in a name. */
        $form_data = ($form && 'wpforms' === $form->post_type) ? json_decode($form->post_content, true) : false;

        if (!is_array($form_data)) {
            wp_send_json_error(__('The form could not be loaded. Reload the page and try again.', 'gsheetconnector-wpforms'));
        }

        return [$form_id, $form_data];
    }

    /**
     * AJAX: return one saved feed as the content of a JSON file.
     *
     * @since 4.0.6
     */
    public function ajax_export_feed()
    {
        list($form_id, $form_data) = $this->feed_transfer_request();

        $feed_id = isset($_POST['feed_id']) ? absint($_POST['feed_id']) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked in feed_transfer_request().
        $feed    = $form_data['settings']['wpgs_spreadsheets'][$feed_id] ?? null;

        if (!is_array($feed)) {
            wp_send_json_error(__('This feed is not saved yet. Save the form, then export it.', 'gsheetconnector-wpforms'));
        }

        $feed_name = (string) ($feed['name'] ?? '');
        $manual    = 'automatic' !== ($feed['gs_sheet_integration_mode'] ?? '');
        $sheet_id  = (string) ($feed[$manual ? 'gs_sheet_manuals_sheet_id' : 'gs_sheet_select_name'] ?? '');
        $tab_id    = (string) ($feed[$manual ? 'gs_sheet_manuals_sheet_tab_id' : 'gs_sheet_select_tab'] ?? '');

        /* Automatic mode stores only the IDs in the feed; the names are in the fetched sheet list. */
        $sheet_name = $manual ? (string) ($feed['gs_sheet_manuals_sheet_name'] ?? '') : '';
        $tab_name   = $manual ? (string) ($feed['gs_sheet_manuals_sheet_tab_name'] ?? '') : '';

        if (!$manual) {
            foreach ((array) get_option('wpforms_gs_sheetId') as $name => $spreadsheet) {
                if (!is_array($spreadsheet) || (string) ($spreadsheet['id'] ?? '') !== $sheet_id) {
                    continue;
                }
                $sheet_name = (string) $name;
                foreach ((array) ($spreadsheet['tabId'] ?? []) as $tab => $id) {
                    if ((string) $id === $tab_id) {
                        $tab_name = (string) $tab;
                    }
                }
            }
        }

        $out = [
            'plugin' => 'gsheetconnector-wpforms',
            'feeds'  => [[
                'form_id'    => $form_id,
                'form_title' => (string) ($form_data['settings']['form_title'] ?? ''),
                'feed_id'    => $feed_id,
                'feed_name'  => $feed_name,
                'sheet_id'   => $sheet_id,
                'sheet_name' => $sheet_name,
                'tab_id'     => $tab_id,
                'tab_name'   => $tab_name,
                'data'       => $feed,
            ]],
        ];

        $file_name = sanitize_file_name($feed_name);

        wp_send_json_success([
            'file_name' => 'gsheet-feed-' . ('' !== $file_name ? $file_name : $feed_id) . '.json',
            'content'   => wp_json_encode($out, JSON_PRETTY_PRINT),
        ]);
    }

    /**
     * AJAX: replace the feed of a form with the one in an exported JSON file.
     * A form has one feed in this plugin. The file is checked first, so a rejected file changes nothing.
     *
     * @since 4.0.6
     */
    public function ajax_import_feed()
    {
        list($form_id, $form_data) = $this->feed_transfer_request();

        /* Importing a feed needs WPForms . */
        if (!gscwpff_wpforms_is_free()) {
            wp_send_json_error(__('Importing feeds requires WPForms .', 'gsheetconnector-wpforms'), 403);
        }

        $invalid_file = __('The import file is invalid or could not be uploaded.', 'gsheetconnector-wpforms');
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce checked above; temporary path is checked with is_uploaded_file().
        $tmp_name = isset($_FILES['feed_file']['tmp_name']) ? $_FILES['feed_file']['tmp_name'] : '';

        if (!$tmp_name || !is_uploaded_file($tmp_name) || filesize($tmp_name) > MB_IN_BYTES) {
            wp_send_json_error($invalid_file);
        }

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local uploaded file.
        $file = json_decode(file_get_contents($tmp_name), true);

        if (!is_array($file) || 'gsheetconnector-wpforms' !== ($file['plugin'] ?? '') || empty($file['feeds']) || !is_array($file['feeds'])) {
            wp_send_json_error($invalid_file);
        }

        if (count($file['feeds']) > 1) {
            wp_send_json_error(__('This file contains more than one feed. This plugin supports one feed per form.', 'gsheetconnector-wpforms'));
        }

        $import_feed = reset($file['feeds']);
        $error       = $this->check_imported_feed($import_feed, $form_id, $form_data);

        if ($error) {
            wp_send_json_error($error);
        }

        $feeds = $form_data['settings']['wpgs_spreadsheets'] ?? [];
        $feeds = is_array($feeds) ? $feeds : [];

        /* Several feeds were set up with the free plugin: do not choose one of them to overwrite. */
        if (count($feeds) > 1) {
            wp_send_json_error(__('This form has more than one feed, so there is no single feed to replace. Nothing was changed.', 'gsheetconnector-wpforms'));
        }

        $feed_id = $feeds ? array_key_first($feeds) : 1;
        $feed    = $this->prepare_imported_feed($import_feed['data'], $feed_id);

        $feed['name'] = sanitize_text_field((string) ($feed['name'] ?? ''));
        if ('' === $feed['name']) {
            $feed['name'] = __('Imported Feed', 'gsheetconnector-wpforms');
        }

        $form_data['settings']['wpgs_spreadsheets'] = [$feed_id => $feed];

        /* The imported feed must not inherit what was remembered for the replaced one. */
        $sheet_state = get_post_meta($form_id, 'wpgs_feed_sheet_state', true);
        if (is_array($sheet_state) && isset($sheet_state[$feed_id])) {
            unset($sheet_state[$feed_id]);
            update_post_meta($form_id, 'wpgs_feed_sheet_state', $sheet_state);
        }

        /* WPForms removes slashes from the data it is given, unless its own slashing mode is on. */
        $slashing = function_exists('wpforms_is_form_data_slashing_enabled') && wpforms_is_form_data_slashing_enabled();
        $handler  = method_exists(wpforms(), 'obj') ? wpforms()->obj('form') : wpforms()->form;
        $saved    = false;

        /* Keep notices printed during the sheet update out of the JSON response. */
        ob_start();
        try {
            $saved = $handler->update($form_id, $slashing ? $form_data : wp_slash($form_data));
        } catch (\Throwable $e) {
            if (class_exists('gscwpff_Error_Logs')) {
                gscwpff_Error_Logs::log_to_db('Feed_Import_Failed', 0, $e->getMessage(), ['context' => 'Feed import', 'form_id' => $form_id]);
            }
        }
        ob_end_clean();

        if (!$saved) {
            wp_send_json_error(__('The feed could not be saved. Please try again.', 'gsheetconnector-wpforms'));
        }

        /*
         * Submissions are sent using this copy of the feed. The form save leaves the old copy in place
         * when the sheet or tab name is empty, so entries would keep going to the replaced sheet.
         */
        $connected = '' !== (string) $feed['gs_sheet_manuals_sheet_name'] && '' !== (string) $feed['gs_sheet_manuals_sheet_tab_name'];
        update_post_meta($form_id, 'wpform_gs_settings', $connected ? wp_slash($feed) : '');

        wp_send_json_success([
            'message'  => __('Feed imported. The previous feed settings were replaced.', 'gsheetconnector-wpforms'),
            'redirect' => self::feed_settings_url($form_id),
        ]);
    }

    /**
     * Why a feed of an import file cannot be added to this form.
     *
     * @since 4.0.6
     * @param mixed $import_feed Feed entry of the file.
     * @param int   $form_id     Target form.
     * @param array $form_data   Target form data.
     * @return string Error message, empty when the feed can be imported.
     */
    private function check_imported_feed($import_feed, $form_id, $form_data)
    {
        $data = is_array($import_feed) ? ($import_feed['data'] ?? null) : null;

        if (!is_array($data) || !in_array($data['gs_sheet_integration_mode'] ?? '', ['automatic', 'manual'], true)) {
            return __('This file does not contain a Google Sheets feed.', 'gsheetconnector-wpforms');
        }

        /* Only the manual sheet settings are used by this plugin. */
        if ('automatic' === $data['gs_sheet_integration_mode']) {
            return __('This feed uses Automatic Google Sheets Configuration, which requires the free version.', 'gsheetconnector-wpforms');
        }

        /* The sheet and tab IDs are printed inside links of the feed settings. */
        foreach (['gs_sheet_select_name', 'gs_sheet_select_tab', 'gs_sheet_manuals_sheet_id', 'gs_sheet_manuals_sheet_tab_id'] as $key) {
            if (isset($data[$key]) && (!is_scalar($data[$key]) || preg_match('/[\'"<>]/', (string) $data[$key]))) {
                return __('This file contains an invalid Spreadsheet ID or Tab ID.', 'gsheetconnector-wpforms');
            }
        }

        /* Form IDs differ between sites, so match by form title; without a title fall back to the form ID. */
        $file_title = trim((string) ($import_feed['form_title'] ?? ''));
        $same_form  = ('' !== $file_title)
            ? (0 === strcasecmp($file_title, trim((string) ($form_data['settings']['form_title'] ?? ''))))
            : (absint($import_feed['form_id'] ?? 0) === $form_id);

        if (!$same_form) {
            return __('This feed was exported from a different form. Import it into the form it was exported from.', 'gsheetconnector-wpforms');
        }

        $missing = array_diff($this->get_feed_field_ids($data), array_map('intval', array_keys((array) ($form_data['fields'] ?? []))));

        if ($missing) {
            /* translators: %s: list of missing field IDs */
            return sprintf(__('Your fields do not match this form. Missing field IDs on this form: %s', 'gsheetconnector-wpforms'), implode(', ', $missing));
        }

        return '';
    }

    /**
     * IDs of the form fields a feed uses: switched-on columns, conditional logic and smart tags.
     *
     * @since 4.0.6
     * @param array $feed Feed settings.
     * @return int[]
     */
    private function get_feed_field_ids($feed)
    {
        $ids = [];

        foreach ($feed as $key => $value) {
            if (!empty($value) && preg_match('/^enable_(\d+)$/', (string) $key, $match)) {
                $ids[] = (int) $match[1];
            }
        }

        if (!empty($feed['conditional_logic'])) {
            foreach ((array) ($feed['conditionals'] ?? []) as $group) {
                foreach ((array) $group as $rule) {
                    if (isset($rule['field']) && is_numeric($rule['field'])) {
                        $ids[] = (int) $rule['field'];
                    }
                }
            }
        }

        $headers = (array) ($feed['headers'] ?? []);
        array_walk_recursive($headers, function ($value) use (&$ids) {
            if (is_string($value) && preg_match_all('/\{field_[a-z_]*id="(\d+)/', $value, $matches)) {
                $ids = array_merge($ids, array_map('intval', $matches[1]));
            }
        });

        return array_values(array_unique($ids));
    }

    /**
     * Clean an imported feed and give its column order the new feed ID.
     *
     * @since 4.0.6
     * @param array $feed    Feed settings from the file.
     * @param int   $feed_id Feed ID in the target form.
     * @return array
     */
    private function prepare_imported_feed($feed, $feed_id)
    {
        $order = isset($feed['header_row_order']) ? json_decode((string) $feed['header_row_order'], true) : null;
        unset($feed['header_row_order']);

        $feed = map_deep($feed, [$this, 'sanitize_imported_value']);

        /* Keys read without a check when the form is saved. */
        $feed += [
            'gs_sheet_select_name'            => '',
            'gs_sheet_select_tab'             => '',
            'gs_sheet_create_new_name'        => '',
            'gs_sheet_manuals_sheet_name'     => '',
            'gs_sheet_manuals_sheet_id'       => '',
            'gs_sheet_manuals_sheet_tab_id'   => '',
            'gs_sheet_manuals_sheet_tab_name' => '',
        ];

        if (!is_array($order)) {
            return $feed;
        }

        $columns = [];

        foreach ($order as $column) {
            $field_id = is_array($column) ? ($column['field_id'] ?? '') : '';

            /* The Columns Manager prints the ID in HTML attributes. */
            if (!is_string($field_id) || !preg_match('/^[A-Za-z0-9_\-]+$/', $field_id)) {
                continue;
            }

            $details = [];
            foreach ((array) ($column['field_details'] ?? []) as $key => $value) {
                $details[$key] = preg_replace('/[^A-Za-z0-9_\- ]/', '', (string) (is_scalar($value) ? $value : ''));
            }
            if (isset($details['blockId'])) {
                $details['blockId'] = (string) $feed_id;
            }
            if (isset($details['field_class'])) {
                $details['field_class'] = preg_replace(['/^order-\d+-/', '/^(wpgs_cf_\d+_)\d+$/'], ['order-' . $feed_id . '-', '${1}' . $feed_id], $details['field_class']);
            }

            $columns[] = [
                'field_id'      => preg_replace('/(wpgs_spreadsheets-)\d+(-enable_)/', '${1}' . $feed_id . '${2}', $field_id),
                'column_name'   => (string) $this->sanitize_imported_value((string) ($column['column_name'] ?? '')),
                'field_details' => $details,
            ];
        }

        $feed['header_row_order'] = wp_json_encode($columns, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return $feed;
    }

    /**
     * Strip unsafe HTML from imported text. Text without a tag is kept as it is.
     *
     * @since 4.0.6
     * @param mixed $value Value.
     * @return mixed
     */
    public function sanitize_imported_value($value)
    {
        return (is_string($value) && false !== strpos($value, '<')) ? wp_kses_post($value) : $value;
    }
}

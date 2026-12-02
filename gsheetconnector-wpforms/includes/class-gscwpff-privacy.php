<?php

/**
 * GDPR & Privacy Policy notices for WPForms.
 *
 * - Appends an editable GDPR notice (and an optional "Powered by GSheetConnector" credit)
 *   below every WPForms form.
 * - Appends an editable Privacy Policy notice to the site's designated Privacy Policy page.
 * - AJAX endpoints used by the "GDPR & Privacy Policy" admin tab (save + live form preview).
 *
 * The credit and the Privacy Policy notice link to external sites, so both stay off until the
 * administrator switches them on.
 *
 * @since 4.2.6
 */

if (!defined('ABSPATH')) {
	exit;
}

class GSCWPFF_Privacy
{
	/**
	 * Option holding the 'privacy', 'gdpr' and 'branding' settings. It deliberately uses the Pro
	 * plugin's name and structure, so the settings carry over when a site upgrades to Pro.
	 */
	const OPTION = 'gscwpfp_privacy_settings';

	/** Nonce action shared by the tab's AJAX requests. */
	const NONCE_ACTION = 'gscwpff-privacy-setting-ajax-nonce';

	public function __construct()
	{
		/* Store the defaults, so an upgrade to Pro keeps them. */
		add_action('init', array($this, 'save_default_settings'));

		/* Admin tab: save the settings, and render a live form preview. */
		add_action('wp_ajax_gscwpff_save_privacy_setting', array($this, 'save_privacy_setting'));
		add_action('wp_ajax_gscwpff_preview_form', array($this, 'preview_form'));

		/* Front end: GDPR notice and credit below the form. */
		add_action('wpforms_frontend_output_after', array($this, 'output_form_notices'));

		/* Front end: Privacy Policy notice at the end of the Privacy Policy page. */
		add_filter('the_content', array($this, 'append_privacy_notice'), 20);
	}

	/* ------------------------------------------------------------------
	 * Settings
	 * ---------------------------------------------------------------- */

	/**
	 * Saved settings with defaults filled in for all three blocks.
	 *
	 * @return array array('privacy' => array, 'gdpr' => array, 'branding' => array)
	 */
	public static function get_settings()
	{
		$saved = get_option(self::OPTION, array());
		if (!is_array($saved)) {
			$saved = array();
		}

		$defaults = array(
			'privacy'  => array(
				'enabled' => 0,
				'text'    => '',
			),
			'gdpr'     => array(
				'enabled' => 1,
				'text'    => '',
			),
			'branding' => array(
				'enabled'  => 0,
				'display'  => 'visible',
				'nofollow' => 1,
			),
		);

		foreach ($defaults as $key => $block_defaults) {
			$block          = isset($saved[$key]) && is_array($saved[$key]) ? $saved[$key] : array();
			$defaults[$key] = wp_parse_args($block, $block_defaults);
		}

		return $defaults;
	}

	/**
	 * Save the default settings if none are stored yet; existing settings are never overwritten.
	 *
	 * Pro switches all three blocks on while the option is missing, so without this an upgrade
	 * would turn on the Privacy Policy notice and the credit.
	 */
	public function save_default_settings()
	{
		if (false === get_option(self::OPTION)) {
			add_option(self::OPTION, self::get_settings());
		}
	}

	/**
	 * Default Privacy Policy notice (HTML).
	 *
	 * @return string
	 */
	public static function default_privacy_text()
	{
		$google_link = '<a href="' . esc_url('https://policies.google.com/privacy') . '" target="_blank" rel="noopener noreferrer">'
			. esc_html__('Privacy Policy', 'gsheetconnector-wpforms') . '</a>';

		$gsc_link = '<a href="' . esc_url('https://www.gsheetconnector.com/privacy-policy') . '" target="_blank" rel="noopener noreferrer">'
			. esc_html__('GSheetConnector Privacy Policy', 'gsheetconnector-wpforms') . '</a>';

		$html  = '<p><strong>' . esc_html__('Contact Form Submissions and Google Sheets Integration', 'gsheetconnector-wpforms') . '</strong></p>';
		$html .= '<p>' . esc_html__('When you submit an inquiry through our website\'s contact forms, we collect the personal information you provide, such as your name, email address, phone number, and message details, for the purpose of processing your submission, responding to your inquiry, and providing relevant support.', 'gsheetconnector-wpforms') . '</p>';

		$html .= '<p><strong>' . esc_html__('Use of Third-Party Services', 'gsheetconnector-wpforms') . '</strong></p>';
		$html .= '<p>' . esc_html__('To manage and process form submissions, we may use the following third-party services:', 'gsheetconnector-wpforms') . '</p>';
		$html .= '<ul>';
		$html .= '<li><strong>' . esc_html__('Google Sheets (Google LLC):', 'gsheetconnector-wpforms') . '</strong> '
			. esc_html__('When a form is connected to Google Sheets, the submitted information may be transmitted to and stored in the connected Google spreadsheet. This allows us to organize submissions, manage inquiries, and follow up on requests. Google\'s handling of personal information is described in its', 'gsheetconnector-wpforms')
			. ' ' . $google_link . '.</li>';
		$html .= '<li><strong>' . esc_html__('GSheetConnector:', 'gsheetconnector-wpforms') . '</strong> '
			. esc_html__('We use GSheetConnector to integrate supported website forms with Google Sheets. The integration facilitates the transfer of form submission data between the website and the connected Google services. For more information about GSheetConnector\'s data handling practices, please review the', 'gsheetconnector-wpforms')
			. ' ' . $gsc_link . '.</li>';
		$html .= '</ul>';

		$html .= '<p><strong>' . esc_html__('Data Sharing and Retention', 'gsheetconnector-wpforms') . '</strong></p>';
		$html .= '<p>' . esc_html__('We do not sell personal information collected through our contact forms. Access to submitted information is limited to authorized personnel and service providers as necessary for the purposes described in this policy.', 'gsheetconnector-wpforms') . '</p>';
		$html .= '<p>' . esc_html__('We retain personal information only for as long as reasonably necessary to fulfill the purpose for which it was collected, provide support, maintain relevant records, or comply with applicable legal obligations. When the information is no longer required, we take appropriate steps to delete it, subject to applicable retention requirements.', 'gsheetconnector-wpforms') . '</p>';

		$html .= '<p><strong>' . esc_html__('Your Privacy Rights', 'gsheetconnector-wpforms') . '</strong></p>';
		$html .= '<p>' . esc_html__('Depending on your location and applicable data protection laws, you may have the right to request access to, correction of, or deletion of your personal information, or to object to or restrict certain processing activities. To exercise applicable rights or ask questions about how your information is handled, please contact us using the contact details provided on this website.', 'gsheetconnector-wpforms') . '</p>';

		return $html;
	}

	/**
	 * Default GDPR notice (HTML).
	 *
	 * @return string
	 */
	public static function default_gdpr_text()
	{
		return '<span>' . esc_html__('Your form submission will be securely sent to and stored in Google Sheets to help us process your request and respond to your inquiry.', 'gsheetconnector-wpforms') . '</span>';
	}

	/* ------------------------------------------------------------------
	 * Front end
	 * ---------------------------------------------------------------- */

	/**
	 * Echo the GDPR notice and the credit below a WPForms form.
	 *
	 * Hooked to wpforms_frontend_output_after (fires once the form container is closed).
	 */
	public function output_form_notices()
	{
		$settings = self::get_settings();

		$html  = $this->build_notice_markup($settings['gdpr'], self::default_gdpr_text(), 'gscwpff-frontend-gdpr-notice');
		$html .= $this->get_branding_html($settings['branding']);

		if ('' === $html) {
			return;
		}

		$this->enqueue_frontend_css();

		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- both builders escape their own output.
	}

	/**
	 * Append the Privacy Policy notice to the content of the designated Privacy Policy page
	 * (Settings > Privacy).
	 *
	 * @param string $content Post content.
	 * @return string
	 */
	public function append_privacy_notice($content)
	{
		if (!is_page() || !is_privacy_policy() || !in_the_loop() || !is_main_query()) {
			return $content;
		}

		// Skip the_content calls nested inside the page's own content.
		if (count(array_keys((array) $GLOBALS['wp_current_filter'], 'the_content', true)) > 1) {
			return $content;
		}

		$settings = self::get_settings();
		$notice   = $this->build_notice_markup($settings['privacy'], self::default_privacy_text(), 'gscwpff-frontend-privacy-notice');

		return $content . $notice;
	}

	/**
	 * Front-end stylesheet, loaded only on pages that show a notice below a form.
	 */
	private function enqueue_frontend_css()
	{
		wp_enqueue_style('gscwpff-frontend', WPFORMS_GOOGLESHEET_URL . 'assets/css/gscwpff-frontend.css', array(), WPFORMS_GOOGLESHEET_VERSION, 'all');
	}

	/**
	 * Markup for one notice block.
	 *
	 * @param array  $settings     Saved settings for this notice ('enabled', 'text').
	 * @param string $default_text Text used until the notice has been customised.
	 * @param string $css_class    CSS class of the wrapper.
	 * @return string Empty when the notice is disabled or has no text.
	 */
	private function build_notice_markup($settings, $default_text, $css_class)
	{
		if (empty($settings['enabled'])) {
			return '';
		}

		$text = (string) $settings['text'];
		if ('' === trim(wp_strip_all_tags($text))) {
			$text = (string) $default_text;
		}

		return sprintf('<div class="%s">%s</div>', esc_attr($css_class), wp_kses_post($text));
	}

	/**
	 * "Powered by GSheetConnector" credit, or '' when disabled.
	 *
	 * @param array $branding Branding settings.
	 * @return string
	 */
	private function get_branding_html($branding)
	{
		if (empty($branding['enabled']) || 'visible' !== $branding['display']) {
			return '';
		}

		$rel = !empty($branding['nofollow']) ? 'nofollow noopener noreferrer' : 'noopener noreferrer';

		return '<p class="gscwpff-branding">'
			. esc_html__('Powered by', 'gsheetconnector-wpforms') . ' '
			. '<a href="' . esc_url('https://www.gsheetconnector.com/') . '" target="_blank" rel="' . esc_attr($rel) . '">GSheetConnector</a>'
			. '</p>';
	}

	/* ------------------------------------------------------------------
	 * AJAX (admin tab)
	 * ---------------------------------------------------------------- */

	/**
	 * Save the Privacy Policy, GDPR and branding settings in one request.
	 */
	public function save_privacy_setting()
	{
		check_ajax_referer(self::NONCE_ACTION, 'nonce');

		if (!current_user_can('manage_options')) {
			wp_send_json_error(array('message' => __('Permission denied.', 'gsheetconnector-wpforms')), 403);
		}

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- nonce verified via check_ajax_referer() above.
		$display = isset($_POST['gscwpff_branding_display']) ? sanitize_key(wp_unslash($_POST['gscwpff_branding_display'])) : 'visible';

		$settings = array(
			'privacy'  => array(
				'enabled' => isset($_POST['gscwpff_privacy_enable']) && 1 === absint($_POST['gscwpff_privacy_enable']) ? 1 : 0,
				'text'    => isset($_POST['gscwpff_privacy_text']) ? wp_kses_post(wp_unslash($_POST['gscwpff_privacy_text'])) : '',
			),
			'gdpr'     => array(
				'enabled' => isset($_POST['gscwpff_gdpr_enable']) && 1 === absint($_POST['gscwpff_gdpr_enable']) ? 1 : 0,
				'text'    => isset($_POST['gscwpff_gdpr_text']) ? wp_kses_post(wp_unslash($_POST['gscwpff_gdpr_text'])) : '',
			),
			'branding' => array(
				'enabled'  => isset($_POST['gscwpff_branding_enable']) && 1 === absint($_POST['gscwpff_branding_enable']) ? 1 : 0,
				'display'  => 'hidden' === $display ? 'hidden' : 'visible',
				'nofollow' => isset($_POST['gscwpff_branding_nofollow']) && 1 === absint($_POST['gscwpff_branding_nofollow']) ? 1 : 0,
			),
		);
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		update_option(self::OPTION, $settings);

		wp_send_json_success(array('message' => __('Settings saved successfully.', 'gsheetconnector-wpforms')));
	}

	/**
	 * Render a WPForms form for the live preview on the GDPR & Privacy Policy tab.
	 */
	public function preview_form()
	{
		check_ajax_referer(self::NONCE_ACTION, 'nonce');

		if (!current_user_can('manage_options')) {
			wp_send_json_error(array('message' => __('Permission denied.', 'gsheetconnector-wpforms')), 403);
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified via check_ajax_referer() above.
		$form_id = isset($_POST['form_id']) ? absint($_POST['form_id']) : 0;

		if (!$form_id) {
			wp_send_json_error(array('message' => __('Invalid form ID.', 'gsheetconnector-wpforms')));
		}

		$form = get_post($form_id);
		if (!$form || 'wpforms' !== $form->post_type) {
			wp_send_json_error(array('message' => __('WPForms form not found.', 'gsheetconnector-wpforms')));
		}

		// The form's own output hook appends the GDPR notice (the credit is hidden in the preview by CSS).
		$html = do_shortcode('[wpforms id="' . $form_id . '" title="false" description="false"]');

		wp_send_json_success(array('html' => $html));
	}
}

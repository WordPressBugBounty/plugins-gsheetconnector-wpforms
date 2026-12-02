<?php

/**
 * "GDPR & Privacy Policy" tab.
 *
 * @since 4.2.6
 */

if (!defined('ABSPATH')) {
	exit; // Exit if accessed directly
}
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

if (!class_exists('GSCWPFF_Privacy')) {
	require_once WPFORMS_GOOGLESHEET_PATH . 'includes/class-gscwpff-privacy.php';
}

$gscwpff_settings = GSCWPFF_Privacy::get_settings();
$gscwpff_privacy  = $gscwpff_settings['privacy'];
$gscwpff_gdpr     = $gscwpff_settings['gdpr'];
$gscwpff_branding = $gscwpff_settings['branding'];

// Until customised, the editors show the default notice texts the front end uses.
$gscwpff_privacy_text = '' !== trim(wp_strip_all_tags((string) $gscwpff_privacy['text'])) ? $gscwpff_privacy['text'] : GSCWPFF_Privacy::default_privacy_text();
$gscwpff_gdpr_text    = '' !== trim(wp_strip_all_tags((string) $gscwpff_gdpr['text'])) ? $gscwpff_gdpr['text'] : wp_strip_all_tags(GSCWPFF_Privacy::default_gdpr_text());

$gscwpff_privacy_page_id  = (int) get_option('wp_page_for_privacy_policy');
$gscwpff_privacy_page_url = $gscwpff_privacy_page_id ? get_permalink($gscwpff_privacy_page_id) : '';

$gscwpff_forms = get_posts(
	array(
		'post_type'   => 'wpforms',
		'post_status' => 'publish',
		'numberposts' => -1,
		'orderby'     => 'title',
		'order'       => 'ASC',
	)
);

$gscwpff_editor_args = array(
	'textarea_rows' => 6,
	'media_buttons' => false,
	'teeny'         => false,
	'quicktags'     => false,
	'tinymce'       => array(
		'toolbar1' => 'bold,italic,underline,link,unlink',
		'toolbar2' => '',
	),
);
?>
<div class="wrap w-100 m-0 gs-form">
	<div class="system-general_setting inner-wrap w-100 bg-white p-40">
		<div class="gs-form">
			<div class="gsc-access-wrapper">
				<div>
					<div class="heading mt-0">
						<?php esc_html_e('GDPR & Privacy Policy', 'gsheetconnector-wpforms'); ?>
					</div>
					<p><?php esc_html_e('Manage the notices displayed on your connected forms and your website’s Privacy Policy page. Customize the messages to explain how submitted information may be used and stored.', 'gsheetconnector-wpforms'); ?></p>

					<!-- GDPR notice -->
					<div class="gsc-setting-text justify-between align-center pt-15 pb-15 mt-30 bg-white">
						<div class="d-flex justify-between">
							<div>
								<div class="systemifo fw-600 text-dark">
									<?php esc_html_e('Enable GDPR Notice', 'gsheetconnector-wpforms'); ?>
								</div>
								<label for="gscwpff_gdpr_enable" class="fw-400">
									<?php esc_html_e('Display a notice below WPForms forms connected to Google Sheets through GSheetConnector.', 'gsheetconnector-wpforms'); ?>
								</label>
							</div>
							<div>
								<div class="custom-check">
									<input type="checkbox" class="check-toggle" id="gscwpff_gdpr_enable" name="gscwpff_gdpr_enable" value="1" <?php checked((int) $gscwpff_gdpr['enabled'], 1); ?>>
									<label for="gscwpff_gdpr_enable" class="button-toggle"></label>
								</div>
							</div>
						</div>
						<div class="gscwpff-gdpr-section">
							<div class="mb-30 mt-30">
								<?php
								$gscwpff_args                  = $gscwpff_editor_args;
								$gscwpff_args['textarea_name'] = 'gscwpff_gdpr_text';
								wp_editor($gscwpff_gdpr_text, 'gscwpffgdprtext', $gscwpff_args);
								?>
								<p class="gsc-hint mt-10">
									<?php esc_html_e('You can customize this message using the text editor above. The notice is displayed only when this setting is enabled.', 'gsheetconnector-wpforms'); ?>
								</p>
							</div>
						</div>
					</div>

					<!-- Branding credit -->
					<div class="gsc-setting-text justify-between align-center pt-15 pb-15 mt-30 bg-white">
						<div class="d-flex justify-between">
							<div>
								<div class="systemifo fw-600 text-dark">
									<?php esc_html_e('Enable “Powered by GSheetConnector” credit', 'gsheetconnector-wpforms'); ?>
								</div>
								<label for="gscwpff_branding_enable" class="fw-400">
									<?php esc_html_e('Show a small credit link below your WPForms forms.', 'gsheetconnector-wpforms'); ?>
								</label>
							</div>
							<div>
								<div class="custom-check">
									<input type="checkbox" class="check-toggle" id="gscwpff_branding_enable" name="gscwpff_branding_enable" value="1" <?php checked((int) $gscwpff_branding['enabled'], 1); ?>>
									<label for="gscwpff_branding_enable" class="button-toggle"></label>
								</div>
							</div>
						</div>

						<div class="gscwpff-branding-section">
							<div class="mb-30 mt-30 msg-inner gs-info-box-blue text-dark fw-600">
								<div class="gscwpff-branding-preview">
									<?php esc_html_e('Powered by', 'gsheetconnector-wpforms'); ?>
									<a href="https://www.gsheetconnector.com/" target="_blank" rel="noopener noreferrer">GSheetConnector ↗</a>
								</div>
								<p class="gsc-hint mt-10 mb-0">
									<?php esc_html_e('Preview of the branding credit', 'gsheetconnector-wpforms'); ?>
								</p>
							</div>

							<div class="mb-30 mt-30">
								<div class="systemifo fw-600 text-dark mb-10">
									<?php esc_html_e('Display', 'gsheetconnector-wpforms'); ?>
								</div>
								<label class="d-block mb-10">
									<input type="radio" name="gscwpff_branding_display" value="visible" <?php checked($gscwpff_branding['display'], 'visible'); ?>>
									<?php esc_html_e('Visible beneath the form notice', 'gsheetconnector-wpforms'); ?>
								</label>
								<label class="d-block">
									<input type="radio" name="gscwpff_branding_display" value="hidden" <?php checked($gscwpff_branding['display'], 'hidden'); ?>>
									<?php esc_html_e('Hidden', 'gsheetconnector-wpforms'); ?>
								</label>
							</div>

							<div class="mb-30 mt-30">
								<label class="d-block">
									<input type="checkbox" name="gscwpff_branding_nofollow" value="1" <?php checked((int) $gscwpff_branding['nofollow'], 1); ?>>
									<?php esc_html_e('Add rel="nofollow" to the branding link', 'gsheetconnector-wpforms'); ?>
								</label>
							</div>
						</div>
					</div>

					<!-- Privacy Policy notice -->
					<div class="gsc-setting-text justify-between align-center pt-15 pb-15 mt-30 bg-white">
						<div class="d-flex justify-between">
							<div>
								<div class="systemifo fw-600 text-dark">
									<?php esc_html_e('Enable Privacy Policy Notice', 'gsheetconnector-wpforms'); ?>
								</div>
								<label for="gscwpff_privacy_enable" class="fw-400">
									<?php esc_html_e('Display a privacy notice on your website’s designated Privacy Policy page.', 'gsheetconnector-wpforms'); ?>
								</label>
							</div>
							<div>
								<div class="custom-check">
									<input type="checkbox" class="check-toggle" id="gscwpff_privacy_enable" name="gscwpff_privacy_enable" value="1" <?php checked((int) $gscwpff_privacy['enabled'], 1); ?>>
									<label for="gscwpff_privacy_enable" class="button-toggle"></label>
								</div>
							</div>
						</div>
						<div class="gscwpff-privacy-section">
							<div class="mb-30 mt-30">
								<div class="systemifo fw-600 text-dark mb-10">
									<?php esc_html_e('Display On', 'gsheetconnector-wpforms'); ?>
								</div>
								<?php if ($gscwpff_privacy_page_url) : ?>
									<div class="d-flex justify-between">
										<p class="gsc-description">
											<?php esc_html_e('Shown on your website’s designated Privacy Policy page.', 'gsheetconnector-wpforms'); ?>
										</p>
										<a href="<?php echo esc_url($gscwpff_privacy_page_url); ?>" target="_blank" rel="noopener noreferrer" class="gsc-privacy-policy-link">
											<?php esc_html_e('View Privacy Policy Page', 'gsheetconnector-wpforms'); ?>
										</a>
									</div>
								<?php else : ?>
									<p class="gsc-description">
										<?php
										printf(
											/* translators: %s: link to Settings → Privacy */
											esc_html__('No Privacy Policy page has been selected. Please configure one in %s.', 'gsheetconnector-wpforms'),
											'<a href="' . esc_url(admin_url('options-privacy.php')) . '">' . esc_html__('Settings → Privacy', 'gsheetconnector-wpforms') . '</a>'
										);
										?>
									</p>
								<?php endif; ?>
							</div>
							<div class="mb-30 mt-30">
								<?php
								$gscwpff_args                  = $gscwpff_editor_args;
								$gscwpff_args['textarea_name'] = 'gscwpff_privacy_text';
								wp_editor($gscwpff_privacy_text, 'gscwpffprivacytext', $gscwpff_args);
								?>
								<p class="gsc-hint mt-10">
									<?php esc_html_e('Customize this message to match your website’s data practices. It is displayed only on the Privacy Policy page, when this setting is enabled.', 'gsheetconnector-wpforms'); ?>
								</p>
							</div>
						</div>
					</div>
				</div>

				<div class="gsc-access-info">
					<div class="para-heading fw-700 mb-20"><?php esc_html_e('GDPR Notices', 'gsheetconnector-wpforms'); ?></div>
					<div class="gsc-preview-wrap">
						<div class="mb-10">
							<label class="mb-10" for="gscwpff_preview_form">
								<?php esc_html_e('Form Preview', 'gsheetconnector-wpforms'); ?>
							</label>
							<select id="gscwpff_preview_form" class="gsc-select">
								<?php if (!empty($gscwpff_forms)) : ?>
									<?php foreach ($gscwpff_forms as $gscwpff_form) : ?>
										<option value="<?php echo esc_attr($gscwpff_form->ID); ?>">
											<?php echo esc_html('' !== $gscwpff_form->post_title ? $gscwpff_form->post_title : sprintf(/* translators: %d: form ID */ __('Form #%d', 'gsheetconnector-wpforms'), $gscwpff_form->ID)); ?>
										</option>
									<?php endforeach; ?>
								<?php else : ?>
									<option value=""><?php esc_html_e('No forms found', 'gsheetconnector-wpforms'); ?></option>
								<?php endif; ?>
							</select>
						</div>
						<div id="gscwpff_form_preview"></div>
					</div>
				</div>
			</div>

			<div class="text-right mt-30">
				<span class="gscwpff_privacy_loader"></span>
				<input type="button" class="btn btn-primary" id="gscwpff_privacy_save" value="<?php echo esc_attr__('Save Settings', 'gsheetconnector-wpforms'); ?>" />
				<div id="gscwpff-privacy-popup" class="gsc-msg d-none fw-400 text-dark text-center pt-10 pb-10 manual-margin" role="status"></div>
			</div>
			<input type="hidden" id="gscwpff-privacy-setting-ajax-nonce" value="<?php echo esc_attr(wp_create_nonce(GSCWPFF_Privacy::NONCE_ACTION)); ?>" />
		</div>
	</div>
</div>

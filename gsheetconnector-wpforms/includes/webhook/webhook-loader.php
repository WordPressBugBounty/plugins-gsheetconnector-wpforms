<?php
/**
 * Loads the webhook feature. Not loaded while the Pro plugin is active:
 * the main plugin file returns before reaching this.
 *
 * @since 4.2.7
 */
defined('ABSPATH') || exit;

require_once __DIR__ . '/class-gsc-wpforms-webhook-addon.php';
GSC_WPForms_Free_Webhook_AddOn::get_instance();

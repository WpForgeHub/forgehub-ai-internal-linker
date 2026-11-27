<?php
/**
 * Uninstall cleanup for ForgeHub AI Internal Linker.
 *
 * @package ForgeHub_AI_Internal_Linker
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'wpfh_ail_settings' );
delete_option( 'wpfh_ail_keyword_rules' );
delete_option( 'wpfh_ail_review_nudge' );

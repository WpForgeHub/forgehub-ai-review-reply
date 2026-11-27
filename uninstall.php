<?php
/**
 * Uninstall cleanup for ForgeHub AI Review & Comment Responder.
 *
 * @package ForgeHub_AI_Review_Reply
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'wpfh_arr_settings' );
delete_option( 'wpfh_arr_auto_log' );
delete_option( 'wpfh_arr_review_nudge' );

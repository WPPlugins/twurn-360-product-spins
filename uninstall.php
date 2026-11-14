<?php
/**
 * Removes the plugin's settings when it's deleted. Spins stay in your Twurn account; delete them
 * from the Twurn dashboard if you no longer want them.
 *
 * @package Twurn
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'twurn_api_key' );
delete_option( 'twurn_placement' );
delete_transient( 'twurn_account' );
delete_post_meta_by_key( '_twurn_spin' );
delete_post_meta_by_key( '_twurn_spin_prev' );
delete_metadata( 'user', 0, 'twurn_notice_dismissed', '', true );

<?php
/**
 * TLDers Hosting Reviews uninstall.
 *
 * Keeps reviews and visitor ratings unless "Delete a TLDers plugin's data when the plugin is deleted" is ticked on the TLDers dashboard.
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;


if ( ! get_option( 'tlders_delete_data' ) ) {
	return;
}

global $wpdb;
delete_option( 'tlders_reviews' );
delete_post_meta_by_key( '_tlders_rev_scores' );
delete_post_meta_by_key( '_tlders_rev_pros' );
delete_post_meta_by_key( '_tlders_rev_cons' );
delete_post_meta_by_key( '_tlders_rev_verdict' );
delete_post_meta_by_key( '_tlders_rev_best_for' );
delete_post_meta_by_key( '_tlders_rev_reviewed' );
delete_metadata( 'comment', 0, 'tlders_rating', '', true );

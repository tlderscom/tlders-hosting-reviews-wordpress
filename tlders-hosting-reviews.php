<?php
/**
 * Plugin Name:       TLDers Hosting Reviews
 * Plugin URI:        https://tlders.com/
 * Description:       Review scorecards for TLDers Hosting Affiliates providers: criteria scores, pros and cons, verdict, review structured data, visitor star ratings and a ranked table. Shortcodes: [tlders_review] [tlders_review_table]
 * Version:           0.2.0
 * Requires at least: 6.5
 * Requires PHP:      8.0
 * Requires Plugins:  tlders-core, tlders-hosting-affiliates
 * Author:            TLDers
 * License:           GPL-2.0-or-later
 * Text Domain:       tlders-hosting-reviews
 */

defined( 'ABSPATH' ) || exit;

// Priority 20: TLDers Hosting Affiliates must load its Provider class first.
add_action(
	'tlders_core_loaded',
	static function (): void {
		if ( ! class_exists( 'TLDers\Hosting\Provider' ) || version_compare( TLDERS_CORE_VERSION, '0.3.0', '<' ) ) {
			add_action(
				'admin_notices',
				static function (): void {
					echo '<div class="notice notice-error"><p>' . esc_html__( 'TLDers Hosting Reviews needs TLDers Core 0.3.0+ and TLDers Hosting Affiliates.', 'tlders-hosting-reviews' ) . '</p></div>';
				}
			);
			return;
		}
		require_once __DIR__ . '/src/Review.php';
		require_once __DIR__ . '/src/Module.php';
		( new TLDers\HostingReviews\Module( __FILE__ ) )->boot();
	},
	20
);

add_action(
	'admin_notices',
	static function (): void {
		if ( ! did_action( 'tlders_core_loaded' ) && current_user_can( 'activate_plugins' ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'TLDers Hosting Reviews requires the TLDers Core plugin.', 'tlders-hosting-reviews' ) . '</p></div>';
		}
	}
);

<?php
/**
 * Enable database-source E2E tests for requests carrying the test cookie.
 */

if ( defined( 'TI_E2E_TESTING' ) && isset( $_COOKIE['visualizer_e2e_database_source'] ) ) {
	defined( 'VISUALIZER_PRO_VERSION' ) || define( 'VISUALIZER_PRO_VERSION', '2.0.1' );

	if ( ! class_exists( 'Visualizer_Pro' ) ) {
		class Visualizer_Pro {
			const ACTION_FETCH_DATA = 'visualizer-fetch-data';
			const CF_PERMISSIONS    = 'visualizer-permissions';
		}
	}

	add_filter( 'visualizer_is_pro', '__return_true', PHP_INT_MAX );

	// The editor of these tests can view WooCommerce reports, so a query that replaces a report's rows may unmark the chart.
	add_filter(
		'user_has_cap',
		function ( $allcaps ) {
			if ( ! empty( $allcaps['manage_options'] ) ) {
				$allcaps['view_woocommerce_reports'] = true;
			}
			return $allcaps;
		}
	);

	add_filter(
		'visualizer_pro_upsell_class',
		function ( $class, $feature = '' ) {
			return 'db-query' === $feature ? '' : $class;
		},
		PHP_INT_MAX,
		2
	);
}

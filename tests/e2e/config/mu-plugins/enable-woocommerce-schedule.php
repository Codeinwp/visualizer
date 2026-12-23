<?php
/**
 * Show the WooCommerce tab with its schedules for requests carrying the test cookie.
 *
 * Pro and WooCommerce are not installed in the test site, so the editor only needs
 * the classes it checks for and the schedules Pro adds.
 */

if ( defined( 'TI_E2E_TESTING' ) && isset( $_COOKIE['visualizer_e2e_woocommerce_schedule'] ) ) {
	defined( 'VISUALIZER_PRO_VERSION' ) || define( 'VISUALIZER_PRO_VERSION', '2.0.1' );

	if ( ! class_exists( 'Visualizer_Pro' ) ) {
		class Visualizer_Pro {
			const ACTION_FETCH_DATA = 'visualizer-fetch-data';
			const CF_PERMISSIONS    = 'visualizer-permissions';
		}
	}

	if ( ! class_exists( 'WooCommerce' ) ) {
		class WooCommerce {}
	}

	add_filter( 'visualizer_is_pro', '__return_true', PHP_INT_MAX );

	add_filter(
		'visualizer_pro_upsell_class',
		function ( $class, $feature = '' ) {
			return in_array( $feature, array( 'import-wc-report', 'import-url' ), true ) ? '' : $class;
		},
		PHP_INT_MAX,
		2
	);

	add_filter(
		'visualizer_chart_schedules',
		function ( $schedules ) {
			return $schedules + array(
				'1'  => 'Each hour',
				'24' => 'Each day',
			);
		}
	);

	add_filter(
		'user_has_cap',
		function ( $allcaps ) {
			if ( ! empty( $allcaps['manage_options'] ) ) {
				$allcaps['view_woocommerce_reports'] = true;
			}
			return $allcaps;
		}
	);
}

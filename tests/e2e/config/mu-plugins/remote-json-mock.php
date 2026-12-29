<?php
/**
 * E2E test helper (loaded as an mu-plugin via .wp-env.json).
 *
 * Answers the JSON endpoint used by the specs locally, so no request leaves the
 * test site, and counts how often the plugin fetches it.
 */

/**
 * Address of the mocked JSON endpoint. A public IP literal, so the plugin's
 * remote policy accepts it without a DNS lookup.
 */
const VISUALIZER_E2E_LIVE_JSON_URL = 'http://93.184.216.34/visualizer-e2e/data.json';

/**
 * Option that counts the fetches of the mocked endpoint.
 */
const VISUALIZER_E2E_JSON_FETCHES = 'visualizer_e2e_json_fetches';

add_filter(
	'pre_http_request',
	function ( $preempt, $args, $url ) {
		if ( 0 !== strpos( $url, 'http://93.184.216.34/visualizer-e2e/' ) ) {
			return $preempt;
		}
		$fetches = (int) get_option( VISUALIZER_E2E_JSON_FETCHES, 0 ) + 1;
		update_option( VISUALIZER_E2E_JSON_FETCHES, $fetches );
		return array(
			'headers'  => array( 'content-type' => 'application/json' ),
			'body'     => wp_json_encode(
				array(
					array(
						'label' => 'fetched',
						'value' => $fetches,
					),
				)
			),
			'response' => array(
				'code'    => 200,
				'message' => 'OK',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	},
	10,
	3
);

add_action(
	'rest_api_init',
	function () {
		$can_manage = function () {
			return current_user_can( 'manage_options' );
		};

		// Turns a chart into a JSON chart with stored rows, and resets the fetch count.
		register_rest_route(
			'visualizer-e2e/v1',
			'/json-chart/(?P<id>\d+)',
			array(
				'methods'             => 'POST',
				'permission_callback' => $can_manage,
				'callback'            => function ( WP_REST_Request $request ) {
					$chart_id = (int) $request['id'];
					$body     = (array) $request->get_json_params();
					update_post_meta( $chart_id, 'visualizer-source', 'Visualizer_Source_Json' );
					update_post_meta( $chart_id, 'visualizer-json-url', VISUALIZER_E2E_LIVE_JSON_URL );
					update_post_meta( $chart_id, 'visualizer-json-root', 'root' );
					update_post_meta(
						$chart_id,
						'visualizer-series',
						array(
							array(
								'label' => 'label',
								'type'  => 'string',
							),
							array(
								'label' => 'value',
								'type'  => 'number',
							),
						)
					);
					delete_post_meta( $chart_id, 'visualizer-json-schedule' );
					if ( isset( $body['schedule'] ) ) {
						update_post_meta( $chart_id, 'visualizer-json-schedule', (string) $body['schedule'] );
					}
					wp_update_post(
						array(
							'ID'           => $chart_id,
							'post_content' => serialize( array( array( 'stored', 1 ) ) ),
						)
					);
					// A saved chart has no revisions; only an open edit does.
					foreach ( wp_get_post_revisions( $chart_id ) as $revision ) {
						wp_delete_post_revision( $revision );
					}
					delete_transient( 'visualizer-chart-cache_' . $chart_id );
					delete_option( 'visualizer-json-live-refresh_' . $chart_id );
					update_option( VISUALIZER_E2E_JSON_FETCHES, 0 );
					return array( 'ok' => true );
				},
			)
		);

		// Reports the fetch count and the stored state of a chart.
		register_rest_route(
			'visualizer-e2e/v1',
			'/chart-state/(?P<id>\d+)',
			array(
				'methods'             => 'GET',
				'permission_callback' => $can_manage,
				'callback'            => function ( WP_REST_Request $request ) {
					$chart_id = (int) $request['id'];
					clean_post_cache( $chart_id );
					$chart = get_post( $chart_id );
					return array(
						'fetches'       => (int) get_option( VISUALIZER_E2E_JSON_FETCHES, 0 ),
						'post_modified' => $chart ? $chart->post_modified_gmt : null,
						'rows'          => $chart ? maybe_unserialize( $chart->post_content ) : null,
						'revisions'     => $chart ? count( wp_get_post_revisions( $chart_id ) ) : 0,
					);
				},
			)
		);
	}
);

<?php
/**
 * E2E test helper (loaded as an mu-plugin via .wp-env.json).
 *
 * Serves a JSON document, set by the spec, for one fixed endpoint URL, so the
 * JSON import screens can be tested without any network access.
 */

if ( ! defined( 'TI_E2E_TESTING' ) ) {
	return;
}

define( 'VISUALIZER_E2E_JSON_URL', 'http://93.184.216.34/visualizer-e2e.json' );

add_action(
	'rest_api_init',
	function () {
		register_rest_route(
			'visualizer-e2e/v1',
			'/json-endpoint',
			array(
				'methods'             => 'POST',
				'permission_callback' => function () {
					return current_user_can( 'manage_options' );
				},
				'callback'            => function ( WP_REST_Request $request ) {
					update_option( 'visualizer_e2e_json_body', (string) $request->get_body(), false );
					return array( 'url' => VISUALIZER_E2E_JSON_URL );
				},
			)
		);
	}
);

add_filter(
	'pre_http_request',
	function ( $response, $args, $url ) {
		if ( 0 !== strpos( (string) $url, VISUALIZER_E2E_JSON_URL ) ) {
			return $response;
		}
		return array(
			'headers'  => array( 'content-type' => 'application/json' ),
			'body'     => (string) get_option( 'visualizer_e2e_json_body', '{}' ),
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

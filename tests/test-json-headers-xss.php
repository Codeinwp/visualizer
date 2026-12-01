<?php
/**
 * WordPress unit test plugin.
 *
 * @package     visualizer
 * @subpackage  Tests
 */

/**
 * Test that the JSON data source headers cannot carry stored XSS into the chart editor.
 */
class Test_Visualizer_Json_Headers_Xss extends WP_UnitTestCase {

	/**
	 * A payload that breaks out of an HTML value attribute.
	 *
	 * @var string
	 */
	const PAYLOAD = 'x" autofocus onfocus=alert(document.domain) x="';

	/**
	 * Callbacks removed from the pro upsell filter for the duration of a test.
	 *
	 * @var array
	 */
	private $upsell_callbacks = array();

	/**
	 * The upsell markup calls into the themeisle SDK, which the test bootstrap does
	 * not load, so it is unhooked while the editor screen is rendered.
	 */
	public function set_up() {
		parent::set_up();
		global $wp_filter;
		if ( isset( $wp_filter['visualizer_pro_upsell'] ) ) {
			$this->upsell_callbacks = $wp_filter['visualizer_pro_upsell']->callbacks;
			remove_all_filters( 'visualizer_pro_upsell' );
		}
	}

	/**
	 * Restore the upsell filter so no state leaks into other tests.
	 */
	public function tear_down() {
		if ( ! empty( $this->upsell_callbacks ) ) {
			global $wp_filter;
			$wp_filter['visualizer_pro_upsell'] = new WP_Hook();
			$wp_filter['visualizer_pro_upsell']->callbacks = $this->upsell_callbacks;
			$this->upsell_callbacks = array();
		}
		parent::tear_down();
	}

	/**
	 * Create a chart carrying the given JSON headers meta.
	 *
	 * @param array $headers The headers to store.
	 * @return int The chart id.
	 */
	private function create_chart_with_headers( array $headers ) {
		$chart_id = $this->factory->post->create(
			array(
				'post_type'   => Visualizer_Plugin::CPT_VISUALIZER,
				'post_status' => 'publish',
			)
		);
		update_post_meta( $chart_id, Visualizer_Plugin::CF_JSON_URL, 'https://example.com/api' );
		update_post_meta( $chart_id, Visualizer_Plugin::CF_JSON_HEADERS, $headers );
		return $chart_id;
	}

	/**
	 * Render the JSON parameters screen for a chart.
	 *
	 * @param int $chart_id The chart id.
	 * @return string The rendered markup.
	 */
	private function render_json_screen( $chart_id ) {
		ob_start();
		Visualizer_Render_Layout::show( 'json-screen', $chart_id );
		return ob_get_clean();
	}

	/**
	 * Saved credentials in each stored form.
	 *
	 * @return array<string, array{0: array<string, string>|string, 1: list<string>}> The saved credentials and the text that must not be rendered.
	 */
	public function saved_credentials() {
		return array(
			'username and password' => array(
				array(
					'username' => 'api_user',
					'password' => 'secret123',
				),
				array( 'api_user', 'secret123' ),
			),
			'authorization string'  => array(
				'SharedKey myaccount:aGVsbG8=',
				array( 'myaccount', 'aGVsbG8=' ),
			),
			'payload'               => array(
				array(
					'username' => self::PAYLOAD,
					'password' => '"><img src=x onerror=alert(1)>',
				),
				array( 'autofocus', 'img src=x' ),
			),
		);
	}

	/**
	 * The editor never prints saved credentials, in any stored form. It says that credentials are saved.
	 *
	 * The string form used to reach array_key_exists(), which is a TypeError on
	 * PHP 8 and took the whole chart editor page down.
	 *
	 * @dataProvider saved_credentials
	 *
	 * @param array<string, string>|string $auth   The saved credentials.
	 * @param list<string>                 $absent Text that must not be rendered.
	 */
	public function test_saved_credentials_are_not_rendered( $auth, $absent ) {
		$chart_id = $this->create_chart_with_headers(
			array(
				'method' => 'get',
				'auth'   => $auth,
			)
		);

		$markup = $this->render_json_screen( $chart_id );

		foreach ( $absent as $text ) {
			$this->assertStringNotContainsString( $text, $markup );
		}
		$this->assertStringContainsString( 'id="vz-import-json-username"', $markup );
	}

	/**
	 * Only a chart with saved credentials gets the control that removes them.
	 */
	public function test_remove_control_is_only_for_saved_credentials() {
		$with    = $this->create_chart_with_headers(
			array(
				'method' => 'get',
				'auth'   => 'SharedKey myaccount:aGVsbG8=',
			)
		);
		$without = $this->create_chart_with_headers( array( 'method' => 'get' ) );

		$this->assertStringContainsString( 'name="clear_auth"', $this->render_json_screen( $with ) );
		$this->assertStringNotContainsString( 'name="clear_auth"', $this->render_json_screen( $without ) );
	}

	/**
	 * A stored additional_headers payload is escaped in the textarea.
	 */
	public function test_stored_additional_headers_payload_is_escaped_on_render() {
		$chart_id = $this->create_chart_with_headers(
			array(
				'method'             => 'get',
				'additional_headers' => '</textarea><img src=x onerror=alert(1)>',
			)
		);

		$markup = $this->render_json_screen( $chart_id );

		$this->assertStringNotContainsString( '</textarea><img', $markup );
		$this->assertStringContainsString( '&lt;/textarea&gt;', $markup );
	}

	/**
	 * A stored JSON root payload is escaped in the root dropdown label.
	 */
	public function test_stored_json_root_payload_is_escaped_on_render() {
		$chart_id = $this->create_chart_with_headers( array( 'method' => 'get' ) );
		update_post_meta( $chart_id, Visualizer_Plugin::CF_JSON_ROOT, '<img src=x onerror=alert(1)>' );

		$markup = $this->render_json_screen( $chart_id );

		$this->assertStringNotContainsString( '<img src=x', $markup );
		$this->assertStringContainsString( '&lt;img src=x', $markup );
	}
}

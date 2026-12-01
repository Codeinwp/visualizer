<?php
/**
 * WordPress unit test plugin.
 *
 * @package     visualizer
 * @subpackage  Tests
 */

/**
 * Test that the saved credentials of a JSON source stay on the server and survive a save that does not send them.
 */
class Test_Visualizer_Json_Credentials extends WP_Ajax_UnitTestCase {

	/**
	 * Saved credentials with characters that escaping or slashing would change.
	 *
	 * @var array{username: string, password: string}
	 */
	const SAVED_AUTH = array(
		'username' => 'AKIA%2FEXAMPLE%2BKEY',
		'password' => 'abc%2Fdef\\g\'h"i',
	);

	/**
	 * The Authorization header of each remote request of a test.
	 *
	 * @var list<string>
	 */
	private $sent_authorization = array();

	/**
	 * Answer every remote request with a JSON feed, and record its Authorization header.
	 */
	public function set_up() {
		parent::set_up();
		$this->sent_authorization = array();
		add_filter( 'pre_http_request', array( $this, 'answer_remote_request' ), 10, 2 );
		wp_set_current_user( $this->factory->user->create( array( 'role' => 'editor' ) ) );
	}

	/**
	 * Record the Authorization header and answer with a JSON feed.
	 *
	 * @param false|array<string, mixed>|WP_Error $response The short-circuit value.
	 * @param array<string, mixed>                $args     The request arguments.
	 * @return array<string, mixed> The response.
	 */
	public function answer_remote_request( $response, $args ) {
		$this->sent_authorization[] = isset( $args['headers']['Authorization'] ) ? $args['headers']['Authorization'] : '';
		return array(
			'headers'  => array(),
			'cookies'  => array(),
			'body'     => '{"items":[{"name":"A","value":1}]}',
			'response' => array(
				'code'    => 200,
				'message' => 'OK',
			),
		);
	}

	/**
	 * Create a JSON chart of an administrator with saved credentials for https://example.com.
	 *
	 * @param array{username: string, password: string}|string $auth The saved credentials.
	 * @return int The chart ID.
	 */
	private function create_chart( $auth = self::SAVED_AUTH ) {
		$chart_id = $this->factory->post->create(
			array(
				'post_type'   => Visualizer_Plugin::CPT_VISUALIZER,
				'post_status' => 'publish',
				'post_author' => $this->factory->user->create( array( 'role' => 'administrator' ) ),
			)
		);
		update_post_meta( $chart_id, Visualizer_Plugin::CF_JSON_URL, 'https://example.com/api' );
		update_post_meta( $chart_id, Visualizer_Plugin::CF_SERIES, array() );
		update_post_meta(
			$chart_id,
			Visualizer_Plugin::CF_JSON_HEADERS,
			wp_slash(
				array(
					'method' => 'GET',
					'auth'   => $auth,
				)
			)
		);
		return $chart_id;
	}

	/**
	 * Save the JSON source of a chart from the chart editor.
	 *
	 * @param int                   $chart_id The chart ID.
	 * @param array<string, string> $fields   Form fields that differ from a save with empty credential fields.
	 * @return array<string, mixed> The saved headers.
	 */
	private function save_json_source( $chart_id, $fields = array() ) {
		$_GET  = array(
			'chart'    => $chart_id,
			'security' => wp_create_nonce( Visualizer_Plugin::ACTION_JSON_SET_DATA . Visualizer_Plugin::VERSION ),
		);
		$_POST = wp_slash(
			array_merge(
				array(
					'url'      => 'https://example.com/api?page=2',
					'root'     => 'root>items',
					'method'   => 'GET',
					'username' => '',
					'password' => '',
					'auth'     => '',
					'header'   => array( 'name' ),
					'type'     => array( 'name' => 'string' ),
				),
				$fields
			)
		);
		$_REQUEST = array_merge( $_GET, $_POST );

		try {
			$this->_handleAjax( Visualizer_Plugin::ACTION_JSON_SET_DATA );
		} catch ( WPAjaxDieContinueException $e ) {
			// Expected after the update page is printed.
			unset( $e );
		} catch ( WPAjaxDieStopException $e ) {
			unset( $e );
		}

		return get_post_meta( $chart_id, Visualizer_Plugin::CF_JSON_HEADERS, true );
	}

	/**
	 * Ask for the roots of an endpoint from the chart editor.
	 *
	 * @param int    $chart_id The chart ID.
	 * @param string $url      The endpoint.
	 */
	private function fetch_roots( $chart_id, $url ) {
		$_POST    = array(
			'security' => wp_create_nonce( Visualizer_Plugin::ACTION_JSON_GET_ROOTS . Visualizer_Plugin::VERSION ),
			'params'   => http_build_query(
				array(
					'chart'    => $chart_id,
					'url'      => $url,
					'method'   => 'GET',
					'username' => '',
					'password' => '',
					'auth'     => '',
				)
			),
		);
		$_REQUEST = $_POST;

		try {
			$this->_handleAjax( Visualizer_Plugin::ACTION_JSON_GET_ROOTS );
		} catch ( WPAjaxDieContinueException $e ) {
			// Expected after wp_send_json_success().
			unset( $e );
		}
	}

	/**
	 * The REST field of the block editor returns the request method without the saved credentials.
	 */
	public function test_rest_field_does_not_return_saved_credentials() {
		$chart_id = $this->create_chart();

		$data = Visualizer_Gutenberg_Block::get_instance()->get_visualizer_data( array( 'id' => $chart_id ) );

		$this->assertSame( array( 'method' => 'GET' ), $data['visualizer-json-headers'] );
	}

	/**
	 * A save with empty credential fields keeps the saved credentials, byte for byte, in each stored form.
	 *
	 * @dataProvider saved_forms
	 *
	 * @param array{username: string, password: string}|string $auth The saved credentials.
	 */
	public function test_save_with_empty_fields_keeps_saved_credentials( $auth ) {
		$chart_id = $this->create_chart( $auth );

		$headers = $this->save_json_source( $chart_id );

		$this->assertSame( $auth, $headers['auth'] );
		$this->assertSame( 'https://example.com/api?page=2', get_post_meta( $chart_id, Visualizer_Plugin::CF_JSON_URL, true ) );
	}

	/**
	 * The two forms of saved credentials.
	 *
	 * @return array<string, array{0: array{username: string, password: string}|string}>
	 */
	public function saved_forms() {
		return array(
			'username and password' => array( self::SAVED_AUTH ),
			'authorization string'  => array( 'SharedKey acct:aGVsbG8%3D\\x' ),
		);
	}

	/**
	 * Credentials that a save kept are still replaced by a save for another endpoint, on request, or with new credentials.
	 *
	 * @dataProvider saves_that_replace_credentials
	 *
	 * @param array<string, string>                                 $fields   The form fields.
	 * @param array{username: string, password: string}|string|null $expected The credentials after the save.
	 */
	public function test_save_replaces_kept_credentials( $fields, $expected ) {
		$chart_id = $this->create_chart();
		$kept     = $this->save_json_source( $chart_id );
		$this->assertSame( self::SAVED_AUTH, $kept['auth'] );

		$headers = $this->save_json_source( $chart_id, $fields );

		$this->assertSame( $expected, isset( $headers['auth'] ) ? $headers['auth'] : null );
	}

	/**
	 * Saves that must not keep the saved credentials.
	 *
	 * @return array<string, array{0: array<string, string>, 1: array{username: string, password: string}|string|null}>
	 */
	public function saves_that_replace_credentials() {
		return array(
			'another host'         => array( array( 'url' => 'https://example.org/api' ), null ),
			'another scheme'       => array( array( 'url' => 'http://example.com/api' ), null ),
			'remove control'       => array( array( 'clear_auth' => '1' ), null ),
			'new username'         => array(
				array(
					'username' => 'new_user',
					'password' => 'new_pass',
				),
				array(
					'username' => 'new_user',
					'password' => 'new_pass',
				),
			),
			'new authorization'    => array( array( 'auth' => 'Bearer abc:def' ), 'Bearer abc:def' ),
			'username without key' => array( array( 'username' => 'new_user' ), null ),
		);
	}

	/**
	 * A fetch from the chart editor with empty credential fields uses the saved credentials, for their endpoint
	 * and for a user who can edit the chart only.
	 */
	public function test_fetch_uses_saved_credentials_for_their_endpoint_and_chart_editors_only() {
		$chart_id = $this->create_chart();
		$basic    = 'Basic ' . base64_encode( self::SAVED_AUTH['username'] . ':' . self::SAVED_AUTH['password'] );

		$this->fetch_roots( $chart_id, 'https://example.com/other' );
		$this->assertSame( array( $basic ), $this->sent_authorization );

		$this->sent_authorization = array();
		$this->fetch_roots( $chart_id, 'https://example.org/api' );
		$this->assertSame( array( '' ), $this->sent_authorization );

		$this->sent_authorization = array();
		wp_set_current_user( $this->factory->user->create( array( 'role' => 'contributor' ) ) );
		$this->fetch_roots( $chart_id, 'https://example.com/other' );
		$this->assertSame( array( '' ), $this->sent_authorization );
	}

	/**
	 * A data fetch from the chart editor with empty credential fields uses the saved credentials.
	 */
	public function test_data_fetch_uses_saved_credentials() {
		$chart_id = $this->create_chart( 'Bearer abc:def' );
		$_POST    = array(
			'security' => wp_create_nonce( Visualizer_Plugin::ACTION_JSON_GET_DATA . Visualizer_Plugin::VERSION ),
			'params'   => http_build_query(
				array(
					'chart'  => $chart_id,
					'url'    => 'https://example.com/api',
					'root'   => 'root>items',
					'method' => 'GET',
					'auth'   => '',
				)
			),
		);
		$_REQUEST = $_POST;

		try {
			$this->_handleAjax( Visualizer_Plugin::ACTION_JSON_GET_DATA );
		} catch ( WPAjaxDieContinueException $e ) {
			// Expected after wp_send_json_success().
			unset( $e );
		}

		$this->assertNotEmpty( $this->sent_authorization );
		$this->assertSame( array( 'Bearer ' . base64_encode( 'abc:def' ) ), array_values( array_unique( $this->sent_authorization ) ) );
	}
}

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
	 * The Authorization header of each remote request of a test, with an empty string for a request without one.
	 *
	 * @var list<string>
	 */
	private $sent_authorization = array();

	/**
	 * The distinct Authorization headers that each host got in a test, with an empty string for a request without one.
	 *
	 * @var array<string, list<string>>
	 */
	private $authorization_by_host = array();

	/**
	 * Answer every remote request, and record its Authorization header.
	 */
	public function set_up() {
		parent::set_up();
		$this->sent_authorization    = array();
		$this->authorization_by_host = array();
		add_filter( 'pre_http_request', array( $this, 'answer_remote_request' ), 10, 3 );
		wp_set_current_user( $this->factory->user->create( array( 'role' => 'editor' ) ) );
	}

	/**
	 * Record the Authorization header and answer with a JSON feed. The host example.com refuses a request without credentials.
	 *
	 * @param false|array<string, mixed>|WP_Error $response The short-circuit value.
	 * @param array<string, mixed>                $args     The request arguments.
	 * @param string                              $url      The request address.
	 * @return array<string, mixed> The response.
	 */
	public function answer_remote_request( $response, $args, $url ) {
		$authorization              = isset( $args['headers']['Authorization'] ) ? $args['headers']['Authorization'] : '';
		$host                       = (string) wp_parse_url( $url, PHP_URL_HOST );
		$this->sent_authorization[] = $authorization;
		if ( ! isset( $this->authorization_by_host[ $host ] ) || ! in_array( $authorization, $this->authorization_by_host[ $host ], true ) ) {
			$this->authorization_by_host[ $host ][] = $authorization;
		}
		$refused = '' === $authorization && 'example.com' === $host;
		return array(
			'headers'  => array(),
			'cookies'  => array(),
			'body'     => $refused ? '' : '{"next":"https://example.org/collect","items":[{"name":"A","value":1}]}',
			'response' => array(
				'code'    => $refused ? 401 : 200,
				'message' => $refused ? 'Unauthorized' : 'OK',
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
				'post_type'    => Visualizer_Plugin::CPT_VISUALIZER,
				'post_status'  => 'publish',
				'post_author'  => $this->factory->user->create( array( 'role' => 'administrator' ) ),
				'post_content' => serialize( array() ),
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
					'url'      => 'https://example.com/api',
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
	 * @param int         $chart_id The chart ID.
	 * @param string      $url      The endpoint.
	 * @param string|null $method   The request method; null for a request that names none.
	 */
	private function fetch_roots( $chart_id, $url, $method = 'GET' ) {
		$_POST    = array(
			'security' => wp_create_nonce( Visualizer_Plugin::ACTION_JSON_GET_ROOTS . Visualizer_Plugin::VERSION ),
			'params'   => http_build_query(
				array(
					'chart'    => $chart_id,
					'url'      => $url,
					'method'   => $method,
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
	 * A save with empty credential fields keeps the saved credentials, byte for byte, in each stored form,
	 * and fetches the chart data with them.
	 *
	 * @dataProvider saved_forms
	 *
	 * @param array{username: string, password: string}|string $auth The saved credentials.
	 */
	public function test_save_with_empty_fields_keeps_and_uses_saved_credentials( $auth ) {
		$chart_id = $this->create_chart( $auth );

		$headers = $this->save_json_source( $chart_id );

		$this->assertSame( $auth, $headers['auth'] );
		$this->assertStringContainsString( '"A"', get_post( $chart_id )->post_content );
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
			'another port'         => array( array( 'url' => 'https://example.com:8443/api' ), null ),
			'another path'         => array( array( 'url' => 'https://example.com/headers' ), null ),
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

		$this->fetch_roots( $chart_id, 'https://example.com/api' );
		$this->assertSame( array( $basic ), $this->sent_authorization );

		// A request that names no method is a GET request.
		$this->sent_authorization = array();
		$this->fetch_roots( $chart_id, 'https://example.com/api', null );
		$this->assertSame( array( $basic ), $this->sent_authorization );

		// Another address of the same host can return its request headers.
		$this->sent_authorization = array();
		$this->fetch_roots( $chart_id, 'https://example.com/headers' );
		$this->assertSame( array( '' ), $this->sent_authorization );

		$this->sent_authorization = array();
		wp_set_current_user( $this->factory->user->create( array( 'role' => 'contributor' ) ) );
		$this->fetch_roots( $chart_id, 'https://example.com/api' );
		$this->assertSame( array( '' ), $this->sent_authorization );
	}

	/**
	 * The saved credentials of a WooCommerce report chart are used only for a user who can view reports.
	 *
	 * @dataProvider report_fetches
	 *
	 * @param string $fetch The method that fetches the endpoint of the chart.
	 */
	public function test_report_chart_credentials_need_report_capability( $fetch ) {
		$chart_id = $this->create_chart();
		update_post_meta( $chart_id, Visualizer_Plugin::CF_IS_WOOCOMMERCE_SOURCE, 1 );
		$basic = 'Basic ' . base64_encode( self::SAVED_AUTH['username'] . ':' . self::SAVED_AUTH['password'] );

		$this->$fetch( $chart_id );
		$this->assertNotContains( $basic, $this->sent_authorization );

		$this->sent_authorization = array();
		wp_get_current_user()->add_cap( 'view_woocommerce_reports' );
		$this->$fetch( $chart_id );
		$this->assertContains( $basic, $this->sent_authorization );
	}

	/**
	 * The requests that fetch the endpoint of a chart with its saved credentials.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function report_fetches() {
		return array(
			'chart editor roots' => array( 'fetch_report_roots' ),
			'ability dry run'    => array( 'fetch_with_ability' ),
			'chart editor save'  => array( 'fetch_with_save' ),
		);
	}

	/**
	 * Fetch the roots of the saved endpoint from the chart editor.
	 *
	 * @param int $chart_id The chart ID.
	 */
	private function fetch_report_roots( $chart_id ) {
		$this->fetch_roots( $chart_id, 'https://example.com/api' );
	}

	/**
	 * Fetch the saved endpoint by saving the JSON source from the chart editor.
	 *
	 * @param int $chart_id The chart ID.
	 */
	private function fetch_with_save( $chart_id ) {
		$this->save_json_source( $chart_id );
	}

	/**
	 * Fetch the saved endpoint through the data source ability, without saving.
	 *
	 * @param int $chart_id The chart ID.
	 */
	private function fetch_with_ability( $chart_id ) {
		// The JSON source is a Pro feature.
		add_filter( 'visualizer_is_pro', '__return_true' );
		Visualizer_Plugin::instance()->getModule( Visualizer_Module_Abilities::NAME )->executeSetDataSource(
			array(
				'chart_id' => $chart_id,
				'source'   => 'json',
				'dry_run'  => true,
				'url'      => 'https://example.com/api',
			)
		);
	}

	/**
	 * Saved credentials do not follow the chart to a new endpoint.
	 */
	public function test_new_endpoint_removes_saved_credentials() {
		$chart_id = $this->create_chart();

		Visualizer_Module::update_json_url( $chart_id, 'https://example.com/api' );
		$this->assertSame( self::SAVED_AUTH, get_post_meta( $chart_id, Visualizer_Plugin::CF_JSON_HEADERS, true )['auth'] );

		Visualizer_Module::update_json_url( $chart_id, 'https://example.org/collect' );
		$this->assertSame( array( 'method' => 'GET' ), get_post_meta( $chart_id, Visualizer_Plugin::CF_JSON_HEADERS, true ) );
		$this->fetch_roots( $chart_id, 'https://example.org/collect' );
		$this->assertSame( array( '' ), $this->sent_authorization );
	}

	/**
	 * A save binds the credentials to its endpoint. Another endpoint that the chart gets without a save of the
	 * JSON source does not get them.
	 */
	public function test_saved_credentials_stay_with_the_endpoint_of_their_save() {
		$chart_id = $this->create_chart();
		$basic    = 'Basic ' . base64_encode( self::SAVED_AUTH['username'] . ':' . self::SAVED_AUTH['password'] );
		$headers  = $this->save_json_source( $chart_id );
		$this->assertSame( 'https://example.com/api', $headers['auth_url'] );

		update_post_meta( $chart_id, Visualizer_Plugin::CF_JSON_URL, 'https://example.org/collect' );
		// The save left its request fields behind.
		$_GET                     = array();
		$this->sent_authorization = array();
		$this->fetch_roots( $chart_id, 'https://example.org/collect' );
		$this->fetch_roots( $chart_id, 'https://example.com/api' );
		$this->assertSame( array( '', $basic ), $this->sent_authorization );
	}

	/**
	 * The chart editor prints the saved endpoint with esc_url(), and the browser decodes its HTML entities.
	 * A fetch and a save with that address and empty credential fields use and keep the saved credentials.
	 *
	 * @dataProvider endpoints_that_the_form_changes
	 *
	 * @param string $saved_url The saved endpoint.
	 * @param string $form_url  The address that the form sends for it.
	 */
	public function test_form_address_of_the_endpoint_uses_and_keeps_saved_credentials( $saved_url, $form_url ) {
		$chart_id = $this->create_chart();
		$basic    = 'Basic ' . base64_encode( self::SAVED_AUTH['username'] . ':' . self::SAVED_AUTH['password'] );
		update_post_meta( $chart_id, Visualizer_Plugin::CF_JSON_URL, $saved_url );

		$this->fetch_roots( $chart_id, $form_url );
		$this->assertSame( array( $basic ), $this->sent_authorization );

		$headers = $this->save_json_source( $chart_id, array( 'url' => $form_url ) );
		$this->assertSame( self::SAVED_AUTH, $headers['auth'] );
	}

	/**
	 * Saved endpoints with the address that the chart editor form sends for them.
	 *
	 * @return array<string, array{string, string}>
	 */
	public function endpoints_that_the_form_changes() {
		return array(
			'brackets'    => array( 'https://example.com/api?filter[status]=active', 'https://example.com/api?filter%5Bstatus%5D=active' ),
			'HTML entity' => array( 'https://example.com/api?a=1&amp;b=2', 'https://example.com/api?a=1&b=2' ),
		);
	}

	/**
	 * The JSON source ability uses the saved credentials for their endpoint only.
	 */
	public function test_ability_uses_saved_credentials_for_their_endpoint_only() {
		$chart_id = $this->create_chart();
		$basic    = 'Basic ' . base64_encode( self::SAVED_AUTH['username'] . ':' . self::SAVED_AUTH['password'] );
		$module   = Visualizer_Plugin::instance()->getModule( Visualizer_Module_Abilities::NAME );
		// The JSON source is a Pro feature.
		add_filter( 'visualizer_is_pro', '__return_true' );
		$input    = array(
			'chart_id' => $chart_id,
			'source'   => 'json',
			'dry_run'  => true,
		);

		$module->executeSetDataSource( $input + array( 'url' => 'https://example.com/api' ) );
		$this->assertSame( array( $basic ), array_values( array_unique( $this->sent_authorization ) ) );

		$this->sent_authorization = array();
		$module->executeSetDataSource( $input + array( 'url' => 'https://example.com/headers' ) );
		$this->assertSame( array( '' ), array_values( array_unique( $this->sent_authorization ) ) );
	}

	/**
	 * The JSON source ability does not write the saved credentials to the plugin log, and its save keeps them unchanged.
	 */
	public function test_ability_does_not_log_saved_credentials() {
		$chart_id = $this->create_chart();
		$module   = Visualizer_Plugin::instance()->getModule( Visualizer_Module_Abilities::NAME );
		// The JSON source is a Pro feature.
		add_filter( 'visualizer_is_pro', '__return_true' );
		$logged = '';
		add_action(
			'themeisle_log_event',
			function ( $name, $message ) use ( &$logged ) {
				$logged .= $message;
			},
			10,
			2
		);

		$module->executeSetDataSource(
			array(
				'chart_id' => $chart_id,
				'source'   => 'json',
				'url'      => 'https://example.com/api',
				'json_root' => 'root>items',
				'mapping'  => array(
					array(
						'name' => 'name',
						'type' => 'string',
					),
				),
			)
		);

		$this->assertStringContainsString( 'https://example.com/api', $logged );
		$this->assertStringNotContainsString( self::SAVED_AUTH['password'], $logged );
		$this->assertSame( self::SAVED_AUTH, get_post_meta( $chart_id, Visualizer_Plugin::CF_JSON_HEADERS, true )['auth'] );
	}

	/**
	 * A data fetch from the chart editor with empty credential fields uses the saved credentials.
	 * A next page on another origin does not get them.
	 */
	public function test_data_fetch_uses_saved_credentials_for_the_origin_of_the_endpoint() {
		$chart_id = $this->create_chart( 'Bearer abc:def' );
		$_POST    = array(
			'security' => wp_create_nonce( Visualizer_Plugin::ACTION_JSON_GET_DATA . Visualizer_Plugin::VERSION ),
			'params'   => http_build_query(
				array(
					'chart'  => $chart_id,
					'url'    => 'https://example.com/api',
					'root'   => 'root>items',
					'paging' => 'root>next',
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

		$this->assertSame(
			array(
				'example.com' => array( 'Bearer ' . base64_encode( 'abc:def' ) ),
				'example.org' => array( '' ),
			),
			$this->authorization_by_host
		);
	}
}

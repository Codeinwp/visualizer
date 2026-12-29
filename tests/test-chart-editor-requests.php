<?php
/**
 * Requests to the chart editor carry the editor nonce.
 *
 * @package     Visualizer
 * @subpackage  Tests
 */

/**
 * Test class for the chart editor requests.
 */
class Test_Visualizer_Chart_Editor_Requests extends WP_Ajax_UnitTestCase {

	/**
	 * The rows of the saved chart, serialized as the library reads them.
	 */
	const SAVED_ROWS = 'a:1:{i:0;a:1:{i:0;s:5:"saved";}}';

	/**
	 * The rows of an edit in progress.
	 */
	const PENDING_ROWS = 'a:1:{i:0;a:1:{i:0;s:7:"pending";}}';


	/**
	 * A published chart owned by the administrator.
	 *
	 * @var int
	 */
	private $chart_id;

	/**
	 * The request address before the test.
	 *
	 * @var string|null
	 */
	private $request_uri;

	/**
	 * Set up a published chart and log in as an administrator.
	 */
	public function set_up() {
		parent::set_up();
		$this->request_uri = isset( $_SERVER['REQUEST_URI'] ) ? $_SERVER['REQUEST_URI'] : null;
		// The admin screen registers the library script; the tests render the library without that screen.
		if ( ! wp_script_is( 'visualizer-library', 'registered' ) ) {
			wp_register_script( 'visualizer-library', 'https://example.com/library.js', array(), '1', true );
		}
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->chart_id = self::factory()->post->create(
			array(
				'post_type'    => Visualizer_Plugin::CPT_VISUALIZER,
				'post_status'  => 'publish',
				'post_content' => self::SAVED_ROWS,
			)
		);
		update_post_meta( $this->chart_id, Visualizer_Plugin::CF_CHART_TYPE, 'line' );
		update_post_meta( $this->chart_id, Visualizer_Plugin::CF_SOURCE, 'Visualizer_Source_Csv' );
		update_post_meta( $this->chart_id, Visualizer_Plugin::CF_SETTINGS, array() );
	}

	/**
	 * Clean the request globals.
	 */
	public function tear_down() {
		$_GET     = array();
		$_POST    = array();
		$_REQUEST = array();
		$_SERVER['REQUEST_URI'] = $this->request_uri;
		remove_all_filters( 'visualizer_is_pro' );
		parent::tear_down();
	}

	/**
	 * Send a request to the chart editor and return what it printed.
	 *
	 * @param string               $action The editor action.
	 * @param array<string, mixed> $get    The query arguments.
	 * @param array<string, mixed> $post   The form fields.
	 * @return string
	 */
	private function request_editor( $action, array $get, array $post = array() ) {
		$_GET                      = $get;
		$_POST                     = $post;
		$_REQUEST                  = array_merge( $get, $post );
		$_SERVER['REQUEST_METHOD'] = $post ? 'POST' : 'GET';
		$_SERVER['REQUEST_URI']    = add_query_arg( array_merge( array( 'action' => $action ), $get ), '/wp-admin/admin-ajax.php' );
		$this->_last_response      = '';
		ob_start();
		try {
			$this->_handleAjax( $action );
		} catch ( WPAjaxDieContinueException $e ) {
			unset( $e );
		} catch ( WPAjaxDieStopException $e ) {
			unset( $e );
		}
		$output = (string) ob_get_clean();
		$_SERVER['REQUEST_METHOD'] = 'GET';
		return $this->_last_response . $output;
	}

	/**
	 * The ids of every chart.
	 *
	 * @return array<int, int>
	 */
	private function chart_ids() {
		return get_posts(
			array(
				'post_type'   => Visualizer_Plugin::CPT_VISUALIZER,
				'post_status' => array( 'publish', 'draft', 'auto-draft', 'pending', 'private', 'future' ),
				'numberposts' => -1,
				'fields'      => 'ids',
			)
		);
	}

	/**
	 * Give the chart an edit in progress: a revision of the saved rows, then newer rows with their own revision.
	 */
	private function start_edit() {
		wp_save_post_revision( $this->chart_id );
		wp_update_post(
			array(
				'ID'           => $this->chart_id,
				'post_content' => self::PENDING_ROWS,
			)
		);
		$this->assertCount( 2, wp_get_post_revisions( $this->chart_id ) );
	}

	/**
	 * Requests that change charts, without and with the editor nonce.
	 *
	 * @return array<string, array{0: string, 1: array<string, string>}>
	 */
	public function chart_changes() {
		return array(
			'new chart'     => array( Visualizer_Plugin::ACTION_CREATE_CHART, array( 'library' => 'yes' ) ),
			'language copy' => array( Visualizer_Plugin::ACTION_CREATE_CHART, array( 'lang' => 'fr', 'parent_chart_id' => 'PARENT' ) ),
		);
	}

	/**
	 * A new chart or a language copy is made only with the editor nonce.
	 *
	 * @dataProvider chart_changes
	 *
	 * @param string                $action The editor action.
	 * @param array<string, string> $get    The query arguments.
	 */
	public function test_chart_is_created_only_with_the_editor_nonce( $action, array $get ) {
		$get    = str_replace( 'PARENT', (string) $this->chart_id, $get );
		$before = $this->chart_ids();

		$this->request_editor( $action, $get );
		$this->assertSame( $before, $this->chart_ids() );

		$this->request_editor( $action, $get + array( 'nonce' => wp_create_nonce() ) );
		$this->assertCount( count( $before ) + 1, $this->chart_ids() );
	}

	/**
	 * Opening the editor keeps the edit in progress unless the request has the editor nonce.
	 */
	public function test_editor_open_needs_the_editor_nonce() {
		$this->start_edit();

		$this->request_editor( Visualizer_Plugin::ACTION_EDIT_CHART, array( 'chart' => $this->chart_id ) );
		$this->assertSame( self::PENDING_ROWS, get_post( $this->chart_id )->post_content );
		$this->assertCount( 2, wp_get_post_revisions( $this->chart_id ) );

		$this->request_editor(
			Visualizer_Plugin::ACTION_EDIT_CHART,
			array(
				'chart' => $this->chart_id,
				'nonce' => wp_create_nonce(),
			)
		);
		$this->assertSame( self::SAVED_ROWS, get_post( $this->chart_id )->post_content );
	}

	/**
	 * The editor's buttons.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function editor_buttons() {
		return array(
			'cancel' => array( 'cancel' ),
			'save'   => array( 'save' ),
		);
	}

	/**
	 * Cancel and save leave the chart and its revisions alone without the editor nonce.
	 *
	 * @dataProvider editor_buttons
	 *
	 * @param string $button The posted button.
	 */
	public function test_editor_buttons_need_the_editor_nonce( $button ) {
		// Pro defines its version, which the editor reads when Pro is active.
		defined( 'VISUALIZER_PRO_VERSION' ) || define( 'VISUALIZER_PRO_VERSION', '2.0.5' );
		add_filter( 'visualizer_is_pro', '__return_true' );
		$this->start_edit();
		$handed_off = did_action( 'visualizer_handle_permissions' ) + did_action( 'visualizer_pro_handle_tab' );

		$this->request_editor(
			Visualizer_Plugin::ACTION_EDIT_CHART,
			array(
				'chart' => $this->chart_id,
				'tab'   => 'type',
			),
			array(
				$button       => 1,
				'permissions' => array( 'read' => 'all' ),
			)
		);

		$this->assertSame( self::PENDING_ROWS, get_post( $this->chart_id )->post_content );
		$this->assertCount( 2, wp_get_post_revisions( $this->chart_id ) );
		$this->assertSame( $handed_off, did_action( 'visualizer_handle_permissions' ) + did_action( 'visualizer_pro_handle_tab' ) );
	}

	/**
	 * Without a valid nonce the editor asks first, and its button repeats the request with a fresh nonce.
	 */
	public function test_request_without_nonce_offers_to_continue() {
		$output = $this->request_editor(
			Visualizer_Plugin::ACTION_EDIT_CHART,
			array(
				'chart' => $this->chart_id,
				'tab'   => 'settings',
				'nonce' => 'expired',
			)
		);

		$this->assertSame( 1, preg_match( '/<a[^>]+class="[^"]*visualizer-continue[^"]*"[^>]+href="([^"]+)"/', $output, $match ), $output );
		$url = wp_parse_url( html_entity_decode( $match[1] ) );
		parse_str( $url['query'], $query );
		$this->assertSame( Visualizer_Plugin::ACTION_EDIT_CHART, $query['action'] );
		$this->assertSame( (string) $this->chart_id, $query['chart'] );
		$this->assertSame( 'settings', $query['tab'] );
		$this->assertSame( 1, wp_verify_nonce( $query['nonce'] ) );
	}

	/**
	 * Read the editor address from a URL that a page script gets.
	 *
	 * @param string $url The URL.
	 * @return array<string, string>
	 */
	private function query_of( $url ) {
		parse_str( (string) wp_parse_url( html_entity_decode( $url ), PHP_URL_QUERY ), $query );
		return $query;
	}

	/**
	 * Read the data that the page scripts got under a variable name.
	 *
	 * @param string $handle The script handle.
	 * @param string $name   The variable name.
	 * @return array<string, mixed>
	 */
	private function script_data( $handle, $name ) {
		$data = (string) wp_scripts()->get_data( $handle, 'data' );
		wp_scripts()->add_data( $handle, 'data', '' );
		$this->assertSame( 1, preg_match( '/var ' . preg_quote( $name, '/' ) . ' = (\{.*\});/s', $data, $match ), $data );
		return json_decode( $match[1], true );
	}

	/**
	 * The library and the media modal open the editor with the editor nonce.
	 *
	 * The library keeps its chart query for the rest of the process, so it renders in its own process.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_library_and_media_editor_urls_have_the_editor_nonce() {
		$admin = Visualizer_Plugin::instance()->getModule( Visualizer_Module_Admin::NAME );

		$strings = $admin->setupMediaViewStrings( array() );
		$this->assertSame( 1, wp_verify_nonce( $this->query_of( $strings['visualizer']['buildurl'] )['nonce'] ) );

		$_GET = array();
		ob_start();
		$admin->renderLibraryPage();
		ob_end_clean();
		$library = $this->script_data( 'visualizer-library', 'visualizer' );
		$this->assertSame( 1, wp_verify_nonce( $this->query_of( $library['urls']['create'] )['nonce'] ) );
		$this->assertSame( 1, wp_verify_nonce( $this->query_of( $library['urls']['edit'] )['nonce'] ) );
	}

	/**
	 * The block editor opens the chart editor with the editor nonce.
	 */
	public function test_block_editor_urls_have_the_editor_nonce() {
		Visualizer_Gutenberg_Block::get_instance()->enqueue_gutenberg_scripts();
		$block = $this->script_data( 'visualizer-gutenberg-block', 'visualizerLocalize' );

		$this->assertSame( 1, wp_verify_nonce( $this->query_of( $block['createChart'] )['nonce'] ) );
		$this->assertSame( 1, wp_verify_nonce( $block['chartEditNonce'] ) );
	}

	/**
	 * The library opens a chart from its address only when the address carries a nonce for that.
	 *
	 * The library keeps its chart query for the rest of the process, so it renders in its own process.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_library_opens_a_chart_from_its_address_only_with_a_nonce() {
		$admin = Visualizer_Plugin::instance()->getModule( Visualizer_Module_Admin::NAME );
		$get   = array(
			'page'    => Visualizer_Plugin::NAME,
			'vaction' => 'edit',
			'chart'   => (string) $this->chart_id,
		);

		// Page scripts get top-level values as strings.
		foreach ( array( '' => '0', wp_create_nonce( Visualizer_Plugin::ACTION_EDIT_CHART ) => (string) $this->chart_id ) as $nonce => $expected ) {
			$_GET = $nonce ? $get + array( '_wpnonce' => $nonce ) : $get;
			ob_start();
			$admin->renderLibraryPage();
			ob_end_clean();
			$this->assertSame( $expected, $this->script_data( 'visualizer-library', 'visualizer' )['open_edit'] );
		}
	}
}

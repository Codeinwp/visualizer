<?php
/**
 * WordPress unit test plugin.
 *
 * @package     visualizer
 * @subpackage  Tests
 */

/**
 * Test that the stored rows of a WooCommerce report chart are only for users who can view WooCommerce reports.
 */
class Test_Visualizer_Report_Chart_Rows extends WP_Ajax_UnitTestCase {

	/**
	 * A stored report cell.
	 *
	 * @var string
	 */
	const REPORT_CELL = 'Report total 7c2e';

	/**
	 * A 1x1 PNG as the chart editor sends it.
	 *
	 * @var string
	 */
	const PNG = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

	/**
	 * An Editor who can view WooCommerce reports.
	 *
	 * @var int
	 */
	private $reporter_id;

	/**
	 * An Editor who cannot view WooCommerce reports. The Editor can edit the chart.
	 *
	 * @var int
	 */
	private $editor_id;

	/**
	 * The published report chart of an Administrator.
	 *
	 * @var int
	 */
	private $chart_id;

	/**
	 * Create the users and the chart.
	 */
	public function set_up() {
		parent::set_up();
		$admin_id          = $this->factory->user->create( array( 'role' => 'administrator' ) );
		$this->editor_id   = $this->factory->user->create( array( 'role' => 'editor' ) );
		$this->reporter_id = $this->factory->user->create( array( 'role' => 'editor' ) );
		get_userdata( $this->reporter_id )->add_cap( 'view_woocommerce_reports' );

		$this->chart_id = $this->factory->post->create(
			array(
				'post_type'    => Visualizer_Plugin::CPT_VISUALIZER,
				'post_status'  => 'publish',
				'post_author'  => $admin_id,
				'post_content' => serialize( array( array( self::REPORT_CELL, 1 ) ) ),
			)
		);
		update_post_meta( $this->chart_id, Visualizer_Plugin::CF_CHART_TYPE, 'line' );
		update_post_meta( $this->chart_id, Visualizer_Plugin::CF_CHART_LIBRARY, 'ChartJS' );
		// The settings that the chart editor reads without a default.
		$font = array(
			'fontName'   => '',
			'fontFamily' => '',
			'fontSize'   => '',
		);
		update_post_meta(
			$this->chart_id,
			Visualizer_Plugin::CF_SETTINGS,
			array(
				'legend'  => array( 'labels' => $font ),
				'tooltip' => array( 'intersect' => '' ),
				'xAxes'   => array( 'scaleLabel' => $font ),
				'yAxes'   => array( 'scaleLabel' => $font ),
			)
		);
		update_post_meta(
			$this->chart_id,
			Visualizer_Plugin::CF_SERIES,
			array(
				array(
					'label' => 'x',
					'type'  => 'string',
				),
				array(
					'label' => 'y',
					'type'  => 'number',
				),
			)
		);
		update_post_meta( $this->chart_id, Visualizer_Plugin::CF_IS_WOOCOMMERCE_SOURCE, true );

		// The library gives the chart data to this script. Its admin page registers it.
		if ( ! wp_script_is( 'visualizer-library', 'registered' ) ) {
			wp_register_script( 'visualizer-library', 'https://example.com/library.js', array(), '1', true );
		}
	}

	/**
	 * The readers of the stored rows.
	 *
	 * @return array<string, array{0: string}> The name of the method that returns what a reader gives to the current user.
	 */
	public function readers() {
		return array(
			'block editor field' => array( 'read_block_field' ),
			'get-chart ability'  => array( 'read_ability' ),
			'export'             => array( 'read_export' ),
			'chart editor'       => array( 'read_chart_editor' ),
		);
	}

	/**
	 * The chart library gives the report rows to a user who can view reports, and not to an Editor who cannot.
	 *
	 * The library keeps its query for the request, so this runs in a request of its own.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_library_gives_report_rows_only_to_a_report_user() {
		$this->test_reader_gives_report_rows_only_to_a_report_user( 'read_library' );
	}

	/**
	 * A reader gives the report rows to a user who can view reports, and not to an Editor who cannot.
	 * Without the report marker, the Editor gets them.
	 *
	 * @dataProvider readers
	 *
	 * @param string $reader The method that reads.
	 */
	public function test_reader_gives_report_rows_only_to_a_report_user( $reader ) {
		wp_set_current_user( $this->reporter_id );
		$this->assertStringContainsString( self::REPORT_CELL, $this->$reader() );

		wp_set_current_user( $this->editor_id );
		$this->assertStringNotContainsString( self::REPORT_CELL, $this->$reader() );

		delete_post_meta( $this->chart_id, Visualizer_Plugin::CF_IS_WOOCOMMERCE_SOURCE );
		$this->assertStringContainsString( self::REPORT_CELL, $this->$reader() );
	}

	/**
	 * A revision of a report chart follows the marker of its chart.
	 */
	public function test_revision_of_a_report_needs_report_capability() {
		$revision_id = $this->factory->post->create(
			array(
				'post_type'   => 'revision',
				'post_status' => 'inherit',
				'post_parent' => $this->chart_id,
				'post_name'   => $this->chart_id . '-revision-v1',
			)
		);

		wp_set_current_user( $this->editor_id );
		$this->assertFalse( Visualizer_Module::can_read_chart_rows( $revision_id ) );

		wp_set_current_user( $this->reporter_id );
		$this->assertTrue( Visualizer_Module::can_read_chart_rows( $revision_id ) );
	}

	/**
	 * A revision saved while its chart was a report keeps its marker after the chart gets other data.
	 */
	public function test_revision_of_an_earlier_report_needs_report_capability() {
		$revision_id = $this->factory->post->create(
			array(
				'post_type'   => 'revision',
				'post_status' => 'inherit',
				'post_parent' => $this->chart_id,
				'post_name'   => $this->chart_id . '-revision-v1',
			)
		);
		// update_post_meta() writes to the chart, not to its revision.
		update_metadata( 'post', $revision_id, Visualizer_Plugin::CF_IS_WOOCOMMERCE_SOURCE, true );
		delete_post_meta( $this->chart_id, Visualizer_Plugin::CF_IS_WOOCOMMERCE_SOURCE );

		wp_set_current_user( $this->editor_id );
		$this->assertTrue( Visualizer_Module::can_read_chart_rows( $this->chart_id ) );
		$this->assertFalse( Visualizer_Module::can_read_chart_rows( $revision_id ) );
	}

	/**
	 * The free plugin hides a report chart from a user who cannot view reports, for Pro releases that read the rows after this filter
	 * without a report check of their own.
	 */
	public function test_report_chart_is_shown_only_to_a_report_user() {
		wp_set_current_user( $this->editor_id );
		$this->assertFalse( apply_filters( 'visualizer_pro_show_chart', true, $this->chart_id ) );

		wp_set_current_user( $this->reporter_id );
		$this->assertTrue( apply_filters( 'visualizer_pro_show_chart', true, $this->chart_id ) );

		delete_post_meta( $this->chart_id, Visualizer_Plugin::CF_IS_WOOCOMMERCE_SOURCE );
		wp_set_current_user( $this->editor_id );
		$this->assertTrue( apply_filters( 'visualizer_pro_show_chart', true, $this->chart_id ) );
	}

	/**
	 * The action types of the REST route.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public function action_types() {
		return array(
			'csv'   => array( 'csv', 'GET' ),
			'xls'   => array( 'xls', 'GET' ),
			'print' => array( 'print', 'GET' ),
			'image' => array( 'image', 'GET' ),
			'save'  => array( 'save', 'POST' ),
		);
	}

	/**
	 * Each action of the REST route on a report chart needs the report capability.
	 *
	 * @dataProvider action_types
	 *
	 * @param string $type   The action type.
	 * @param string $method The HTTP method.
	 */
	public function test_action_route_needs_report_capability( $type, $method ) {
		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->request_action( $type, $method ) );

		wp_set_current_user( $this->editor_id );
		$this->assertSame( 403, $this->request_action( $type, $method ) );

		wp_set_current_user( $this->reporter_id );
		$this->assertSame( 200, $this->request_action( $type, $method ) );

		// The same user can act on the chart once it is no longer a report.
		delete_post_meta( $this->chart_id, Visualizer_Plugin::CF_IS_WOOCOMMERCE_SOURCE );
		wp_set_current_user( $this->editor_id );
		$this->assertSame( 200, $this->request_action( $type, $method ) );
	}

	/**
	 * The library export of a report chart is refused to a user who cannot view reports.
	 */
	public function test_library_export_needs_report_capability() {
		wp_set_current_user( $this->editor_id );
		$response = $this->ajax_response( Visualizer_Plugin::ACTION_EXPORT_DATA, array( 'chart' => $this->chart_id ), array() );
		$this->assertFalse( $response['success'] );

		wp_set_current_user( $this->reporter_id );
		$response = $this->ajax_response( Visualizer_Plugin::ACTION_EXPORT_DATA, array( 'chart' => $this->chart_id ), array() );
		$this->assertTrue( $response['success'] );
		$this->assertStringContainsString( self::REPORT_CELL, (string) wp_json_encode( $response['data'] ) );
	}

	/**
	 * Fetching JSON data for a report chart, with the chart's saved endpoint settings, needs the report capability.
	 */
	public function test_json_fetch_for_a_report_chart_needs_report_capability() {
		$fake = function () {
			return array(
				'headers'  => array(),
				'body'     => wp_json_encode( array( array( 'name' => 'a', 'value' => 1 ) ) ),
				'response' => array( 'code' => 200, 'message' => '' ),
				'cookies'  => array(),
				'filename' => null,
			);
		};
		add_filter( 'pre_http_request', $fake );
		$params = array(
			'params' => array(
				'url'    => 'http://93.184.216.34/data.json',
				'method' => 'GET',
				'chart'  => $this->chart_id,
				'root'   => 'root',
			),
		);

		wp_set_current_user( $this->editor_id );
		$editor = $this->ajax_response( Visualizer_Plugin::ACTION_JSON_GET_DATA, array(), $params );

		wp_set_current_user( $this->reporter_id );
		$reporter = $this->ajax_response( Visualizer_Plugin::ACTION_JSON_GET_DATA, array(), $params );
		remove_filter( 'pre_http_request', $fake );

		$this->assertFalse( $editor['success'] );
		$this->assertTrue( $reporter['success'] );
	}

	/**
	 * Call an AJAX action with its nonce and decode the JSON response.
	 *
	 * @param string               $action The action.
	 * @param array<string, mixed> $get    Query arguments.
	 * @param array<string, mixed> $post   Body arguments.
	 * @return array<string, mixed> The decoded response, or success false when there is none.
	 */
	private function ajax_response( $action, $get, $post ) {
		$_GET                 = array_merge( $get, array( 'security' => wp_create_nonce( $action . Visualizer_Plugin::VERSION ) ) );
		$_POST                = $post;
		$_REQUEST             = array_merge( $_GET, $_POST );
		$this->_last_response = '';
		try {
			$this->_handleAjax( $action );
		} catch ( WPAjaxDieContinueException $e ) {
			unset( $e );
		} catch ( WPAjaxDieStopException $e ) {
			unset( $e );
		}
		$response = json_decode( $this->_last_response, true );
		return is_array( $response ) ? $response : array( 'success' => false );
	}

	/**
	 * Request an action of the chart through the REST route.
	 *
	 * @param string $type   The action type.
	 * @param string $method The HTTP method.
	 * @return int The HTTP status.
	 */
	private function request_action( $type, $method ) {
		return rest_do_request( new WP_REST_Request( $method, '/visualizer/v1/action/' . $this->chart_id . '/' . $type ) )->get_status();
	}

	/**
	 * A report chart gets no saved image, because each visitor can read the uploads folder.
	 */
	public function test_image_is_not_saved_for_a_report() {
		$module = Visualizer_Plugin::instance()->getModule( Visualizer_Module_Chart::NAME );
		$this->assertSame( 0, $module->save_chart_image( self::PNG, $this->chart_id ) );
	}

	/**
	 * The saved image of a chart is deleted when the chart becomes a report.
	 */
	public function test_image_is_deleted_when_the_chart_becomes_a_report() {
		delete_post_meta( $this->chart_id, Visualizer_Plugin::CF_IS_WOOCOMMERCE_SOURCE );
		$image_id = $this->save_image();
		$this->assertSame( 200, $this->read_image_as_visitor( $image_id ) );

		update_post_meta( $this->chart_id, Visualizer_Plugin::CF_IS_WOOCOMMERCE_SOURCE, true );

		$this->assertSame( 404, $this->read_image_as_visitor( $image_id ) );
		$this->assertSame( 0, Visualizer_Module::get_chart_image_id( $this->chart_id ) );
	}

	/**
	 * The upgrade deletes the image that an earlier version saved for a report chart.
	 */
	public function test_upgrade_deletes_the_image_of_a_report() {
		global $wpdb;
		delete_post_meta( $this->chart_id, Visualizer_Plugin::CF_IS_WOOCOMMERCE_SOURCE );
		$image_id = $this->save_image();
		// An earlier version kept the image of a report.
		$wpdb->insert(
			$wpdb->postmeta,
			array(
				'post_id'    => $this->chart_id,
				'meta_key'   => Visualizer_Plugin::CF_IS_WOOCOMMERCE_SOURCE, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value' => '1', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);
		wp_cache_delete( $this->chart_id, 'post_meta' );
		$this->assertSame( 200, $this->read_image_as_visitor( $image_id ) );

		update_option( 'visualizer-upgraded', '4.0.0' );
		Visualizer_Module_Upgrade::upgrade();

		$this->assertSame( 404, $this->read_image_as_visitor( $image_id ) );
	}

	/**
	 * The upgrade records the author of a JSON chart without a report user as its report user, once, and keeps a recorded user.
	 */
	public function test_upgrade_records_the_author_of_a_json_chart_as_report_user_once() {
		$author_id   = (int) get_post_field( 'post_author', $this->chart_id );
		$recorded_id = $this->factory->post->create( array( 'post_type' => Visualizer_Plugin::CPT_VISUALIZER ) );
		$other_id    = $this->factory->post->create(
			array(
				'post_type'   => Visualizer_Plugin::CPT_VISUALIZER,
				'post_author' => $author_id,
			)
		);
		update_post_meta( $this->chart_id, Visualizer_Plugin::CF_JSON_URL, home_url( '/wp-json/wc/v3/reports/sales' ) );
		update_post_meta( $recorded_id, Visualizer_Plugin::CF_JSON_URL, home_url( '/wp-json/wc/v3/reports/sales' ) );
		update_post_meta( $recorded_id, Visualizer_Plugin::CF_WOOCOMMERCE_REPORT_USER, $this->reporter_id );
		delete_option( 'visualizer-woocommerce-report-users-recorded' );

		Visualizer_Module_Upgrade::upgrade();

		$this->assertSame( $author_id, (int) get_post_meta( $this->chart_id, Visualizer_Plugin::CF_WOOCOMMERCE_REPORT_USER, true ) );
		$this->assertSame( $this->reporter_id, (int) get_post_meta( $recorded_id, Visualizer_Plugin::CF_WOOCOMMERCE_REPORT_USER, true ) );
		$this->assertSame( '', get_post_meta( $other_id, Visualizer_Plugin::CF_WOOCOMMERCE_REPORT_USER, true ) );

		// A later upgrade records nobody.
		delete_post_meta( $this->chart_id, Visualizer_Plugin::CF_WOOCOMMERCE_REPORT_USER );
		update_option( 'visualizer-upgraded', '4.0.0' );
		Visualizer_Module_Upgrade::upgrade();
		$this->assertSame( '', get_post_meta( $this->chart_id, Visualizer_Plugin::CF_WOOCOMMERCE_REPORT_USER, true ) );
	}

	/**
	 * Save an image of the chart.
	 *
	 * @return int The attachment ID.
	 */
	private function save_image() {
		$image_id = Visualizer_Plugin::instance()->getModule( Visualizer_Module_Chart::NAME )->save_chart_image( self::PNG, $this->chart_id );
		update_post_meta( $this->chart_id, Visualizer_Plugin::CF_CHART_IMAGE, $image_id );
		return $image_id;
	}

	/**
	 * Read the image through the media REST route, as a visitor.
	 *
	 * @param int $image_id The attachment ID.
	 * @return int The HTTP status.
	 */
	private function read_image_as_visitor( $image_id ) {
		wp_set_current_user( 0 );
		return rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/media/' . $image_id ) )->get_status();
	}

	/**
	 * Read the REST field of the block editor.
	 *
	 * @return string
	 */
	private function read_block_field() {
		return (string) wp_json_encode( Visualizer_Gutenberg_Block::get_instance()->get_visualizer_data( array( 'id' => $this->chart_id ) ) );
	}

	/**
	 * Read the chart through the get-chart ability.
	 *
	 * @return string
	 */
	private function read_ability() {
		$module = Visualizer_Plugin::instance()->getModule( Visualizer_Module_Abilities::NAME );
		return (string) wp_json_encode( $module->executeGetChart( array( 'chart_id' => $this->chart_id ) ) );
	}

	/**
	 * Read the CSV export of the chart.
	 *
	 * @return string
	 */
	private function read_export() {
		$module = Visualizer_Plugin::instance()->getModule( Visualizer_Module_Chart::NAME );
		return (string) wp_json_encode( $module->_getDataAs( $this->chart_id, 'csv' ) );
	}

	/**
	 * Open the chart editor and read its page.
	 *
	 * @return string
	 */
	private function read_chart_editor() {
		$_GET     = array(
			'chart' => $this->chart_id,
			'tab'   => 'settings',
			'nonce' => wp_create_nonce(),
		);
		$_REQUEST = $_GET;
		$this->_last_response = '';
		try {
			$this->_handleAjax( Visualizer_Plugin::ACTION_EDIT_CHART );
		} catch ( WPAjaxDieContinueException $e ) {
			// Expected after the page is printed.
			unset( $e );
		} catch ( WPAjaxDieStopException $e ) {
			unset( $e );
		}
		return $this->_last_response . $this->script_data();
	}

	/**
	 * Render the chart library and read the chart data that it gives to the page scripts.
	 *
	 * @return string
	 */
	private function read_library() {
		$_GET = array();
		ob_start();
		Visualizer_Plugin::instance()->getModule( Visualizer_Module_Admin::NAME )->renderLibraryPage();
		ob_end_clean();
		return $this->script_data();
	}

	/**
	 * Collect the data that the registered scripts get, and forget it for the next read.
	 *
	 * @return string
	 */
	private function script_data() {
		$data = '';
		foreach ( wp_scripts()->registered as $script ) {
			if ( ! empty( $script->extra['data'] ) ) {
				$data .= $script->extra['data'];
				unset( $script->extra['data'] );
			}
		}
		return $data;
	}
}

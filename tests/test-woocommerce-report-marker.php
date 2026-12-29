<?php
/**
 * WordPress unit test plugin.
 *
 * @package     visualizer
 * @subpackage  Tests
 */

/**
 * Test that the WooCommerce report marker of a chart follows the rows that are stored for it.
 */
class Test_Visualizer_Woocommerce_Report_Marker extends WP_Ajax_UnitTestCase {

	/**
	 * The address of this site in these tests, so no name has to be resolved.
	 */
	const SITE_URL = 'http://93.184.216.34';

	/**
	 * A WooCommerce report of this site.
	 */
	const REPORT_URL = 'http://93.184.216.34/wp-json/wc/v3/reports/sales';

	/**
	 * A JSON feed of another site.
	 */
	const FEED_URL = 'http://93.184.216.35/data.json';

	/**
	 * Whether the current user can view WooCommerce reports.
	 *
	 * @var bool
	 */
	private $can_view_reports = false;

	/**
	 * Answer every remote request with a JSON feed, and place this site at SITE_URL.
	 */
	public function set_up() {
		parent::set_up();
		$this->can_view_reports = false;
		add_filter( 'pre_http_request', array( $this, 'answer_remote_request' ), 10, 3 );
		add_filter( 'home_url', array( $this, 'site_url' ) );
		add_filter( 'user_has_cap', array( $this, 'grant_report_access' ) );
	}

	/**
	 * Remove the filters of set_up().
	 */
	public function tear_down() {
		remove_filter( 'pre_http_request', array( $this, 'answer_remote_request' ), 10 );
		remove_filter( 'home_url', array( $this, 'site_url' ) );
		remove_filter( 'user_has_cap', array( $this, 'grant_report_access' ) );
		parent::tear_down();
	}

	/**
	 * Answer a remote request with a JSON feed.
	 *
	 * @param false|array<string, mixed>|WP_Error $preempt The short-circuit value.
	 * @param array<string, mixed>                $args    The request arguments.
	 * @param string                              $url     The request address.
	 * @return array<string, mixed> The response.
	 */
	public function answer_remote_request( $preempt, $args, $url ) {
		return array(
			'headers'  => array(),
			'cookies'  => array(),
			'body'     => '[{"name":"A","total":1},{"name":"B","total":2}]',
			'response' => array(
				'code'    => 200,
				'message' => 'OK',
			),
		);
	}

	/**
	 * The address of this site.
	 *
	 * @return string
	 */
	public function site_url() {
		return self::SITE_URL;
	}

	/**
	 * Grant view_woocommerce_reports while $can_view_reports is set.
	 *
	 * @param array<string, bool> $allcaps The capabilities of the user.
	 * @return array<string, bool>
	 */
	public function grant_report_access( $allcaps ) {
		if ( $this->can_view_reports ) {
			$allcaps['view_woocommerce_reports'] = true;
		}
		return $allcaps;
	}

	/**
	 * Create a JSON chart, with the report marker when $marked is set.
	 *
	 * @param bool $marked Whether the chart holds report rows.
	 * @return int The chart ID.
	 */
	private function create_chart( $marked = false ) {
		$chart_id = $this->factory->post->create(
			array(
				'post_type'    => Visualizer_Plugin::CPT_VISUALIZER,
				'post_status'  => 'publish',
				'post_content' => serialize( array( array( 'A', 1 ) ) ),
			)
		);
		update_post_meta( $chart_id, Visualizer_Plugin::CF_SOURCE, 'Visualizer_Source_Json' );
		update_post_meta( $chart_id, Visualizer_Plugin::CF_JSON_URL, self::FEED_URL );
		update_post_meta( $chart_id, Visualizer_Plugin::CF_JSON_ROOT, 'root' );
		update_post_meta(
			$chart_id,
			Visualizer_Plugin::CF_SERIES,
			array(
				array(
					'label' => 'name',
					'type'  => 'string',
				),
				array(
					'label' => 'total',
					'type'  => 'number',
				),
			)
		);
		if ( $marked ) {
			update_post_meta( $chart_id, Visualizer_Plugin::CF_IS_WOOCOMMERCE_SOURCE, true );
		}
		return $chart_id;
	}

	/**
	 * Log in as an administrator, who can view reports only when $can_view_reports is set.
	 *
	 * @param bool $can_view_reports Whether the user can view WooCommerce reports.
	 * @return int The user ID.
	 */
	private function log_in( $can_view_reports ) {
		$user_id = $this->factory->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $user_id );
		$this->can_view_reports = $can_view_reports;
		return $user_id;
	}

	/**
	 * Save the JSON source of a chart from the chart editor.
	 *
	 * @param int                   $chart_id The chart ID.
	 * @param array<string, string> $fields   Form fields that differ from an import of FEED_URL.
	 * @return void
	 */
	private function save_json_source( $chart_id, $fields = array() ) {
		$_GET     = array(
			'chart'    => $chart_id,
			'security' => wp_create_nonce( Visualizer_Plugin::ACTION_JSON_SET_DATA . Visualizer_Plugin::VERSION ),
		);
		$_POST    = wp_slash(
			array_merge(
				array(
					'url'    => self::FEED_URL,
					'root'   => 'root',
					'method' => 'GET',
					'header' => array( 'name', 'total' ),
					'type'   => array(
						'name'  => 'string',
						'total' => 'number',
					),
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
		}
	}

	/**
	 * Whether the chart carries the report marker.
	 *
	 * @param int $chart_id The chart ID.
	 * @return bool
	 */
	private function is_marked( $chart_id ) {
		return (bool) get_post_meta( $chart_id, Visualizer_Plugin::CF_IS_WOOCOMMERCE_SOURCE, true );
	}

	/**
	 * Importing a report in the chart editor marks the chart and records who saved it.
	 *
	 * @dataProvider report_imports
	 * @param array<string, string> $fields The form fields of the import.
	 */
	public function test_editor_report_import_marks_chart( $fields ) {
		$user_id  = $this->log_in( true );
		$chart_id = $this->create_chart();

		$this->save_json_source( $chart_id, $fields );

		$this->assertTrue( $this->is_marked( $chart_id ) );
		$this->assertSame( $user_id, (int) get_post_meta( $chart_id, Visualizer_Plugin::CF_WOOCOMMERCE_REPORT_USER, true ) );
	}

	/**
	 * Report imports of the chart editor.
	 *
	 * @return array<string, array{0: array<string, string>}>
	 */
	public function report_imports() {
		return array(
			'report chosen in the WooCommerce tab' => array( array( 'vz_woo_source' => 'sales' ) ),
			'report address of this site'          => array( array( 'url' => self::REPORT_URL ) ),
		);
	}

	/**
	 * Importing other rows over a report unmarks the chart only for a user who can view reports.
	 */
	public function test_editor_feed_import_unmarks_chart_for_report_user() {
		$this->log_in( false );
		$chart_id = $this->create_chart( true );
		$this->save_json_source( $chart_id );
		$this->assertTrue( $this->is_marked( $chart_id ), 'A user who cannot view reports must not unmark the chart.' );

		$this->log_in( true );
		$this->save_json_source( $chart_id );
		$this->assertFalse( $this->is_marked( $chart_id ) );
	}

	/**
	 * Setting a report as the JSON source through the abilities API marks the chart, and setting a feed unmarks it.
	 */
	public function test_ability_json_source_follows_report_rows() {
		$this->log_in( true );
		$chart_id = $this->create_chart();
		// The JSON source of the abilities API is a Pro feature.
		add_filter( 'visualizer_is_pro', '__return_true' );
		$module   = Visualizer_Plugin::instance()->getModule( Visualizer_Module_Abilities::NAME );
		$input    = array(
			'chart_id' => $chart_id,
			'source'   => 'json',
			'mapping'  => array(
				array(
					'name' => 'total',
					'type' => 'number',
				),
			),
		);

		$report = $module->executeSetDataSource( $input + array( 'url' => self::REPORT_URL ) );
		$marked = $this->is_marked( $chart_id );
		$feed   = $module->executeSetDataSource( $input + array( 'url' => self::FEED_URL ) );
		remove_filter( 'visualizer_is_pro', '__return_true' );

		$this->assertNotWPError( $report );
		$this->assertNotWPError( $feed );
		$this->assertTrue( $marked );
		$this->assertFalse( $this->is_marked( $chart_id ) );
	}

	/**
	 * Rows stored by the AI chart builder mark a chart when they come from a report, and unmark it otherwise.
	 */
	public function test_ai_builder_rows_follow_report_rows() {
		$this->log_in( true );
		$chart_id = $this->create_chart();
		$module   = Visualizer_Plugin::instance()->getModule( Visualizer_Module_AIBuilder::NAME );
		$persist  = new ReflectionMethod( $module, '_persist' );
		$persist->setAccessible( true );

		$report = new Visualizer_Source_Json(
			array(
				'url'  => self::REPORT_URL,
				'root' => 'root',
			)
		);
		$report->fetch();
		$persist->invoke( $module, $chart_id, $report );
		$this->assertTrue( $this->is_marked( $chart_id ) );

		$rows = new Visualizer_Source_Csv( VISUALIZER_ABSPATH . '/samples/pie.csv' );
		$rows->fetch();
		$persist->invoke( $module, $chart_id, $rows );
		$this->assertFalse( $this->is_marked( $chart_id ) );
	}

	/**
	 * Saving the schedule of a report chart from another tab keeps the marker, because the stored rows still come
	 * from the report.
	 */
	public function test_schedule_save_from_other_tab_keeps_marker() {
		$this->log_in( false );
		$chart_id = $this->create_chart( true );

		$this->save_schedule( $chart_id, 'false' );
		$this->assertTrue( $this->is_marked( $chart_id ) );

		// It stores no rows, so it keeps the marker for a user who can view reports too.
		$this->log_in( true );
		$this->save_schedule( $chart_id, 'false' );
		$this->assertTrue( $this->is_marked( $chart_id ) );
	}

	/**
	 * A schedule save in the WooCommerce tab stores no rows, so it marks a chart only when its stored rows come from a report.
	 */
	public function test_report_schedule_save_marks_only_report_rows() {
		$user_id  = $this->log_in( true );
		$chart_id = $this->create_chart();

		$this->save_schedule( $chart_id, 'true' );
		$this->assertFalse( $this->is_marked( $chart_id ), 'A chart that still shows feed rows must stay visible.' );
		$this->assertSame( $user_id, (int) get_post_meta( $chart_id, Visualizer_Plugin::CF_WOOCOMMERCE_REPORT_USER, true ) );

		// A leftover WooCommerce tab value or a report address alone does not make the stored rows a report's.
		update_post_meta( $chart_id, Visualizer_Plugin::CF_JSON_WOOCOMMERCE_SOURCE, 'sales' );
		$this->save_schedule( $chart_id, 'true' );
		$this->assertFalse( $this->is_marked( $chart_id ) );
		delete_post_meta( $chart_id, Visualizer_Plugin::CF_JSON_WOOCOMMERCE_SOURCE );
		update_post_meta( $chart_id, Visualizer_Plugin::CF_JSON_URL, self::REPORT_URL );
		$this->save_schedule( $chart_id, 'true' );
		$this->assertFalse( $this->is_marked( $chart_id ) );

		update_post_meta( $chart_id, Visualizer_Plugin::CF_JSON_WOOCOMMERCE_SOURCE, 'sales' );
		$this->save_schedule( $chart_id, 'true' );
		$this->assertTrue( $this->is_marked( $chart_id ) );

		// Rows of another source keep the report settings of the chart, but they are not a report's.
		$module  = Visualizer_Plugin::instance()->getModule( Visualizer_Module_AIBuilder::NAME );
		$persist = new ReflectionMethod( $module, '_persist' );
		$persist->setAccessible( true );
		$rows = new Visualizer_Source_Csv( VISUALIZER_ABSPATH . '/samples/pie.csv' );
		$rows->fetch();
		$persist->invoke( $module, $chart_id, $rows );
		$this->save_schedule( $chart_id, 'true' );
		$this->assertFalse( $this->is_marked( $chart_id ), 'CSV rows must stay visible.' );
	}

	/**
	 * Save the JSON schedule of a chart from the chart editor.
	 *
	 * @param int    $chart_id  The chart ID.
	 * @param string $is_report Whether the save comes from the WooCommerce tab, as the editor posts it.
	 * @return void
	 */
	private function save_schedule( $chart_id, $is_report ) {
		add_filter( 'visualizer_is_pro', '__return_true' );
		$_POST    = array(
			'chart'                 => $chart_id,
			'time'                  => '1',
			'is_woocommerce_report' => $is_report,
			'security'              => wp_create_nonce( Visualizer_Plugin::ACTION_JSON_SET_SCHEDULE . Visualizer_Plugin::VERSION ),
		);
		$_REQUEST = $_POST;
		try {
			$this->_handleAjax( Visualizer_Plugin::ACTION_JSON_SET_SCHEDULE );
		} catch ( WPAjaxDieContinueException $e ) {
			unset( $e );
		}
		remove_filter( 'visualizer_is_pro', '__return_true' );
		$response             = json_decode( $this->_last_response, true );
		$this->_last_response = '';
		$this->assertTrue( $response['success'] );
	}

	/**
	 * A file imported in the chart editor replaces a report's rows and unmarks the chart, while an edit of the chart's
	 * own rows, which can be a report's, keeps the marker.
	 */
	public function test_editor_upload_unmarks_chart_only_for_imported_rows() {
		$this->log_in( true );
		$chart_id = $this->create_chart( true );

		$this->upload_data( $chart_id, array( 'chart_data' => "name,total\nstring,number\nA,1", 'editor-type' => 'text' ) );
		$this->assertTrue( $this->is_marked( $chart_id ), 'Edited report rows must stay hidden.' );

		$file = wp_tempnam( 'visualizer.csv' );
		file_put_contents( $file, "name,total\nstring,number\nA,1\n" );
		$_FILES = array(
			'local_data' => array(
				'tmp_name' => $file,
				'name'     => 'data.csv',
				'error'    => 0,
			),
		);
		$this->upload_data( $chart_id, array() );
		$_FILES = array();
		unlink( $file );
		$this->assertFalse( $this->is_marked( $chart_id ) );
	}

	/**
	 * Upload rows to a chart in the chart editor.
	 *
	 * @param int                   $chart_id The chart ID.
	 * @param array<string, string> $fields   The form fields of the upload.
	 * @return void
	 */
	private function upload_data( $chart_id, $fields ) {
		$_GET     = array(
			'nonce' => wp_create_nonce( 'visualizer-upload-data' ),
			'chart' => $chart_id,
		);
		$_POST    = wp_slash( $fields );
		$_REQUEST = array_merge( $_GET, $_POST );
		try {
			$this->_handleAjax( Visualizer_Plugin::ACTION_UPLOAD_DATA );
		} catch ( WPAjaxDieContinueException $e ) {
			unset( $e );
		}
		$this->assertStringContainsString( 'canvas.data', $this->_last_response );
		$this->_last_response = '';
	}

	/**
	 * Pages show or hide a chart from the marker in its render cache, so a marker write drops that cache.
	 */
	public function test_marker_write_drops_render_cache() {
		$this->log_in( true );
		$chart_id = $this->create_chart( true );
		// A scheduled chart is not refreshed by the page, which would drop the cache too.
		update_post_meta( $chart_id, Visualizer_Plugin::CF_JSON_SCHEDULE, 1 );
		$this->assertTrue( (bool) $this->cached_marker( $chart_id ) );

		// Every row writer sets the marker through this helper.
		Visualizer_Module::store_woocommerce_report_marker( $chart_id, false );
		$this->assertFalse( (bool) $this->cached_marker( $chart_id ), 'Rows that replaced a report must show.' );

		// A WooCommerce schedule save that marks the chart hides it at once.
		update_post_meta( $chart_id, Visualizer_Plugin::CF_SOURCE, 'Visualizer_Source_Json' );
		update_post_meta( $chart_id, Visualizer_Plugin::CF_JSON_URL, self::REPORT_URL );
		update_post_meta( $chart_id, Visualizer_Plugin::CF_JSON_WOOCOMMERCE_SOURCE, 'sales' );
		$this->save_schedule( $chart_id, 'true' );
		$this->assertTrue( (bool) $this->cached_marker( $chart_id ) );
	}

	/**
	 * A page render that read a chart before its marker changed can store its result after the change. Pages then
	 * read the chart again instead of that result.
	 */
	public function test_page_ignores_cache_stored_before_marker_change() {
		$this->log_in( true );
		$chart_id = $this->create_chart( true );
		update_post_meta( $chart_id, Visualizer_Plugin::CF_JSON_SCHEDULE, 1 );
		$this->assertTrue( (bool) $this->cached_marker( $chart_id ) );

		// The writer stores CSV rows and clears the marker, and the render then stores what it read before.
		update_post_meta( $chart_id, Visualizer_Plugin::CF_IS_WOOCOMMERCE_SOURCE, '' );

		$this->assertFalse( (bool) $this->cached_marker( $chart_id ) );
	}

	/**
	 * Restoring a revision replaces the rows and the marker, so pages stop using the cached ones.
	 */
	public function test_revision_restore_drops_render_cache() {
		$this->log_in( true );
		$chart_id = $this->create_chart();
		update_post_meta( $chart_id, Visualizer_Plugin::CF_JSON_SCHEDULE, 1 );
		$revision_id = wp_save_post_revision( $chart_id );
		$this->assertIsInt( $revision_id );
		$this->cached_marker( $chart_id );

		do_action( 'wp_restore_post_revision', $chart_id, $revision_id );

		$this->assertFalse( get_transient( Visualizer_Plugin::CF_CHART_CACHE . '_' . $chart_id ) );
	}

	/**
	 * A page render that read a report chart's rows before an editor switched it to CSV rows, and its marker after,
	 * stores report rows without the marker. Pages read the chart again instead of serving them.
	 */
	public function test_page_ignores_report_rows_cached_with_new_marker() {
		$this->log_in( true );
		$chart_id = $this->create_chart( true );
		update_post_meta( $chart_id, Visualizer_Plugin::CF_JSON_SCHEDULE, 1 );
		$module  = Visualizer_Plugin::instance()->getModule( Visualizer_Module_AIBuilder::NAME );
		$persist = new ReflectionMethod( $module, '_persist' );
		$persist->setAccessible( true );
		$rows = new Visualizer_Source_Csv( VISUALIZER_ABSPATH . '/samples/pie.csv' );
		$rows->fetch();

		$this->render_while_writing(
			$chart_id,
			function () use ( $persist, $module, $chart_id, $rows ) {
				$persist->invoke( $module, $chart_id, $rows );
			}
		);

		$this->assertSame( get_post_field( 'post_content', $chart_id ), $this->served_rows( $chart_id ) );
	}

	/**
	 * A page render that read a chart's rows before they were replaced stores the old rows. Pages read the chart
	 * again instead of serving them, also when the marker did not change.
	 */
	public function test_page_ignores_rows_cached_before_they_changed() {
		$this->log_in( true );
		$chart_id = $this->create_chart();
		update_post_meta( $chart_id, Visualizer_Plugin::CF_JSON_SCHEDULE, 1 );

		$this->render_while_writing(
			$chart_id,
			function () use ( $chart_id ) {
				wp_update_post(
					array(
						'ID'           => $chart_id,
						'post_content' => serialize( array( array( 'NEW', 2 ) ) ),
					)
				);
			}
		);

		$this->assertSame( serialize( array( array( 'NEW', 2 ) ) ), $this->served_rows( $chart_id ) );

		// Another request replaces the rows after this request loaded the chart: the render reads them afresh.
		global $wpdb;
		get_post( $chart_id );
		$wpdb->update( $wpdb->posts, array( 'post_content' => serialize( array( array( 'LATEST', 3 ) ) ) ), array( 'ID' => $chart_id ) );
		$wpdb->update( $wpdb->postmeta, array( 'meta_value' => 'other-request' ), array( 'post_id' => $chart_id, 'meta_key' => Visualizer_Module::RENDER_VERSION ) );
		delete_transient( Visualizer_Plugin::CF_CHART_CACHE . '_' . $chart_id );
		$this->assertSame( serialize( array( array( 'LATEST', 3 ) ) ), $this->served_rows( $chart_id ) );
	}

	/**
	 * A page render that read a chart's settings before an upsert changed them stores the old settings. Pages read
	 * the chart again instead of serving them.
	 */
	public function test_page_ignores_settings_cached_before_they_changed() {
		$this->log_in( true );
		$chart_id = $this->create_chart();
		update_post_meta( $chart_id, Visualizer_Plugin::CF_JSON_SCHEDULE, 1 );
		update_post_meta( $chart_id, Visualizer_Plugin::CF_SETTINGS, array( 'title' => 'Old title' ) );
		update_post_meta( $chart_id, Visualizer_Plugin::CF_CHART_TYPE, 'pie' );
		update_post_meta( $chart_id, Visualizer_Plugin::CF_CHART_LIBRARY, 'GoogleCharts' );
		$module = Visualizer_Plugin::instance()->getModule( Visualizer_Module_Abilities::NAME );

		$this->render_while_writing(
			$chart_id,
			function () use ( $module, $chart_id ) {
				$this->assertNotWPError(
					$module->executeUpsertChart(
						array(
							'chart_id' => $chart_id,
							'options'  => array( 'title' => 'New title' ),
						)
					)
				);
			},
			Visualizer_Plugin::CF_IS_WOOCOMMERCE_SOURCE
		);

		$this->served_rows( $chart_id );
		$cache = get_transient( Visualizer_Plugin::CF_CHART_CACHE . '_' . $chart_id );
		$this->assertSame( 'New title', $cache['settings']['title'] );
	}

	/**
	 * Render a chart on a page while a writer runs after the render read the rows, just before it reads a meta key.
	 *
	 * @param int      $chart_id The chart ID.
	 * @param callable $writer   The write that lands during the render.
	 * @param string   $at       The meta key the render is about to read when the writer runs.
	 * @return void
	 */
	private function render_while_writing( $chart_id, $writer, $at = Visualizer_Plugin::CF_SETTINGS ) {
		$done   = false;
		$inject = function ( $value, $object_id, $meta_key ) use ( &$done, $chart_id, $writer, $at ) {
			if ( ! $done && (int) $object_id === $chart_id && $at === $meta_key ) {
				$done = true;
				$writer();
			}
			return $value;
		};
		add_filter( 'get_post_metadata', $inject, 1, 3 );
		Visualizer_Plugin::instance()->getModule( Visualizer_Module_Frontend::NAME )->renderChart( array( 'id' => $chart_id ) );
		remove_filter( 'get_post_metadata', $inject, 1 );
		$this->assertTrue( $done );
		$this->assertIsArray( get_transient( Visualizer_Plugin::CF_CHART_CACHE . '_' . $chart_id ), 'The render stores what it read.' );
	}

	/**
	 * The rows that pages show for a chart: render it, then read its render cache.
	 *
	 * @param int $chart_id The chart ID.
	 * @return string The serialized rows.
	 */
	private function served_rows( $chart_id ) {
		Visualizer_Plugin::instance()->getModule( Visualizer_Module_Frontend::NAME )->renderChart( array( 'id' => $chart_id ) );
		$cache = get_transient( Visualizer_Plugin::CF_CHART_CACHE . '_' . $chart_id );
		$this->assertIsArray( $cache );
		return $cache['chart']->post_content;
	}

	/**
	 * The marker that pages read for a chart: render it, then read its render cache.
	 *
	 * @param int $chart_id The chart ID.
	 * @return mixed The cached marker.
	 */
	private function cached_marker( $chart_id ) {
		Visualizer_Plugin::instance()->getModule( Visualizer_Module_Frontend::NAME )->renderChart( array( 'id' => $chart_id ) );
		$cache = get_transient( Visualizer_Plugin::CF_CHART_CACHE . '_' . $chart_id );
		$this->assertIsArray( $cache );
		return $cache['is_woocommerce_report'];
	}

	/**
	 * Refreshing a report chosen in the WooCommerce tab marks a chart saved without the marker.
	 */
	public function test_refresh_of_report_marks_chart() {
		$user_id  = $this->log_in( true );
		$chart_id = $this->create_chart();
		update_post_meta( $chart_id, Visualizer_Plugin::CF_JSON_URL, self::REPORT_URL );
		$module = Visualizer_Plugin::instance()->getModule( Visualizer_Module_Setup::NAME );

		$module->refresh_db_for_chart( null, $chart_id, true );
		$this->assertFalse( $this->is_marked( $chart_id ), 'A chart not saved from the WooCommerce tab stays as it is.' );

		update_post_meta( $chart_id, Visualizer_Plugin::CF_JSON_WOOCOMMERCE_SOURCE, 'sales' );
		$module->refresh_db_for_chart( null, $chart_id, true );

		$this->assertCount( 2, unserialize( get_post_field( 'post_content', $chart_id ) ), 'The report rows must be stored.' );
		$this->assertTrue( $this->is_marked( $chart_id ) );
		$this->assertSame( $user_id, (int) get_post_meta( $chart_id, Visualizer_Plugin::CF_WOOCOMMERCE_REPORT_USER, true ) );

		// After the abilities API switches the chart to a feed, the leftover WooCommerce tab value does not mark it again.
		add_filter( 'visualizer_is_pro', '__return_true' );
		$feed = Visualizer_Plugin::instance()->getModule( Visualizer_Module_Abilities::NAME )->executeSetDataSource(
			array(
				'chart_id' => $chart_id,
				'source'   => 'json',
				'url'      => self::FEED_URL,
				'mapping'  => array(
					array(
						'name' => 'total',
						'type' => 'number',
					),
				),
			)
		);
		remove_filter( 'visualizer_is_pro', '__return_true' );
		$this->assertNotWPError( $feed );
		$this->assertFalse( $this->is_marked( $chart_id ) );
		$module->refresh_db_for_chart( null, $chart_id, true );
		$this->assertFalse( $this->is_marked( $chart_id ), 'Feed rows must not be marked as a report.' );
	}
}

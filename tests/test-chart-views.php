<?php
/**
 * What viewing a chart, and an admin request, may change.
 *
 * @package     Visualizer
 * @subpackage  Tests
 */

/**
 * Test class for chart views and pending upgrades.
 */
class Test_Visualizer_Chart_Views extends WP_UnitTestCase {

	/**
	 * The rows the chart was saved with.
	 */
	const SAVED_ROWS = 'a:1:{i:0;a:1:{i:0;d:10;}}';

	/**
	 * A published chart with live JSON data.
	 *
	 * @var int
	 */
	private $chart_id;

	/**
	 * The administrator.
	 *
	 * @var int
	 */
	private $admin_id;

	/**
	 * Set up a live JSON chart whose source now returns other rows.
	 */
	public function set_up() {
		parent::set_up();
		$this->admin_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$this->chart_id = self::factory()->post->create(
			array(
				'post_type'    => Visualizer_Plugin::CPT_VISUALIZER,
				'post_status'  => 'publish',
				'post_author'  => $this->admin_id,
				'post_content' => self::SAVED_ROWS,
			)
		);
		update_post_meta( $this->chart_id, Visualizer_Plugin::CF_CHART_TYPE, 'line' );
		update_post_meta( $this->chart_id, Visualizer_Plugin::CF_CHART_LIBRARY, 'GoogleCharts' );
		update_post_meta( $this->chart_id, Visualizer_Plugin::CF_SETTINGS, array() );
		update_post_meta( $this->chart_id, Visualizer_Plugin::CF_SOURCE, 'Visualizer_Source_Json' );
		update_post_meta( $this->chart_id, Visualizer_Plugin::CF_JSON_URL, 'https://example.com/sales.json' );
		update_post_meta( $this->chart_id, Visualizer_Plugin::CF_JSON_ROOT, 'root' );
		update_post_meta(
			$this->chart_id,
			Visualizer_Plugin::CF_SERIES,
			array(
				array(
					'label' => 'total_sales',
					'type'  => 'number',
				),
			)
		);
		add_filter( 'pre_http_request', array( $this, 'fresh_rows' ) );
	}

	/**
	 * Remove the request stub and the request globals.
	 */
	public function tear_down() {
		remove_filter( 'pre_http_request', array( $this, 'fresh_rows' ) );
		$_GET = array();
		parent::tear_down();
	}

	/**
	 * The chart's source answers with other rows.
	 *
	 * @return array<string, mixed>
	 */
	public function fresh_rows() {
		return array(
			'headers'  => array(),
			'body'     => '[{"total_sales":"20"}]',
			'response' => array(
				'code'    => 200,
				'message' => '',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	}

	/**
	 * A visitor's view shows the chart's fresh data and leaves the stored chart as it was; a forced refresh stores it.
	 */
	public function test_front_end_view_shows_fresh_data_and_keeps_the_stored_chart() {
		wp_set_current_user( 0 );

		$output = do_shortcode( '[visualizer id="' . $this->chart_id . '"]' );
		$viewed = apply_filters( 'visualizer_schedule_refresh_chart', get_post( $this->chart_id ), $this->chart_id, false );

		$this->assertStringContainsString( 'visualizer-' . $this->chart_id, $output );
		$this->assertSame( self::SAVED_ROWS, get_post_field( 'post_content', $this->chart_id, 'raw' ) );
		$this->assertSame( array( array( 20.0 ) ), maybe_unserialize( $viewed->post_content ) );

		apply_filters( 'visualizer_schedule_refresh_chart', get_post( $this->chart_id ), $this->chart_id, true );
		$this->assertSame( array( array( 20.0 ) ), maybe_unserialize( get_post_field( 'post_content', $this->chart_id, 'raw' ) ) );
	}

	/**
	 * A view of a database chart shows the query's current columns with its rows, and only that view; the stored columns stay.
	 */
	public function test_database_view_shows_current_columns_and_keeps_the_stored_ones() {
		$stored = array(
			array(
				'label' => 'old_col',
				'type'  => 'number',
			),
		);
		update_post_meta( $this->chart_id, Visualizer_Plugin::CF_SOURCE, 'Visualizer_Source_Query' );
		update_post_meta( $this->chart_id, Visualizer_Plugin::CF_DB_QUERY, 'SELECT 2 AS new_col' );
		update_post_meta( $this->chart_id, Visualizer_Plugin::CF_SERIES, $stored );
		wp_set_current_user( 0 );

		apply_filters( 'visualizer_schedule_refresh_chart', get_post( $this->chart_id ), $this->chart_id, false );
		$shown = apply_filters( Visualizer_Plugin::FILTER_GET_CHART_SERIES, get_post_meta( $this->chart_id, Visualizer_Plugin::CF_SERIES, true ), $this->chart_id, 'line' );

		// A later reader of the stored rows, such as the Elementor preview, gets the stored columns.
		$later = apply_filters( Visualizer_Plugin::FILTER_GET_CHART_SERIES, get_post_meta( $this->chart_id, Visualizer_Plugin::CF_SERIES, true ), $this->chart_id, 'line' );

		$this->assertSame( array( 'new_col' ), wp_list_pluck( $shown, 'label' ) );
		$this->assertSame( array( 'old_col' ), wp_list_pluck( $later, 'label' ) );
		$this->assertSame( $stored, get_post_meta( $this->chart_id, Visualizer_Plugin::CF_SERIES, true ) );
	}

	/**
	 * Opening the library leaves a live chart as stored.
	 *
	 * The library keeps its chart query for the rest of the process, so it renders in its own process.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_library_view_keeps_the_stored_chart() {
		wp_set_current_user( $this->admin_id );

		ob_start();
		Visualizer_Plugin::instance()->getModule( Visualizer_Module_Admin::NAME )->renderLibraryPage();
		$library = ob_get_clean();

		$this->assertStringContainsString( 'visualizer-' . $this->chart_id, $library );
		$this->assertSame( self::SAVED_ROWS, get_post_field( 'post_content', $this->chart_id, 'raw' ) );
	}

	/**
	 * Pending upgrades wait for a request from a user who manages the site.
	 */
	public function test_upgrade_waits_for_a_user_who_manages_the_site() {
		update_post_meta( $this->chart_id, Visualizer_Plugin::CF_CHART_TYPE, 'table' );
		update_option( 'visualizer-upgraded', '3.4.0' );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		Visualizer_Module_Upgrade::upgrade();
		$this->assertSame( '3.4.0', get_option( 'visualizer-upgraded' ) );
		$this->assertSame( 'table', get_post_meta( $this->chart_id, Visualizer_Plugin::CF_CHART_TYPE, true ) );

		wp_set_current_user( $this->admin_id );
		Visualizer_Module_Upgrade::upgrade();
		wp_cache_delete( $this->chart_id, 'post_meta' );
		$this->assertSame( Visualizer_Plugin::VERSION, get_option( 'visualizer-upgraded' ) );
		$this->assertSame( 'tabular', get_post_meta( $this->chart_id, Visualizer_Plugin::CF_CHART_TYPE, true ) );
	}
}

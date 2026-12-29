<?php
/**
 * Chart library value tests.
 *
 * @package Visualizer
 */

/**
 * Tests how the chart library is saved and how charts with an unexpected library load.
 */
class Test_Visualizer_Chart_Library_Value extends WP_Ajax_UnitTestCase {

	/**
	 * The request method before the test.
	 *
	 * @var string|null
	 */
	private $request_method;

	/**
	 * Remember the request method.
	 */
	public function set_up() {
		parent::set_up();
		$this->request_method = isset( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : null;
	}

	/**
	 * Restore the request.
	 */
	public function tear_down() {
		if ( null === $this->request_method ) {
			unset( $_SERVER['REQUEST_METHOD'] );
		} else {
			$_SERVER['REQUEST_METHOD'] = $this->request_method;
		}
		parent::tear_down();
	}

	/**
	 * Create a chart that the current user owns.
	 *
	 * @param string $type    The chart type.
	 * @param string $library The chart library.
	 * @return int
	 */
	private function create_chart( $type = 'pie', $library = 'GoogleCharts' ) {
		$chart_id = self::factory()->post->create(
			array(
				'post_type'    => Visualizer_Plugin::CPT_VISUALIZER,
				'post_author'  => get_current_user_id(),
				'post_status'  => 'publish',
				'post_content' => serialize(
					array(
						array( 'Fruit', 'Apples' ),
						array( 'Count', 3 ),
					)
				),
			)
		);
		update_post_meta( $chart_id, Visualizer_Plugin::CF_CHART_TYPE, $type );
		update_post_meta( $chart_id, Visualizer_Plugin::CF_CHART_LIBRARY, $library );
		update_post_meta( $chart_id, Visualizer_Plugin::CF_SERIES, array( array( 'label' => 'Fruit', 'type' => 'string' ), array( 'label' => 'Apples', 'type' => 'number' ) ) );
		update_post_meta( $chart_id, Visualizer_Plugin::CF_SETTINGS, array() );
		return $chart_id;
	}

	/**
	 * Post the chart type page.
	 *
	 * @param int    $chart_id The chart.
	 * @param string $type     The chart type.
	 * @param string $library  The chart library.
	 */
	private function post_type_page( $chart_id, $type, $library ) {
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_GET                      = array(
			'chart' => $chart_id,
			'tab'   => 'type',
		);
		$_POST                     = array(
			'nonce'         => wp_create_nonce( 'visualizer-upload-data' ),
			'type'          => $type,
			'chart-library' => $library,
		);

		ob_start();
		try {
			$this->_handleAjax( Visualizer_Plugin::ACTION_EDIT_CHART );
		} catch ( WPAjaxDieContinueException $e ) {
			// The handler ends the request.
		} catch ( WPAjaxDieStopException $ee ) {
			// The handler ends the request.
		}
		ob_end_clean();
	}

	/**
	 * Open the settings page of the chart editor.
	 *
	 * @param int $chart_id The chart.
	 * @return string The page output.
	 */
	private function open_settings_page( $chart_id ) {
		$_SERVER['REQUEST_METHOD'] = 'GET';
		$_GET                      = array(
			'chart' => $chart_id,
			'tab'   => 'settings',
		);
		$_POST                     = array();

		$this->_last_response = '';
		try {
			$this->_handleAjax( Visualizer_Plugin::ACTION_EDIT_CHART );
		} catch ( WPAjaxDieContinueException $e ) {
			// The handler ends the request.
		} catch ( WPAjaxDieStopException $ee ) {
			// The handler ends the request.
		}
		return $this->_last_response;
	}

	/**
	 * The chart type page saves a library that the chart type offers, and keeps the saved one for a library it does not offer.
	 */
	public function test_type_page_saves_only_library_offered_for_type() {
		$this->_setRole( 'contributor' );
		$chart_id = $this->create_chart( 'line', 'GoogleCharts' );

		$this->post_type_page( $chart_id, 'pie', 'ChartJS' );
		$this->assertSame( 'pie', get_post_meta( $chart_id, Visualizer_Plugin::CF_CHART_TYPE, true ) );
		$this->assertSame( 'ChartJS', get_post_meta( $chart_id, Visualizer_Plugin::CF_CHART_LIBRARY, true ) );

		// Type and library pairs that the chart type page does not offer.
		$not_offered = array(
			'table library for a line chart' => array( 'line', 'DataTable' ),
			'unknown library'                => array( 'line', 'NoSuchLibrary' ),
			'library label with a space'     => array( 'line', 'Google Charts' ),
		);
		foreach ( $not_offered as $label => $pair ) {
			$this->post_type_page( $chart_id, $pair[0], $pair[1] );

			$this->assertSame( 'pie', get_post_meta( $chart_id, Visualizer_Plugin::CF_CHART_TYPE, true ), $label );
			$this->assertSame( 'ChartJS', get_post_meta( $chart_id, Visualizer_Plugin::CF_CHART_LIBRARY, true ), $label );
		}
	}

	/**
	 * A chart whose sidebar class a filter claims to load, but which does not exist, loads without an error.
	 */
	public function test_chart_type_loads_when_filter_claims_missing_class() {
		$this->_setRole( 'administrator' );
		$chart_id = $this->create_chart( 'combo', 'DataTable' );
		add_filter( 'visualizer_load_chart', '__return_true' );

		$module = new Visualizer_Module_Chart( Visualizer_Plugin::instance() );
		$method = new ReflectionMethod( 'Visualizer_Module', 'load_chart_type' );
		$method->setAccessible( true );
		$library = $method->invoke( $module, $chart_id );

		remove_filter( 'visualizer_load_chart', '__return_true' );
		$this->assertNull( $library );

		// With Pro active, a Pro sidebar filter that finds no class for the chart gives no library either.
		add_filter( 'visualizer_is_pro', '__return_true' );
		add_filter( 'visualizer_pro_chart_type_sidebar', '__return_empty_string', 99 );
		$library = $method->invoke( $module, $chart_id );
		remove_filter( 'visualizer_pro_chart_type_sidebar', '__return_empty_string', 99 );
		remove_filter( 'visualizer_is_pro', '__return_true' );
		$this->assertNull( $library );
	}

	/**
	 * A chart with a library that has no sidebar class gives an empty sidebar; a known library still gets its sidebar.
	 */
	public function test_sidebar_is_empty_only_for_library_without_sidebar() {
		$this->_setRole( 'administrator' );

		$chart_id = $this->create_chart( 'line', 'NoSuchLibrary' );
		$this->assertSame( '', apply_filters( 'visualizer_get_sidebar', '', $chart_id ) );

		// The settings page of that chart renders, also when the Pro sidebar filter gives nothing.
		add_filter( 'visualizer_pro_chart_type_sidebar', '__return_null', 99 );
		$output = $this->open_settings_page( $chart_id );
		remove_filter( 'visualizer_pro_chart_type_sidebar', '__return_null', 99 );
		$this->assertStringContainsString( 'settings-form', $output );

		$chart_id = $this->create_chart( 'line', 'GoogleCharts' );
		$this->assertNotSame( '', apply_filters( 'visualizer_get_sidebar', '', $chart_id ) );
	}
}

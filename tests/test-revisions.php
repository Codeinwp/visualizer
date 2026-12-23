<?php

/**
 * Test class for the revisions.
 *
 * @package     Visualizer
 * @subpackage  Tests
 * @copyright   Copyright (c) 2017, Marius Cristea
 * @license     http://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       2.0.0
 */
class Test_Revisions extends WP_Ajax_UnitTestCase {

	/**
	 * The chart id of the chart created
	 *
	 * @since 2.0.0
	 *
	 * @access private
	 * @var int
	 */
	private $chart;


	/**
	 * Create a chart
	 *
	 * @since 2.0.0
	 *
	 * @access private
	 */
	private function create_chart() {
		$this->_setRole( 'administrator' );
		$_GET = array(
			'library' => 'yes',
			'tab'     => 'visualizer',
		);
		// swallow the output
		ob_start();
		try {
			$this->_handleAjax( 'visualizer-create-chart' );
		} catch ( WPAjaxDieContinueException $e ) {
			// We expected this, do nothing.
		} catch ( WPAjaxDieStopException $ee ) {
			// We expected this, do nothing.
		}
		ob_end_clean();
		$query       = new WP_Query(
			array(
				'post_type'   => Visualizer_Plugin::CPT_VISUALIZER,
				'post_status' => 'auto-draft',
				'numberposts' => 1,
				'fields'      => 'ids',
			)
		);
		$this->chart = $query->posts[0];
	}

	/**
	 * Testing revisions by cancelling edit.
	 *
	 * @access public
	 * @dataProvider fileProvider
	 */
	public function test_chart_edit_cancel( $file_orig, $file_new ) {
		wp_set_current_user( 1 );
		$this->_setRole( 'administrator' );
		$this->create_chart();

		// this is very important so that revisions are saved.
		wp_update_post( array('ID' => $this->chart, 'post_status' => 'publish') );

		$dest = dirname( __FILE__ ) . DIRECTORY_SEPARATOR . basename( $file_new );
		copy( $file_new, $dest );
		$_FILES = array(
			'local_data' => array(
				'tmp_name' => $dest,
				'error'    => 0,
			),
		);
		$_GET   = array(
			'nonce' => wp_create_nonce( 'visualizer-upload-data' ),
			'chart' => $this->chart,
			'tab'   => 'type',
		);
		// swallow the output
		ob_start();
		try {
			$this->_handleAjax( 'visualizer-upload-data' );
		} catch ( WPAjaxDieContinueException  $e ) {
			// We expected this, do nothing.
		} catch ( WPAjaxDieStopException $ee ) {
			// We expected this, do nothing.
		}
		ob_end_clean();
		unlink( $dest );

		$revisions  = wp_get_post_revisions( $this->chart );
		$this->assertGreaterThan( 1, count( $revisions ) );
		$_GET       = array(
			'chart' => $this->chart,
		);
		$_POST      = array(
			'cancel'    => 1,
		);
		// swallow the output
		ob_start();
		try {
			$this->_handleAjax( 'visualizer-edit-chart' );
		} catch ( WPAjaxDieContinueException  $e ) {
			// We expected this, do nothing.
		} catch ( WPAjaxDieStopException $ee ) {
			// We expected this, do nothing.
		}
		ob_end_clean();

		$revisions  = wp_get_post_revisions( $this->chart );
		$this->assertEquals( 0, count( $revisions ) );

		list( $content, $series ) = $this->parseFile( $file_orig );

		$series_new  = get_post_meta( $this->chart, 'visualizer-series', true );
		$chart       = get_post( $this->chart );
		$src         = get_post_meta( $this->chart, 'visualizer-source', true );
		$content_new = $chart->post_content;
		$this->assertEquals( 'Visualizer_Source_Csv', $src );
		$this->assertEquals( $content_new, serialize( $content ) );
		$this->assertEquals( $series_new, $series );
	}

	/**
	 * Testing revisions by not cancelling edit but by implicitly editing it again.
	 *
	 * @access public
	 * @dataProvider fileProvider
	 */
	public function test_chart_edit_again( $file_orig, $file_new ) {
		wp_set_current_user( 1 );
		$this->_setRole( 'administrator' );
		$this->create_chart();

		// this is very important so that revisions are saved.
		wp_update_post( array('ID' => $this->chart, 'post_status' => 'publish') );

		// The upload comes from the editor, which takes its snapshot when it opens.
		$this->edit_chart( array() );

		$dest = dirname( __FILE__ ) . DIRECTORY_SEPARATOR . basename( $file_new );
		copy( $file_new, $dest );
		$_FILES = array(
			'local_data' => array(
				'tmp_name' => $dest,
				'error'    => 0,
			),
		);
		$_GET   = array(
			'nonce' => wp_create_nonce( 'visualizer-upload-data' ),
			'chart' => $this->chart,
			'tab'   => 'type',
		);
		// swallow the output
		ob_start();
		try {
			$this->_handleAjax( 'visualizer-upload-data' );
		} catch ( WPAjaxDieContinueException  $e ) {
			// We expected this, do nothing.
		} catch ( WPAjaxDieStopException $ee ) {
			// We expected this, do nothing.
		}
		ob_end_clean();
		unlink( $dest );

		$revisions  = wp_get_post_revisions( $this->chart );
		$this->assertGreaterThan( 1, count( $revisions ) );

		// swallow the output
		ob_start();
		try {
			$this->_handleAjax( 'visualizer-edit-chart' );
		} catch ( WPAjaxDieContinueException  $e ) {
			// We expected this, do nothing.
		} catch ( WPAjaxDieStopException $ee ) {
			// We expected this, do nothing.
		}
		ob_end_clean();

		// The abandoned edit is discarded and the reopened editor takes one snapshot of the restored chart.
		$revisions  = wp_get_post_revisions( $this->chart );
		$this->assertEquals( 1, count( $revisions ) );

		list( $content, $series ) = $this->parseFile( $file_orig );

		$series_new  = get_post_meta( $this->chart, 'visualizer-series', true );
		$chart       = get_post( $this->chart );
		$src         = get_post_meta( $this->chart, 'visualizer-source', true );
		$content_new = $chart->post_content;
		$this->assertEquals( 'Visualizer_Source_Csv', $src );
		$this->assertEquals( $content_new, serialize( $content ) );
		$this->assertEquals( $series_new, $series );
		$this->assertEquals( $content_new, reset( $revisions )->post_content );
	}

	/**
	 * Testing revisions by saving edit.
	 *
	 * @access public
	 * @dataProvider fileProvider
	 */
	public function test_chart_edit_save( $file_orig, $file_new ) {
		wp_set_current_user( 1 );
		$this->_setRole( 'administrator' );
		$this->create_chart();

		// this is very important so that revisions are saved.
		wp_update_post( array('ID' => $this->chart, 'post_status' => 'publish') );

		$dest = dirname( __FILE__ ) . DIRECTORY_SEPARATOR . basename( $file_new );
		copy( $file_new, $dest );
		$_FILES = array(
			'local_data' => array(
				'tmp_name' => $dest,
				'error'    => 0,
			),
		);
		$_GET   = array(
			'nonce' => wp_create_nonce( 'visualizer-upload-data' ),
			'chart' => $this->chart,
			'tab'   => 'type',
		);
		// swallow the output
		ob_start();
		try {
			$this->_handleAjax( 'visualizer-upload-data' );
		} catch ( WPAjaxDieContinueException  $e ) {
			// We expected this, do nothing.
		} catch ( WPAjaxDieStopException $ee ) {
			// We expected this, do nothing.
		}
		ob_end_clean();
		unlink( $dest );

		$revisions  = wp_get_post_revisions( $this->chart );
		$this->assertGreaterThan( 1, count( $revisions ) );
		$_GET       = array(
			'chart' => $this->chart,
		);
		$_POST      = array(
			'save'  => 1,
		);
		// swallow the output
		ob_start();
		try {
			$this->_handleAjax( 'visualizer-edit-chart' );
		} catch ( WPAjaxDieContinueException  $e ) {
			// We expected this, do nothing.
		} catch ( WPAjaxDieStopException $ee ) {
			// We expected this, do nothing.
		}
		ob_end_clean();

		$revisions  = wp_get_post_revisions( $this->chart );
		$this->assertEquals( 0, count( $revisions ) );

		list( $content, $series ) = $this->parseFile( $file_new );

		$series_new  = get_post_meta( $this->chart, 'visualizer-series', true );
		$chart       = get_post( $this->chart );
		$src         = get_post_meta( $this->chart, 'visualizer-source', true );
		$content_new = $chart->post_content;
		$this->assertEquals( 'Visualizer_Source_Csv', $src );
		$this->assertEquals( $content_new, serialize( $content ) );
		$this->assertEquals( $series_new, $series );
	}

	/**
	 * Saving the editor without new rows ends the edit, so a later write of the chart is kept.
	 *
	 * @access public
	 */
	public function test_chart_save_without_new_rows_ends_the_edit() {
		wp_set_current_user( 1 );
		$this->_setRole( 'administrator' );
		$this->create_chart();
		wp_update_post( array( 'ID' => $this->chart, 'post_status' => 'publish', 'post_content' => serialize( array( array( 'saved', 1 ) ) ) ) );

		// Open the editor, then save it with only a settings change.
		$this->edit_chart( array() );
		$this->assertCount( 1, wp_get_post_revisions( $this->chart ) );
		$this->edit_chart(
			array(
				'save'  => 1,
				'title' => 'Saved title',
			)
		);
		$this->assertCount( 0, wp_get_post_revisions( $this->chart ) );

		// Later writes outside the editor are not taken for an open edit.
		$later = serialize( array( array( 'later', 2 ) ) );
		wp_update_post( array( 'ID' => $this->chart, 'post_content' => $later ) );
		$this->assertNull( Visualizer_Module::show_saved_chart( $this->chart ) );
		apply_filters( Visualizer_Plugin::FILTER_UNDO_REVISIONS, $this->chart, true );
		$this->assertSame( $later, get_post_field( 'post_content', $this->chart, 'raw' ) );
	}

	/**
	 * Revisions that other writers leave behind are not taken for an edit open in the classic editor.
	 *
	 * @access public
	 */
	public function test_revisions_left_by_other_writers_are_not_an_open_edit() {
		wp_set_current_user( 1 );
		$this->_setRole( 'administrator' );
		$this->create_chart();
		wp_update_post( array( 'ID' => $this->chart, 'post_status' => 'publish' ) );
		foreach ( array_keys( wp_get_post_revisions( $this->chart ) ) as $revision_id ) {
			wp_delete_post_revision( $revision_id );
		}

		// A scheduled import writes its rows and keeps the one revision this leaves.
		wp_update_post( array( 'ID' => $this->chart, 'post_content' => serialize( array( array( 'import', 1 ) ) ) ) );
		apply_filters( Visualizer_Plugin::FILTER_UNDO_REVISIONS, $this->chart, false );
		$this->assertCount( 1, wp_get_post_revisions( $this->chart ) );

		// Another write outside the editor adds a second revision.
		$later = serialize( array( array( 'later', 2 ) ) );
		wp_update_post( array( 'ID' => $this->chart, 'post_content' => $later ) );
		apply_filters( Visualizer_Plugin::FILTER_UNDO_REVISIONS, $this->chart, true );
		$this->assertSame( $later, get_post_field( 'post_content', $this->chart, 'raw' ) );
		$this->assertNull( Visualizer_Module::show_saved_chart( $this->chart ) );

		// Opening the editor drops those revisions and takes its own snapshot, which marks the edit as open.
		$this->edit_chart( array() );
		$this->assertCount( 1, wp_get_post_revisions( $this->chart ) );
		wp_update_post( array( 'ID' => $this->chart, 'post_content' => serialize( array( array( 'unsaved', 3 ) ) ) ) );
		$snapshot = Visualizer_Module::show_saved_chart( $this->chart );
		$this->assertNotNull( $snapshot );
		$this->assertSame( $later, $snapshot->post_content );
		apply_filters( Visualizer_Plugin::FILTER_UNDO_REVISIONS, $this->chart, true );
		$this->assertSame( $later, get_post_field( 'post_content', $this->chart, 'raw' ) );
		$this->assertCount( 0, wp_get_post_revisions( $this->chart ) );
	}

	/**
	 * Runs the chart editor request.
	 *
	 * @param array $post The posted fields.
	 */
	private function edit_chart( $post ) {
		$_GET  = array(
			'chart' => $this->chart,
			'tab'   => 'settings',
		);
		$_POST = $post;
		ob_start();
		try {
			$this->_handleAjax( 'visualizer-edit-chart' );
		} catch ( WPAjaxDieContinueException $e ) {
			// We expected this, do nothing.
		} catch ( WPAjaxDieStopException $ee ) {
			// We expected this, do nothing.
		}
		ob_end_clean();
	}

	/**
	 * Provide the fileURL for uploading the file
	 *
	 * @access public
	 */
	public function fileProvider() {
		$this->assertFileExists( VISUALIZER_ABSPATH . DIRECTORY_SEPARATOR . 'samples', 'Folder "samples" does not exist' );

		return array(
			array( VISUALIZER_ABSPATH . DIRECTORY_SEPARATOR . 'samples' . DIRECTORY_SEPARATOR . 'line.csv', VISUALIZER_ABSPATH . DIRECTORY_SEPARATOR . 'samples' . DIRECTORY_SEPARATOR . 'bar.csv' ),
		);
	}

	/**
	 * Provide the parsed (and manipulated, if required) data for the specific data file
	 *
	 * @access private
	 */
	private function parseFile( $file, $multiplyValuesBy = 1 ) {
		$file = $file;
		ini_set( 'auto_detect_line_endings', true );
		$handle = fopen( $file, 'rb' );
		// read column titles
		$labels = fgetcsv( $handle, 0, VISUALIZER_CSV_DELIMITER, VISUALIZER_CSV_ENCLOSURE );
		// read series types
		$types = fgetcsv( $handle, 0, VISUALIZER_CSV_DELIMITER, VISUALIZER_CSV_ENCLOSURE );
		$_series = array();
		for ( $i = 0, $len = count( $labels ); $i < $len; $i ++ ) {
			$default_type = $i === 0 ? 'string' : 'number';
			$_series[]    = array(
				'label' => $labels[ $i ],
				'type'  => isset( $types[ $i ] ) ? $types[ $i ] : $default_type,
			);
		}
		$_content = array();
		// phpcs:ignore WordPress.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition
		while ( ( $data = fgetcsv( $handle, 0, VISUALIZER_CSV_DELIMITER, VISUALIZER_CSV_ENCLOSURE ) ) !== false ) {
			foreach ( $_series as $i => $series ) {
				// if no value exists for the seires, then add null
				if ( ! isset( $data[ $i ] ) ) {
					$data[ $i ] = null;
				}
				if ( is_null( $data[ $i ] ) ) {
					continue;
				}
				switch ( $series['type'] ) {
					case 'number':
						$data[ $i ] = ( is_numeric( $data[ $i ] ) ) ? floatval( $data[ $i ] * $multiplyValuesBy ) : ( is_numeric( str_replace( ',', '', $data[ $i ] ) ) ? floatval( ( str_replace( ',', '', $data[ $i ] ) ) * $multiplyValuesBy ) : null );
						break;
					case 'boolean':
						$data[ $i ] = ! empty( $data[ $i ] ) ? filter_var( $data[ $i ], FILTER_VALIDATE_BOOLEAN ) : null;
						break;
					case 'timeofday':
						$date = new DateTime( '1984-03-16T' . $data[ $i ] );
						if ( $date ) {
							$data[ $i ] = array(
								intval( $date->format( 'H' ) ),
								intval( $date->format( 'i' ) ),
								intval( $date->format( 's' ) ),
								0,
							);
						}
						break;
				}
			}
			$_content[] = $data;
		}
		fclose( $handle );

		return array( $_content, $_series );
	}

}

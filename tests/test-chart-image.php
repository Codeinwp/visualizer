<?php
/**
 * Chart image tests.
 *
 * @package Visualizer
 */
class Test_Visualizer_Chart_Image extends WP_Ajax_UnitTestCase {

	/**
	 * A 1x1 PNG as the editor sends it.
	 */
	const PNG = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

	/**
	 * Create a chart that the current user owns.
	 *
	 * @return int
	 */
	private function create_own_chart() {
		$this->_setRole( 'contributor' );

		return self::factory()->post->create(
			array(
				'post_type'   => Visualizer_Plugin::CPT_VISUALIZER,
				'post_author' => get_current_user_id(),
				'post_status' => 'draft',
			)
		);
	}

	/**
	 * An attachment that the plugin did not make for the chart is not deleted when the chart image changes.
	 * With image saving off, the chart does not point to that attachment after the save.
	 */
	public function test_image_save_keeps_an_attachment_of_another_owner() {
		$attachment_id = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
		$chart_id      = $this->create_own_chart();
		update_post_meta( $chart_id, Visualizer_Plugin::CF_CHART_IMAGE, $attachment_id );

		$module = new Visualizer_Module_Chart( Visualizer_Plugin::instance() );
		$module->save_chart_image( self::PNG, $chart_id, false );

		$this->assertInstanceOf( 'WP_Post', get_post( $attachment_id ) );
		$this->assertSame( '', get_post_meta( $chart_id, Visualizer_Plugin::CF_CHART_IMAGE, true ) );
	}

	/**
	 * A new image of a chart replaces the old image of that chart.
	 */
	public function test_image_save_deletes_the_old_image_of_the_chart() {
		$chart_id = $this->create_own_chart();
		$module   = new Visualizer_Module_Chart( Visualizer_Plugin::instance() );
		$old_id   = $module->save_chart_image( self::PNG, $chart_id );
		update_post_meta( $chart_id, Visualizer_Plugin::CF_CHART_IMAGE, $old_id );

		$new_id = $module->save_chart_image( self::PNG, $chart_id );

		$this->assertNull( get_post( $old_id ) );
		$this->assertInstanceOf( 'WP_Post', get_post( $new_id ) );
	}

	/**
	 * A new image of a chart also replaces the old image after a user edited it, which gives its file a suffix.
	 */
	public function test_image_save_deletes_the_edited_old_image_of_the_chart() {
		$chart_id = $this->create_own_chart();
		$module   = new Visualizer_Module_Chart( Visualizer_Plugin::instance() );
		$old_id   = $module->save_chart_image( self::PNG, $chart_id );
		update_post_meta( $chart_id, Visualizer_Plugin::CF_CHART_IMAGE, $old_id );
		update_attached_file( $old_id, str_replace( '.png', '-e1700000000000.png', (string) get_attached_file( $old_id ) ) );

		$module->save_chart_image( self::PNG, $chart_id );

		$this->assertNull( get_post( $old_id ) );
	}

	/**
	 * A chart that points to the image of another chart does not delete that image.
	 */
	public function test_image_save_keeps_the_image_of_another_chart() {
		$module    = new Visualizer_Module_Chart( Visualizer_Plugin::instance() );
		$source_id = $this->create_own_chart();
		$image_id  = $module->save_chart_image( self::PNG, $source_id );
		$copy_id   = $this->create_own_chart();
		update_post_meta( $copy_id, Visualizer_Plugin::CF_CHART_IMAGE, $image_id );

		$module->save_chart_image( self::PNG, $copy_id );

		$this->assertInstanceOf( 'WP_Post', get_post( $image_id ) );
		$this->assertFileExists( get_attached_file( $image_id ) );
	}

	/**
	 * A request without the editor nonce does not save a chart image.
	 */
	public function test_image_save_needs_the_editor_nonce() {
		$chart_id = $this->create_own_chart();
		$_GET     = array( 'chart' => $chart_id );
		$_POST    = array(
			'chart-img'        => self::PNG,
			'save_chart_image' => 'yes',
		);

		$this->handle( Visualizer_Plugin::ACTION_EDIT_CHART );

		$this->assertSame( '', get_post_meta( $chart_id, Visualizer_Plugin::CF_CHART_IMAGE, true ) );
	}

	/**
	 * A copy of a chart does not point to the image of the source chart.
	 */
	public function test_copy_does_not_take_the_chart_image() {
		$chart_id = $this->create_chart_with_image();
		$_GET     = array(
			'nonce' => wp_create_nonce( Visualizer_Plugin::ACTION_CLONE_CHART ),
			'chart' => $chart_id,
		);

		$this->handle( Visualizer_Plugin::ACTION_CLONE_CHART );

		$this->assertCopyHasNoImage( $chart_id );
	}

	/**
	 * A translated copy of a chart does not point to the image of the source chart.
	 */
	public function test_translation_copy_does_not_take_the_chart_image() {
		$chart_id = $this->create_chart_with_image();
		$_GET     = array(
			'lang'            => 'de',
			'parent_chart_id' => $chart_id,
			'nonce'           => wp_create_nonce(),
		);

		$this->handle( Visualizer_Plugin::ACTION_CREATE_CHART );

		$this->assertCopyHasNoImage( $chart_id );
	}

	/**
	 * A chart copied by an older version points to the image of its source chart. Its shortcode and its image
	 * export show no image of another chart, also when the chart data is cached and after the image is deleted.
	 */
	public function test_chart_does_not_show_the_image_of_another_chart() {
		$module    = new Visualizer_Module_Chart( Visualizer_Plugin::instance() );
		$source_id = $this->create_published_chart();
		$image_id  = $module->save_chart_image( self::PNG, $source_id );
		update_post_meta( $source_id, Visualizer_Plugin::CF_CHART_IMAGE, $image_id );
		$copy_id = $this->create_published_chart();
		update_post_meta( $copy_id, Visualizer_Plugin::CF_CHART_IMAGE, $image_id );

		$this->assertStringContainsString( '<img', $this->render_as_image( $source_id ) );
		$this->assertStringNotContainsString( '<img', $this->render_as_image( $copy_id ) );
		$this->assertStringContainsString( 'visualizer-action-print', $this->render_as_image( $copy_id ), 'The cached chart data gives the live chart too.' );
		$this->assertSame( array( 'csv' => '' ), $module->_getImage( get_post( $copy_id ) ) );
		$this->assertStringContainsString( '<img', $module->_getImage( get_post( $source_id ) )['csv'] );

		// The source chart saves a new image. That deletes the image the copy points to.
		$new_image_id = $module->save_chart_image( self::PNG, $source_id );
		update_post_meta( $source_id, Visualizer_Plugin::CF_CHART_IMAGE, $new_image_id );

		$this->assertNull( get_post( $image_id ) );
		$this->assertStringContainsString( 'visualizer-action-print', $this->render_as_image( $copy_id ) );
		$this->assertStringContainsString( '<img', $this->render_as_image( $source_id ) );

		// WordPress adds a suffix to the file name for an edited image, a name in use and a scaled image. The chart keeps that image.
		$saved_file = (string) get_attached_file( $new_image_id );
		foreach ( array( '-e1700000000000', '-1', '-1-scaled' ) as $suffix ) {
			update_attached_file( $new_image_id, str_replace( '.png', $suffix . '.png', $saved_file ) );
			$this->assertStringContainsString( '<img', $this->render_as_image( $source_id ), $suffix );
		}

		// Another suffix is not a name that WordPress gives to the saved image.
		update_attached_file( $new_image_id, str_replace( '.png', '-backup.png', $saved_file ) );
		$this->assertStringNotContainsString( '<img', $this->render_as_image( $source_id ) );
	}

	/**
	 * Create a published line chart with data. Its live render has the print action, its saved image has not.
	 *
	 * @return int
	 */
	private function create_published_chart() {
		$chart_id = self::factory()->post->create(
			array(
				'post_type'    => Visualizer_Plugin::CPT_VISUALIZER,
				'post_status'  => 'publish',
				'post_content' => serialize( array( array( 'a', 1 ) ) ),
			)
		);
		update_post_meta( $chart_id, Visualizer_Plugin::CF_CHART_TYPE, 'line' );
		update_post_meta( $chart_id, Visualizer_Plugin::CF_CHART_LIBRARY, 'ChartJS' );
		update_post_meta( $chart_id, Visualizer_Plugin::CF_SETTINGS, array( 'actions' => array( 'print' ) ) );
		update_post_meta(
			$chart_id,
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

		return $chart_id;
	}

	/**
	 * Render the shortcode of a chart that asks for the saved image.
	 *
	 * @param int $chart_id Chart ID.
	 * @return string
	 */
	private function render_as_image( $chart_id ) {
		return do_shortcode( '[visualizer id="' . $chart_id . '" use_image="yes"]' );
	}

	/**
	 * Create a chart of the current user that has a saved image.
	 *
	 * @return int
	 */
	private function create_chart_with_image() {
		$chart_id = $this->create_own_chart();
		update_post_meta( $chart_id, Visualizer_Plugin::CF_CHART_TYPE, 'line' );
		update_post_meta( $chart_id, Visualizer_Plugin::CF_CHART_IMAGE, 123 );

		return $chart_id;
	}

	/**
	 * Assert that the one copy of a chart has the chart meta but no image.
	 *
	 * @param int $chart_id Source chart ID.
	 */
	private function assertCopyHasNoImage( $chart_id ) {
		$copies = get_posts(
			array(
				'post_type'   => Visualizer_Plugin::CPT_VISUALIZER,
				'post_status' => 'any',
				'exclude'     => array( $chart_id ),
				'fields'      => 'ids',
			)
		);
		$this->assertCount( 1, $copies );
		$this->assertSame( 'line', get_post_meta( $copies[0], Visualizer_Plugin::CF_CHART_TYPE, true ) );
		$this->assertSame( '', get_post_meta( $copies[0], Visualizer_Plugin::CF_CHART_IMAGE, true ) );
	}

	/**
	 * Run an AJAX action that ends the request.
	 *
	 * @param string $action AJAX action.
	 */
	private function handle( $action ) {
		ob_start();
		try {
			$this->_handleAjax( $action );
		} catch ( WPAjaxDieContinueException $e ) {
			// The handler ends the request.
		} catch ( WPAjaxDieStopException $ee ) {
			// The handler ends the request.
		}
		ob_end_clean();
	}
}

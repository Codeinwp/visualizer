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
		);

		$this->handle( Visualizer_Plugin::ACTION_CREATE_CHART );

		$this->assertCopyHasNoImage( $chart_id );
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

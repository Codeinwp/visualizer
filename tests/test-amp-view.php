<?php
/**
 * AMP chart view tests.
 *
 * @package Visualizer
 */

/**
 * Tests the alternate chart view shown on AMP pages.
 */
class Test_Visualizer_Amp_View extends WP_UnitTestCase {

	/**
	 * The chart that the view is rendered for.
	 *
	 * @var WP_Post
	 */
	private $chart;

	/**
	 * Create a chart with a little data.
	 */
	public function set_up() {
		parent::set_up();

		$chart_id    = self::factory()->post->create(
			array(
				'post_type'    => Visualizer_Plugin::CPT_VISUALIZER,
				'post_status'  => 'publish',
				'post_content' => serialize(
					array(
						array( 'Fruit', 'Apples' ),
						array( 'Count', 3 ),
					)
				),
			)
		);
		update_post_meta( $chart_id, Visualizer_Plugin::CF_CHART_TYPE, 'line' );
		update_post_meta( $chart_id, Visualizer_Plugin::CF_SERIES, array( array( 'label' => 'Fruit', 'type' => 'string' ), array( 'label' => 'Apples', 'type' => 'number' ) ) );
		$this->chart = get_post( $chart_id );
	}

	/**
	 * Clear the request.
	 */
	public function tear_down() {
		unset( $_GET['view'] );
		parent::tear_down();
	}

	/**
	 * Render the AMP view of the chart for the current request.
	 *
	 * @return string
	 */
	private function render() {
		$amp = new Visualizer_Module_AMP( Visualizer_Plugin::instance() );
		return (string) $amp->get_chart( $this->chart, array(), array(), array() );
	}

	/**
	 * The default view, which other requests fall back to.
	 *
	 * @return string
	 */
	private function default_view() {
		unset( $_GET['view'] );
		return $this->render();
	}

	/**
	 * Markup in the parameter is not printed; the default view is shown.
	 *
	 * @dataProvider markup_views
	 *
	 * @param string $view The parameter value, as it arrives in $_GET.
	 */
	public function test_markup_gives_the_default_view( $view ) {
		$expected = $this->default_view();

		$_GET['view'] = wp_slash( $view );
		$output       = $this->render();

		$this->assertSame( $expected, $output );
		$this->assertStringNotContainsString( '<p class="viz-test">', $output );
		$this->assertStringNotContainsString( '<b>', $output );
	}

	/**
	 * Markup values.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function markup_views() {
		return array(
			'paragraph element' => array( '<p class="viz-test">x</p>' ),
			'bold element'      => array( '<b>x</b>' ),
		);
	}

	/**
	 * Quotes in an image path stay inside the image address.
	 */
	public function test_image_path_with_quotes_stays_in_the_address() {
		$_GET['view'] = wp_slash( 'x" data-test="1.png' );

		$output = $this->render();

		$this->assertMatchesRegularExpression( '#^<img src="[^"\s<>]+">$#', $output );
	}

	/**
	 * An image attachment ID, a site path or an image URL shows that image.
	 */
	public function test_image_values_show_the_image() {
		$attachment_id = self::factory()->attachment->create_object(
			'chart.png',
			0,
			array(
				'post_mime_type' => 'image/png',
				'post_type'      => 'attachment',
			)
		);
		$views = array(
			'image URL with a query string' => array( 'https://example.org/images/chart.png?ver=2', 'https://example.org/images/chart.png?ver=2' ),
			'image attachment ID'           => array( (string) $attachment_id, esc_url( wp_get_attachment_url( $attachment_id ) ) ),
			'site path'                     => array( '/wp-content/uploads/chart.png', esc_url( site_url( '/wp-content/uploads/chart.png' ) ) ),
			'image URL'                     => array( 'https://example.org/images/chart.png', 'https://example.org/images/chart.png' ),
			'encoded file name'             => array( 'https://example.org/images/sales%20chart.png', 'https://example.org/images/sales%20chart.png' ),
		);
		foreach ( $views as $label => $view ) {
			$_GET['view'] = $view[0];
			$this->assertSame( '<img src="' . $view[1] . '">', $this->render(), $label );
		}
	}

	/**
	 * The ID of an attachment that is not an image gives the default view.
	 */
	public function test_other_attachment_id_gives_the_default_view() {
		$expected      = $this->default_view();
		$attachment_id = self::factory()->attachment->create_object(
			'report.pdf',
			0,
			array(
				'post_mime_type' => 'application/pdf',
				'post_type'      => 'attachment',
			)
		);
		$_GET['view']  = (string) $attachment_id;

		$this->assertSame( $expected, $this->render() );
	}

	/**
	 * An image address with another scheme gives the default view.
	 *
	 * @dataProvider other_scheme_views
	 *
	 * @param string $view The parameter value.
	 */
	public function test_other_scheme_gives_the_default_view( $view ) {
		$expected     = $this->default_view();
		$_GET['view'] = $view;

		$this->assertSame( $expected, $this->render() );
	}

	/**
	 * Image addresses that are not http or https.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function other_scheme_views() {
		return array(
			'ftp'          => array( 'ftp://example.org/chart.png' ),
			'no host'      => array( 'https:chart.png' ),
			'other scheme' => array( 'data:image/png,chart.png' ),
		);
	}

	/**
	 * A parameter sent as a list gives the default view.
	 */
	public function test_list_value_gives_the_default_view() {
		$expected     = $this->default_view();
		$_GET['view'] = array( 'chart.png' );

		$this->assertSame( $expected, $this->render() );
	}
}

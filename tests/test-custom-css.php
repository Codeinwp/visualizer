<?php
/**
 * WordPress unit test plugin.
 *
 * @package     visualizer
 * @subpackage  Tests
 * @license     http://opensource.org/licenses/gpl-2.0.php GNU Public License
 */

/**
 * Test the inline CSS and class names generated from a chart's stored customcss.
 */
class Test_Visualizer_Custom_Css extends WP_UnitTestCase {

	/**
	 * Call the protected Visualizer_Module::get_inline_custom_css().
	 *
	 * @param string $id       Chart element id.
	 * @param array  $settings Stored chart settings.
	 * @return array{0: string, 1: array} The style element and the settings.
	 */
	private function build( $id, array $settings ) {
		$module = new Visualizer_Module_Chart( Visualizer_Plugin::instance() );
		$method = new ReflectionMethod( Visualizer_Module::class, 'get_inline_custom_css' );
		$method->setAccessible( true );
		return $method->invoke( $module, $id, $settings );
	}

	/**
	 * Return only the chart rules of the style element, without the fixed plugin rules.
	 *
	 * @param string $css The style element.
	 * @return string
	 */
	private function chart_rules( $css ) {
		$start = strpos( $css, '>' ) + 1;
		$end   = strpos( $css, '.locker,' );
		return substr( $css, $start, $end - $start );
	}

	/**
	 * Valid colours and rotation still produce the chart's rules and class names.
	 */
	public function test_valid_values_produce_rules_and_class_names() {
		list( $css, $settings ) = $this->build(
			'visualizer-7',
			array(
				'customcss' => array(
					'tableCell'   => array(
						'color'            => '#ff0000',
						'background-color' => 'rgba(1, 2, 3, 0.5)',
						'transform'        => '45',
						'outline'          => '1px solid red',
					),
					'evenTableRow' => array( 'color' => 'notacolor' ),
					'oddTableRow' => array(
						'color'            => '',
						'background-color' => 'hsl(120deg 50% 50%)',
						'transform'        => '',
					),
				),
			)
		);

		$this->assertSame(
			'.visualizer-7tableCell {color: #ff0000 !important; background-color: rgba(1, 2, 3, 0.5) !important; transform: rotate(45deg) !important;}'
			. '.visualizer-7oddTableRow {background-color: hsl(120deg 50% 50%) !important;}',
			$this->chart_rules( $css )
		);
		$this->assertSame(
			array(
				'tableCell'   => 'visualizer-7tableCell',
				'oddTableRow' => 'visualizer-7oddTableRow',
			),
			$settings['cssClassNames']
		);
	}

	/**
	 * Rotations the number field accepts, including exponent notation, still produce a rule.
	 */
	public function test_number_field_rotations_produce_rules() {
		list( $css ) = $this->build(
			'visualizer-7',
			array(
				'customcss' => array(
					'tableCell' => array( 'transform' => '1e2' ),
					'headerRow' => array( 'transform' => 45 ),
					'hoverTableRow' => array( 'transform' => '1e2deg' ),
				),
			)
		);
		$this->assertSame(
			'.visualizer-7tableCell {transform: rotate(1e2deg) !important;}.visualizer-7headerRow {transform: rotate(45deg) !important;}',
			$this->chart_rules( $css )
		);
	}

	/**
	 * A stored class name list is never returned; class names come only from customcss.
	 */
	public function test_stored_class_names_are_replaced() {
		list( , $settings ) = $this->build(
			'visualizer-7',
			array( 'cssClassNames' => array( 'tableCell' => 'x" data-x="y' ) )
		);
		$this->assertArrayNotHasKey( 'cssClassNames', $settings );

		list( , $settings ) = $this->build(
			'visualizer-7',
			array(
				'cssClassNames' => array( 'tableCell' => 'x" data-x="y' ),
				'customcss'     => array( 'headerRow' => array( 'color' => '#000' ) ),
			)
		);
		$this->assertSame( array( 'headerRow' => 'visualizer-7headerRow' ), $settings['cssClassNames'] );
	}

	/**
	 * Stored entries outside the supported names and value formats produce no rule.
	 *
	 * @dataProvider unsupported_custom_css
	 *
	 * @param array $customcss Stored customcss.
	 */
	public function test_unsupported_entries_produce_no_rule( $customcss ) {
		list( $css, $settings ) = $this->build( 'visualizer-7', array( 'customcss' => $customcss ) );
		$this->assertSame( '', $this->chart_rules( $css ) );
		$this->assertArrayNotHasKey( 'cssClassNames', $settings );
	}

	/**
	 * Stored customcss values that must not produce a rule.
	 *
	 * @return array
	 */
	public function unsupported_custom_css() {
		return array(
			'value with a closing brace' => array( array( 'tableCell' => array( 'color' => 'red} body{border:1px solid red} .x{color:red' ) ) ),
			'value with url()'           => array( array( 'tableCell' => array( 'background-color' => 'url(https://example.org/a.png)' ) ) ),
			'function with url()'        => array( array( 'tableCell' => array( 'background-color' => 'rgb(url(x))' ) ) ),
			'unknown property'           => array( array( 'tableCell' => array( 'outline' => '1px solid red' ) ) ),
			'property with a brace'      => array( array( 'tableCell' => array( 'color:red} body{x' => 'green' ) ) ),
			'element with a space'       => array( array( 'odd Row' => array( 'color' => '#ff0000' ) ) ),
			'element with a brace'       => array( array( 'x{' => array( 'color' => '#ff0000' ) ) ),
			'element with a hash'        => array( array( '#wpadminbar' => array( 'color' => '#ff0000' ) ) ),
			'element that is not a list' => array( array( 'tableCell' => 'color: red' ) ),
			'rotation that is not a number' => array( array( 'tableCell' => array( 'transform' => '45deg); color: red' ) ) ),
			'bad hex length'             => array( array( 'tableCell' => array( 'color' => '#12345' ) ) ),
			'rotation with a unit'       => array( array( 'tableCell' => array( 'transform' => '1e2deg' ) ) ),
			'word that is not a colour'  => array( array( 'tableCell' => array( 'color' => 'notacolor' ) ) ),
			'function without numbers'   => array( array( 'tableCell' => array( 'color' => 'rgb(deg)' ) ) ),
			'function with empty parts'  => array( array( 'tableCell' => array( 'color' => 'rgb(,,,)' ) ) ),
			'function with two parts'    => array( array( 'tableCell' => array( 'color' => 'rgb(1, 2)' ) ) ),
		);
	}

	/**
	 * The block editor's chart data never carries a stored class name list.
	 */
	public function test_block_chart_data_drops_stored_class_names() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$chart_id = self::factory()->post->create(
			array(
				'post_type'    => Visualizer_Plugin::CPT_VISUALIZER,
				'post_status'  => 'publish',
				'post_content' => serialize( array( array( 'a' ) ) ),
			)
		);
		update_post_meta( $chart_id, Visualizer_Plugin::CF_CHART_TYPE, 'tabular' );
		update_post_meta( $chart_id, Visualizer_Plugin::CF_CHART_LIBRARY, 'DataTable' );
		update_post_meta( $chart_id, Visualizer_Plugin::CF_SERIES, array() );
		update_post_meta(
			$chart_id,
			Visualizer_Plugin::CF_SETTINGS,
			array(
				'cssClassNames' => array( 'tableCell' => 'x" data-x="y' ),
				'customcss'     => array( 'tableCell' => array( 'color' => '#000' ) ),
			)
		);

		$data = Visualizer_Gutenberg_Block::get_instance()->get_visualizer_data( array( 'id' => $chart_id ) );
		$this->assertArrayNotHasKey( 'cssClassNames', $data['visualizer-settings'] );
		$this->assertSame( array( 'tableCell' => array( 'color' => '#000' ) ), $data['visualizer-settings']['customcss'] );
	}
}

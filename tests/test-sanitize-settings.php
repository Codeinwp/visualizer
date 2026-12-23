<?php
/**
 * WordPress unit test plugin.
 *
 * @package     visualizer
 * @subpackage  Tests
 * @license     http://opensource.org/licenses/gpl-2.0.php GNU Public License
 */

/**
 * Test the chart settings sanitization used when saving chart settings.
 */
class Test_Visualizer_Sanitize_Settings extends WP_UnitTestCase {

	/**
	 * Invoke the private Visualizer_Module_Chart::sanitizeSettings().
	 *
	 * @param array $post_data The raw POST-like settings data.
	 * @return array The sanitized settings.
	 */
	private function sanitize( array $post_data ) {
		$module = new Visualizer_Module_Chart( Visualizer_Plugin::instance() );
		$method = new ReflectionMethod( Visualizer_Module_Chart::class, 'sanitizeSettings' );
		$method->setAccessible( true );
		return $method->invoke( $module, $post_data );
	}

	/**
	 * Script tags in settings values are stripped.
	 */
	public function test_strips_script_tags_from_values() {
		$result = $this->sanitize(
			array(
				'backend-title' => 'My Chart<script>alert(1)</script>',
			)
		);
		$this->assertSame( 'My Chart', $result['backend-title'] );
	}

	/**
	 * Sanitization is applied to nested arrays.
	 */
	public function test_sanitizes_nested_values() {
		$result = $this->sanitize(
			array(
				'title' => array(
					'text' => '<img src=x onerror=alert(1)>Sales',
				),
				'series' => array(
					array( 'label' => '<b>Q1</b>' ),
				),
			)
		);
		$this->assertSame( 'Sales', $result['title']['text'] );
		$this->assertSame( 'Q1', $result['series'][0]['label'] );
	}

	/**
	 * The chart-img value (a data URI) must pass through unsanitized.
	 */
	public function test_chart_img_is_preserved() {
		$img    = 'data:image/png;base64,iVBORw0KGgo=';
		$result = $this->sanitize(
			array(
				'chart-img'     => $img,
				'backend-title' => '<script>x</script>Title',
			)
		);
		$this->assertSame( $img, $result['chart-img'] );
		$this->assertSame( 'Title', $result['backend-title'] );
	}

	/**
	 * An empty chart-img is dropped, not re-added.
	 */
	public function test_empty_chart_img_is_dropped() {
		$result = $this->sanitize( array( 'chart-img' => '' ) );
		$this->assertArrayNotHasKey( 'chart-img', $result );
	}

	/**
	 * A chart-img that is not a base64 image data URI is dropped entirely.
	 */
	public function test_hostile_chart_img_is_dropped() {
		foreach ( array(
			'<script>alert(1)</script>',
			'data:text/html;base64,PHNjcmlwdD4=',
			'data:image/svg+xml;base64,PHN2Zz4=',
			'data:image/png;base64,abc"><script>alert(1)</script>',
			array( 'nested' => 'data:image/png;base64,iVBORw0KGgo=' ),
		) as $payload ) {
			$result = $this->sanitize( array( 'chart-img' => $payload ) );
			$this->assertArrayNotHasKey( 'chart-img', $result );
		}
	}

	/**
	 * save_chart_image() refuses to write anything whose bytes are not PNG.
	 */
	public function test_save_chart_image_rejects_non_png_payloads() {
		$module = new Visualizer_Module_Chart( Visualizer_Plugin::instance() );
		$chart  = self::factory()->post->create( array( 'post_type' => Visualizer_Plugin::CPT_VISUALIZER ) );
		foreach ( array(
			'data:image/png;base64,' . base64_encode( '<?php echo "pwn"; ?>' ),
			'data:image/png;base64,%%%not-base64%%%',
			'plain text',
		) as $payload ) {
			$this->assertSame( 0, $module->save_chart_image( $payload, $chart ) );
		}
	}

	/**
	 * Multi-line values keep their newlines (textarea sanitization, not text).
	 */
	public function test_newlines_are_preserved() {
		$result = $this->sanitize( array( 'description' => "Line one\nLine two" ) );
		$this->assertSame( "Line one\nLine two", $result['description'] );
	}

	/**
	 * Class names are generated from customcss when a chart is rendered, so a posted list is not stored.
	 */
	public function test_posted_css_class_names_are_not_stored() {
		$result = $this->sanitize(
			array(
				'cssClassNames' => array( 'tableCell' => 'x" data-x="y' ),
				'title'         => 'T',
			)
		);
		$this->assertArrayNotHasKey( 'cssClassNames', $result );
		$this->assertSame( 'T', $result['title'] );
	}

	/**
	 * Custom CSS entries outside the sidebar's properties and value formats are not stored.
	 */
	public function test_custom_css_entries_outside_the_supported_format_are_not_stored() {
		$result = $this->sanitize(
			array(
				'customcss' => array(
					'tableCell'    => array(
						'color'            => 'red} body{border:1px solid red} .x{color:red',
						'background-color' => 'url(https://example.org/a.png)',
						'outline'          => '1px solid red',
						'transform'        => '45deg; color: red',
					),
					'hoverTableRow' => array(
						'color' => 'notacolor',
					),
					'evenTableRow' => array(
						'color:red} body{x' => 'green',
					),
					'odd Row{'     => array( 'color' => '#ff0000' ),
					'headerRow'    => 'not-an-array',
				),
			)
		);
		$this->assertSame( array(), $result['customcss'] );
	}

	/**
	 * Values the colour pickers and the rotation field save are stored unchanged.
	 */
	public function test_custom_css_values_from_the_sidebar_are_stored() {
		$customcss = array(
			'headerRow'         => array(
				'background-color' => '#ff0000',
				'color'            => '#fff',
				'transform'        => '45',
			),
			'oddTableRow'       => array(
				'background-color' => 'rgba(1, 2, 3, 0.5)',
				'color'            => '#ff000080',
				'transform'        => '-90',
			),
			'evenTableRow'      => array(
				'background-color' => 'hsla(120deg, 50%, 50%, 0.3)',
				'color'            => 'rgb(10 20 30 / 50%)',
				'transform'        => '',
			),
			'tableCell'         => array(
				'background-color' => 'transparent',
				'color'            => 'red',
				'transform'        => '12.5',
			),
			'hoverTableRow'     => array(
				'color'     => '#abc',
				'transform' => '1e2',
			),
			'selectedTableRow'  => array(
				'color'     => 'currentColor',
				'transform' => '.5',
			),
			'selectedTableItem' => array(
				'background-color' => '',
				'color'            => '',
				'transform'        => '',
			),
		);
		$posted                         = $customcss;
		$posted['tableCell']['outline'] = '1px solid red';
		$posted['caption']              = array( 'color' => 'notacolor' );
		$result                         = $this->sanitize( array( 'customcss' => $posted ) );
		$this->assertSame( $customcss, $result['customcss'] );
	}

	/**
	 * Table settings written by the free and Pro sidebars are still stored.
	 */
	public function test_table_sidebar_settings_are_stored() {
		$settings = array(
			'paging_bool'       => 'true',
			'pageLength_int'    => '25',
			'pagingType'        => 'full_numbers',
			'scrollY_int'       => '300',
			'scrollX'           => 'true',
			'ordering_bool'     => 'false',
			'fixedHeader_bool'  => 'true',
			'responsive_bool'   => 'true',
			'searching_bool'    => 'true',
			'lengthChange_bool' => 'true',
			'select_style'      => 'multi',
			'select_items'      => 'cell',
			'select_info_bool'  => 'true',
			'lazy_load_chart'   => 'yes',
			'actions'           => array( 'print', 'csv' ),
		);
		$posted                  = $settings;
		$posted['cssClassNames'] = array( 'tableCell' => 'visualizer-7tableCell' );
		$this->assertSame( $settings, $this->sanitize( $posted ) );
	}

	/**
	 * The upsert-chart ability stores options with the same rules as the settings form.
	 */
	public function test_upsert_chart_ability_applies_the_same_rules() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$chart_id = self::factory()->post->create(
			array(
				'post_type'   => Visualizer_Plugin::CPT_VISUALIZER,
				'post_status' => 'publish',
			)
		);
		update_post_meta( $chart_id, Visualizer_Plugin::CF_CHART_TYPE, 'tabular' );
		update_post_meta( $chart_id, Visualizer_Plugin::CF_CHART_LIBRARY, 'DataTable' );
		update_post_meta( $chart_id, Visualizer_Plugin::CF_SETTINGS, array() );

		$abilities = new Visualizer_Module_Abilities( Visualizer_Plugin::instance() );
		$result    = $abilities->executeUpsertChart(
			array(
				'chart_id' => $chart_id,
				'options'  => array(
					'paging_bool'   => 'true',
					'cssClassNames' => array( 'tableCell' => 'x" data-x="y' ),
					'customcss'     => array(
						'tableCell' => array(
							'color'            => '#ff0000',
							'background-color' => 'red} body{x',
						),
					),
				),
			)
		);
		$this->assertNotWPError( $result );

		$stored = get_post_meta( $chart_id, Visualizer_Plugin::CF_SETTINGS, true );
		$this->assertSame( 'true', $stored['paging_bool'] );
		$this->assertArrayNotHasKey( 'cssClassNames', $stored );
		$this->assertSame( array( 'tableCell' => array( 'color' => '#ff0000' ) ), $stored['customcss'] );
	}

	/**
	 * An upsert-chart update that omits customcss also cleans what an earlier save stored.
	 */
	public function test_upsert_chart_update_cleans_stored_css_settings() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$chart_id = self::factory()->post->create(
			array(
				'post_type'   => Visualizer_Plugin::CPT_VISUALIZER,
				'post_status' => 'publish',
			)
		);
		update_post_meta( $chart_id, Visualizer_Plugin::CF_CHART_TYPE, 'tabular' );
		update_post_meta( $chart_id, Visualizer_Plugin::CF_CHART_LIBRARY, 'DataTable' );
		update_post_meta(
			$chart_id,
			Visualizer_Plugin::CF_SETTINGS,
			array(
				'cssClassNames' => array( 'tableCell' => 'x" data-x="y' ),
				'customcss'     => array(
					'tableCell' => array(
						'color'            => '#ff0000',
						'background-color' => 'red} body{x',
					),
				),
			)
		);

		$abilities = new Visualizer_Module_Abilities( Visualizer_Plugin::instance() );
		$result    = $abilities->executeUpsertChart(
			array(
				'chart_id' => $chart_id,
				'options'  => array( 'paging_bool' => 'true' ),
			)
		);
		$this->assertNotWPError( $result );

		$stored = get_post_meta( $chart_id, Visualizer_Plugin::CF_SETTINGS, true );
		$this->assertSame( 'true', $stored['paging_bool'] );
		$this->assertArrayNotHasKey( 'cssClassNames', $stored );
		$this->assertSame( array( 'tableCell' => array( 'color' => '#ff0000' ) ), $stored['customcss'] );
	}
}

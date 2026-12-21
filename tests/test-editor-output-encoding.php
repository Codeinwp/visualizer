<?php
/**
 * Output encoding of stored and imported values in the classic chart editor.
 *
 * @package     visualizer
 * @subpackage  Tests
 * @license     http://opensource.org/licenses/gpl-2.0.php GNU Public License
 */

/**
 * The classic chart editor prints chart meta and imported values as text.
 *
 * @requires extension dom
 */
class Test_Visualizer_Editor_Output_Encoding extends WP_Ajax_UnitTestCase {

	/**
	 * A value that is markup in every HTML context the editor uses.
	 */
	const MARKUP = 'x"\'></option></select></textarea><b id="vz-injected">y</b>';

	/**
	 * Administrator user ID.
	 *
	 * @var int
	 */
	private $admin_id;

	/**
	 * Set up.
	 */
	public function setUp(): void {
		parent::setUp();
		$this->admin_id = $this->factory->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $this->admin_id );
	}

	/**
	 * Tear down.
	 */
	public function tearDown(): void {
		$_GET  = array();
		$_POST = array();
		parent::tearDown();
	}

	/**
	 * Creates a chart owned by the current user.
	 *
	 * @param string $type     The chart type.
	 * @param array  $settings The chart settings.
	 * @return int The chart ID.
	 */
	private function create_chart( $type = 'line', array $settings = array() ) {
		$chart_id = $this->factory->post->create(
			array(
				'post_type'    => Visualizer_Plugin::CPT_VISUALIZER,
				'post_status'  => 'publish',
				'post_author'  => get_current_user_id(),
				'post_content' => wp_slash( serialize( array( array( 'a', 1 ) ) ) ),
			)
		);
		add_post_meta( $chart_id, Visualizer_Plugin::CF_CHART_TYPE, $type );
		add_post_meta( $chart_id, Visualizer_Plugin::CF_SOURCE, 'Visualizer_Source_Csv' );
		add_post_meta(
			$chart_id,
			Visualizer_Plugin::CF_SERIES,
			array(
				array(
					'label' => 'Name',
					'type'  => 'string',
				),
				array(
					'label' => 'Value',
					'type'  => 'number',
				),
			)
		);
		add_post_meta( $chart_id, Visualizer_Plugin::CF_SETTINGS, $settings );
		return $chart_id;
	}

	/**
	 * Parses an HTML fragment.
	 *
	 * @param string $html The markup.
	 * @return DOMXPath
	 */
	private function parse( $html ) {
		$document = new DOMDocument();
		libxml_use_internal_errors( true );
		$document->loadHTML( '<?xml encoding="utf-8" ?><div id="vz-root">' . $html . '</div>' );
		libxml_clear_errors();
		return new DOMXPath( $document );
	}

	/**
	 * Asserts that no element from the value was injected into the markup.
	 *
	 * @param DOMXPath $xpath The parsed markup.
	 */
	private function assertNothingInjected( DOMXPath $xpath ) {
		$this->assertSame( 0, $xpath->query( '//*[@id="vz-injected"]' )->length, 'An element from a stored value was parsed as markup.' );
		$this->assertSame( 0, $xpath->query( '//script' )->length, 'A script element is in the markup.' );
	}

	/**
	 * Renders a layout part, with the upsell markup unhooked.
	 *
	 * @param mixed ...$args The arguments for Visualizer_Render_Layout::show().
	 * @return string
	 */
	private function render_layout( ...$args ) {
		global $wp_filter;
		$saved = isset( $wp_filter['visualizer_pro_upsell'] ) ? clone $wp_filter['visualizer_pro_upsell'] : null;
		remove_all_filters( 'visualizer_pro_upsell' );

		ob_start();
		Visualizer_Render_Layout::show( ...$args );
		$markup = ob_get_clean();

		if ( null !== $saved ) {
			$wp_filter['visualizer_pro_upsell'] = $saved;
		}
		return $markup;
	}

	/**
	 * Renders the settings sidebar of a Google line chart.
	 *
	 * @param array $settings The chart settings.
	 * @param array $series   The chart series.
	 * @return string
	 */
	private function render_line_sidebar( array $settings, array $series ) {
		$sidebar           = new Visualizer_Render_Sidebar_Type_GoogleCharts_Line( $settings );
		$sidebar->__series = $series;
		$sidebar->__data   = array();
		return $sidebar->toHtml();
	}

	/**
	 * Saves a JSON data source through the editor handler.
	 *
	 * @param int   $chart_id The chart.
	 * @param array $headers  The posted column names.
	 * @param array $types    The posted column types, keyed by name.
	 */
	private function save_json_source( $chart_id, array $headers, array $types ) {
		$_GET  = array(
			'chart'    => $chart_id,
			'security' => wp_create_nonce( Visualizer_Plugin::ACTION_JSON_SET_DATA . Visualizer_Plugin::VERSION ),
		);
		$_POST = array(
			'url'    => 'http://93.184.216.34/data.json',
			'method' => 'GET',
			'root'   => 'root',
			'header' => $headers,
			'type'   => $types,
		);

		$filter = function () {
			return array(
				'headers'  => array(),
				'body'     => wp_json_encode( array( array( 'Month' => 'Jan', 'Sales' => 3 ) ) ),
				'response' => array(
					'code'    => 200,
					'message' => 'OK',
				),
				'cookies'  => array(),
				'filename' => null,
			);
		};
		add_filter( 'pre_http_request', $filter );
		try {
			$this->_handleAjax( Visualizer_Plugin::ACTION_JSON_SET_DATA );
		} catch ( WPAjaxDieContinueException $e ) {
			unset( $e );
		} catch ( WPAjaxDieStopException $e ) {
			unset( $e );
		} finally {
			remove_filter( 'pre_http_request', $filter );
		}
	}

	/**
	 * A JSON import keeps only the columns whose type is one of the allowed types.
	 */
	public function test_json_import_skips_columns_with_unknown_types() {
		$chart_id = $this->create_chart();

		$this->save_json_source(
			$chart_id,
			array( 'Month', 'Sales', 'Region' ),
			array(
				'Month'  => 'string',
				'Sales'  => 'number' . self::MARKUP,
				'Region' => array( 'string' ),
			)
		);

		$this->assertSame(
			array(
				array(
					'label' => 'Month',
					'type'  => 'string',
				),
			),
			get_post_meta( $chart_id, Visualizer_Plugin::CF_SERIES, true )
		);
	}

	/**
	 * A JSON import with allowed types keeps every column and type.
	 */
	public function test_json_import_keeps_columns_with_allowed_types() {
		$chart_id = $this->create_chart();

		$this->save_json_source(
			$chart_id,
			array( 'Month', 'Sales' ),
			array(
				'Month' => 'string',
				'Sales' => 'number',
			)
		);

		$this->assertSame(
			array(
				array(
					'label' => 'Month',
					'type'  => 'string',
				),
				array(
					'label' => 'Sales',
					'type'  => 'number',
				),
			),
			get_post_meta( $chart_id, Visualizer_Plugin::CF_SERIES, true )
		);
	}

	/**
	 * Select options print their value and text as text.
	 */
	public function test_select_item_encodes_option_values_and_text() {
		ob_start();
		Visualizer_Render_Sidebar::_renderSelectItem(
			'Title',
			'name',
			self::MARKUP,
			array(
				self::MARKUP => self::MARKUP,
				'plain'      => esc_html__( 'Tom & Jerry', 'visualizer' ),
			),
			''
		);
		$html  = ob_get_clean();
		$xpath = $this->parse( $html );

		$this->assertNothingInjected( $xpath );

		$options = $xpath->query( '//select[@name="name"]/option' );
		$this->assertSame( 2, $options->length );
		$this->assertSame( self::MARKUP, $options->item( 0 )->getAttribute( 'value' ) );
		$this->assertSame( self::MARKUP, $options->item( 0 )->textContent );
		$this->assertTrue( $options->item( 0 )->hasAttribute( 'selected' ) );
		// An already encoded label is not encoded twice.
		$this->assertSame( 'Tom & Jerry', $options->item( 1 )->textContent );
	}

	/**
	 * The data filter selects print stored column types and labels as text.
	 */
	public function test_filter_column_selects_encode_stored_series() {
		$html  = $this->render_line_sidebar(
			array(),
			array(
				array(
					'label' => 'Month',
					'type'  => 'string',
				),
				array(
					'label' => self::MARKUP,
					'type'  => 'number' . self::MARKUP,
				),
			)
		);
		$xpath = $this->parse( $html );

		$this->assertNothingInjected( $xpath );

		$index = $xpath->query( '//select[@name="controls[filterColumnIndex]"]/option' );
		$this->assertSame( 3, $index->length );
		$this->assertStringContainsString( 'Number' . self::MARKUP, $index->item( 2 )->textContent );

		$label = $xpath->query( '//select[@name="controls[filterColumnLabel]"]/option' );
		$this->assertSame( 3, $label->length );
		$this->assertSame( self::MARKUP, $label->item( 2 )->getAttribute( 'value' ) );
		$this->assertSame( self::MARKUP, $label->item( 2 )->textContent );
	}

	/**
	 * Settings text areas print the stored value as text.
	 */
	public function test_settings_text_areas_encode_stored_values() {
		$html  = $this->render_line_sidebar(
			array(
				'description' => self::MARKUP,
				'manual'      => array( self::MARKUP ),
			),
			array()
		);
		$xpath = $this->parse( $html );

		$this->assertNothingInjected( $xpath );
		$this->assertSame( self::MARKUP, $xpath->query( '//textarea[@name="description"]' )->item( 0 )->textContent );
		// A value that is not text shows an empty field.
		$this->assertSame( '', $xpath->query( '//textarea[@name="manual"]' )->item( 0 )->textContent );
	}

	/**
	 * Settings text areas show the text that the settings save stored as it was typed.
	 */
	public function test_settings_text_areas_show_saved_text_as_typed() {
		$typed = 'Revenue < 1M & costs';
		// The settings save stores the description and the manual configuration this way.
		$saved = sanitize_textarea_field( $typed );

		$xpath = $this->parse(
			$this->render_line_sidebar(
				array(
					'description' => $saved,
					'manual'      => $saved,
				),
				array()
			)
		);

		$this->assertSame( $typed, $xpath->query( '//textarea[@name="description"]' )->item( 0 )->textContent );
		$this->assertSame( $typed, $xpath->query( '//textarea[@name="manual"]' )->item( 0 )->textContent );
	}

	/**
	 * The filter selects show imported labels as their source text.
	 */
	public function test_filter_column_selects_show_imported_labels() {
		// The imports store a label this way.
		$label = sanitize_text_field( wp_strip_all_tags( 'a < b & c' ) );

		$xpath = $this->parse(
			$this->render_line_sidebar(
				array(),
				array(
					array(
						'label' => 'Month',
						'type'  => 'string',
					),
					array(
						'label' => $label,
						'type'  => 'number',
					),
				)
			)
		);

		$option = $xpath->query( '//select[@name="controls[filterColumnLabel]"]/option' )->item( 2 );
		$this->assertSame( 'a < b & c', $option->textContent );
		$this->assertSame( 'a < b & c', $option->getAttribute( 'value' ) );
	}

	/**
	 * The query editor prints the stored query as text.
	 */
	public function test_query_editor_encodes_stored_query() {
		$chart_id = $this->create_chart();
		$query    = 'SELECT 1 /* ' . self::MARKUP . ' */';

		$xpath = $this->parse( $this->render_layout( 'db-query', $query, $chart_id ) );

		$this->assertNothingInjected( $xpath );
		$this->assertSame( $query, $xpath->query( '//textarea[@name="query"]' )->item( 0 )->textContent );
		$this->assertSame( (string) $chart_id, $xpath->query( '//form[@id="db-query-form"]/input[@name="chart_id"]' )->item( 0 )->getAttribute( 'value' ) );
	}

	/**
	 * The query editor shows the sample query when the stored query is not text.
	 */
	public function test_query_editor_shows_sample_for_non_text_query() {
		$chart_id = $this->create_chart();

		$xpath = $this->parse( $this->render_layout( 'db-query', array( 'SELECT 1' ), $chart_id ) );

		$this->assertStringContainsString( 'List Posts published per. month', $xpath->query( '//textarea[@name="query"]' )->item( 0 )->textContent );
	}

	/**
	 * The query editor shows a normal query unchanged.
	 */
	public function test_query_editor_keeps_normal_query() {
		$chart_id = $this->create_chart();
		$query    = "SELECT post_title, 'a & b' AS label FROM wp_posts WHERE ID > 1";

		$xpath = $this->parse( $this->render_layout( 'db-query', $query, $chart_id ) );

		$this->assertSame( $query, $xpath->query( '//textarea[@name="query"]' )->item( 0 )->textContent );
	}

	/**
	 * Data provider for chart titles.
	 *
	 * @return array<string, array{0: mixed}>
	 */
	public function title_provider() {
		return array(
			'Google title'  => array( self::MARKUP ),
			'ChartJS title' => array( array( 'text' => self::MARKUP ) ),
		);
	}

	/**
	 * The list of charts to import from prints other charts' titles as text.
	 *
	 * @dataProvider title_provider
	 *
	 * @param mixed $title The stored title setting.
	 */
	public function test_chart_import_list_encodes_titles( $title ) {
		$other_id = $this->create_chart( 'line', array( 'title' => $title ) );
		$chart_id = $this->create_chart();

		$xpath = $this->parse( $this->render_layout( 'tab-basic', $chart_id ) );

		$this->assertNothingInjected( $xpath );
		$option = $xpath->query( '//option[@value="' . $other_id . '"]' );
		$this->assertSame( 1, $option->length );
		$this->assertSame( self::MARKUP, $option->item( 0 )->textContent );
	}

	/**
	 * The list of charts to import from shows the chart ID when the title is not text.
	 */
	public function test_chart_import_list_shows_id_for_non_text_title() {
		$other_id = $this->create_chart( 'line', array( 'title' => array( 'text' => array( self::MARKUP ) ) ) );
		$chart_id = $this->create_chart();

		$xpath = $this->parse( $this->render_layout( 'tab-basic', $chart_id ) );

		$this->assertNothingInjected( $xpath );
		$this->assertSame( '#' . $other_id, $xpath->query( '//option[@value="' . $other_id . '"]' )->item( 0 )->textContent );
	}

	/**
	 * The list of charts to import from shows a normal title unchanged.
	 */
	public function test_chart_import_list_keeps_normal_title() {
		$other_id = $this->create_chart( 'line', array( 'title' => 'Sales & Costs' ) );
		$chart_id = $this->create_chart();

		$xpath = $this->parse( $this->render_layout( 'tab-basic', $chart_id ) );

		$this->assertSame( 'Sales & Costs', $xpath->query( '//option[@value="' . $other_id . '"]' )->item( 0 )->textContent );
	}

	/**
	 * Returns the script body of the upload response for an error message.
	 *
	 * @param string $message The error message.
	 * @return string
	 */
	private function render_upload_error( $message ) {
		$render          = new Visualizer_Render_Page_Update();
		$render->message = $message;
		$html            = $render->toHtml();

		$this->assertSame( 1, preg_match_all( '#<script[^>]*>(.*?)</script>#s', $html, $matches ) );
		return $matches[1][0];
	}

	/**
	 * The upload response shows an error message as one string.
	 */
	public function test_upload_error_is_one_string() {
		$message = 'Bad file: "); window.vz = 1; ("</script><b id="vz-injected">' . "\n" . "'";

		$script = $this->render_upload_error( $message );

		$this->assertSame( 1, preg_match( '#^\(function\(\) \{alert\((.*)\);\}\)\(\);$#s', $script, $match ) );
		$this->assertSame( $message, json_decode( $match[1] ) );
		$this->assertStringNotContainsString( '<', $script );
	}

	/**
	 * The upload response shows an encoded message as plain text.
	 */
	public function test_upload_error_shows_encoded_message_as_text() {
		$script = $this->render_upload_error( esc_html__( 'The CSV file couldn\'t be read.', 'visualizer' ) );

		$this->assertSame( 1, preg_match( '#^\(function\(\) \{alert\((.*)\);\}\)\(\);$#s', $script, $match ) );
		$this->assertSame( 'The CSV file couldn\'t be read.', json_decode( $match[1] ) );
	}

	/**
	 * Writes an .xlsx file whose sheet the reader cannot parse.
	 *
	 * @param string $marker Text placed in the sheet XML.
	 * @return string The file path.
	 */
	private function write_unreadable_xlsx( $marker ) {
		$file = wp_tempnam( 'visualizer-test.xlsx' );
		$zip  = new ZipArchive();
		$zip->open( $file, ZipArchive::CREATE | ZipArchive::OVERWRITE );
		$zip->addFromString( '[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>' );
		$zip->addFromString( '_rels/.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>' );
		$zip->addFromString( 'xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Sheet1" sheetId="1" r:id="rId1"/></sheets></workbook>' );
		$zip->addFromString( 'xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>' );
		$zip->addFromString( 'xl/worksheets/sheet1.xml', '<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:a=\'' . $marker . '\'><sheetData><row r="1"><c r="A1" t="inlineStr"><is><t>x</t></is></c></row></sheetData></worksheet>' );
		$zip->close();
		return $file;
	}

	/**
	 * An unreadable .xlsx file gives a fixed error and logs the reader message.
	 */
	public function test_unreadable_xlsx_gives_fixed_error() {
		$marker = '"vz-marker<b>';
		$file   = $this->write_unreadable_xlsx( $marker );
		$logged = array();
		$logger = function ( $name, $message, $type ) use ( &$logged ) {
			if ( 'error' === $type ) {
				$logged[] = $message;
			}
		};
		add_action( 'themeisle_log_event', $logger, 10, 3 );

		$source = new Visualizer_Source_Xlsx( $file );
		$result = $source->fetch();

		remove_action( 'themeisle_log_event', $logger, 10 );
		unlink( $file );

		$this->assertFalse( $result );
		$this->assertSame( esc_html__( 'Could not read the XLSX file.', 'visualizer' ), $source->get_error() );
		$this->assertCount( 1, $logged );
		$this->assertStringContainsString( 'Could not read the XLSX file', $logged[0] );
	}
}

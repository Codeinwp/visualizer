<?php
/**
 * WordPress unit test plugin.
 *
 * @package     visualizer
 * @subpackage  Tests
 */

/**
 * Test that each reader gives the stored rows of an unpublished post-type chart only to a user who can read every post of the type.
 */
class Test_Visualizer_Chart_Rows_Permissions extends WP_Ajax_UnitTestCase {

	/**
	 * A stored cell that only a user who passes the rule may read.
	 *
	 * @var string
	 */
	const PRIVATE_CELL = 'Private post title 4f1c';

	/**
	 * The data of the picture that the chart editor saves in the settings. The picture shows the rows.
	 *
	 * @var string
	 */
	const PRIVATE_IMAGE = 'UFJJVkFURQ';

	/**
	 * A 1x1 PNG as the chart editor sends it.
	 *
	 * @var string
	 */
	const PNG = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

	/**
	 * The chart owner: an Author, who cannot read the private posts of other users.
	 *
	 * @var int
	 */
	private $author_id;

	/**
	 * An Editor, who can read every post.
	 *
	 * @var int
	 */
	private $editor_id;

	/**
	 * The unpublished post-type chart of the Author.
	 *
	 * @var int
	 */
	private $chart_id;

	/**
	 * Create the users and the chart.
	 */
	public function set_up() {
		parent::set_up();
		$this->author_id = $this->factory->user->create( array( 'role' => 'author' ) );
		$this->editor_id = $this->factory->user->create( array( 'role' => 'editor' ) );
		$this->chart_id  = $this->factory->post->create(
			array(
				'post_type'    => Visualizer_Plugin::CPT_VISUALIZER,
				'post_status'  => 'draft',
				'post_author'  => $this->author_id,
				'post_content' => serialize( array( array( self::PRIVATE_CELL, 1 ) ) ),
			)
		);
		update_post_meta( $this->chart_id, Visualizer_Plugin::CF_CHART_TYPE, 'line' );
		update_post_meta( $this->chart_id, Visualizer_Plugin::CF_CHART_LIBRARY, 'ChartJS' );
		// The settings that the chart editor reads without a default.
		$font = array(
			'fontName'   => '',
			'fontFamily' => '',
			'fontSize'   => '',
		);
		update_post_meta(
			$this->chart_id,
			Visualizer_Plugin::CF_SETTINGS,
			array(
				'legend'    => array( 'labels' => $font ),
				'chart-img' => 'data:image/png;base64,' . self::PRIVATE_IMAGE,
				'tooltip' => array( 'intersect' => '' ),
				'xAxes'   => array( 'scaleLabel' => $font ),
				'yAxes'   => array( 'scaleLabel' => $font ),
			)
		);
		update_post_meta(
			$this->chart_id,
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
		update_post_meta( $this->chart_id, Visualizer_Plugin::CF_FILTER_CONFIG, array( 'type' => 'post' ) );

		// The library gives the chart data to this script. Its admin page registers it.
		if ( ! wp_script_is( 'visualizer-library', 'registered' ) ) {
			wp_register_script( 'visualizer-library', 'https://example.com/library.js', array(), '1', true );
		}
	}

	/**
	 * The readers of the stored rows.
	 *
	 * @return array<string, array{0: string}> The name of the method that returns what a reader gives to the current user.
	 */
	public function readers() {
		return array(
			'block editor field' => array( 'read_block_field' ),
			'get-chart ability'  => array( 'read_ability' ),
			'export'             => array( 'read_export' ),
			'shortcode'          => array( 'read_shortcode' ),
			'chart editor'       => array( 'read_chart_editor' ),
			'chart library'      => array( 'read_library' ),
		);
	}

	/**
	 * A reader gives the rows of the unpublished chart to the Editor, and not to the Author who owns the chart.
	 * After the chart is published, the Author gets them too.
	 *
	 * @dataProvider readers
	 *
	 * @param string $reader The method that reads.
	 */
	public function test_reader_gives_unpublished_rows_only_to_a_user_who_passes_the_rule( $reader ) {
		wp_set_current_user( $this->editor_id );
		$this->assertStringContainsString( self::PRIVATE_CELL, $this->$reader() );

		wp_set_current_user( $this->author_id );
		$this->assertStringNotContainsString( self::PRIVATE_CELL, $this->$reader() );

		wp_publish_post( $this->chart_id );
		$this->assertStringContainsString( self::PRIVATE_CELL, $this->$reader() );
	}

	/**
	 * The rule holds for a chart without a usable post type, and does not touch a chart without a post-type query.
	 */
	public function test_rule_needs_a_post_type_with_an_admin_screen() {
		wp_set_current_user( $this->editor_id );

		update_post_meta( $this->chart_id, Visualizer_Plugin::CF_FILTER_CONFIG, array( 'type' => 'revision' ) );
		$this->assertFalse( Visualizer_Module::can_read_chart_rows( $this->chart_id ) );

		update_post_meta( $this->chart_id, Visualizer_Plugin::CF_FILTER_CONFIG, 'broken' );
		$this->assertFalse( Visualizer_Module::can_read_chart_rows( $this->chart_id ) );

		delete_post_meta( $this->chart_id, Visualizer_Plugin::CF_FILTER_CONFIG );
		wp_set_current_user( $this->author_id );
		$this->assertStringContainsString( self::PRIVATE_CELL, $this->read_block_field() );
	}

	/**
	 * A revision of a published chart follows the status of the chart.
	 */
	public function test_revision_follows_the_status_of_its_chart() {
		wp_set_current_user( $this->author_id );
		$revision_id = $this->factory->post->create(
			array(
				'post_type'   => 'revision',
				'post_status' => 'inherit',
				'post_parent' => $this->chart_id,
				'post_name'   => $this->chart_id . '-revision-v1',
			)
		);
		// update_post_meta() writes to the chart, not to its revision.
		update_metadata( 'post', $revision_id, Visualizer_Plugin::CF_FILTER_CONFIG, array( 'type' => 'post' ) );

		$this->assertFalse( Visualizer_Module::can_read_chart_rows( $revision_id ) );

		wp_publish_post( $this->chart_id );
		$this->assertTrue( Visualizer_Module::can_read_chart_rows( $revision_id ) );
	}

	/**
	 * The block editor field gives the rendered chart image only to a user who can read the rows.
	 */
	public function test_reader_gives_the_chart_image_only_to_a_user_who_passes_the_rule() {
		wp_set_current_user( $this->editor_id );
		$this->assertStringContainsString( self::PRIVATE_IMAGE, $this->read_block_field() );

		wp_set_current_user( $this->author_id );
		$this->assertStringNotContainsString( self::PRIVATE_IMAGE, $this->read_block_field() );
	}

	/**
	 * The revision comparison of WordPress gives the chart content only to a user who can read the rows.
	 */
	public function test_revision_comparison_gives_rows_only_to_a_user_who_passes_the_rule() {
		wp_set_current_user( $this->editor_id );
		$this->assertStringContainsString( self::PRIVATE_CELL, $this->read_revision_comparison() );

		wp_set_current_user( $this->author_id );
		$this->assertStringNotContainsString( self::PRIVATE_CELL, $this->read_revision_comparison() );
	}

	/**
	 * The comparison of two revisions does not give the rows of the older one after the chart got other data.
	 */
	public function test_revision_comparison_keeps_the_rows_of_an_older_revision() {
		$older_id = $this->create_revision( '2020-01-01 00:00:00', get_post_field( 'post_content', $this->chart_id, 'raw' ) );
		$newer_id = $this->create_revision( '2021-01-01 00:00:00', 'other data' );
		// update_post_meta() writes to the chart, not to its revision.
		update_metadata( 'post', $older_id, Visualizer_Plugin::CF_FILTER_CONFIG, array( 'type' => 'post' ) );

		wp_set_current_user( $this->editor_id );
		$this->assertStringContainsString( self::PRIVATE_CELL, $this->read_revision_comparison( $older_id, $newer_id ) );

		wp_set_current_user( $this->author_id );
		$this->assertStringNotContainsString( self::PRIVATE_CELL, $this->read_revision_comparison( $older_id, $newer_id ) );
	}

	/**
	 * Create a revision of the chart.
	 *
	 * @param string $date    The date of the revision.
	 * @param string $content The content of the revision.
	 * @return int
	 */
	private function create_revision( $date, $content ) {
		return $this->factory->post->create(
			array(
				'post_type'    => 'revision',
				'post_status'  => 'inherit',
				'post_parent'  => $this->chart_id,
				'post_content' => $content,
				'post_date'    => $date,
			)
		);
	}

	/**
	 * Compare two versions of the chart, as the revisions screen does through `wp_ajax_get_revision_diffs()`.
	 *
	 * @param int $compare_from The ID of the older revision, or 0 for none.
	 * @param int $compare_to   The ID of the newer revision, or 0 for the chart.
	 * @return string
	 */
	private function read_revision_comparison( $compare_from = 0, $compare_to = 0 ) {
		require_once ABSPATH . 'wp-admin/includes/revision.php';
		return (string) wp_json_encode( wp_get_revision_ui_diff( $this->chart_id, $compare_from, $compare_to ? $compare_to : $this->chart_id ) );
	}

	/**
	 * A manual editor does not have the rows that its user cannot read. Its content does not replace them, and
	 * no upload of that user removes the post-type query. The content of a user who can read them is saved.
	 */
	public function test_manual_editor_does_not_replace_rows_that_its_user_cannot_read() {
		wp_set_current_user( $this->author_id );
		$saves = array(
			array( "x,y\nstring,number\nEdited cell,2", '' ),
			array( '', '' ),
			// A request that names the post-type query as its source brings other data too.
			array( "x,y\nstring,number\nEdited cell,2", Visualizer_Plugin::CF_SOURCE_FILTER ),
		);
		foreach ( $saves as list( $chart_data, $source ) ) {
			$this->save_text_editor( $chart_data, $source );
			$this->assertStringContainsString( self::PRIVATE_CELL, get_post_field( 'post_content', $this->chart_id, 'raw' ) );
			$this->assertSame( array( 'type' => 'post' ), get_post_meta( $this->chart_id, Visualizer_Plugin::CF_FILTER_CONFIG, true ) );
			$this->assertFalse( Visualizer_Module::can_read_chart_rows( $this->chart_id ) );
		}

		wp_set_current_user( $this->editor_id );
		$this->save_text_editor();
		$content = get_post_field( 'post_content', $this->chart_id, 'raw' );
		$this->assertStringContainsString( 'Edited cell', $content );
		$this->assertStringNotContainsString( self::PRIVATE_CELL, $content );
	}

	/**
	 * Save the text editor of the chart, as the current user.
	 *
	 * @param string $chart_data The content of the editor.
	 * @param string $source     The data source that the request names.
	 */
	private function save_text_editor( $chart_data = "x,y\nstring,number\nEdited cell,2", $source = '' ) {
		$_GET  = array(
			'nonce' => wp_create_nonce( 'visualizer-upload-data' ),
			'chart' => $this->chart_id,
		);
		// An earlier upload test can leave its file here, and a file comes before the editor content.
		$_FILES = array();
		$_POST = array(
			'chart_data'     => $chart_data,
			'chart_data_src' => $source,
			'editor-type'    => 'text',
		);
		ob_start();
		try {
			$this->_handleAjax( Visualizer_Plugin::ACTION_UPLOAD_DATA );
		} catch ( WPAjaxDieContinueException $e ) {
			// The handler ends the request after it answers.
		} catch ( WPAjaxDieStopException $e ) {
			// The handler ends the request after it answers.
		}
		ob_end_clean();
	}

	/**
	 * Read the REST field of the block editor.
	 *
	 * @return string
	 */
	private function read_block_field() {
		return (string) wp_json_encode( Visualizer_Gutenberg_Block::get_instance()->get_visualizer_data( array( 'id' => $this->chart_id ) ) );
	}

	/**
	 * Read the chart through the get-chart ability.
	 *
	 * @return string
	 */
	private function read_ability() {
		$module = Visualizer_Plugin::instance()->getModule( Visualizer_Module_Abilities::NAME );
		return (string) wp_json_encode( $module->executeGetChart( array( 'chart_id' => $this->chart_id ) ) );
	}

	/**
	 * Read the CSV export of the chart.
	 *
	 * @return string
	 */
	private function read_export() {
		$module = Visualizer_Plugin::instance()->getModule( Visualizer_Module_Chart::NAME );
		return (string) wp_json_encode( $module->_getDataAs( $this->chart_id, 'csv' ) );
	}

	/**
	 * Render the shortcode of the chart and read the charts that the front end collected for the page scripts.
	 *
	 * @return string
	 */
	private function read_shortcode() {
		do_shortcode( '[visualizer id="' . $this->chart_id . '"]' );

		$charts = new ReflectionProperty( Visualizer_Module_Frontend::class, '_charts' );
		$charts->setAccessible( true );
		$module = Visualizer_Plugin::instance()->getModule( Visualizer_Module_Frontend::NAME );
		$data   = (string) wp_json_encode( $charts->getValue( $module ) );
		$charts->setValue( $module, array() );
		return $data;
	}

	/**
	 * Open the chart editor and read its page.
	 *
	 * @return string
	 */
	private function read_chart_editor() {
		$_GET     = array(
			'chart' => $this->chart_id,
			'tab'   => 'settings',
			'nonce' => wp_create_nonce(),
		);
		$_REQUEST = $_GET;
		$this->_last_response = '';
		try {
			$this->_handleAjax( Visualizer_Plugin::ACTION_EDIT_CHART );
		} catch ( WPAjaxDieContinueException $e ) {
			// Expected after the page is printed.
			unset( $e );
		} catch ( WPAjaxDieStopException $e ) {
			unset( $e );
		}
		return $this->_last_response . $this->script_data();
	}

	/**
	 * Render the chart library and read the chart data that it gives to the page scripts.
	 *
	 * @return string
	 */
	private function read_library() {
		$_GET = array();
		ob_start();
		Visualizer_Plugin::instance()->getModule( Visualizer_Module_Admin::NAME )->renderLibraryPage();
		ob_end_clean();
		return $this->script_data();
	}

	/**
	 * Collect the data that the registered scripts get, and forget it for the next read.
	 *
	 * @return string
	 */
	private function script_data() {
		$data = '';
		foreach ( wp_scripts()->registered as $script ) {
			if ( ! empty( $script->extra['data'] ) ) {
				$data .= $script->extra['data'];
				unset( $script->extra['data'] );
			}
		}
		return $data;
	}

	/**
	 * A visitor can read each image in the uploads folder, so an unpublished chart with a post-type query gets no saved image.
	 */
	public function test_image_is_not_saved_for_an_unpublished_chart() {
		$module = Visualizer_Plugin::instance()->getModule( Visualizer_Module_Chart::NAME );
		$this->assertSame( 0, $module->save_chart_image( self::PNG, $this->chart_id ) );

		$image_id = $this->save_image_of_published_chart();
		$this->assertSame( 200, $this->read_image_as_visitor( $image_id ) );
	}

	/**
	 * The saved image is deleted when the chart is no longer published.
	 */
	public function test_image_is_deleted_when_the_chart_is_unpublished() {
		$image_id = $this->save_image_of_published_chart();
		$file     = get_attached_file( $image_id );
		wp_update_post(
			array(
				'ID'          => $this->chart_id,
				'post_status' => 'draft',
			)
		);

		$this->assertSame( 404, $this->read_image_as_visitor( $image_id ) );
		$this->assertFileDoesNotExist( $file );
		wp_set_current_user( $this->author_id );
		$this->assertStringNotContainsString( '<img', do_shortcode( '[visualizer id="' . $this->chart_id . '" use_image="yes"]' ) );
	}

	/**
	 * The saved image is deleted when an unpublished chart has both a post-type query and an image, in each order
	 * that a restored revision can bring them.
	 *
	 * @dataProvider meta_orders
	 *
	 * @param bool $query_first Whether the query comes before the image.
	 */
	public function test_image_is_deleted_when_an_unpublished_chart_gets_a_post_type_query( $query_first ) {
		// An empty query is no query. It is there, so the next write is an update.
		update_post_meta( $this->chart_id, Visualizer_Plugin::CF_FILTER_CONFIG, '' );
		$image_id = Visualizer_Plugin::instance()->getModule( Visualizer_Module_Chart::NAME )->save_chart_image( self::PNG, $this->chart_id );
		$this->assertSame( 200, $this->read_image_as_visitor( $image_id ) );

		if ( $query_first ) {
			update_post_meta( $this->chart_id, Visualizer_Plugin::CF_FILTER_CONFIG, array( 'type' => 'post' ) );
			add_post_meta( $this->chart_id, Visualizer_Plugin::CF_CHART_IMAGE, $image_id );
		} else {
			add_post_meta( $this->chart_id, Visualizer_Plugin::CF_CHART_IMAGE, $image_id );
			$this->assertSame( 200, $this->read_image_as_visitor( $image_id ) );
			update_post_meta( $this->chart_id, Visualizer_Plugin::CF_FILTER_CONFIG, array( 'type' => 'post' ) );
		}
		$this->assertSame( 404, $this->read_image_as_visitor( $image_id ) );
	}

	/**
	 * The orders of the query and the image.
	 *
	 * @return array<string, array{0: bool}>
	 */
	public function meta_orders() {
		return array(
			'query first' => array( true ),
			'image first' => array( false ),
		);
	}

	/**
	 * A query on a revision does not remove the image of its chart.
	 */
	public function test_query_of_a_revision_keeps_the_image_of_the_chart() {
		delete_post_meta( $this->chart_id, Visualizer_Plugin::CF_FILTER_CONFIG );
		$image_id = Visualizer_Plugin::instance()->getModule( Visualizer_Module_Chart::NAME )->save_chart_image( self::PNG, $this->chart_id );
		update_post_meta( $this->chart_id, Visualizer_Plugin::CF_CHART_IMAGE, $image_id );

		update_metadata( 'post', $this->create_revision( '2020-01-01 00:00:00', '' ), Visualizer_Plugin::CF_FILTER_CONFIG, array( 'type' => 'post' ) );
		$this->assertSame( $image_id, Visualizer_Module::get_chart_image_id( $this->chart_id ) );

		update_post_meta( $this->chart_id, Visualizer_Plugin::CF_FILTER_CONFIG, array( 'type' => 'post' ) );
		$this->assertSame( 0, Visualizer_Module::get_chart_image_id( $this->chart_id ) );
	}

	/**
	 * An image that WordPress did not delete keeps its meta, so the next change of the chart deletes it.
	 */
	public function test_image_that_is_not_deleted_keeps_its_meta() {
		$image_id = $this->save_image_of_published_chart();
		add_filter( 'pre_delete_attachment', '__return_false' );
		wp_update_post(
			array(
				'ID'          => $this->chart_id,
				'post_status' => 'draft',
			)
		);
		$this->assertSame( $image_id, Visualizer_Module::get_chart_image_id( $this->chart_id ) );

		remove_filter( 'pre_delete_attachment', '__return_false' );
		wp_update_post(
			array(
				'ID'          => $this->chart_id,
				'post_status' => 'pending',
			)
		);
		$this->assertSame( 404, $this->read_image_as_visitor( $image_id ) );
	}

	/**
	 * An XML-RPC method gives the chart only to a user who can read the rows.
	 *
	 * @dataProvider xmlrpc_methods
	 *
	 * @param string $method The method of the XML-RPC server.
	 * @param int[]  $order  The places of the blog, the user, the password, the chart and the fields in the arguments.
	 */
	public function test_xmlrpc_gives_rows_only_to_a_user_who_passes_the_rule( $method, $order ) {
		$this->create_revision( '2020-01-01 00:00:00', get_post_field( 'post_content', $this->chart_id, 'raw' ) );

		// The Author calls first: the rule must hold for the first call of a request.
		$this->assertStringNotContainsString( self::PRIVATE_CELL, $this->read_xmlrpc( $this->author_id, $method, $order ) );
		$this->assertStringContainsString( self::PRIVATE_CELL, $this->read_xmlrpc( $this->editor_id, $method, $order ) );
	}

	/**
	 * The XML-RPC methods that return the content of a post or of its revisions.
	 *
	 * @return array<string, array{0: string, 1: int[]}>
	 */
	public function xmlrpc_methods() {
		return array(
			'wp.getPost'         => array( 'wp_getPost', array( 0, 1, 2, 3, 4 ) ),
			'wp.getRevisions'    => array( 'wp_getRevisions', array( 0, 1, 2, 3, 4 ) ),
			'blogger.getPost'    => array( 'blogger_getPost', array( 0, 2, 3, 1, 4 ) ),
			'metaWeblog.getPost' => array( 'mw_getPost', array( 3, 1, 2, 0, 4 ) ),
		);
	}

	/**
	 * XML-RPC does not give the rows of an older revision with a post-type query after the chart got other data.
	 */
	public function test_xmlrpc_keeps_the_rows_of_an_older_revision() {
		$revision_id = $this->create_revision( '2020-01-01 00:00:00', get_post_field( 'post_content', $this->chart_id, 'raw' ) );
		update_metadata( 'post', $revision_id, Visualizer_Plugin::CF_FILTER_CONFIG, array( 'type' => 'post' ) );
		delete_post_meta( $this->chart_id, Visualizer_Plugin::CF_FILTER_CONFIG );

		$this->assertStringNotContainsString( self::PRIVATE_CELL, $this->read_xmlrpc( $this->author_id, 'wp_getRevisions', array( 0, 1, 2, 3, 4 ) ) );
		$this->assertStringContainsString( self::PRIVATE_CELL, $this->read_xmlrpc( $this->editor_id, 'wp_getRevisions', array( 0, 1, 2, 3, 4 ) ) );
	}

	/**
	 * Call an XML-RPC method for the chart.
	 *
	 * @param int    $user_id The user who calls.
	 * @param string $method  The method of the XML-RPC server.
	 * @param int[]  $order   The places of the blog, the user, the password, the chart and the fields in the arguments.
	 * @return string
	 */
	private function read_xmlrpc( $user_id, $method, $order ) {
		require_once ABSPATH . WPINC . '/class-IXR.php';
		require_once ABSPATH . WPINC . '/class-wp-xmlrpc-server.php';
		$args = array_combine( $order, array( 1, get_userdata( $user_id )->user_login, 'password', $this->chart_id, array( 'post' ) ) );
		ksort( $args );
		$server = new wp_xmlrpc_server();
		return (string) wp_json_encode( $server->$method( $args ) );
	}

	/**
	 * The sidebar of a pie chart builds the slice settings from the rows. A settings save of a user who cannot
	 * read the rows keeps the stored slices.
	 */
	public function test_settings_save_keeps_the_slices_for_a_user_who_cannot_read_the_rows() {
		$slices   = array( array( 'color' => '#111111' ) );
		$settings = get_post_meta( $this->chart_id, Visualizer_Plugin::CF_SETTINGS, true );
		update_post_meta( $this->chart_id, Visualizer_Plugin::CF_SETTINGS, array_merge( $settings, array( 'slices' => $slices ) ) );

		wp_set_current_user( $this->author_id );
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST                     = array( 'title' => 'Saved by the Author' );
		$this->read_chart_editor();
		$_SERVER['REQUEST_METHOD'] = 'GET';

		$saved = get_post_meta( $this->chart_id, Visualizer_Plugin::CF_SETTINGS, true );
		$this->assertSame( 'Saved by the Author', $saved['title'] );
		$this->assertSame( $slices, $saved['slices'] );
	}

	/**
	 * The upgrade deletes the image that an earlier version saved for an unpublished chart, once for each version.
	 */
	public function test_upgrade_deletes_the_image_of_an_unpublished_chart() {
		global $wpdb;
		$admin_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$image_id = $this->save_image_of_published_chart();
		// An earlier version kept the image after the status change.
		$wpdb->update( $wpdb->posts, array( 'post_status' => 'draft' ), array( 'ID' => $this->chart_id ) );
		clean_post_cache( $this->chart_id );
		$this->assertSame( 200, $this->read_image_as_visitor( $image_id ) );

		update_option( 'visualizer-upgraded', Visualizer_Plugin::VERSION );
		wp_set_current_user( $admin_id );
		Visualizer_Module_Upgrade::upgrade();
		$this->assertSame( 200, $this->read_image_as_visitor( $image_id ) );

		update_option( 'visualizer-upgraded', '4.0.0' );
		wp_set_current_user( $admin_id );
		Visualizer_Module_Upgrade::upgrade();
		$this->assertSame( 404, $this->read_image_as_visitor( $image_id ) );
		$this->assertSame( Visualizer_Plugin::VERSION, get_option( 'visualizer-upgraded' ) );
	}

	/**
	 * Publish the chart and save its image.
	 *
	 * @return int The attachment ID.
	 */
	private function save_image_of_published_chart() {
		wp_publish_post( $this->chart_id );
		$image_id = Visualizer_Plugin::instance()->getModule( Visualizer_Module_Chart::NAME )->save_chart_image( self::PNG, $this->chart_id );
		update_post_meta( $this->chart_id, Visualizer_Plugin::CF_CHART_IMAGE, $image_id );
		return $image_id;
	}

	/**
	 * Read the image through the media REST route, as a visitor.
	 *
	 * @param int $image_id The attachment ID.
	 * @return int The HTTP status.
	 */
	private function read_image_as_visitor( $image_id ) {
		wp_set_current_user( 0 );
		return rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/media/' . $image_id ) )->get_status();
	}
}

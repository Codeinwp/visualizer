<?php
/**
 * WordPress unit test plugin.
 *
 * @package     visualizer
 * @subpackage  Tests
 * @license     http://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       3.10.12
 */

/**
 * Test the AJAX functionality.
 */
class Test_Visualizer_Ajax extends WP_Ajax_UnitTestCase {

	/**
	 * Admin user ID.
	 *
	 * @var int
	 */
	private $admin_user_id;

	/**
	 * Contributor user ID.
	 *
	 * @var int
	 */
	private $contibutor_user_id;

	/**
	 * Subscriber user ID.
	 *
	 * @var int
	 */
	private $subscriber_user_id;

	/**
	 * Set up.
	 */
	public function setUp(): void {
		parent::setUp();
		$this->admin_user_id = $this->factory->user->create(
			array(
				'role' => 'administrator',
			)
		);
		wp_set_current_user( $this->admin_user_id );

		$this->contibutor_user_id = $this->factory->user->create(
			array(
				'role' => 'contributor',
			)
		);

		$this->subscriber_user_id = $this->factory->user->create(
			array(
				'role' => 'subscriber',
			)
		);

	}

	/**
	 * Test that the AI Builder URL import rejects local file paths.
	 */
	public function test_ai_builder_file_url_rejects_local_path() {
		wp_set_current_user( $this->contibutor_user_id );
		$chart_id = $this->factory->post->create(
			array(
				'post_type'   => Visualizer_Plugin::CPT_VISUALIZER,
				'post_status' => 'draft',
				'post_author' => $this->contibutor_user_id,
			)
		);
		$file = wp_tempnam( 'visualizer-local.csv' );
		file_put_contents( $file, "Label,Value\nstring,number\nSecret,42" );

		$_POST = array(
			'chart_id'   => $chart_id,
			'nonce'      => wp_create_nonce( 'visualizer-ai-upload-' . $chart_id ),
			'source_type' => 'file_url',
			'file_url'   => $file,
		);

		try {
			$this->_handleAjax( 'visualizer-ai-upload' );
		} catch ( WPAjaxDieContinueException $e ) {
			// Expected after wp_send_json_error().
		}
		wp_delete_file( $file );

		$response = json_decode( $this->_last_response );
		$this->assertFalse( $response->success );
		$this->assertSame( 'Invalid URL. Please check the URL and try again.', $response->data->message );
	}

	/**
	 * Test that saving chart settings sanitizes the stored settings meta.
	 */
	public function test_edit_chart_save_sanitizes_settings_meta() {
		wp_set_current_user( $this->admin_user_id );
		$chart_id = $this->factory->post->create(
			array(
				'post_type'   => Visualizer_Plugin::CPT_VISUALIZER,
				'post_status' => 'publish',
				'post_author' => $this->admin_user_id,
			)
		);
		add_post_meta( $chart_id, Visualizer_Plugin::CF_CHART_TYPE, 'line' );

		$original_request_method   = isset( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : null;
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_GET = array(
			'chart' => $chart_id,
			'tab'   => 'settings',
			'nonce' => wp_create_nonce(),
		);
		// No literal '<' so the payload survives the wp_strip_all_tags() pass at
		// the top of renderChartPages(); only sanitizeSettings() removes the
		// percent-encoded octets. This fails if the sanitizeSettings() call is
		// dropped from the save path.
		$_POST = array(
			'backend-title' => 'Chart %3Cscript%3E',
		);

		try {
			$this->_handleAjax( Visualizer_Plugin::ACTION_EDIT_CHART );
		} catch ( WPAjaxDieContinueException $e ) {
			// Expected.
		} finally {
			if ( null === $original_request_method ) {
				unset( $_SERVER['REQUEST_METHOD'] );
			} else {
				$_SERVER['REQUEST_METHOD'] = $original_request_method;
			}
		}

		$settings = get_post_meta( $chart_id, Visualizer_Plugin::CF_SETTINGS, true );
		$this->assertSame( 'Chart script', $settings['backend-title'] );
	}

	/**
	 * Test that a user cannot request an upload nonce for another user's chart.
	 */
	public function test_ai_builder_chart_nonce_requires_chart_edit_permission() {
		$chart_id = $this->factory->post->create(
			array(
				'post_type'   => Visualizer_Plugin::CPT_VISUALIZER,
				'post_status' => 'publish',
				'post_author' => $this->admin_user_id,
			)
		);
		wp_set_current_user( $this->contibutor_user_id );

		$_POST = array(
			'chart_id' => $chart_id,
			'nonce'    => wp_create_nonce( 'visualizer-ai-builder' ),
		);

		try {
			$this->_handleAjax( 'visualizer-ai-chart-nonce' );
		} catch ( WPAjaxDieContinueException $e ) {
			// Expected after wp_send_json_error().
		}

		$response = json_decode( $this->_last_response );
		$this->assertFalse( $response->success );
		$this->assertSame( 'Unauthorized.', $response->data->message );
	}

	/**
	 * Test that a user cannot upload data to another user's chart.
	 */
	public function test_ai_builder_upload_requires_chart_edit_permission() {
		$chart_id = $this->factory->post->create(
			array(
				'post_type'   => Visualizer_Plugin::CPT_VISUALIZER,
				'post_status' => 'publish',
				'post_author' => $this->admin_user_id,
			)
		);
		$original_content = get_post_field( 'post_content', $chart_id );
		wp_set_current_user( $this->contibutor_user_id );

		$_POST = array(
			'chart_id'   => $chart_id,
			'nonce'      => wp_create_nonce( 'visualizer-ai-upload-' . $chart_id ),
			'source_type' => 'csv_string',
			'csv_data'   => "Label,Value\nstring,number\nSecret,42",
		);

		try {
			$this->_handleAjax( 'visualizer-ai-upload' );
		} catch ( WPAjaxDieContinueException $e ) {
			// Expected after wp_send_json_error().
		}

		$response = json_decode( $this->_last_response );
		$this->assertFalse( $response->success );
		$this->assertSame( 'Unauthorized.', $response->data->message );
		$this->assertSame( $original_content, get_post_field( 'post_content', $chart_id ) );
	}

	/**
	 * Test that a chart author keeps access to their own published chart, which
	 * the edit_post meta capability alone denies for a contributor.
	 */
	public function test_ai_builder_allows_author_on_own_published_chart() {
		$chart_id = $this->factory->post->create(
			array(
				'post_type'   => Visualizer_Plugin::CPT_VISUALIZER,
				'post_status' => 'publish',
				'post_author' => $this->contibutor_user_id,
			)
		);
		wp_set_current_user( $this->contibutor_user_id );

		$_POST = array(
			'chart_id' => $chart_id,
			'nonce'    => wp_create_nonce( 'visualizer-ai-builder' ),
		);

		try {
			$this->_handleAjax( 'visualizer-ai-chart-nonce' );
		} catch ( WPAjaxDieContinueException $e ) {
			// Expected after wp_send_json_success().
		}

		$response = json_decode( $this->_last_response );
		$this->assertTrue( $response->success );
	}

	/**
	 * Test that the author bypass is bounded to charts: a post the user owns
	 * but which is not a chart must not be reachable through the AI Builder.
	 */
	public function test_ai_builder_rejects_own_post_that_is_not_a_chart() {
		$post_id = $this->factory->post->create(
			array(
				'post_type'   => 'post',
				'post_status' => 'draft',
				'post_author' => $this->contibutor_user_id,
			)
		);
		wp_set_current_user( $this->contibutor_user_id );

		$_POST = array(
			'chart_id' => $post_id,
			'nonce'    => wp_create_nonce( 'visualizer-ai-builder' ),
		);

		try {
			$this->_handleAjax( 'visualizer-ai-chart-nonce' );
		} catch ( WPAjaxDieContinueException $e ) {
			// Expected after wp_send_json_error().
		}

		$response = json_decode( $this->_last_response );
		$this->assertFalse( $response->success );
		$this->assertSame( 'Unauthorized.', $response->data->message );
	}

	/**
	 * Test that a started workflow is bound to the user who started it: the
	 * owner can poll its status, anybody else is rejected.
	 */
	public function test_ai_builder_binds_workflow_to_the_user_who_started_it() {
		$chart_id = $this->factory->post->create(
			array(
				'post_type'   => Visualizer_Plugin::CPT_VISUALIZER,
				'post_status' => 'draft',
				'post_author' => $this->contibutor_user_id,
			)
		);
		wp_set_current_user( $this->contibutor_user_id );

		$agents_response = function () {
			return array(
				'headers'  => array(),
				'cookies'  => array(),
				'body'     => wp_json_encode(
					array(
						'workflowId' => 'wf-test-1',
						'status'     => 'completed',
					)
				),
				'response' => array(
					'code'    => 200,
					'message' => 'OK',
				),
			);
		};
		add_filter( 'pre_http_request', $agents_response );

		try {
			$_POST = array(
				'chart_id' => $chart_id,
				'nonce'    => wp_create_nonce( 'visualizer-ai-builder' ),
				'series'   => '[{"label":"Label","type":"string"}]',
				'data'     => '[["A"]]',
			);
			try {
				$this->_handleAjax( 'visualizer-ai-generate' );
			} catch ( WPAjaxDieContinueException $e ) {
				// Expected after wp_send_json_success().
			}

			$response = json_decode( $this->_last_response );
			$this->assertTrue( $response->success );
			$this->assertSame( 'wf-test-1', $response->data->workflow_id );
			$this->assertSame( $this->contibutor_user_id, (int) get_transient( 'viz_ai_wf_wf-test-1' ) );

			// The owner can poll it. dieHandler() appends to _last_response, so
			// it has to be reset before each further call.
			$this->_last_response = '';
			$_POST                = array(
				'workflow_id' => 'wf-test-1',
				'nonce'       => wp_create_nonce( 'visualizer-ai-builder' ),
			);
			try {
				$this->_handleAjax( 'visualizer-ai-status' );
			} catch ( WPAjaxDieContinueException $e ) {
				// Expected after wp_send_json_success().
			}
			$response = json_decode( $this->_last_response );
			$this->assertTrue( $response->success );
			$this->assertSame( 'completed', $response->data->status );

			// Another user cannot.
			wp_set_current_user( $this->admin_user_id );
			$this->_last_response = '';
			$_POST                = array(
				'workflow_id' => 'wf-test-1',
				'nonce'       => wp_create_nonce( 'visualizer-ai-builder' ),
			);
			try {
				$this->_handleAjax( 'visualizer-ai-status' );
			} catch ( WPAjaxDieContinueException $e ) {
				// Expected after wp_send_json_error().
			}
			$response = json_decode( $this->_last_response );
			$this->assertFalse( $response->success );
			$this->assertSame( 'Unauthorized.', $response->data->message );
		} finally {
			remove_filter( 'pre_http_request', $agents_response );
			delete_transient( 'viz_ai_wf_wf-test-1' );
		}
	}

	/**
	 * Test that the AI Builder database query source requires a Pro license.
	 */
	public function test_ai_builder_db_query_requires_pro() {
		wp_set_current_user( $this->admin_user_id );
		$chart_id = $this->factory->post->create(
			array(
				'post_type'   => Visualizer_Plugin::CPT_VISUALIZER,
				'post_status' => 'draft',
				'post_author' => $this->admin_user_id,
			)
		);

		add_filter( 'visualizer_is_pro', '__return_false' );

		$_POST = array(
			'chart_id'    => $chart_id,
			'nonce'       => wp_create_nonce( 'visualizer-ai-upload-' . $chart_id ),
			'source_type' => 'db_query',
			'db_query'    => 'SELECT ID FROM ' . $GLOBALS['wpdb']->prefix . 'posts',
		);

		try {
			$this->_handleAjax( 'visualizer-ai-upload' );
		} catch ( WPAjaxDieContinueException $e ) {
			// Expected after wp_send_json_error().
		} finally {
			remove_filter( 'visualizer_is_pro', '__return_false' );
		}

		$response = json_decode( $this->_last_response );
		$this->assertFalse( $response->success );
		$this->assertSame( 'Action not allowed for this user.', $response->data->message );
	}

	/**
	 * Test that a non-super-admin cannot use the AI Builder database query
	 * source even with an active Pro license.
	 */
	public function test_ai_builder_db_query_requires_super_admin() {
		$this->enable_pro();
		wp_set_current_user( $this->contibutor_user_id );
		$chart_id = $this->factory->post->create(
			array(
				'post_type'   => Visualizer_Plugin::CPT_VISUALIZER,
				'post_status' => 'draft',
				'post_author' => $this->contibutor_user_id,
			)
		);

		$_POST = array(
			'chart_id'    => $chart_id,
			'nonce'       => wp_create_nonce( 'visualizer-ai-upload-' . $chart_id ),
			'source_type' => 'db_query',
			'db_query'    => 'SELECT ID FROM ' . $GLOBALS['wpdb']->prefix . 'posts',
		);

		try {
			$this->_handleAjax( 'visualizer-ai-upload' );
		} catch ( WPAjaxDieContinueException $e ) {
			// Expected after wp_send_json_error().
		} finally {
			remove_filter( 'visualizer_is_pro', '__return_true' );
		}

		$response = json_decode( $this->_last_response );
		$this->assertFalse( $response->success );
		$this->assertSame( 'Action not allowed for this user.', $response->data->message );
	}

	/**
	 * Test that a Pro super admin can use the AI Builder database query source.
	 */
	public function test_ai_builder_db_query_allows_pro_super_admin() {
		$this->enable_pro();
		wp_set_current_user( $this->admin_user_id );
		$chart_id = $this->factory->post->create(
			array(
				'post_type'   => Visualizer_Plugin::CPT_VISUALIZER,
				'post_status' => 'draft',
				'post_author' => $this->admin_user_id,
			)
		);

		global $wpdb;
		$_POST = array(
			'chart_id'    => $chart_id,
			'nonce'       => wp_create_nonce( 'visualizer-ai-upload-' . $chart_id ),
			'source_type' => 'db_query',
			'db_query'    => 'SELECT ID FROM ' . $wpdb->prefix . 'posts WHERE ID = ' . $chart_id,
		);

		try {
			$this->_handleAjax( 'visualizer-ai-upload' );
		} catch ( WPAjaxDieContinueException $e ) {
			// Expected after wp_send_json_success().
		} finally {
			remove_filter( 'visualizer_is_pro', '__return_true' );
		}

		$response = json_decode( $this->_last_response );
		$this->assertTrue( $response->success );
		$this->assertSame( 'Visualizer_Source_Query', get_post_meta( $chart_id, Visualizer_Plugin::CF_SOURCE, true ) );
	}

	/**
	 * Test the AJAX response for fetching the database data.
	 */
	public function test_ajax_response_get_query_data_valid_query() {
		$this->_setRole( 'administrator' );

		$this->enable_pro();

		$_GET['security'] = wp_create_nonce( Visualizer_Plugin::ACTION_FETCH_DB_DATA . Visualizer_Plugin::VERSION );

		global $wpdb;
		$_POST['params'] = array(
			'query' => 'SELECT * FROM ' . $wpdb->prefix . 'posts LIMIT 1',
			'chart_id' => 1,
		);
		try {
			// Trigger the AJAX action
			$this->_handleAjax( Visualizer_Plugin::ACTION_FETCH_DB_DATA );
		} catch ( WPAjaxDieContinueException $e ) {
			// We expected this, do nothing.
		}

		$response = json_decode( $this->_last_response );
		$this->assertIsObject( $response );
		$this->assertTrue( property_exists( $response, 'success' ) );
		$this->assertTrue( property_exists( $response, 'data' ) );
		$this->assertTrue( $response->success );
	}

	/**
	 * Test the AJAX response for fetching the database data with invalid query.
	 */
	public function test_ajax_response_get_query_data_invalid_query() {
		$this->_setRole( 'administrator' );

		$this->enable_pro();

		$_GET['security'] = wp_create_nonce( Visualizer_Plugin::ACTION_FETCH_DB_DATA . Visualizer_Plugin::VERSION );

		$_POST['params'] = array(
			'query' => "/**/UPDATE wp_options SET option_value='administrator' WHERE option_name='default_role' --",
			'chart_id' => 1,
		);
		try {
			// Trigger the AJAX action
			$this->_handleAjax( Visualizer_Plugin::ACTION_FETCH_DB_DATA );
		} catch ( WPAjaxDieContinueException $e ) {
			// We expected this, do nothing.
		}

		$response = json_decode( $this->_last_response );
		$this->assertIsObject( $response );
		$this->assertTrue( property_exists( $response, 'success' ) );
		$this->assertTrue( property_exists( $response, 'data' ) );
		$this->assertEquals( 'Only SELECT queries are allowed', $response->data->msg );
		$this->assertFalse( $response->success );
	}

	/**
	 * Test the AJAX response for fetching the database data with a valid query that uses columns that might get filtered.
	 */
	public function test_ajax_response_get_query_data_valid_query_with_filtered_columns() {
		$this->_setRole( 'administrator' );

		$this->enable_pro();

		$_GET['security'] = wp_create_nonce( Visualizer_Plugin::ACTION_FETCH_DB_DATA . Visualizer_Plugin::VERSION );

		$_POST['params'] = array(
			'query' => 'select date_create from wp_insert;',
			'chart_id' => 1,
		);
		try {
			// Trigger the AJAX action
			$this->_handleAjax( Visualizer_Plugin::ACTION_FETCH_DB_DATA );
		} catch ( WPAjaxDieContinueException $e ) {
			// We expected this, do nothing.
		}

		$response = json_decode( $this->_last_response );
		$this->assertIsObject( $response );
		$this->assertTrue( property_exists( $response, 'success' ) );
		$this->assertTrue( property_exists( $response, 'data' ) );
		$this->assertFalse( $response->success );
		$this->assertTrue( strpos( $response->data->msg, ".wp_insert' doesn't exist" ) !== false );
	}

	/**
	 * Test the AJAX response for fetching the database data with user capability.
	 */
	public function test_ajax_response_get_query_data_contributor_dissallow() {
		wp_set_current_user( $this->contibutor_user_id );
		$this->_setRole( 'contributor' );

		$_GET['security'] = wp_create_nonce( Visualizer_Plugin::ACTION_FETCH_DB_DATA . Visualizer_Plugin::VERSION );

		$_POST['params'] = array(
			'query' => "/**/UPDATE wp_options SET option_value='administrator' WHERE option_name='default_role' --",
			'chart_id' => 1,
		);
		try {
			// Trigger the AJAX action
			$this->_handleAjax( Visualizer_Plugin::ACTION_FETCH_DB_DATA );
		} catch ( WPAjaxDieContinueException $e ) {
			// We expected this, do nothing.
		}

		$response = json_decode( $this->_last_response );
		$this->assertIsObject( $response );
		$this->assertTrue( property_exists( $response, 'success' ) );
		$this->assertTrue( property_exists( $response, 'data' ) );
		$this->assertEquals( 'Action not allowed for this user.', $response->data->msg );
		$this->assertFalse( $response->success );
	}

	/**
	 * Test the AJAX response for fetching the database data with user capability.
	 */
	public function test_ajax_response_get_query_data_subcriber_dissallow() {
		wp_set_current_user( $this->subscriber_user_id );
		$this->_setRole( 'subscriber' );

		$_GET['security'] = wp_create_nonce( Visualizer_Plugin::ACTION_FETCH_DB_DATA . Visualizer_Plugin::VERSION );

		$_POST['params'] = array(
			'query' => "/**/UPDATE wp_options SET option_value='administrator' WHERE option_name='default_role' --",
			'chart_id' => 1,
		);
		try {
			// Trigger the AJAX action
			$this->_handleAjax( Visualizer_Plugin::ACTION_FETCH_DB_DATA );
		} catch ( WPAjaxDieContinueException $e ) {
			// We expected this, do nothing.
		}

		$response = json_decode( $this->_last_response );
		$this->assertIsObject( $response );
		$this->assertTrue( property_exists( $response, 'success' ) );
		$this->assertTrue( property_exists( $response, 'data' ) );
		$this->assertEquals( 'Action not allowed for this user.', $response->data->msg );
		$this->assertFalse( $response->success );
	}

	/**
	 * Test the AJAX response for fetching the database data with invalid query.
	 */
	public function test_ajax_response_get_query_data_invalid_query_subquery() {
		$this->_setRole( 'administrator' );

		$this->enable_pro();

		$_GET['security'] = wp_create_nonce( Visualizer_Plugin::ACTION_FETCH_DB_DATA . Visualizer_Plugin::VERSION );

		$_POST['params'] = array(
			'query' => "UPDATE wp_options SET option_value = ( SELECT role_name FROM role_configurations WHERE condition = 'specific_condition' LIMIT 1 )WHERE option_name = 'default_role';",
			'chart_id' => 1,
		);
		try {
			// Trigger the AJAX action
			$this->_handleAjax( Visualizer_Plugin::ACTION_FETCH_DB_DATA );
		} catch ( WPAjaxDieContinueException $e ) {
			// We expected this, do nothing.
		}

		$response = json_decode( $this->_last_response );
		$this->assertIsObject( $response );
		$this->assertTrue( property_exists( $response, 'success' ) );
		$this->assertTrue( property_exists( $response, 'data' ) );
		$this->assertEquals( 'Only SELECT queries are allowed', $response->data->msg );
		$this->assertFalse( $response->success );
	}

	/**
	 * Test the AJAX response for fetching the database data with invalid query.
	 */
	public function test_ajax_response_get_query_data_invalid_query_comment() {
		$this->_setRole( 'administrator' );

		$this->enable_pro();

		$_GET['security'] = wp_create_nonce( Visualizer_Plugin::ACTION_FETCH_DB_DATA . Visualizer_Plugin::VERSION );

		$_POST['params'] = array(
			'query' => "/* SELECT */ REPLACE INTO wp_options ( option_name, option_value ) VALUES ( 'default_role', 'contributor' )",
			'chart_id' => 1,
		);
		try {
			// Trigger the AJAX action
			$this->_handleAjax( Visualizer_Plugin::ACTION_FETCH_DB_DATA );
		} catch ( WPAjaxDieContinueException $e ) {
			// We expected this, do nothing.
		}

		$response = json_decode( $this->_last_response );
		$this->assertIsObject( $response );
		$this->assertTrue( property_exists( $response, 'success' ) );
		$this->assertTrue( property_exists( $response, 'data' ) );
		$this->assertEquals( 'Only SELECT queries are allowed', $response->data->msg );
		$this->assertFalse( $response->success );
	}

	/**
	 * Test the query stripping of comments.
	 */
	public function test_sql_comment_strip() {
		$source = new Visualizer_Source_Query( "SELECT * FROM test_table /* WHERE post_type = 'post' */");
		$this->assertEquals( 'SELECT * FROM test_table', $source->get_query() );

		$source = new Visualizer_Source_Query( "SELECT * FROM test_table -- WHERE post_type = 'post'");
		$this->assertEquals( 'SELECT * FROM test_table', $source->get_query() );

		$source = new Visualizer_Source_Query( "/* SELECT */ DELETE * FROM test_table /* WHERE post_type = 'post' */");
		$this->assertEquals( 'DELETE * FROM test_table', $source->get_query() );
	}

	/**
	 * Test Save Query not allowed for subscriber.
	 */
	public function test_sql_save_chart_subscriber() {
		$this->_setRole( 'subscriber' );

		$_GET['security'] = wp_create_nonce( Visualizer_Plugin::ACTION_SAVE_DB_QUERY . Visualizer_Plugin::VERSION );
		$_GET['chart']    = '1';

		$_POST['params'] = array(
			'query' => 'SELECT * FROM wp_posts LIMIT 1',
		);
		try {
			// Trigger the AJAX action
			$this->_handleAjax( Visualizer_Plugin::ACTION_SAVE_DB_QUERY );
		} catch ( WPAjaxDieContinueException $e ) {
			// We expected this, do nothing.
		}

		$response = json_decode( $this->_last_response );
		$this->assertIsObject( $response );
		$this->assertTrue( property_exists( $response, 'success' ) );
		$this->assertTrue( property_exists( $response, 'data' ) );
		$this->assertEquals( 'Action not allowed for this user.', $response->data->msg );
		$this->assertFalse( $response->success );
	}

	/**
	 * Test Save Query not allowed if not pro.
	 */
	public function test_sql_save_chart_admin() {
		wp_set_current_user( $this->admin_user_id );
		$this->_setRole( 'administrator' );

		$_GET['security'] = wp_create_nonce( Visualizer_Plugin::ACTION_SAVE_DB_QUERY . Visualizer_Plugin::VERSION );
		$_GET['chart']    = '1';

		$_POST['params'] = array(
			'query' => 'SELECT * FROM wp_posts LIMIT 1',
		);
		try {
			// Trigger the AJAX action
			$this->_handleAjax( Visualizer_Plugin::ACTION_SAVE_DB_QUERY );
		} catch ( WPAjaxDieContinueException $e ) {
			// We expected this, do nothing.
		}

		$response = json_decode( $this->_last_response );
		$this->assertIsObject( $response );
		$this->assertTrue( property_exists( $response, 'success' ) );
		$this->assertTrue( property_exists( $response, 'data' ) );
		$this->assertEquals( 'Feature is not available.', $response->data->msg );
		$this->assertFalse( $response->success );
	}

	/**
	 * JSON get-roots must be denied for users without `edit_posts` (issue #591 access-control fix).
	 */
	public function test_json_get_roots_denied_for_subscriber() {
		wp_set_current_user( $this->subscriber_user_id );
		$this->_setRole( 'subscriber' );

		$_GET['security'] = wp_create_nonce( Visualizer_Plugin::ACTION_JSON_GET_ROOTS . Visualizer_Plugin::VERSION );
		$_POST['params']  = array(
			'url'    => 'http://127.0.0.1:9999/latest/meta-data/',
			'method' => 'GET',
		);

		try {
			$this->_handleAjax( Visualizer_Plugin::ACTION_JSON_GET_ROOTS );
		} catch ( WPAjaxDieContinueException $e ) {
			// We expected this, do nothing.
		}

		$response = json_decode( $this->_last_response );
		$this->assertIsObject( $response );
		$this->assertFalse( $response->success );
		$this->assertEquals( 'You do not have permission to perform this action.', $response->data->msg );
	}

	/**
	 * JSON get-data must be denied for users without `edit_posts` (issue #591 access-control fix).
	 */
	public function test_json_get_data_denied_for_subscriber() {
		wp_set_current_user( $this->subscriber_user_id );
		$this->_setRole( 'subscriber' );

		$_GET['security'] = wp_create_nonce( Visualizer_Plugin::ACTION_JSON_GET_DATA . Visualizer_Plugin::VERSION );
		$_POST['params']  = array(
			'url'    => 'http://127.0.0.1:9999/',
			'method' => 'GET',
			'chart'  => 1,
		);

		try {
			$this->_handleAjax( Visualizer_Plugin::ACTION_JSON_GET_DATA );
		} catch ( WPAjaxDieContinueException $e ) {
			// We expected this, do nothing.
		}

		$response = json_decode( $this->_last_response );
		$this->assertIsObject( $response );
		$this->assertFalse( $response->success );
		$this->assertEquals( 'You do not have permission to perform this action.', $response->data->msg );
	}

	/**
	 * JSON get-data admits a user who can edit the chart (issue #591 access-control fix).
	 */
	public function test_json_get_data_allows_editor_for_editable_chart() {
		$chart_id = $this->factory->post->create(
			array(
				'post_type'   => Visualizer_Plugin::CPT_VISUALIZER,
				'post_author' => $this->admin_user_id,
			)
		);
		$this->_setRole( 'editor' );

		$filter = function () {
			return array(
				'headers'  => array(),
				'body'     => wp_json_encode( array( array( 'name' => 'a', 'value' => 1 ), array( 'name' => 'b', 'value' => 2 ) ) ),
				'response' => array( 'code' => 200, 'message' => '' ),
				'cookies'  => array(),
				'filename' => null,
			);
		};
		add_filter( 'pre_http_request', $filter );

		$_GET['security'] = wp_create_nonce( Visualizer_Plugin::ACTION_JSON_GET_DATA . Visualizer_Plugin::VERSION );
		$_POST['params']  = array(
			'url'    => 'http://93.184.216.34/data.json',
			'method' => 'GET',
			'chart'  => $chart_id,
			'root'   => 'root',
		);

		try {
			$this->_handleAjax( Visualizer_Plugin::ACTION_JSON_GET_DATA );
		} catch ( WPAjaxDieContinueException $e ) {
			// We expected this, do nothing.
		}
		remove_filter( 'pre_http_request', $filter );

		$response = json_decode( $this->_last_response );
		$this->assertIsObject( $response );
		$this->assertTrue( $response->success );
	}

	/**
	 * JSON get-data dies for a chart the user cannot edit (issue #591 access-control fix).
	 */
	public function test_json_get_data_denied_for_chart_user_cannot_edit() {
		$chart_id = $this->factory->post->create(
			array(
				'post_type'   => Visualizer_Plugin::CPT_VISUALIZER,
				'post_author' => $this->admin_user_id,
			)
		);
		$this->_setRole( 'contributor' );

		$requests = 0;
		$filter   = function ( $preempt ) use ( &$requests ) {
			$requests++;
			return $preempt;
		};
		add_filter( 'pre_http_request', $filter );

		$_GET['security'] = wp_create_nonce( Visualizer_Plugin::ACTION_JSON_GET_DATA . Visualizer_Plugin::VERSION );
		$_POST['params']  = array(
			'url'    => 'http://93.184.216.34/data.json',
			'method' => 'GET',
			'chart'  => $chart_id,
		);

		try {
			$this->_handleAjax( Visualizer_Plugin::ACTION_JSON_GET_DATA );
			$this->fail( 'Expected the request to die for a chart the user cannot edit.' );
		} catch ( WPAjaxDieStopException $e ) {
			$this->assertSame( '', $e->getMessage() );
		}
		remove_filter( 'pre_http_request', $filter );

		$this->assertSame( 0, $requests );
	}

	/**
	 * A contributor may use JSON import, but link-local destinations are blocked before transport.
	 */
	public function test_json_get_roots_blocks_link_local_for_contributor() {
		wp_set_current_user( $this->contibutor_user_id );
		$this->_setRole( 'contributor' );

		$requests = 0;
		$filter   = function ( $preempt ) use ( &$requests ) {
			$requests++;
			return $preempt;
		};
		add_filter( 'pre_http_request', $filter );

		$_GET['security'] = wp_create_nonce( Visualizer_Plugin::ACTION_JSON_GET_ROOTS . Visualizer_Plugin::VERSION );
		$_POST['params']  = array(
			'url'    => 'http://169.254.169.254/latest/meta-data/',
			'method' => 'GET',
		);

		try {
			$this->_handleAjax( Visualizer_Plugin::ACTION_JSON_GET_ROOTS );
		} catch ( WPAjaxDieContinueException $e ) {
			// We expected this, do nothing.
		}
		remove_filter( 'pre_http_request', $filter );

		$response = json_decode( $this->_last_response );
		$this->assertIsObject( $response );
		$this->assertFalse( $response->success );
		$this->assertSame( 0, $requests );
	}

	/**
	 * JSON get-roots refuses a host written with a trailing dot for a contributor.
	 */
	public function test_json_get_roots_refuses_trailing_dot_host_for_contributor() {
		wp_set_current_user( $this->contibutor_user_id );
		$this->_setRole( 'contributor' );

		$requests = 0;
		$filter   = function () use ( &$requests ) {
			$requests++;
			return array(
				'headers'  => array(),
				'body'     => '{"root":{"items":[{"name":"a"}]}}',
				'response' => array(
					'code'    => 200,
					'message' => 'OK',
				),
				'cookies'  => array(),
				'filename' => null,
			);
		};
		add_filter( 'pre_http_request', $filter );

		$_GET['security'] = wp_create_nonce( Visualizer_Plugin::ACTION_JSON_GET_ROOTS . Visualizer_Plugin::VERSION );
		$_POST['params']  = array(
			'url'    => 'http://93.184.216.34.:8080/x.json',
			'method' => 'GET',
		);

		try {
			$this->_handleAjax( Visualizer_Plugin::ACTION_JSON_GET_ROOTS );
		} catch ( WPAjaxDieContinueException $e ) {
			// We expected this, do nothing.
		}
		remove_filter( 'pre_http_request', $filter );

		$response = json_decode( $this->_last_response );
		$this->assertIsObject( $response );
		$this->assertFalse( $response->success );
		$this->assertSame( 0, $requests );
	}

	/**
	 * Chart authorization validates both the object type and meta capability.
	 */
	public function test_chart_authorization_is_object_specific() {
		$own_chart   = $this->create_chart_for_user( $this->contibutor_user_id, 'publish' );
		$other_chart = $this->create_chart_for_user( $this->admin_user_id );
		$regular_post = $this->factory->post->create(
			array(
				'post_author' => $this->contibutor_user_id,
			)
		);
		wp_set_current_user( $this->contibutor_user_id );

		$this->assertTrue( Visualizer_Module::can_edit_chart( $own_chart ) );
		$this->assertFalse( Visualizer_Module::can_edit_chart( $other_chart ) );
		$this->assertFalse( Visualizer_Module::can_edit_chart( $regular_post ) );
		$this->assertFalse( Visualizer_Module::can_edit_chart( PHP_INT_MAX ) );
	}

	/**
	 * The chart editor rejects another user's chart before saving settings.
	 */
	public function test_edit_chart_denied_for_chart_user_cannot_edit() {
		$chart_id = $this->create_chart_for_user( $this->admin_user_id );
		$original = array( 'title' => 'Original' );
		update_post_meta( $chart_id, Visualizer_Plugin::CF_SETTINGS, $original );
		wp_set_current_user( $this->contibutor_user_id );
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_GET = array(
			'chart' => $chart_id,
			'tab'   => 'settings',
			'nonce' => wp_create_nonce(),
		);
		$_POST = array(
			'title' => 'Overwritten',
			'save'  => 1,
		);

		try {
			$this->_handleAjax( Visualizer_Plugin::ACTION_EDIT_CHART );
			$this->fail( 'Expected the request to die for a chart the user cannot edit.' );
		} catch ( WPAjaxDieStopException $e ) {
			$this->assertStringContainsString( 'permission', $e->getMessage() );
		}
		$_SERVER['REQUEST_METHOD'] = 'GET';

		$this->assertSame( $original, get_post_meta( $chart_id, Visualizer_Plugin::CF_SETTINGS, true ) );
	}

	/**
	 * Chart editors cannot update the site-wide map API key.
	 */
	public function test_edit_chart_map_api_key_requires_manage_options() {
		$chart_id = $this->create_chart_for_user( $this->contibutor_user_id );
		add_post_meta( $chart_id, Visualizer_Plugin::CF_CHART_TYPE, 'line' );
		update_option( 'visualizer-map-api-key', 'original-key' );
		wp_set_current_user( $this->contibutor_user_id );
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_GET = array(
			'chart' => $chart_id,
			'tab'   => 'settings',
			'nonce' => wp_create_nonce(),
		);
		$_POST = array(
			'map_api_key' => 'attacker-key',
			'save'        => 1,
		);

		try {
			$this->_handleAjax( Visualizer_Plugin::ACTION_EDIT_CHART );
		} catch ( WPAjaxDieContinueException $e ) {
			// Expected when the editor response completes.
		}
		$_SERVER['REQUEST_METHOD'] = 'GET';

		$this->assertSame( 'original-key', get_option( 'visualizer-map-api-key' ) );
	}

	/**
	 * Contributors only receive charts they own from the library endpoint.
	 */
	public function test_get_charts_only_lists_editable_scope_for_contributor() {
		$own_chart   = $this->create_chart_for_user( $this->contibutor_user_id, 'publish' );
		$other_chart = $this->create_chart_for_user( $this->admin_user_id, 'publish' );
		wp_set_current_user( $this->contibutor_user_id );
		$_GET = array(
			'nonce' => wp_create_nonce( Visualizer_Plugin::ACTION_GET_CHARTS ),
		);

		try {
			$this->_handleAjax( Visualizer_Plugin::ACTION_GET_CHARTS );
		} catch ( WPAjaxDieContinueException $e ) {
			// Expected after the JSON response.
		}

		$response  = json_decode( $this->_last_response, true );
		$chart_ids = wp_list_pluck( $response['data'], 'id' );
		$this->assertTrue( $response['success'] );
		$this->assertContains( $own_chart, $chart_ids );
		$this->assertNotContains( $other_chart, $chart_ids );
	}

	/**
	 * Request params the chart library reads the chart type filter from.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function chart_type_filter_param_provider(): array {
		return array(
			'search box'  => array( 's' ),
			'media modal' => array( 'filter' ),
		);
	}

	/**
	 * The chart library filters by the requested chart type.
	 *
	 * @dataProvider chart_type_filter_param_provider
	 *
	 * @param string $param Request param carrying the chart type.
	 */
	public function test_get_charts_filters_by_chart_type( string $param ): void {
		$this->create_chart_for_user( $this->admin_user_id, 'publish' );
		$pie_chart = $this->create_chart_for_user( $this->admin_user_id, 'publish' );
		update_post_meta( $pie_chart, Visualizer_Plugin::CF_CHART_TYPE, 'pie' );
		$_GET = array(
			'nonce' => wp_create_nonce( Visualizer_Plugin::ACTION_GET_CHARTS ),
			$param  => 'pie',
		);

		try {
			$this->_handleAjax( Visualizer_Plugin::ACTION_GET_CHARTS );
		} catch ( WPAjaxDieContinueException $e ) {
			// Expected after the JSON response.
		}

		$response = json_decode( $this->_last_response, true );
		$this->assertTrue( $response['success'] );
		$this->assertSame( array( $pie_chart ), wp_list_pluck( $response['data'], 'id' ) );
	}

	/**
	 * A valid nonce does not permit deleting another user's chart.
	 */
	public function test_delete_chart_denied_for_chart_user_cannot_delete() {
		$chart_id = $this->create_chart_for_user( $this->admin_user_id );
		wp_set_current_user( $this->contibutor_user_id );
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST = array(
			'chart' => $chart_id,
			'nonce' => wp_create_nonce(),
		);

		try {
			$this->_handleAjax( Visualizer_Plugin::ACTION_DELETE_CHART );
		} catch ( WPAjaxDieContinueException $e ) {
			// Expected after the JSON response.
		}
		$_SERVER['REQUEST_METHOD'] = 'GET';

		$response = json_decode( $this->_last_response );
		$this->assertFalse( $response->success );
		$this->assertNotNull( get_post( $chart_id ) );
	}

	/**
	 * A contributor may delete their own published chart.
	 */
	public function test_delete_chart_allows_owner_without_delete_published_posts() {
		$chart_id = $this->create_chart_for_user( $this->contibutor_user_id, 'publish' );
		wp_set_current_user( $this->contibutor_user_id );
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST = array(
			'chart' => $chart_id,
			'nonce' => wp_create_nonce(),
		);

		try {
			$this->_handleAjax( Visualizer_Plugin::ACTION_DELETE_CHART );
		} catch ( WPAjaxDieContinueException $e ) {
			// Expected after the JSON response.
		}
		$_SERVER['REQUEST_METHOD'] = 'GET';

		$response = json_decode( $this->_last_response );
		$this->assertTrue( $response->success );
		$this->assertNull( get_post( $chart_id ) );
	}

	/**
	 * A valid nonce does not permit cloning another user's chart.
	 */
	public function test_clone_chart_denied_for_chart_user_cannot_edit() {
		$chart_id = $this->create_chart_for_user( $this->admin_user_id );
		wp_set_current_user( $this->contibutor_user_id );
		$_GET = array(
			'chart' => $chart_id,
			'nonce' => wp_create_nonce( Visualizer_Plugin::ACTION_CLONE_CHART ),
		);
		$before = wp_count_posts( Visualizer_Plugin::CPT_VISUALIZER )->draft;

		try {
			$this->_handleAjax( Visualizer_Plugin::ACTION_CLONE_CHART );
			$this->fail( 'Expected the request to die for a chart the user cannot edit.' );
		} catch ( WPAjaxDieStopException $e ) {
			// cloneChart() ends with wp_die() in the test environment when denied.
		} catch ( WPAjaxDieContinueException $e ) {
			// Expected when the handler ends normally.
		}

		$this->assertSame( $before, wp_count_posts( Visualizer_Plugin::CPT_VISUALIZER )->draft );
	}

	/**
	 * A user cannot alter another user's JSON refresh schedule.
	 */
	public function test_json_schedule_denied_for_chart_user_cannot_edit() {
		$chart_id = $this->create_chart_for_user( $this->admin_user_id );
		wp_set_current_user( $this->contibutor_user_id );
		$_POST = array(
			'chart'    => $chart_id,
			'time'     => 12,
			'security' => wp_create_nonce( Visualizer_Plugin::ACTION_JSON_SET_SCHEDULE . Visualizer_Plugin::VERSION ),
		);

		try {
			$this->_handleAjax( Visualizer_Plugin::ACTION_JSON_SET_SCHEDULE );
		} catch ( WPAjaxDieContinueException $e ) {
			// Expected after the JSON response.
		}

		$response = json_decode( $this->_last_response );
		$this->assertFalse( $response->success );
		$this->assertSame( '', get_post_meta( $chart_id, Visualizer_Plugin::CF_JSON_SCHEDULE, true ) );
	}

	/**
	 * A chart editor without report access cannot schedule a WooCommerce report import.
	 */
	public function test_woocommerce_json_schedule_denied_without_report_capability() {
		$this->enable_pro();
		$chart_id = $this->create_chart_for_user( $this->contibutor_user_id );
		wp_set_current_user( $this->contibutor_user_id );
		$_POST = array(
			'chart'                 => $chart_id,
			'time'                  => 12,
			'is_woocommerce_report' => 'true',
			'security'              => wp_create_nonce( Visualizer_Plugin::ACTION_JSON_SET_SCHEDULE . Visualizer_Plugin::VERSION ),
		);

		try {
			$this->_handleAjax( Visualizer_Plugin::ACTION_JSON_SET_SCHEDULE );
		} catch ( WPAjaxDieContinueException $e ) {
			// Expected after the JSON response.
		}

		$response = json_decode( $this->_last_response );
		$this->assertFalse( $response->success );
		$this->assertSame( '', get_post_meta( $chart_id, Visualizer_Plugin::CF_WOOCOMMERCE_REPORT_USER, true ) );
	}

	/**
	 * A report-capable chart editor can authorize future scheduled imports.
	 */
	public function test_woocommerce_json_schedule_records_authorizing_user() {
		$this->enable_pro();
		$chart_id = $this->create_chart_for_user( $this->admin_user_id );
		wp_set_current_user( $this->admin_user_id );
		wp_get_current_user()->add_cap( 'view_woocommerce_reports' );
		$this->assertTrue( current_user_can( 'view_woocommerce_reports' ) );
		$_POST = array(
			'chart'                 => $chart_id,
			'time'                  => 12,
			'is_woocommerce_report' => 'true',
			'security'              => wp_create_nonce( Visualizer_Plugin::ACTION_JSON_SET_SCHEDULE . Visualizer_Plugin::VERSION ),
		);

		try {
			$this->_handleAjax( Visualizer_Plugin::ACTION_JSON_SET_SCHEDULE );
		} catch ( WPAjaxDieContinueException $e ) {
			// Expected after the JSON response.
		}

		$response = json_decode( $this->_last_response );
		$this->assertTrue( $response->success, $this->_last_response );
		$this->assertSame( $this->admin_user_id, (int) get_post_meta( $chart_id, Visualizer_Plugin::CF_WOOCOMMERCE_REPORT_USER, true ) );
	}

	/**
	 * Switching a chart to another JSON source keeps the recorded report user.
	 */
	public function test_json_schedule_for_other_source_keeps_report_user() {
		$this->enable_pro();
		$chart_id = $this->create_chart_for_user( $this->admin_user_id );
		update_post_meta( $chart_id, Visualizer_Plugin::CF_IS_WOOCOMMERCE_SOURCE, true );
		update_post_meta( $chart_id, Visualizer_Plugin::CF_WOOCOMMERCE_REPORT_USER, $this->admin_user_id );
		wp_set_current_user( $this->admin_user_id );
		wp_get_current_user()->add_cap( 'view_woocommerce_reports' );
		$_POST = array(
			'chart'                 => $chart_id,
			'time'                  => 12,
			'is_woocommerce_report' => 'false',
			'security'              => wp_create_nonce( Visualizer_Plugin::ACTION_JSON_SET_SCHEDULE . Visualizer_Plugin::VERSION ),
		);

		try {
			$this->_handleAjax( Visualizer_Plugin::ACTION_JSON_SET_SCHEDULE );
		} catch ( WPAjaxDieContinueException $e ) {
			// Expected after the JSON response.
		}

		$this->assertSame( '', get_post_meta( $chart_id, Visualizer_Plugin::CF_IS_WOOCOMMERCE_SOURCE, true ) );
		$this->assertSame( $this->admin_user_id, (int) get_post_meta( $chart_id, Visualizer_Plugin::CF_WOOCOMMERCE_REPORT_USER, true ) );
	}

	/**
	 * Saving a new JSON endpoint makes the saving user the chart's report user.
	 */
	public function test_json_source_change_records_saving_user() {
		$chart_id = $this->create_chart_for_user( $this->admin_user_id );
		update_post_meta( $chart_id, Visualizer_Plugin::CF_JSON_URL, 'https://example.com/old.json' );
		update_post_meta( $chart_id, Visualizer_Plugin::CF_WOOCOMMERCE_REPORT_USER, $this->admin_user_id );
		$editor_id = $this->factory->user->create( array( 'role' => 'editor' ) );
		wp_set_current_user( $editor_id );

		$this->handle_json_set_data( $chart_id, array( 'url' => 'https://example.com/new.json' ) );

		$this->assertSame( 'https://example.com/new.json', get_post_meta( $chart_id, Visualizer_Plugin::CF_JSON_URL, true ) );
		$this->assertSame( $editor_id, (int) get_post_meta( $chart_id, Visualizer_Plugin::CF_WOOCOMMERCE_REPORT_USER, true ) );
	}

	/**
	 * Saving the same JSON endpoint again keeps the recorded report user.
	 */
	public function test_json_source_resave_keeps_report_user() {
		$chart_id = $this->create_chart_for_user( $this->admin_user_id );
		update_post_meta( $chart_id, Visualizer_Plugin::CF_JSON_URL, 'https://example.com/data.json' );
		update_post_meta( $chart_id, Visualizer_Plugin::CF_WOOCOMMERCE_REPORT_USER, $this->admin_user_id );
		wp_set_current_user( $this->factory->user->create( array( 'role' => 'editor' ) ) );

		$this->handle_json_set_data( $chart_id, array( 'url' => 'https://example.com/data.json' ) );

		$this->assertSame( $this->admin_user_id, (int) get_post_meta( $chart_id, Visualizer_Plugin::CF_WOOCOMMERCE_REPORT_USER, true ) );
	}

	/**
	 * Restoring a revision keeps the recorded report user.
	 */
	public function test_revision_restore_keeps_report_user() {
		$chart_id = $this->create_chart_for_user( $this->admin_user_id );
		update_post_meta( $chart_id, Visualizer_Plugin::CF_JSON_URL, 'https://example.com/data.json' );
		update_post_meta( $chart_id, Visualizer_Plugin::CF_WOOCOMMERCE_REPORT_USER, $this->admin_user_id );
		$revision_id = $this->factory->post->create(
			array(
				'post_type'   => 'revision',
				'post_parent' => $chart_id,
				'post_status' => 'inherit',
			)
		);
		add_metadata( 'post', $revision_id, Visualizer_Plugin::CF_JSON_URL, 'https://example.com/data.json' );
		add_metadata( 'post', $revision_id, Visualizer_Plugin::CF_WOOCOMMERCE_REPORT_USER, $this->admin_user_id );
		$editor_id = $this->factory->user->create( array( 'role' => 'editor' ) );
		wp_set_current_user( $editor_id );

		( new Visualizer_Module_Admin( Visualizer_Plugin::instance() ) )->restoreRevision( $chart_id, $revision_id );

		$this->assertSame( $this->admin_user_id, (int) get_post_meta( $chart_id, Visualizer_Plugin::CF_WOOCOMMERCE_REPORT_USER, true ) );
	}

	/**
	 * A cloned chart does not carry the original chart's report user.
	 */
	public function test_clone_does_not_copy_report_user() {
		$chart_id = $this->create_chart_for_user( $this->admin_user_id );
		update_post_meta( $chart_id, Visualizer_Plugin::CF_JSON_URL, 'https://example.com/data.json' );
		update_post_meta( $chart_id, Visualizer_Plugin::CF_WOOCOMMERCE_REPORT_USER, $this->admin_user_id );
		$editor_id = $this->factory->user->create( array( 'role' => 'editor' ) );
		wp_set_current_user( $editor_id );
		$_GET = array(
			'nonce' => wp_create_nonce( Visualizer_Plugin::ACTION_CLONE_CHART ),
			'chart' => $chart_id,
		);

		try {
			$this->_handleAjax( Visualizer_Plugin::ACTION_CLONE_CHART );
		} catch ( WPAjaxDieContinueException $e ) {
			// Expected after the redirect.
		} catch ( WPAjaxDieStopException $e ) {
			// Expected after the redirect.
		}

		$clones = get_posts(
			array(
				'post_type'   => Visualizer_Plugin::CPT_VISUALIZER,
				'post_status' => 'any',
				'author'      => $editor_id,
				'fields'      => 'ids',
			)
		);
		$this->assertCount( 1, $clones );
		$this->assertSame( 'https://example.com/data.json', get_post_meta( $clones[0], Visualizer_Plugin::CF_JSON_URL, true ) );
		$this->assertSame( '', get_post_meta( $clones[0], Visualizer_Plugin::CF_WOOCOMMERCE_REPORT_USER, true ) );
	}

	/**
	 * A translated copy of a chart does not carry the original chart's report user.
	 */
	public function test_translation_copy_does_not_copy_report_user() {
		$chart_id = $this->create_chart_for_user( $this->admin_user_id );
		update_post_meta( $chart_id, Visualizer_Plugin::CF_JSON_URL, 'https://example.com/data.json' );
		update_post_meta( $chart_id, Visualizer_Plugin::CF_WOOCOMMERCE_REPORT_USER, $this->admin_user_id );
		$editor_id = $this->factory->user->create( array( 'role' => 'editor' ) );
		wp_set_current_user( $editor_id );
		$_GET = array(
			'lang'            => 'de',
			'parent_chart_id' => $chart_id,
		);

		try {
			$this->_handleAjax( Visualizer_Plugin::ACTION_CREATE_CHART );
		} catch ( WPAjaxDieContinueException $e ) {
			// Expected after the redirect.
		} catch ( WPAjaxDieStopException $e ) {
			// Expected after the redirect.
		}

		$copies = get_posts(
			array(
				'post_type'   => Visualizer_Plugin::CPT_VISUALIZER,
				'post_status' => 'any',
				'author'      => $editor_id,
				'fields'      => 'ids',
			)
		);
		$this->assertCount( 1, $copies );
		$this->assertSame( 'https://example.com/data.json', get_post_meta( $copies[0], Visualizer_Plugin::CF_JSON_URL, true ) );
		$this->assertSame( '', get_post_meta( $copies[0], Visualizer_Plugin::CF_WOOCOMMERCE_REPORT_USER, true ) );
	}

	/**
	 * The AI builder edits the stored cell text.
	 */
	public function test_ai_builder_fetch_returns_stored_cells() {
		wp_set_current_user( $this->admin_user_id );
		$chart_id = $this->factory->post->create(
			array(
				'post_type'    => Visualizer_Plugin::CPT_VISUALIZER,
				'post_author'  => $this->admin_user_id,
				'post_content' => wp_slash( serialize( array( array( 'Q1<Q2 and Q3>Q4' ) ) ) ),
			)
		);
		$_POST = array(
			'nonce'    => wp_create_nonce( 'visualizer-ai-builder' ),
			'chart_id' => $chart_id,
		);

		try {
			$this->_handleAjax( 'visualizer-ai-fetch' );
		} catch ( WPAjaxDieContinueException $e ) {
			// Expected after the JSON response.
		}

		$response = json_decode( $this->_last_response );
		$this->assertTrue( $response->success, $this->_last_response );
		$this->assertSame( 'Q1<Q2 and Q3>Q4', $response->data->data[0][0] );
	}

	/**
	 * The AI builder gets the rows of a chart whose stored content holds more than its rows.
	 */
	public function test_ai_builder_fetch_returns_rows_of_remote_file() {
		wp_set_current_user( $this->admin_user_id );
		$chart_id = $this->factory->post->create(
			array(
				'post_type'    => Visualizer_Plugin::CPT_VISUALIZER,
				'post_author'  => $this->admin_user_id,
				'post_content' => wp_slash( serialize( array( 'source' => 'https://example.com/data.csv', 'data' => array( array( 'x', 1 ) ) ) ) ),
			)
		);
		update_post_meta( $chart_id, Visualizer_Plugin::CF_SOURCE, 'Visualizer_Source_Csv_Remote' );
		$_POST = array(
			'nonce'    => wp_create_nonce( 'visualizer-ai-builder' ),
			'chart_id' => $chart_id,
		);

		try {
			$this->_handleAjax( 'visualizer-ai-fetch' );
		} catch ( WPAjaxDieContinueException $e ) {
			// Expected after the JSON response.
		}

		$response = json_decode( $this->_last_response );
		$this->assertTrue( $response->success, $this->_last_response );
		$this->assertSame( array( array( 'x', 1 ) ), $response->data->data );
	}

	/**
	 * The JSON import preview prints endpoint keys as text.
	 */
	public function test_json_preview_escapes_endpoint_keys() {
		$chart_id = $this->create_chart_for_user( $this->admin_user_id );
		wp_set_current_user( $this->admin_user_id );
		$filter = $this->mock_json_endpoint( array( array( '<img src=x onerror=alert(1)>' => 'a' ) ) );

		$_GET['security'] = wp_create_nonce( Visualizer_Plugin::ACTION_JSON_GET_DATA . Visualizer_Plugin::VERSION );
		$_POST['params']  = array(
			'url'    => 'https://example.com/data.json',
			'method' => 'GET',
			'chart'  => $chart_id,
			'root'   => 'root',
		);
		try {
			$this->_handleAjax( Visualizer_Plugin::ACTION_JSON_GET_DATA );
		} catch ( WPAjaxDieContinueException $e ) {
			// Expected after the JSON response.
		} finally {
			remove_filter( 'pre_http_request', $filter );
		}

		$response = json_decode( $this->_last_response );
		$this->assertTrue( $response->success, $this->_last_response );
		$this->assertStringContainsString( '&lt;img', $response->data->table );
		$this->assertStringNotContainsString( '<img', $response->data->table );
	}

	/**
	 * The JSON import preview table carries no event attributes from the endpoint.
	 */
	public function test_json_preview_removes_event_attributes() {
		$chart_id = $this->create_chart_for_user( $this->admin_user_id );
		wp_set_current_user( $this->admin_user_id );
		$filter = $this->mock_json_endpoint( array( array( 'name' => '<img src=x onerror=alert(1)>' ) ) );

		$_GET['security'] = wp_create_nonce( Visualizer_Plugin::ACTION_JSON_GET_DATA . Visualizer_Plugin::VERSION );
		$_POST['params']  = array(
			'url'    => 'https://example.com/data.json',
			'method' => 'GET',
			'chart'  => $chart_id,
			'root'   => 'root',
		);
		try {
			$this->_handleAjax( Visualizer_Plugin::ACTION_JSON_GET_DATA );
		} catch ( WPAjaxDieContinueException $e ) {
			// Expected after the JSON response.
		} finally {
			remove_filter( 'pre_http_request', $filter );
		}

		$response = json_decode( $this->_last_response );
		$this->assertTrue( $response->success, $this->_last_response );
		$this->assertStringContainsString( '<img', $response->data->table );
		$this->assertStringNotContainsString( 'onerror', $response->data->table );
	}

	/**
	 * The preview rendered after saving a JSON import carries no event attributes.
	 */
	public function test_json_save_preview_removes_event_attributes() {
		$chart_id = $this->create_chart_for_user( $this->admin_user_id );
		wp_set_current_user( $this->admin_user_id );

		$this->handle_json_set_data(
			$chart_id,
			array(
				'header' => array( 'name' ),
				'type'   => array( 'name' => 'string' ),
			),
			array( array( 'name' => '<img src=x onerror=alert(1)>' ) )
		);

		$this->assertStringContainsString( 'canvas.data', $this->_last_response );
		$this->assertStringNotContainsString( 'onerror', $this->_last_response );
	}

	/**
	 * The preview rendered after a CSV upload carries no event attributes.
	 */
	public function test_csv_upload_preview_removes_event_attributes() {
		$chart_id = $this->create_chart_for_user( $this->admin_user_id );
		wp_set_current_user( $this->admin_user_id );
		$file = wp_tempnam( 'visualizer.csv' );
		file_put_contents( $file, "Name,Value\nstring,number\n\"<img src=x onerror=alert(1)>\",1\n" );
		$_FILES = array(
			'local_data' => array(
				'tmp_name' => $file,
				'name'     => 'data.csv',
				'error'    => 0,
			),
		);
		$_GET   = array(
			'nonce' => wp_create_nonce( 'visualizer-upload-data' ),
			'chart' => $chart_id,
		);

		try {
			$this->_handleAjax( Visualizer_Plugin::ACTION_UPLOAD_DATA );
		} catch ( WPAjaxDieContinueException $e ) {
			// Expected once the update page has rendered.
		} catch ( WPAjaxDieStopException $e ) {
			// Expected when the handler stops after rendering.
		} finally {
			unlink( $file );
		}

		$this->assertStringContainsString( 'canvas.data', $this->_last_response );
		$this->assertStringNotContainsString( 'onerror', $this->_last_response );
	}

	/**
	 * The database query preview table carries no event attributes from the results.
	 */
	public function test_query_preview_removes_event_attributes() {
		$this->_setRole( 'administrator' );
		$this->enable_pro();
		$post_id = $this->factory->post->create( array( 'post_title' => '<img src=x onerror=alert(1)>' ) );
		$this->assertStringContainsString( 'onerror', get_post_field( 'post_title', $post_id ) );

		global $wpdb;
		$_GET['security'] = wp_create_nonce( Visualizer_Plugin::ACTION_FETCH_DB_DATA . Visualizer_Plugin::VERSION );
		$_POST['params']  = array(
			'query'    => 'SELECT post_title FROM ' . $wpdb->prefix . 'posts WHERE ID = ' . $post_id,
			'chart_id' => 1,
		);
		try {
			$this->_handleAjax( Visualizer_Plugin::ACTION_FETCH_DB_DATA );
		} catch ( WPAjaxDieContinueException $e ) {
			// Expected after the JSON response.
		}

		$response = json_decode( $this->_last_response );
		$this->assertTrue( $response->success, $this->_last_response );
		$this->assertStringContainsString( '<img', $response->data->table );
		$this->assertStringNotContainsString( 'onerror', $response->data->table );
	}

	/**
	 * A user cannot replace another user's JSON chart data.
	 */
	public function test_json_set_data_denied_for_chart_user_cannot_edit() {
		$chart_id = $this->create_chart_for_user( $this->admin_user_id );
		wp_set_current_user( $this->contibutor_user_id );
		$_GET = array(
			'chart'    => $chart_id,
			'security' => wp_create_nonce( Visualizer_Plugin::ACTION_JSON_SET_DATA . Visualizer_Plugin::VERSION ),
		);
		$_POST = array(
			'url'    => 'https://example.com/data.json',
			'method' => 'GET',
			'root'   => 'items',
		);

		try {
			$this->_handleAjax( Visualizer_Plugin::ACTION_JSON_SET_DATA );
			$this->fail( 'Expected the request to die for a chart the user cannot edit.' );
		} catch ( WPAjaxDieStopException $e ) {
			$this->assertStringContainsString( 'permission', $e->getMessage() );
		}

		$this->assertSame( '', get_post_meta( $chart_id, Visualizer_Plugin::CF_JSON_URL, true ) );
	}

	/**
	 * Mock the JSON endpoint so the set-data handler does not hit the network.
	 *
	 * @param array<int, array<string, mixed>> $rows The rows the endpoint returns.
	 * @return callable The filter callback, for removal.
	 */
	private function mock_json_endpoint( array $rows = array( array( 'name' => 'a', 'value' => 1 ) ) ) {
		$filter = function () use ( $rows ) {
			return array(
				'headers'  => array(),
				'body'     => wp_json_encode( $rows ),
				'response' => array( 'code' => 200, 'message' => '' ),
				'cookies'  => array(),
				'filename' => null,
			);
		};
		add_filter( 'pre_http_request', $filter );
		return $filter;
	}

	/**
	 * Run the JSON set-data handler as the current user.
	 *
	 * @param int                              $chart_id The chart being saved.
	 * @param array                            $post     The POST fields to send on top of the defaults.
	 * @param array<int, array<string, mixed>> $rows     The rows the endpoint returns.
	 */
	private function handle_json_set_data( $chart_id, array $post, array $rows = array( array( 'name' => 'a', 'value' => 1 ) ) ) {
		$_GET = array(
			'chart'    => $chart_id,
			'security' => wp_create_nonce( Visualizer_Plugin::ACTION_JSON_SET_DATA . Visualizer_Plugin::VERSION ),
		);
		// empty header/type keeps the editable-table parsing out of the assertions.
		$_POST = array_merge(
			array(
				'url'    => 'https://example.com/data.json',
				'method' => 'get',
				'root'   => 'items',
				'header' => array(),
				'type'   => array(),
			),
			$post
		);

		$filter = $this->mock_json_endpoint( $rows );
		try {
			$this->_handleAjax( Visualizer_Plugin::ACTION_JSON_SET_DATA );
		} catch ( WPAjaxDieContinueException $e ) {
			// Expected once the update page has rendered.
		} catch ( WPAjaxDieStopException $e ) {
			// Expected when the handler produced no output.
		} finally {
			remove_filter( 'pre_http_request', $filter );
		}
	}

	/**
	 * Saving a JSON data source must store the credential bytes exactly as sent.
	 *
	 * The credentials are base64-encoded into the Authorization header, so any
	 * transform on the way into the meta breaks authentication. sanitize_text_field()
	 * strips %XX octets, which silently turns abc%2Fdef into abcdef.
	 */
	public function test_json_set_data_preserves_credential_bytes_in_meta() {
		wp_set_current_user( $this->admin_user_id );
		$chart_id = $this->create_chart_for_user( $this->admin_user_id );

		$this->handle_json_set_data(
			$chart_id,
			array(
				'root'     => 'data%2Fresults',
				'username' => 'AKIA%2FEXAMPLE%2BKEY',
				'password' => 'p%40ssw0rd!#$^&*()_+=[]{};:,.?/|~',
			)
		);

		$headers = get_post_meta( $chart_id, Visualizer_Plugin::CF_JSON_HEADERS, true );
		$this->assertIsArray( $headers );
		$this->assertSame( 'AKIA%2FEXAMPLE%2BKEY', $headers['auth']['username'] );
		$this->assertSame( 'p%40ssw0rd!#$^&*()_+=[]{};:,.?/|~', $headers['auth']['password'] );
		$this->assertSame( 'data%2Fresults', get_post_meta( $chart_id, Visualizer_Plugin::CF_JSON_ROOT, true ) );
	}

	/**
	 * A percent-encoded authorization string is stored byte for byte.
	 */
	public function test_json_set_data_preserves_authorization_string_bytes() {
		wp_set_current_user( $this->admin_user_id );
		$chart_id = $this->create_chart_for_user( $this->admin_user_id );

		$this->handle_json_set_data( $chart_id, array( 'auth' => 'SharedKey acct:aGVsbG8%3D' ) );

		$headers = get_post_meta( $chart_id, Visualizer_Plugin::CF_JSON_HEADERS, true );
		$this->assertSame( 'SharedKey acct:aGVsbG8%3D', $headers['auth'] );
	}

	/**
	 * A markup payload is stored unmodified; escaping belongs to each output context.
	 *
	 * Guards against re-introducing write-time sanitization: the editor escaping is
	 * covered by Test_Visualizer_Json_Headers_Xss.
	 */
	public function test_json_set_data_stores_markup_payload_unmodified() {
		wp_set_current_user( $this->admin_user_id );
		$chart_id = $this->create_chart_for_user( $this->admin_user_id );

		$payload = '<script>alert(1)</script>admin';
		$this->handle_json_set_data(
			$chart_id,
			array(
				'username' => $payload,
				'password' => $payload,
			)
		);

		$headers = get_post_meta( $chart_id, Visualizer_Plugin::CF_JSON_HEADERS, true );
		$this->assertSame( $payload, $headers['auth']['username'] );
		$this->assertSame( $payload, $headers['auth']['password'] );
	}

	/**
	 * Render the JSON parameters screen for a chart.
	 *
	 * The upsell markup calls into the themeisle SDK, which the test bootstrap does
	 * not load, so it is unhooked for the render and restored afterwards.
	 *
	 * @param int $chart_id The chart to render.
	 * @return string The rendered markup.
	 */
	private function render_json_screen( $chart_id ) {
		global $wp_filter;
		$callbacks = isset( $wp_filter['visualizer_pro_upsell'] ) ? $wp_filter['visualizer_pro_upsell']->callbacks : array();
		remove_all_filters( 'visualizer_pro_upsell' );

		ob_start();
		Visualizer_Render_Layout::show( 'json-screen', $chart_id );
		$markup = ob_get_clean();

		if ( ! empty( $callbacks ) ) {
			$wp_filter['visualizer_pro_upsell']            = new WP_Hook();
			$wp_filter['visualizer_pro_upsell']->callbacks = $callbacks;
		}

		return $markup;
	}

	/**
	 * Assert that an input carries the value as inert text and no injected behaviour.
	 *
	 * @param DOMXPath $xpath    The parsed markup.
	 * @param string   $input_id The input to check.
	 * @param string   $expected The value the browser should read back; empty for a field that is not filled.
	 */
	private function assertInputIsInert( DOMXPath $xpath, $input_id, $expected ) {
		$input = $xpath->query( '//input[@id="' . $input_id . '"]' )->item( 0 );
		$this->assertNotNull( $input, $input_id . ' is missing from the rendered markup.' );

		// the browser reads the payload back as one literal string, not as markup.
		$this->assertSame( $expected, $input->getAttribute( 'value' ) );

		$attributes = array();
		foreach ( $input->attributes as $attribute ) {
			$attributes[] = strtolower( $attribute->nodeName );
		}

		$handlers = array_values(
			array_filter(
				$attributes,
				function ( $name ) {
					return 0 === strpos( $name, 'on' );
				}
			)
		);

		$this->assertSame( array(), $handlers, 'Event handler attributes were injected into ' . $input_id . '.' );
		$this->assertNotContains( 'autofocus', $attributes, 'An autofocus attribute was injected into ' . $input_id . '.' );
	}

	/**
	 * A script payload saved through the handler is inert once the editor renders it.
	 *
	 * The bytes are stored verbatim, so this is what proves the payload cannot run:
	 * the rendered markup carries no script element, and the credential fields are
	 * empty with no event handler broken out of them.
	 *
	 * @requires extension dom
	 */
	public function test_json_set_data_payload_is_inert_when_rendered() {
		wp_set_current_user( $this->admin_user_id );
		$chart_id = $this->create_chart_for_user( $this->admin_user_id );

		$username_payload = 'x" autofocus onfocus="alert(document.domain)" x="';
		$password_payload = '"><script>alert(document.cookie)</script>';

		$this->handle_json_set_data(
			$chart_id,
			array(
				'username' => $username_payload,
				'password' => $password_payload,
			)
		);

		$headers = get_post_meta( $chart_id, Visualizer_Plugin::CF_JSON_HEADERS, true );
		$this->assertSame( $username_payload, $headers['auth']['username'] );
		$this->assertSame( $password_payload, $headers['auth']['password'] );

		$markup = $this->render_json_screen( $chart_id );

		$dom = new DOMDocument();
		libxml_use_internal_errors( true );
		$dom->loadHTML( '<html><head><meta charset="utf-8"></head><body>' . $markup . '</body></html>' );
		libxml_clear_errors();
		libxml_use_internal_errors( false );

		$this->assertSame( 0, $dom->getElementsByTagName( 'script' )->length, 'The payload created a script element.' );
		$this->assertSame( 0, $dom->getElementsByTagName( 'img' )->length, 'The payload created an img element.' );

		$xpath = new DOMXPath( $dom );
		// The editor does not print saved credentials.
		$this->assertInputIsInert( $xpath, 'vz-import-json-username', '' );
		$this->assertInputIsInert( $xpath, 'vz-import-json-password', '' );
	}

	/**
	 * An authorization-string script payload is inert once the editor renders it.
	 *
	 * @requires extension dom
	 */
	public function test_json_set_data_authorization_payload_is_inert_when_rendered() {
		wp_set_current_user( $this->admin_user_id );
		$chart_id = $this->create_chart_for_user( $this->admin_user_id );

		$payload = '" onmouseover="alert(1)" data-x="<script>alert(2)</script>';
		$this->handle_json_set_data( $chart_id, array( 'auth' => $payload ) );

		$this->assertSame( $payload, get_post_meta( $chart_id, Visualizer_Plugin::CF_JSON_HEADERS, true )['auth'] );

		$markup = $this->render_json_screen( $chart_id );

		$dom = new DOMDocument();
		libxml_use_internal_errors( true );
		$dom->loadHTML( '<html><head><meta charset="utf-8"></head><body>' . $markup . '</body></html>' );
		libxml_clear_errors();
		libxml_use_internal_errors( false );

		$this->assertSame( 0, $dom->getElementsByTagName( 'script' )->length, 'The payload created a script element.' );

		$xpath = new DOMXPath( $dom );
		// The editor does not print saved credentials.
		$this->assertInputIsInert( $xpath, 'vz-import-json-auth', '' );
	}

	/**
	 * A user cannot save filters on another user's chart.
	 */
	public function test_save_filter_denied_for_chart_user_cannot_edit() {
		$chart_id = $this->create_chart_for_user( $this->admin_user_id );
		wp_set_current_user( $this->contibutor_user_id );
		$_GET = array(
			'chart'    => $chart_id,
			'security' => wp_create_nonce( Visualizer_Plugin::ACTION_SAVE_FILTER_QUERY . Visualizer_Plugin::VERSION ),
		);

		try {
			$this->_handleAjax( Visualizer_Plugin::ACTION_SAVE_FILTER_QUERY );
		} catch ( WPAjaxDieContinueException $e ) {
			// Expected after the JSON response.
		}

		$response = json_decode( $this->_last_response );
		$this->assertFalse( $response->success );
	}

	/**
	 * Test that the setup wizard import step builds per-row settings from the
	 * decoded sample data, covering the decode_content() call in the wizard.
	 */
	public function test_wizard_import_chart_builds_settings_from_decoded_sample_data() {
		wp_set_current_user( $this->admin_user_id );

		$_POST = array(
			'security'   => wp_create_nonce( VISUALIZER_ABSPATH ),
			'step'       => 'step_2',
			'chart_type' => 'pie',
		);

		try {
			$this->_handleAjax( 'visualizer_wizard_step_process' );
		} catch ( WPAjaxDieContinueException $e ) {
			// We expected this, do nothing.
		}

		// Skip any PHP notices emitted before the JSON payload.
		$response = json_decode( substr( $this->_last_response, (int) strpos( $this->_last_response, '{' ) ) );
		$this->assertSame( 1, $response->success );

		// Data rows in the bundled sample = total lines minus label + type rows.
		$expected_rows = count( array_filter( array_map( 'trim', file( VISUALIZER_ABSPATH . '/samples/pie.csv' ) ) ) ) - 2;
		$settings      = get_post_meta( $response->chart_id, Visualizer_Plugin::CF_SETTINGS, true );

		$this->assertGreaterThan( 0, $expected_rows );
		$this->assertCount( $expected_rows, $settings['series'] );
		$this->assertCount( $expected_rows, $settings['slices'] );
	}

	/**
	 * Creates a chart owned by a specific user.
	 *
	 * @param int    $user_id User ID.
	 * @param string $status Post status.
	 * @return int
	 */
	private function create_chart_for_user( $user_id, $status = 'draft' ) {
		$chart_id = $this->factory->post->create(
			array(
				'post_type'    => Visualizer_Plugin::CPT_VISUALIZER,
				'post_status'  => $status,
				'post_author'  => $user_id,
				'post_content' => wp_slash( serialize( array( array( 'Label' ), array( 'Value' ) ) ) ),
			)
		);
		add_post_meta( $chart_id, Visualizer_Plugin::CF_CHART_TYPE, 'line' );
		add_post_meta(
			$chart_id,
			Visualizer_Plugin::CF_SERIES,
			array(
				array(
					'label' => 'Label',
					'type'  => 'string',
				),
			)
		);

		return $chart_id;
	}

	/**
	 * Utility method to mock pro version.
	 */
	private function enable_pro() {
		add_filter( 'visualizer_is_pro', '__return_true' );
	}
}

<?php
/**
 * Tests that viewing a chart does not change it.
 *
 * @package Visualizer
 */

/**
 * Page renders and library views read charts; only the editor and the schedules write them.
 */
class Test_Visualizer_Chart_Read_Paths extends WP_Ajax_UnitTestCase {

	/**
	 * A remote JSON endpoint on a public address, so no DNS lookup is needed.
	 */
	const JSON_URL = 'http://93.184.216.34/data.json';

	/**
	 * Administrator.
	 *
	 * @var int
	 */
	private $admin_id;

	/**
	 * Contributor who owns no chart.
	 *
	 * @var int
	 */
	private $contributor_id;

	/**
	 * Remote requests made during the test.
	 *
	 * @var int
	 */
	private $requests = 0;

	/**
	 * Set up.
	 */
	public function set_up() {
		parent::set_up();
		$this->admin_id       = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$this->contributor_id = self::factory()->user->create( array( 'role' => 'contributor' ) );
		$this->requests       = 0;
		add_filter( 'pre_http_request', array( $this, 'answer_remote_request' ), 10, 3 );
	}

	/**
	 * Tear down.
	 */
	public function tear_down() {
		remove_filter( 'pre_http_request', array( $this, 'answer_remote_request' ), 10 );
		$_GET  = array();
		$_POST = array();
		parent::tear_down();
	}

	/**
	 * Answers every remote request with a small JSON list and counts it.
	 *
	 * @param false|array $preempt Preempted response.
	 * @param array       $args    Request arguments.
	 * @param string      $url     Request URL.
	 * @return array
	 */
	public function answer_remote_request( $preempt, $args, $url ) {
		$this->requests++;
		return array(
			'headers'  => array(),
			'body'     => '[{"total":"' . $this->requests . '"}]',
			'response' => array(
				'code'    => 200,
				'message' => 'OK',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	}

	/**
	 * A library view while an editor is open but has no changes yet keeps its snapshot, so the
	 * edit made after it still shows the saved rows on pages and Cancel still restores them.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_library_view_keeps_snapshot_of_open_editor() {
		$chart_id = $this->create_chart( 'SAVED' );
		wp_set_current_user( $this->admin_id );
		$this->open_editor( $chart_id );

		$this->view_library();
		$this->edit_in_editor( $chart_id, 'UNSAVED' );

		$this->assertSame( 'SAVED', $this->shown_rows( $chart_id )[0][0] );
		$this->assertSame( 'UNSAVED', $this->content_of( $chart_id ) );

		$this->chart_module()->undoRevisions( $chart_id, true );
		$this->assertSame( 'SAVED', $this->content_of( $chart_id ) );
	}

	/**
	 * A library view by a contributor keeps a chart they cannot edit as saved.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_library_views_by_contributor_do_not_roll_back_chart() {
		$chart_id = $this->create_chart( 'OLD' );
		wp_save_post_revision( $chart_id );
		$this->replace_content_without_revision( $chart_id, 'NEW' );

		wp_set_current_user( $this->contributor_id );
		$this->view_library();
		$this->view_library();

		$this->assertSame( 'NEW', $this->content_of( $chart_id ) );
		$this->assertCount( 1, wp_get_post_revisions( $chart_id ) );
	}

	/**
	 * A library view by a contributor keeps another user's edit in progress; one by a user who can
	 * edit the chart discards it and its snapshots.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_library_view_by_contributor_keeps_edit_in_progress() {
		$chart_id = $this->create_chart( 'SAVED' );
		wp_set_current_user( $this->admin_id );
		$this->open_editor( $chart_id );
		$this->edit_in_editor( $chart_id, 'IN-PROGRESS' );

		wp_set_current_user( $this->contributor_id );
		$shown = $this->rows_shown_by( array( $this, 'view_library' ) );

		$this->assertSame( 'SAVED', $shown[0][0] );
		$this->assertSame( 'IN-PROGRESS', $this->content_of( $chart_id ) );
		$this->assertCount( 2, wp_get_post_revisions( $chart_id ) );

		wp_set_current_user( $this->admin_id );
		$this->view_library();

		$this->assertSame( 'SAVED', $this->content_of( $chart_id ) );
		$this->assertCount( 0, wp_get_post_revisions( $chart_id ) );
	}

	/**
	 * A visitor's page render keeps an edit in progress.
	 */
	public function test_page_render_does_not_undo_edit_in_progress() {
		$chart_id = $this->create_chart( 'SAVED' );
		wp_set_current_user( $this->admin_id );
		$this->open_editor( $chart_id );
		$this->edit_in_editor( $chart_id, 'IN-PROGRESS' );

		wp_set_current_user( 0 );
		do_shortcode( '[visualizer id="' . $chart_id . '"]' );

		$this->assertSame( 'IN-PROGRESS', $this->content_of( $chart_id ) );
		$this->assertCount( 2, wp_get_post_revisions( $chart_id ) );
	}

	/**
	 * A page render during an edit shows the rows saved before it, without caching them or writing the chart.
	 */
	public function test_page_render_during_edit_shows_saved_rows() {
		$chart_id = $this->create_chart( 'SAVED' );
		update_post_meta( $chart_id, Visualizer_Plugin::CF_SETTINGS, array( 'title' => 'Saved title' ) );
		wp_set_current_user( $this->admin_id );
		$this->open_editor( $chart_id );
		// An upload with other columns writes rows, series and settings at once, and the type can change too.
		$this->edit_in_editor( $chart_id, 'UNSAVED' );
		update_post_meta(
			$chart_id,
			Visualizer_Plugin::CF_SERIES,
			array(
				array(
					'label' => 'label',
					'type'  => 'string',
				),
				array(
					'label' => 'other',
					'type'  => 'number',
				),
			)
		);
		update_post_meta( $chart_id, Visualizer_Plugin::CF_SETTINGS, array( 'title' => 'Unsaved title' ) );
		update_post_meta( $chart_id, Visualizer_Plugin::CF_CHART_TYPE, 'bar' );

		$shown = array();
		$catch = function ( $key ) use ( &$shown ) {
			return function ( $value, $id = 0, $type = null ) use ( &$shown, $key ) {
				$shown[ $key ] = $value;
				if ( null !== $type ) {
					$shown['type'] = $type;
				}
				return $value;
			};
		};
		$filters = array(
			Visualizer_Plugin::FILTER_GET_CHART_DATA     => $catch( 'rows' ),
			Visualizer_Plugin::FILTER_GET_CHART_SERIES   => $catch( 'series' ),
			Visualizer_Plugin::FILTER_GET_CHART_SETTINGS => $catch( 'settings' ),
		);
		foreach ( $filters as $hook => $filter ) {
			add_filter( $hook, $filter, 10, 3 );
		}
		$this->render_as_visitor( $chart_id );
		foreach ( $filters as $hook => $filter ) {
			remove_filter( $hook, $filter, 10 );
		}

		$this->assertSame( 'SAVED', $shown['rows'][0][0] );
		$this->assertCount( 1, $shown['series'] );
		$this->assertSame( 'total', $shown['series'][0]['label'] );
		$this->assertSame( 'Saved title', $shown['settings']['title'] );
		$this->assertSame( 'pie', $shown['type'] );
		$this->assertFalse( get_transient( $this->cache_key( $chart_id ) ) );
		$this->assertSame( 'UNSAVED', $this->content_of( $chart_id ) );
		// The rest of this request reads the saved meta, so check the stored edit directly.
		global $wpdb;
		$this->assertSame( 'bar', $wpdb->get_var( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = %s", $chart_id, Visualizer_Plugin::CF_CHART_TYPE ) ) );

		// A ChartJS pie under the global palette gets one colour per saved slice, not per unsaved row.
		update_option(
			Visualizer_Module_Admin::OPTION_GLOBAL_SETTINGS,
			array(
				'apply_existing' => '1',
				'color_primary'  => '#112233',
			)
		);
		$pie_id = $this->create_chart( 'SAVED' );
		update_post_meta( $pie_id, Visualizer_Plugin::CF_CHART_LIBRARY, 'ChartJS' );
		$this->open_editor( $pie_id );
		wp_update_post(
			array(
				'ID'           => $pie_id,
				'post_content' => wp_slash( serialize( array( array( 'a', 1 ), array( 'b', 2 ), array( 'c', 3 ) ) ) ),
			)
		);
		// Sizing the palette does not switch the rest of the request to the saved chart: the abilities API reads the chart as it is.
		update_post_meta( $pie_id, Visualizer_Plugin::CF_SETTINGS, array( 'backend-title' => 'Unsaved pie' ) );
		$read = Visualizer_Plugin::instance()->getModule( Visualizer_Module_Abilities::NAME )->executeGetChart( array( 'chart_id' => $pie_id ) );
		$this->assertNotWPError( $read );
		$this->assertCount( 3, $read['rows'] );
		$this->assertSame( 'Unsaved pie', $read['title'] );
		$palette = null;
		$catch_palette = function ( $settings ) use ( &$palette ) {
			$palette = $settings;
			return $settings;
		};
		add_filter( Visualizer_Plugin::FILTER_GET_CHART_SETTINGS, $catch_palette, 1000 );
		$this->render_as_visitor( $pie_id );
		remove_filter( Visualizer_Plugin::FILTER_GET_CHART_SETTINGS, $catch_palette, 1000 );
		$this->assertCount( 1, $palette['slices'] );

		// An AI Builder (D3) chart saved twice has two revisions but no open edit: pages show its latest rows.
		$d3_id = $this->create_chart( 'FIRST' );
		update_post_meta( $d3_id, Visualizer_Plugin::CF_CHART_LIBRARY, 'd3' );
		$this->edit_in_editor( $d3_id, 'SECOND' );
		$this->edit_in_editor( $d3_id, 'LATEST' );
		$this->assertGreaterThan( 1, count( wp_get_post_revisions( $d3_id ) ) );

		$this->assertSame( 'LATEST', $this->shown_rows( $d3_id )[0][0] );
		$this->assertNotFalse( get_transient( $this->cache_key( $d3_id ) ) );
	}

	/**
	 * A render while revisions are disabled earlier in the request still finds the open edit.
	 */
	public function test_page_render_finds_edit_while_revisions_are_disabled() {
		$chart_id = $this->create_chart( 'SAVED' );
		wp_set_current_user( $this->admin_id );
		$this->open_editor( $chart_id );
		$this->edit_in_editor( $chart_id, 'UNSAVED' );

		add_filter( 'wp_revisions_to_keep', '__return_zero' );
		$shown = $this->shown_rows( $chart_id );
		remove_filter( 'wp_revisions_to_keep', '__return_zero' );

		$this->assertSame( 'SAVED', $shown[0][0] );
		$this->assertFalse( get_transient( $this->cache_key( $chart_id ) ) );
		$this->assertSame( 'UNSAVED', $this->content_of( $chart_id ) );
	}

	/**
	 * The data actions (CSV, Excel, print, copy) serve the rows the page shows during an edit.
	 */
	public function test_data_actions_during_edit_serve_saved_rows() {
		$chart_id = $this->create_chart( 'SAVED' );
		wp_set_current_user( $this->admin_id );
		$this->open_editor( $chart_id );
		$this->edit_in_editor( $chart_id, 'UNSAVED' );
		wp_set_current_user( 0 );

		$export = $this->chart_module()->_getDataAs( $chart_id, 'csv' );

		$this->assertStringContainsString( 'SAVED', $export['csv'] );
		$this->assertStringNotContainsString( 'UNSAVED', $export['csv'] );
		$this->assertSame( 'UNSAVED', $this->content_of( $chart_id ) );
	}

	/**
	 * A page view during an edit of a live JSON chart does not refresh it over the edit.
	 */
	public function test_page_render_during_edit_does_not_refresh_live_chart() {
		$chart_id = $this->create_json_chart();
		wp_set_current_user( $this->admin_id );
		$this->open_editor( $chart_id );
		$this->edit_in_editor( $chart_id, 'UNSAVED' );

		$this->render_as_visitor( $chart_id );

		$this->assertSame( 0, $this->requests );
		$this->assertSame( 'UNSAVED', $this->content_of( $chart_id ) );
	}

	/**
	 * Cancel returns every setting to its state when the editor opened, also one the snapshot did not
	 * hold, and also when only the schedule changed, One-time included, so a live chart stays live.
	 */
	public function test_cancel_undoes_schedule_change_without_new_rows() {
		$chart_id = $this->create_json_chart();
		wp_set_current_user( $this->admin_id );

		$this->open_editor( $chart_id );
		$this->edit_in_editor( $chart_id, 'UNSAVED' );
		$this->set_json_schedule( $chart_id, '24' );
		$this->cancel_editor( $chart_id );

		$this->assertSame( 'STORED', $this->content_of( $chart_id ) );
		$this->assertSame( '', get_post_meta( $chart_id, Visualizer_Plugin::CF_JSON_SCHEDULE, true ) );

		$this->open_editor( $chart_id );
		$this->set_json_schedule( $chart_id, '24' );
		$this->cancel_editor( $chart_id );

		$this->assertSame( '', get_post_meta( $chart_id, Visualizer_Plugin::CF_JSON_SCHEDULE, true ) );
		$this->assertCount( 0, wp_get_post_revisions( $chart_id ) );

		$this->open_editor( $chart_id );
		$this->set_json_schedule( $chart_id, '-1' );
		$this->cancel_editor( $chart_id );

		$this->assertSame( '', get_post_meta( $chart_id, Visualizer_Plugin::CF_JSON_SCHEDULE, true ) );
		$this->refresh( $chart_id );
		$this->assertGreaterThan( 0, $this->requests );
	}

	/**
	 * The chart list of the media modal shows a chart as saved while an edit is open.
	 */
	public function test_chart_list_during_edit_shows_saved_rows() {
		$chart_id = $this->create_chart( 'SAVED' );
		wp_set_current_user( $this->admin_id );
		$this->open_editor( $chart_id );
		$this->edit_in_editor( $chart_id, 'UNSAVED' );
		$_GET = array( 'nonce' => wp_create_nonce( Visualizer_Plugin::ACTION_GET_CHARTS ) );

		$shown = $this->rows_shown_by(
			function () {
				try {
					$this->_handleAjax( Visualizer_Plugin::ACTION_GET_CHARTS );
				} catch ( WPAjaxDieContinueException $e ) {
					unset( $e );
				} catch ( WPAjaxDieStopException $e ) {
					unset( $e );
				}
			}
		);

		$this->assertSame( 'SAVED', $shown[0][0] );
		$this->assertSame( 'UNSAVED', $this->content_of( $chart_id ) );
	}

	/**
	 * Cancelling an edit returns to the chart as it was when the editor opened, not to an older snapshot.
	 * Saving a later edit keeps it. Neither leaves a snapshot behind.
	 */
	public function test_editor_cancel_restores_state_from_editor_open() {
		$chart_id = $this->create_chart( 'OLD' );
		wp_save_post_revision( $chart_id );
		$this->replace_content_without_revision( $chart_id, 'NEW' );

		wp_set_current_user( $this->admin_id );
		$this->open_editor( $chart_id );
		$this->edit_in_editor( $chart_id, 'UNSAVED' );
		$this->chart_module()->undoRevisions( $chart_id, true );

		$this->assertSame( 'NEW', $this->content_of( $chart_id ) );
		$this->assertCount( 0, wp_get_post_revisions( $chart_id ) );

		$this->open_editor( $chart_id );
		$this->edit_in_editor( $chart_id, 'EDITED' );
		$this->chart_module()->undoRevisions( $chart_id, false );

		$this->assertSame( 'EDITED', $this->content_of( $chart_id ) );
		$this->assertCount( 0, wp_get_post_revisions( $chart_id ) );
	}

	/**
	 * A render while an edit is open caches nothing, so the discarded rows are never served.
	 */
	public function test_discarded_edit_is_not_served_from_cache() {
		$chart_id = $this->create_chart( 'SAVED' );
		wp_set_current_user( $this->admin_id );
		$this->open_editor( $chart_id );
		$this->edit_in_editor( $chart_id, 'UNSAVED' );
		$this->render_as_visitor( $chart_id );
		$this->assertFalse( get_transient( $this->cache_key( $chart_id ) ) );

		$this->chart_module()->undoRevisions( $chart_id, true );
		// The chart is no longer read from the deleted snapshot.
		$this->assertSame( 'pie', get_post_meta( $chart_id, Visualizer_Plugin::CF_CHART_TYPE, true ) );
		$this->render_as_visitor( $chart_id );

		$cached = get_transient( $this->cache_key( $chart_id ) );
		$this->assertSame( $this->rows( 'SAVED' ), $cached['chart']->post_content );
	}

	/**
	 * Deleting a chart clears its cached render.
	 */
	public function test_delete_clears_chart_cache() {
		$chart_id = $this->create_chart( 'ROW' );
		$this->render_as_visitor( $chart_id );
		$this->assertNotFalse( get_transient( $this->cache_key( $chart_id ) ) );

		wp_delete_post( $chart_id, true );

		$this->assertFalse( get_transient( $this->cache_key( $chart_id ) ) );
		$this->assertSame( '', $this->render_as_visitor( $chart_id ) );
	}

	/**
	 * Trashing a chart clears its cached render.
	 */
	public function test_trash_clears_chart_cache() {
		$chart_id = $this->create_chart( 'ROW' );
		$this->render_as_visitor( $chart_id );

		wp_trash_post( $chart_id );

		$this->assertFalse( get_transient( $this->cache_key( $chart_id ) ) );
	}

	/**
	 * Unpublishing a chart clears its cached render.
	 */
	public function test_status_change_clears_chart_cache() {
		$chart_id = $this->create_chart( 'ROW' );
		$this->render_as_visitor( $chart_id );

		wp_update_post(
			array(
				'ID'          => $chart_id,
				'post_status' => 'draft',
			)
		);

		$this->assertFalse( get_transient( $this->cache_key( $chart_id ) ) );
	}

	/**
	 * A chart that exists is served from its cache; a cache entry left for a chart that no longer
	 * exists is discarded on the next render.
	 */
	public function test_cache_of_missing_chart_is_discarded() {
		global $wpdb;
		$chart_id = $this->create_chart( 'ROW' );
		$this->render_as_visitor( $chart_id );
		$cached = get_transient( $this->cache_key( $chart_id ) );
		$this->assertNotSame( '', $this->render_as_visitor( $chart_id ) );
		$this->assertEquals( $cached, get_transient( $this->cache_key( $chart_id ) ) );

		$wpdb->delete( $wpdb->posts, array( 'ID' => $chart_id ) );
		clean_post_cache( $chart_id );

		$this->assertSame( '', $this->render_as_visitor( $chart_id ) );
		$this->assertFalse( get_transient( $this->cache_key( $chart_id ) ) );
	}

	/**
	 * Library views make no remote request and do not rewrite JSON charts.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_library_view_does_not_refresh_json_charts() {
		$chart_ids = array();
		for ( $i = 0; $i < 3; $i++ ) {
			$chart_ids[] = $this->create_json_chart();
		}

		wp_set_current_user( $this->admin_id );
		$this->view_library();

		$this->assertSame( 0, $this->requests );
		foreach ( $chart_ids as $chart_id ) {
			$this->assertSame( 'STORED', $this->content_of( $chart_id ) );
		}
	}

	/**
	 * A live JSON chart is fetched at most once per interval, however often it is viewed. A forced
	 * (scheduled) refresh still fetches inside the interval.
	 *
	 * @dataProvider live_schedules
	 * @param string|null $schedule Stored schedule, or null for none.
	 */
	public function test_live_json_chart_is_refreshed_once_per_interval( $schedule ) {
		$chart_id = $this->create_json_chart( $schedule );

		$this->refresh( $chart_id );
		$after_first = $this->requests;
		$this->refresh( $chart_id );
		$this->refresh( $chart_id );

		$this->assertGreaterThan( 0, $after_first );
		$this->assertSame( $after_first, $this->requests );
		$this->assertNotSame( 'STORED', $this->content_of( $chart_id ) );

		$this->refresh( $chart_id, true );

		$this->assertGreaterThan( $after_first, $this->requests );
	}

	/**
	 * Schedules that mean a live chart.
	 *
	 * @return array[]
	 */
	public function live_schedules() {
		return array(
			'no schedule'   => array( null ),
			'legacy live 0' => array( '0' ),
		);
	}

	/**
	 * The live refresh interval can be changed with a filter.
	 */
	public function test_live_json_refresh_interval_is_filterable() {
		$chart_id = $this->create_json_chart();
		$calls    = 0;
		$filter   = function ( $seconds, $id ) use ( $chart_id, &$calls ) {
			$calls++;
			$this->assertSame( 10 * MINUTE_IN_SECONDS, $seconds );
			$this->assertSame( $chart_id, $id );
			return 0;
		};
		add_filter( 'visualizer_json_live_refresh_interval', $filter, 10, 2 );

		$this->refresh( $chart_id );
		$after_first = $this->requests;
		$this->refresh( $chart_id );

		remove_filter( 'visualizer_json_live_refresh_interval', $filter, 10 );
		$this->assertSame( 2, $calls );
		$this->assertGreaterThan( 0, $after_first );
		$this->assertSame( 2 * $after_first, $this->requests );
	}

	/**
	 * A live refresh clears the chart cache, so the next render shows the new rows.
	 */
	public function test_live_refresh_clears_chart_cache() {
		$chart_id = $this->create_json_chart();
		set_transient( $this->cache_key( $chart_id ), array( 'chart' => get_post( $chart_id ) ) );

		$this->refresh( $chart_id );

		$this->assertFalse( get_transient( $this->cache_key( $chart_id ) ) );
	}

	/**
	 * Repeated page renders of a live JSON chart fetch it once.
	 */
	public function test_page_renders_fetch_live_json_chart_once() {
		$chart_id = $this->create_json_chart();
		$this->render_as_visitor( $chart_id );
		$after_first = $this->requests;
		$this->render_as_visitor( $chart_id );
		$this->render_as_visitor( $chart_id );

		$this->assertGreaterThan( 0, $after_first );
		$this->assertSame( $after_first, $this->requests );
	}

	/**
	 * A refresh claimed by another request is honoured, even when this request's option cache has not seen it.
	 */
	public function test_live_refresh_claimed_elsewhere_is_honoured() {
		global $wpdb;
		$chart_id = $this->create_json_chart();
		$name     = $this->claim_name( $chart_id );
		get_option( $name );
		$wpdb->insert(
			$wpdb->options,
			array(
				'option_name'  => $name,
				'option_value' => (string) ( time() + 300 ),
				'autoload'     => 'off',
			)
		);

		$this->refresh( $chart_id );

		$this->assertSame( 0, $this->requests );
	}

	/**
	 * An expired claim is taken over by one view, which starts a new interval.
	 */
	public function test_expired_live_refresh_claim_is_taken_once() {
		global $wpdb;
		$chart_id = $this->create_json_chart();
		$wpdb->insert(
			$wpdb->options,
			array(
				'option_name'  => $this->claim_name( $chart_id ),
				'option_value' => (string) ( time() - 1 ),
				'autoload'     => 'off',
			)
		);

		$this->refresh( $chart_id );
		$after_first = $this->requests;
		$this->refresh( $chart_id );

		$this->assertGreaterThan( 0, $after_first );
		$this->assertSame( $after_first, $this->requests );
	}

	/**
	 * When another request takes over an expired claim first, this view does not refresh.
	 */
	public function test_expired_live_refresh_claim_lost_to_another_request() {
		global $wpdb;
		$chart_id = $this->create_json_chart();
		$name     = $this->claim_name( $chart_id );
		$wpdb->insert(
			$wpdb->options,
			array(
				'option_name'  => $name,
				'option_value' => (string) ( time() - 1 ),
				'autoload'     => 'off',
			)
		);
		// The other request updates the row between this view's read and its update.
		$raced = false;
		$race  = function ( $query ) use ( &$raced, $name, $wpdb ) {
			if ( ! $raced && 0 === strpos( $query, 'UPDATE' ) && false !== strpos( $query, $name ) ) {
				$raced = true;
				$wpdb->update( $wpdb->options, array( 'option_value' => (string) ( time() + 300 ) ), array( 'option_name' => $name ) );
			}
			return $query;
		};
		add_filter( 'query', $race );

		$this->refresh( $chart_id );

		remove_filter( 'query', $race );
		$this->assertTrue( $raced );
		$this->assertSame( 0, $this->requests );
	}

	/**
	 * Deleting a chart removes its live refresh claim.
	 */
	public function test_delete_removes_live_refresh_claim() {
		global $wpdb;
		$chart_id = $this->create_json_chart();
		$this->refresh( $chart_id );
		$this->assertNotNull( $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $this->claim_name( $chart_id ) ) ) );

		wp_delete_post( $chart_id, true );

		$this->assertNull( $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $this->claim_name( $chart_id ) ) ) );
	}

	/**
	 * A schedule list saved with a One-time chart in it, as a scheduler that read the list
	 * before the switch would save it, keeps the chart out.
	 *
	 * @dataProvider existing_schedule_lists
	 * @param bool $exists Whether the list is stored before the save.
	 */
	public function test_json_schedule_list_drops_one_time_charts( $exists ) {
		$one_time  = $this->create_json_chart( '-1' );
		$scheduled = $this->create_json_chart( '1' );
		delete_option( Visualizer_Plugin::CF_JSON_SCHEDULE );
		if ( $exists ) {
			update_option( Visualizer_Plugin::CF_JSON_SCHEDULE, array( $scheduled => 1 ) );
		}

		update_option(
			Visualizer_Plugin::CF_JSON_SCHEDULE,
			array(
				$one_time  => time() - HOUR_IN_SECONDS,
				$scheduled => 2,
			)
		);

		$this->assertSame( array( $scheduled => 2 ), get_option( Visualizer_Plugin::CF_JSON_SCHEDULE ) );
	}

	/**
	 * A One-time chart already stored in the schedule list is not handed to the scheduler that reads it.
	 */
	public function test_json_schedule_list_hides_stored_one_time_charts() {
		global $wpdb;
		$one_time  = $this->create_json_chart( '-1' );
		$scheduled = $this->create_json_chart( '1' );
		delete_option( Visualizer_Plugin::CF_JSON_SCHEDULE );
		$wpdb->insert(
			$wpdb->options,
			array(
				'option_name'  => Visualizer_Plugin::CF_JSON_SCHEDULE,
				'option_value' => serialize(
					array(
						$one_time  => 1,
						$scheduled => 2,
					)
				),
				'autoload'     => 'off',
			)
		);
		wp_cache_delete( 'notoptions', 'options' );
		wp_cache_delete( Visualizer_Plugin::CF_JSON_SCHEDULE, 'options' );

		$this->assertSame( array( $scheduled => 2 ), get_option( Visualizer_Plugin::CF_JSON_SCHEDULE ) );
	}

	/**
	 * Whether the schedule list exists before it is saved.
	 *
	 * @return array[]
	 */
	public function existing_schedule_lists() {
		return array(
			'stored list' => array( true ),
			'new list'    => array( false ),
		);
	}

	/**
	 * Viewing a remote CSV chart does not start the scheduled import.
	 */
	public function test_view_does_not_start_scheduled_import() {
		$chart_id = $this->create_chart( 'STORED' );
		update_post_meta( $chart_id, Visualizer_Plugin::CF_SOURCE, 'Visualizer_Source_Csv_Remote' );
		update_post_meta( $chart_id, Visualizer_Plugin::CF_CHART_URL, 'http://93.184.216.34/data.csv' );
		$imports = 0;
		$counter = function () use ( &$imports ) {
			$imports++;
		};
		add_action( 'visualizer_schedule_import', $counter );

		$this->refresh( $chart_id );
		$this->render_as_visitor( $chart_id );
		$on_view = $imports;
		$this->refresh( $chart_id, true );

		remove_action( 'visualizer_schedule_import', $counter );
		$this->assertSame( 0, $on_view );
		$this->assertSame( 1, $imports );
	}

	/**
	 * Choosing One-time in the schedule select stores it, so the chart is not refreshed on view.
	 */
	public function test_set_json_schedule_stores_one_time() {
		$chart_id = $this->create_json_chart( '24' );
		update_option( Visualizer_Plugin::CF_JSON_SCHEDULE, array( $chart_id => time() ) );
		wp_set_current_user( $this->admin_id );
		$_POST = array(
			'security' => wp_create_nonce( Visualizer_Plugin::ACTION_JSON_SET_SCHEDULE . Visualizer_Plugin::VERSION ),
			'chart'    => (string) $chart_id,
			'time'     => '-1',
		);

		try {
			$this->_handleAjax( Visualizer_Plugin::ACTION_JSON_SET_SCHEDULE );
		} catch ( WPAjaxDieContinueException $e ) {
			unset( $e );
		}

		$this->assertSame( '-1', get_post_meta( $chart_id, Visualizer_Plugin::CF_JSON_SCHEDULE, true ) );
		$this->assertArrayNotHasKey( $chart_id, (array) get_option( Visualizer_Plugin::CF_JSON_SCHEDULE, array() ) );

		$this->refresh( $chart_id );

		$this->assertSame( 0, $this->requests );
		$this->assertSame( 'STORED', $this->content_of( $chart_id ) );
	}

	/**
	 * Saving a JSON import as One-time stores it, so the chart is not refreshed on view.
	 */
	public function test_set_json_data_stores_one_time() {
		$chart_id = $this->create_json_chart( '1' );
		update_option( Visualizer_Plugin::CF_JSON_SCHEDULE, array( $chart_id => time() ) );
		wp_set_current_user( $this->admin_id );
		$_GET  = array(
			'chart' => (string) $chart_id,
		);
		$_POST = array(
			'security' => wp_create_nonce( Visualizer_Plugin::ACTION_JSON_SET_DATA . Visualizer_Plugin::VERSION ),
			'url'      => self::JSON_URL,
			'root'     => 'root',
			'method'   => 'GET',
			'header'   => array( 'total' ),
			'type'     => array( 'total' => 'number' ),
			'time'     => '-1',
		);

		ob_start();
		try {
			$this->_handleAjax( Visualizer_Plugin::ACTION_JSON_SET_DATA );
		} catch ( WPAjaxDieContinueException $e ) {
			unset( $e );
		} catch ( WPAjaxDieStopException $e ) {
			unset( $e );
		}
		ob_end_clean();

		$this->assertSame( '-1', get_post_meta( $chart_id, Visualizer_Plugin::CF_JSON_SCHEDULE, true ) );
		$this->assertArrayNotHasKey( $chart_id, (array) get_option( Visualizer_Plugin::CF_JSON_SCHEDULE, array() ) );
	}

	/**
	 * Saving a JSON source as One-time through the abilities API stores it, so a page view does not fetch it.
	 *
	 * @dataProvider one_time_intervals
	 * @param array<string, mixed> $interval The refresh_interval input, or none.
	 */
	public function test_ability_json_source_stores_one_time( $interval ) {
		$chart_id = $this->create_chart( 'STORED' );
		wp_set_current_user( $this->admin_id );
		add_filter( 'visualizer_is_pro', '__return_true' );
		$module = Visualizer_Plugin::instance()->getModule( Visualizer_Module_Abilities::NAME );

		$result = $module->executeSetDataSource(
			array_merge(
				array(
					'chart_id' => $chart_id,
					'source'   => 'json',
					'url'      => self::JSON_URL,
					'mapping'  => array(
						array(
							'name' => 'total',
							'type' => 'number',
						),
					),
				),
				$interval
			)
		);
		remove_filter( 'visualizer_is_pro', '__return_true' );
		$this->assertNotWPError( $result );
		$this->assertSame( '-1', get_post_meta( $chart_id, Visualizer_Plugin::CF_JSON_SCHEDULE, true ) );

		$before = $this->requests;
		$this->render_as_visitor( $chart_id );

		$this->assertSame( $before, $this->requests );
	}

	/**
	 * Inputs that mean One-time.
	 *
	 * @return array[]
	 */
	public function one_time_intervals() {
		return array(
			'explicit -1' => array( array( 'refresh_interval' => -1 ) ),
			'absent'      => array( array() ),
		);
	}

	/**
	 * Cancel keeps a scheduled JSON chart in the schedule list after One-time was chosen, also when a
	 * list save that read the list earlier lands after Cancel.
	 */
	public function test_cancel_keeps_scheduled_json_chart_listed() {
		wp_set_current_user( $this->admin_id );
		$chart_a = $this->create_json_chart();
		$chart_b = $this->create_json_chart();
		$this->set_json_schedule( $chart_a, '1' );

		$this->open_editor( $chart_a );
		$this->set_json_schedule( $chart_a, '-1' );
		// A scheduler run reads the list now and saves it after Cancel.
		$read_early = get_option( Visualizer_Plugin::CF_JSON_SCHEDULE, array() );
		$this->set_json_schedule( $chart_b, '2' );
		$this->cancel_editor( $chart_a );

		$this->assertSame( '1', get_post_meta( $chart_a, Visualizer_Plugin::CF_JSON_SCHEDULE, true ) );
		$listed = array_keys( get_option( Visualizer_Plugin::CF_JSON_SCHEDULE, array() ) );
		sort( $listed );
		$this->assertSame( array( $chart_a, $chart_b ), $listed );

		update_option( Visualizer_Plugin::CF_JSON_SCHEDULE, $read_early );
		$listed = array_keys( get_option( Visualizer_Plugin::CF_JSON_SCHEDULE, array() ) );
		sort( $listed );
		$this->assertSame( array( $chart_a, $chart_b ), $listed );

		// A chart switched to One-time leaves the stored list at the next save.
		global $wpdb;
		$this->set_json_schedule( $chart_a, '-1' );
		$this->set_json_schedule( $chart_b, '3' );
		$stored = maybe_unserialize( $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", Visualizer_Plugin::CF_JSON_SCHEDULE ) ) );
		$this->assertSame( array( $chart_b ), array_keys( $stored ) );
	}

	/**
	 * A stored refresh error describes the chart's current rows: new rows drop it, and a refresh
	 * that fails after the rows were replaced does not record it.
	 */
	public function test_stored_refresh_error_describes_current_rows() {
		$chart_id = $this->create_json_chart();
		$failing  = function () {
			return array(
				'headers'  => array(),
				'body'     => '{"error":"down"}',
				'response' => array(
					'code'    => 500,
					'message' => 'Error',
				),
				'cookies'  => array(),
				'filename' => null,
			);
		};
		add_filter( 'pre_http_request', $failing, 20 );

		$this->refresh( $chart_id );
		$this->assertSame( 'STORED', $this->content_of( $chart_id ) );
		$this->assertNotEmpty( get_post_meta( $chart_id, Visualizer_Plugin::CF_ERROR, true ) );

		// A write that keeps the rows keeps the error.
		wp_update_post( array( 'ID' => $chart_id, 'post_content' => wp_slash( $this->rows( 'STORED' ) ) ) );
		$this->assertNotEmpty( get_post_meta( $chart_id, Visualizer_Plugin::CF_ERROR, true ) );

		// New rows, as an import stores them, drop it.
		wp_update_post( array( 'ID' => $chart_id, 'post_content' => wp_slash( $this->rows( 'NEW' ) ) ) );
		$this->assertSame( '', get_post_meta( $chart_id, Visualizer_Plugin::CF_ERROR, true ) );

		// Rows replaced while a refresh waits on the endpoint: its failure is not recorded.
		remove_filter( 'pre_http_request', $failing, 20 );
		$replacing = function () use ( $chart_id, $failing ) {
			wp_update_post( array( 'ID' => $chart_id, 'post_content' => wp_slash( $this->rows( 'IMPORTED' ) ) ) );
			return $failing();
		};
		add_filter( 'pre_http_request', $replacing, 20 );
		$this->refresh( $chart_id, true );
		remove_filter( 'pre_http_request', $replacing, 20 );

		$this->assertSame( 'IMPORTED', $this->content_of( $chart_id ) );
		$this->assertSame( '', get_post_meta( $chart_id, Visualizer_Plugin::CF_ERROR, true ) );

		// The same rows stored again while a refresh waits on the endpoint: its failure is not recorded either.
		$same_rows = function () use ( $chart_id, $failing ) {
			wp_update_post( array( 'ID' => $chart_id, 'post_content' => wp_slash( $this->rows( 'IMPORTED' ) ) ) );
			return $failing();
		};
		add_filter( 'pre_http_request', $same_rows, 20 );
		$this->refresh( $chart_id, true );
		remove_filter( 'pre_http_request', $same_rows, 20 );
		$this->assertSame( '', get_post_meta( $chart_id, Visualizer_Plugin::CF_ERROR, true ) );

		// Rows replaced while the refresh writes its error: the error does not stay either.
		$replace_on_error = function ( $meta_id, $object_id, $meta_key ) use ( $chart_id ) {
			if ( $chart_id === (int) $object_id && Visualizer_Plugin::CF_ERROR === $meta_key ) {
				$this->replace_content_without_revision( $chart_id, 'LATER' );
			}
		};
		add_action( 'added_post_meta', $replace_on_error, 10, 3 );
		add_action( 'updated_post_meta', $replace_on_error, 10, 3 );
		add_filter( 'pre_http_request', $failing, 20 );
		$this->refresh( $chart_id, true );
		remove_filter( 'pre_http_request', $failing, 20 );
		remove_action( 'added_post_meta', $replace_on_error, 10 );
		remove_action( 'updated_post_meta', $replace_on_error, 10 );

		$this->assertSame( 'LATER', $this->content_of( $chart_id ) );
		$this->assertSame( '', get_post_meta( $chart_id, Visualizer_Plugin::CF_ERROR, true ) );
	}

	/**
	 * A successful import from the chart's source drops a stored refresh error, also when it stores the same rows.
	 */
	public function test_import_with_same_rows_drops_stored_error() {
		$chart_id = $this->create_json_chart( '-1' );
		wp_set_current_user( $this->admin_id );
		$same = function () {
			return array(
				'headers'  => array(),
				'body'     => '[{"total":"7"}]',
				'response' => array(
					'code'    => 200,
					'message' => 'OK',
				),
				'cookies'  => array(),
				'filename' => null,
			);
		};
		add_filter( 'pre_http_request', $same, 20 );
		$this->import_json( $chart_id );
		update_post_meta( $chart_id, Visualizer_Plugin::CF_ERROR, 'Error while updating chart: down' );
		$this->import_json( $chart_id );
		$this->assertSame( '', get_post_meta( $chart_id, Visualizer_Plugin::CF_ERROR, true ) );

		// The AI Builder stores the rows of its source the same way.
		$source = new Visualizer_Source_Json(
			array(
				'url'  => self::JSON_URL,
				'root' => 'root',
			)
		);
		$source->fetch();
		$module  = Visualizer_Plugin::instance()->getModule( Visualizer_Module_AIBuilder::NAME );
		$persist = new ReflectionMethod( $module, '_persist' );
		$persist->setAccessible( true );
		$persist->invoke( $module, $chart_id, $source );
		update_post_meta( $chart_id, Visualizer_Plugin::CF_ERROR, 'Error while updating chart: down' );
		$persist->invoke( $module, $chart_id, $source );
		remove_filter( 'pre_http_request', $same, 20 );
		$this->assertSame( '', get_post_meta( $chart_id, Visualizer_Plugin::CF_ERROR, true ) );
	}

	/**
	 * Imports the chart's JSON endpoint from the JSON tab, as One-time.
	 *
	 * @param int $chart_id Chart ID.
	 */
	private function import_json( $chart_id ) {
		$_GET  = array(
			'chart' => (string) $chart_id,
		);
		$_POST = array(
			'security' => wp_create_nonce( Visualizer_Plugin::ACTION_JSON_SET_DATA . Visualizer_Plugin::VERSION ),
			'url'      => self::JSON_URL,
			'root'     => 'root',
			'method'   => 'GET',
			'header'   => array( 'total' ),
			'type'     => array( 'total' => 'number' ),
			'time'     => '-1',
		);
		ob_start();
		try {
			$this->_handleAjax( Visualizer_Plugin::ACTION_JSON_SET_DATA );
		} catch ( WPAjaxDieContinueException $e ) {
			unset( $e );
		} catch ( WPAjaxDieStopException $e ) {
			unset( $e );
		}
		ob_end_clean();
		$_GET  = array();
		$_POST = array();
	}

	/**
	 * Creates a published chart owned by the administrator.
	 *
	 * @param string $content Chart content.
	 * @return int
	 */
	private function create_chart( $content ) {
		$chart_id = self::factory()->post->create(
			array(
				'post_type'    => Visualizer_Plugin::CPT_VISUALIZER,
				'post_status'  => 'publish',
				'post_author'  => $this->admin_id,
				'post_title'   => 'Chart',
				'post_content' => wp_slash( $this->rows( $content ) ),
			)
		);
		update_post_meta( $chart_id, Visualizer_Plugin::CF_CHART_TYPE, 'pie' );
		update_post_meta( $chart_id, Visualizer_Plugin::CF_CHART_LIBRARY, 'GoogleCharts' );
		update_post_meta(
			$chart_id,
			Visualizer_Plugin::CF_SERIES,
			array(
				array(
					'label' => 'total',
					'type'  => 'number',
				),
			)
		);
		update_post_meta( $chart_id, Visualizer_Plugin::CF_SETTINGS, array() );
		return $chart_id;
	}

	/**
	 * Creates a JSON chart with stored rows.
	 *
	 * @param string|null $schedule Stored schedule, or null for none.
	 * @return int
	 */
	private function create_json_chart( $schedule = null ) {
		$chart_id = $this->create_chart( 'STORED' );
		update_post_meta( $chart_id, Visualizer_Plugin::CF_SOURCE, 'Visualizer_Source_Json' );
		update_post_meta( $chart_id, Visualizer_Plugin::CF_JSON_URL, self::JSON_URL );
		update_post_meta( $chart_id, Visualizer_Plugin::CF_JSON_ROOT, 'root' );
		if ( null !== $schedule ) {
			update_post_meta( $chart_id, Visualizer_Plugin::CF_JSON_SCHEDULE, $schedule );
		}
		return $chart_id;
	}

	/**
	 * Changes a chart's rows the way the schedules and abilities do, without a revision.
	 *
	 * @param int    $chart_id Chart ID.
	 * @param string $content  New content.
	 */
	private function replace_content_without_revision( $chart_id, $content ) {
		global $wpdb;
		$wpdb->update( $wpdb->posts, array( 'post_content' => $this->rows( $content ) ), array( 'ID' => $chart_id ) );
		clean_post_cache( $chart_id );
	}

	/**
	 * Opens the chart in the classic editor, which takes the snapshot of the saved chart.
	 *
	 * @param int $chart_id Chart ID.
	 */
	private function open_editor( $chart_id ) {
		$this->chart_module()->handleExistingRevisions( $chart_id, get_post( $chart_id ) );
	}

	/**
	 * The chart module, which runs the classic editor.
	 *
	 * @return Visualizer_Module_Chart
	 */
	private function chart_module() {
		return Visualizer_Plugin::instance()->getModule( Visualizer_Module_Chart::NAME );
	}

	/**
	 * Changes the chart's rows from inside the editor, which writes them straight away.
	 *
	 * @param int    $chart_id Chart ID.
	 * @param string $content  New content.
	 */
	private function edit_in_editor( $chart_id, $content ) {
		wp_update_post(
			array(
				'ID'           => $chart_id,
				'post_content' => wp_slash( $this->rows( $content ) ),
			)
		);
	}

	/**
	 * Renders the chart library page.
	 *
	 * getQuery() keeps its WP_Query for the whole PHP process, so tests that call this run in a separate process.
	 */
	private function view_library() {
		$_GET = array();
		ob_start();
		Visualizer_Plugin::instance()->getModule( Visualizer_Module_Admin::NAME )->renderLibraryPage();
		ob_end_clean();
	}

	/**
	 * Renders the shortcode as a logged-out visitor.
	 *
	 * @param int $chart_id Chart ID.
	 * @return string
	 */
	private function render_as_visitor( $chart_id ) {
		$user = get_current_user_id();
		wp_set_current_user( 0 );
		$html = do_shortcode( '[visualizer id="' . $chart_id . '"]' );
		wp_set_current_user( $user );
		return $html;
	}

	/**
	 * Chooses a JSON refresh schedule in the editor, which saves it at once.
	 *
	 * @param int    $chart_id Chart ID.
	 * @param string $time     Hours, or -1 for One-time.
	 */
	private function set_json_schedule( $chart_id, $time ) {
		$_POST = array(
			'security' => wp_create_nonce( Visualizer_Plugin::ACTION_JSON_SET_SCHEDULE . Visualizer_Plugin::VERSION ),
			'chart'    => (string) $chart_id,
			'time'     => $time,
		);
		try {
			$this->_handleAjax( Visualizer_Plugin::ACTION_JSON_SET_SCHEDULE );
		} catch ( WPAjaxDieContinueException $e ) {
			unset( $e );
		}
		$_POST = array();
	}

	/**
	 * Presses Cancel in the classic editor.
	 *
	 * @param int $chart_id Chart ID.
	 */
	private function cancel_editor( $chart_id ) {
		$_GET  = array( 'chart' => $chart_id );
		$_POST = array( 'cancel' => 1 );
		ob_start();
		try {
			$this->_handleAjax( 'visualizer-edit-chart' );
		} catch ( WPAjaxDieContinueException $e ) {
			unset( $e );
		} catch ( WPAjaxDieStopException $e ) {
			unset( $e );
		}
		ob_end_clean();
		$_GET  = array();
		$_POST = array();
	}

	/**
	 * Runs a view and returns the last rows it showed.
	 *
	 * @param callable $view The view.
	 * @return array|null
	 */
	private function rows_shown_by( $view ) {
		$shown  = null;
		$filter = function ( $data ) use ( &$shown ) {
			$shown = $data;
			return $data;
		};
		add_filter( Visualizer_Plugin::FILTER_GET_CHART_DATA, $filter );
		ob_start();
		call_user_func( $view );
		ob_end_clean();
		remove_filter( Visualizer_Plugin::FILTER_GET_CHART_DATA, $filter );
		return $shown;
	}

	/**
	 * Renders the shortcode as a visitor and returns the rows the page shows.
	 *
	 * @param int $chart_id Chart ID.
	 * @return array|null
	 */
	private function shown_rows( $chart_id ) {
		$shown  = null;
		$filter = function ( $data ) use ( &$shown ) {
			$shown = $data;
			return $data;
		};
		add_filter( Visualizer_Plugin::FILTER_GET_CHART_DATA, $filter );
		$this->render_as_visitor( $chart_id );
		remove_filter( Visualizer_Plugin::FILTER_GET_CHART_DATA, $filter );
		return $shown;
	}

	/**
	 * Runs the chart refresh that views and schedules use.
	 *
	 * @param int  $chart_id Chart ID.
	 * @param bool $force    Whether this is a scheduled (forced) refresh.
	 */
	private function refresh( $chart_id, $force = false ) {
		apply_filters( 'visualizer_schedule_refresh_chart', get_post( $chart_id ), $chart_id, $force );
	}

	/**
	 * Stored chart rows with one row whose first cell is a label.
	 *
	 * @param string $label First cell.
	 * @return string
	 */
	private function rows( $label ) {
		return serialize( array( array( $label ) ) );
	}

	/**
	 * Reads the first cell of a chart's stored rows.
	 *
	 * @param int $chart_id Chart ID.
	 * @return string
	 */
	private function content_of( $chart_id ) {
		clean_post_cache( $chart_id );
		$rows = maybe_unserialize( get_post_field( 'post_content', $chart_id, 'raw' ) );
		return is_array( $rows ) && isset( $rows[0][0] ) ? (string) $rows[0][0] : '';
	}

	/**
	 * The option that holds the live refresh claim of a chart.
	 *
	 * @param int $chart_id Chart ID.
	 * @return string
	 */
	private function claim_name( $chart_id ) {
		return 'visualizer-json-live-refresh_' . $chart_id;
	}

	/**
	 * The render cache key of a chart.
	 *
	 * @param int $chart_id Chart ID.
	 * @return string
	 */
	private function cache_key( $chart_id ) {
		return Visualizer_Plugin::CF_CHART_CACHE . '_' . $chart_id;
	}
}

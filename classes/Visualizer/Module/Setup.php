<?php

// +----------------------------------------------------------------------+
// | Copyright 2013  Madpixels  (email : visualizer@madpixels.net)        |
// +----------------------------------------------------------------------+
// | This program is free software; you can redistribute it and/or modify |
// | it under the terms of the GNU General Public License, version 2, as  |
// | published by the Free Software Foundation.                           |
// |                                                                      |
// | This program is distributed in the hope that it will be useful,      |
// | but WITHOUT ANY WARRANTY; without even the implied warranty of       |
// | MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the        |
// | GNU General Public License for more details.                         |
// |                                                                      |
// | You should have received a copy of the GNU General Public License    |
// | along with this program; if not, write to the Free Software          |
// | Foundation, Inc., 51 Franklin St, Fifth Floor, Boston,               |
// | MA 02110-1301 USA                                                    |
// +----------------------------------------------------------------------+
// | Author: Eugene Manuilov <eugene@manuilov.org>                        |
// +----------------------------------------------------------------------+
/**
 * General module what setups all required environment.
 *
 * @category Visualizer
 * @package Module
 *
 * @since 1.0.0
 */
class Visualizer_Module_Setup extends Visualizer_Module {

	const NAME = __CLASS__;

	/**
	 * Hook that refreshes database charts.
	 */
	const REFRESH_DB_HOOK = 'visualizer_schedule_refresh_db';

	/**
	 * Action Scheduler group that owns the refresh.
	 */
	const REFRESH_DB_GROUP = 'visualizer';

	/**
	 * Marks the refresh trigger as checked recently.
	 */
	const REFRESH_DB_CHECK_TRANSIENT = 'visualizer-refresh-db-checked';

	/**
	 * Seconds a check stays valid; matches Action Scheduler's timeout for a killed run.
	 */
	const REFRESH_DB_CHECK_WINDOW = 300;

	/**
	 * Option name prefix of the claim on the next live refresh of a JSON chart; the chart ID follows.
	 */
	const JSON_LIVE_REFRESH_CLAIM = 'visualizer-json-live-refresh_';

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 *
	 * @access public
	 * @param Visualizer_Plugin $plugin The instance of the plugin.
	 */
	public function __construct( Visualizer_Plugin $plugin ) {
		parent::__construct( $plugin );

		register_activation_hook( VISUALIZER_BASEFILE, array( $this, 'activate' ) );
		register_deactivation_hook( VISUALIZER_BASEFILE, array( $this, 'deactivate' ) );
		$this->_addAction( self::REFRESH_DB_HOOK, 'refreshDbChart' );
		$this->_addAction( 'init', 'maybe_reschedule_refresh_db' );
		$this->_addAction( 'action_scheduler_ensure_recurring_actions', 'ensure_refresh_db_action' );
		$this->_addFilter( 'visualizer_schedule_refresh_chart', 'refresh_db_for_chart', 10, 3 );
		$this->_addFilter( 'is_protected_meta', 'protect_chart_meta', 10, 3 );
		$this->_addFilter( 'wp_get_revision_ui_diff', 'remove_unreadable_rows_from_revision_diff', 10, 3 );
		$this->_addFilter( Visualizer_Plugin::FILTER_GET_CHART_SETTINGS, 'remove_image_of_unreadable_rows', 10, 2 );
		$this->_addAction( 'transition_post_status', 'delete_image_after_status_change', null, 10, 3 );
		$this->_addAction( 'transition_post_status', 'clear_cache_after_status_change', null, 10, 3 );
		$this->_addAction( 'before_delete_post', 'forget_deleted_chart' );
		$this->_addAction( 'save_post_' . Visualizer_Plugin::CPT_VISUALIZER, 'forget_saved_chart' );
		$this->_addAction( 'added_post_meta', 'forget_chart_after_meta_change', null, 10, 3 );
		$this->_addAction( 'updated_post_meta', 'forget_chart_after_meta_change', null, 10, 3 );
		$this->_addAction( 'deleted_post_meta', 'forget_chart_after_meta_change', null, 10, 3 );
		$this->_addFilter( 'pre_update_option_' . Visualizer_Plugin::CF_JSON_SCHEDULE, 'drop_one_time_json_schedules' );
		$this->_addFilter( 'pre_update_option_' . Visualizer_Plugin::CF_JSON_SCHEDULE, 'keep_scheduled_json_charts' );
		$this->_addAction( 'post_updated', 'forget_error_of_replaced_rows', null, 10, 3 );
		$this->_addFilter( 'option_' . Visualizer_Plugin::CF_JSON_SCHEDULE, 'drop_one_time_json_schedules' );
		$this->_addFilter( 'xmlrpc_enabled', 'restrict_xmlrpc_to_readable_rows' );
		$this->_addAction( 'added_post_meta', 'delete_image_after_query_change', null, 10, 3 );
		$this->_addAction( 'updated_post_meta', 'delete_image_after_query_change', null, 10, 3 );
		$this->_addFilter( 'map_meta_cap', 'deny_json_headers_meta_caps', 10, 4 );
		$this->_addFilter( 'wxr_export_skip_postmeta', 'skip_json_headers_in_export', 10, 2 );

		$this->_addAction( 'admin_init', 'adminInit' );
		$this->_addAction( 'init', 'setupCustomPostTypes' );
		$this->_addFilter( 'cron_schedules', 'custom_cron_schedules' );
		$this->_addAction( 'plugins_loaded', 'loadTextDomain' );
		$this->_addFilter( 'visualizer_logger_data', 'getLoggerData' );
		$this->_addFilter( 'visualizer_get_chart_counts', 'getUsage', 10, 2 );

		$this->_addAction( 'init', 'checkIsExistingUser' );

		// only for testing
		// $this->_addAction( 'admin_init', 'getUsage' );
	}
	/**
	 * Fetches the SDK logger data.
	 *
	 * @param array $data The default data that needs to be sent.
	 *
	 * @access public
	 */
	public function getLoggerData( $data ) {
		return $this->getUsage( $data );
	}

	/**
	 * Fetches the usage of charts.
	 *
	 * @param array $data The default data that needs to be sent.
	 * @param array $meta_keys An array of name vs. meta keys - to return how many charts have these keys.
	 *
	 * @access public
	 */
	public function getUsage( $data, $meta_keys = array() ) {
		$charts                 = array( 'types' => array(), 'sources' => array(), 'library' => array(), 'permissions' => 0, 'manual_config' => 0, 'scheduled' => 0 );
		$query_args = array(
			'post_type'         => Visualizer_Plugin::CPT_VISUALIZER,
			'posts_per_page'    => 300,
			'post_status'       => 'publish',
			'fields'            => 'ids',
			'no_rows_found'     => false,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		);

		// default permissions.
		$default_perms = array(
			'read'          => 'all',
			'read-specific' => null,
			'edit'          => 'roles',
			'edit-specific' => array( 'administrator' ),
		);

		// collect all schedules chart ids.
		$scheduled      = array_merge(
			array_keys( get_option( Visualizer_Plugin::CF_CHART_SCHEDULE, array() ) ),
			array_keys( get_option( Visualizer_Plugin::CF_DB_SCHEDULE, array() ) )
		);
		$query  = new WP_Query( $query_args );
		while ( $query->have_posts() ) {
			$chart_id   = $query->next_post();
			$type       = get_post_meta( $chart_id, Visualizer_Plugin::CF_CHART_TYPE, true );
			$charts['types'][ $type ]    = isset( $charts['types'][ $type ] ) ? $charts['types'][ $type ] + 1 : 1;
			$source     = get_post_meta( $chart_id, Visualizer_Plugin::CF_SOURCE, true );
			$charts['sources'][ $source ]    = isset( $charts['sources'][ $source ] ) ? $charts['sources'][ $source ] + 1 : 1;
			$lib     = get_post_meta( $chart_id, Visualizer_Plugin::CF_CHART_LIBRARY, true );
			$charts['library'][ $lib ]    = isset( $charts['library'][ $lib ] ) ? $charts['library'][ $lib ] + 1 : 1;
			$settings       = get_post_meta( $chart_id, Visualizer_Plugin::CF_SETTINGS, true );
			if ( is_array( $settings ) && ! empty( $settings['manual'] ) ) {
				$charts['manual_config']    = $charts['manual_config'] + 1;
			}

			// phpcs:ignore WordPress.PHP.StrictInArray.FoundNonStrictFalse
			if ( in_array( $chart_id, $scheduled, false ) ) {
				$charts['scheduled']    = $charts['scheduled'] + 1;
			}

			if ( Visualizer_Module::is_pro() ) {
				$permissions = get_post_meta( $chart_id, Visualizer_Pro::CF_PERMISSIONS, true );
				if ( ! is_array( $permissions ) || empty( $permissions['permissions'] ) || ! is_array( $permissions['permissions'] ) ) {
					continue;
				}
				$permissions = $permissions['permissions'];
				$customized = false;
				foreach ( $default_perms as $key => $val ) {
					if ( ! is_array( $val ) && ! is_null( $val ) && isset( $permissions[ $key ] ) && $permissions[ $key ] !== $val ) {
						$customized = true;
					} elseif ( is_array( $val ) && ! is_null( $val ) && isset( $permissions[ $key ] ) && is_array( $permissions[ $key ] ) && count( $permissions[ $key ] ) !== count( $val ) ) {
						$customized = true;
					}
				}
				if ( $customized ) {
					$charts['permissions'] = $charts['permissions'] + 1;
				}
			}

			if ( ! empty( $meta_keys ) ) {
				foreach ( $meta_keys as $name => $key ) {
					$data   = get_post_meta( $chart_id, $key, true );
					if ( ! empty( $data ) ) {
						$charts[ $name ] = isset( $charts[ $name ] ) ? $charts[ $name ] + 1 : 1;
					} else {
						$charts[ $name ] = 0;
					}
				}
			}
		}

		return $charts;
	}

	/**
	 * Registers custom post type for charts.
	 *
	 * @since 1.0.0
	 * @uses register_post_type() To register custom post type for charts.
	 *
	 * @access public
	 */
	public function setupCustomPostTypes() {
		register_post_type(
			Visualizer_Plugin::CPT_VISUALIZER,
			array(
				'label'  => 'Visualizer Charts',
				'public' => false,
				'supports' => array( 'revisions' ),
				'show_in_rest'          => true,
				'rest_base'             => 'visualizer',
				'rest_controller_class' => 'WP_REST_Posts_Controller',
			)
		);
	}

	/**
	 * Loads plugin text domain translations.
	 *
	 * @since 1.0.0
	 * @uses load_plugin_textdomain() To load translations for the plugin.
	 *
	 * @access public
	 */
	public function loadTextDomain() {
		load_plugin_textdomain( Visualizer_Plugin::NAME, false, dirname( plugin_basename( VISUALIZER_BASEFILE ) ) . '/languages/' );
	}

	/**
	 * Activate the plugin
	 */
	public function activate( $network_wide ) {
		if ( is_multisite() && $network_wide ) {
			foreach ( get_sites( array( 'fields' => 'ids' ) ) as $blog_id ) {
				switch_to_blog( $blog_id );
				$this->activate_on_site();
				restore_current_blog();
			}
		} else {
			$this->activate_on_site();
		}
	}

	/**
	 * Activates the plugin on a particular blog instance (supports multisite and single site).
	 */
	private function activate_on_site() {
		$this->schedule_refresh_db_action();
		add_option( 'visualizer-activated', true );
		$is_fresh_install  = get_option( 'visualizer_fresh_install', false );
		if ( ! defined( 'TI_E2E_TESTING' ) && false === $is_fresh_install ) {
			update_option( 'visualizer_fresh_install', '1' );
		}
	}

	/**
	 * Deactivate the plugin
	 */
	public function deactivate( $network_wide ) {
		if ( is_multisite() && $network_wide ) {
			foreach ( get_sites( array( 'fields' => 'ids' ) ) as $blog_id ) {
				switch_to_blog( $blog_id );
				$this->deactivate_on_site();
				restore_current_blog();
			}
		} else {
			$this->deactivate_on_site();
		}
	}

	/**
	 * Deactivates the plugin on a particular blog instance (supports multisite and single site).
	 */
	private function deactivate_on_site() {
		$this->unschedule_refresh_db_action();
		delete_option( 'visualizer-activated', true );
	}

	/**
	 * Check if plugin has been activated and then redirect to the correct page.
	 */
	public function adminInit() {
		if ( defined( 'TI_UNIT_TESTING' ) ) {
			return;
		}

		define( 'VISUALIZER_SURVEY', Visualizer_Module::is_pro() ? 'https://forms.gle/7Zo7FuZbvQ8DTvRi6' : 'https://forms.gle/muMtbcyvHn1aTvmJ7' );
		// fire any upgrades necessary.
		Visualizer_Module_Upgrade::upgrade();

		$activated_flag   = get_option( 'visualizer-activated' );
		$fresh_install    = get_option( 'visualizer_fresh_install', false );
		$is_pro           = Visualizer_Module::is_pro();
		if ( $activated_flag ) {
			if ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) {
				// Defer redirect until a normal admin request.
				return;
			}
			if ( wp_doing_cron() ) {
				// Defer redirect during cron requests.
				return;
			}
			delete_option( 'visualizer-activated' );
			if ( ! headers_sent() ) {
				if ( ! $is_pro && ! empty( $fresh_install ) ) {
					$redirect_url = array(
						'page' => 'visualizer-setup-wizard',
						'tab'  => '#step-1',
					);
				} else {
					$page_name    = Visualizer_Module::numberOfCharts() > 0 ? Visualizer_Plugin::NAME : 'viz-support';
					$redirect_url = array(
						'page' => $page_name,
					);
				}
				wp_safe_redirect(
					add_query_arg(
						$redirect_url,
						admin_url( 'admin.php' )
					)
				);
				exit();
			}
		}
	}


	/**
	 * Removes the chart content from a revision comparison for a user who cannot read the rows of the chart.
	 *
	 * WordPress compares the revisions of each post that its user can edit, and the content of a chart is its rows.
	 *
	 * @param array<int, array{id: string, name: string, diff: string}> $fields       The compared fields.
	 * @param WP_Post|false                                             $compare_from The older revision, or false for none.
	 * @param WP_Post                                                   $compare_to   The newer revision, or the post.
	 * @return array<int, array{id: string, name: string, diff: string}>
	 */
	public function remove_unreadable_rows_from_revision_diff( $fields, $compare_from, $compare_to ) {
		$parent_id = wp_is_post_revision( $compare_to );
		if ( Visualizer_Plugin::CPT_VISUALIZER !== get_post_type( $parent_id ? $parent_id : $compare_to ) ) {
			return $fields;
		}
		// The older revision can hold rows of a post-type query that the newer one no longer has.
		if ( self::can_read_chart_rows( $compare_to->ID ) && ( ! $compare_from instanceof WP_Post || self::can_read_chart_rows( $compare_from->ID ) ) ) {
			return $fields;
		}
		return array_values( wp_list_filter( $fields, array( 'id' => 'post_content' ), 'NOT' ) );
	}

	/**
	 * Removes the rendered chart image from the settings for a user who cannot read the rows of the chart.
	 *
	 * The chart editor saves a picture of the chart in the `chart-img` setting, and the picture shows the rows.
	 *
	 * @param mixed $settings The chart settings.
	 * @param int   $chart_id The chart ID.
	 * @return mixed
	 */
	public function remove_image_of_unreadable_rows( $settings, $chart_id ) {
		if ( is_array( $settings ) && isset( $settings['chart-img'] ) && ! self::can_read_chart_rows( $chart_id ) ) {
			unset( $settings['chart-img'] );
		}
		return $settings;
	}

	/**
	 * Applies the rule for the stored rows to an XML-RPC request.
	 *
	 * The XML-RPC methods of WordPress return the content of each post that its user can edit, and the content
	 * of a chart is its rows. No screen of the plugin uses XML-RPC. The XML-RPC server runs this filter when it
	 * starts, before a method checks what its user can do.
	 *
	 * @param bool $is_enabled Whether XML-RPC is enabled.
	 * @return bool
	 */
	public function restrict_xmlrpc_to_readable_rows( $is_enabled ) {
		$this->_addFilter( 'map_meta_cap', 'deny_chart_with_unreadable_rows', 10, 4 );
		return $is_enabled;
	}

	/**
	 * Refuses a chart, or a chart revision, to a user who cannot read its rows.
	 *
	 * @param string[] $caps    The primitive capabilities that the user needs.
	 * @param string   $cap     The capability that is checked.
	 * @param int      $user_id The user ID.
	 * @param mixed[]  $args    The arguments of the check: the post ID comes first.
	 * @return string[]
	 */
	public function deny_chart_with_unreadable_rows( $caps, $cap, $user_id, $args ) {
		if ( ! in_array( $cap, array( 'edit_post', 'read_post' ), true ) || empty( $args[0] ) ) {
			return $caps;
		}
		$parent_id = wp_is_post_revision( $args[0] );
		if ( Visualizer_Plugin::CPT_VISUALIZER === get_post_type( $parent_id ? $parent_id : $args[0] ) && ! self::can_read_chart_rows( $args[0] ) ) {
			$caps[] = 'do_not_allow';
		}
		return $caps;
	}

	/**
	 * Deletes the saved image of a chart that is no longer published, when its rows are not public.
	 *
	 * @param string  $new_status The new status.
	 * @param string  $old_status The old status.
	 * @param WP_Post $post       The post.
	 * @return void
	 */
	public function delete_image_after_status_change( $new_status, $old_status, $post ) {
		if ( Visualizer_Plugin::CPT_VISUALIZER === $post->post_type ) {
			self::delete_image_of_private_rows( $post->ID );
		}
	}

	/**
	 * Clears the render cache of a chart whose status changes, including when it is trashed.
	 *
	 * @param string  $new_status The new status.
	 * @param string  $old_status The old status.
	 * @param WP_Post $post       The post.
	 * @return void
	 */
	public function clear_cache_after_status_change( $new_status, $old_status, $post ) {
		if ( $new_status !== $old_status ) {
			$this->clear_chart_cache( $post->ID );
		}
	}

	/**
	 * Clears the render cache of a chart, so a deleted or unpublished chart is not served from it.
	 *
	 * @param int $post_id The post ID.
	 * @return void
	 */
	public function clear_chart_cache( $post_id ) {
		if ( Visualizer_Plugin::CPT_VISUALIZER === get_post_type( $post_id ) ) {
			delete_transient( Visualizer_Plugin::CF_CHART_CACHE . '_' . $post_id );
		}
	}

	/**
	 * Lets pages render a chart again after its rows were saved.
	 *
	 * @param int $post_id The post ID.
	 * @return void
	 */
	public function forget_saved_chart( $post_id ) {
		self::forget_rendered_chart( $post_id );
	}

	/**
	 * Lets pages render a chart again after a write of its visualizer* meta, which pages cache with its rows.
	 *
	 * @param int|array<int, int> $meta_ids  The meta ID or IDs.
	 * @param int                 $object_id The post ID.
	 * @param string              $meta_key  The meta key.
	 * @return void
	 */
	public function forget_chart_after_meta_change( $meta_ids, $object_id, $meta_key ) {
		if ( 0 === strpos( (string) $meta_key, 'visualizer' ) && Visualizer_Plugin::CPT_VISUALIZER === get_post_type( $object_id ) ) {
			self::forget_rendered_chart( $object_id );
		}
	}

	/**
	 * Removes the stored state of a chart that is being deleted.
	 *
	 * @param int $post_id The post ID.
	 * @return void
	 */
	public function forget_deleted_chart( $post_id ) {
		if ( Visualizer_Plugin::CPT_VISUALIZER !== get_post_type( $post_id ) ) {
			return;
		}
		$this->clear_chart_cache( $post_id );
		delete_option( self::JSON_LIVE_REFRESH_CLAIM . $post_id );
	}

	/**
	 * Keeps One-time JSON charts out of the schedule list, when it is read and when it is saved.
	 *
	 * A scheduler that read the list before a chart was switched to One-time could
	 * write the chart back when it saves the list; reading drops it again.
	 *
	 * @param mixed $schedules The schedule list, keyed by chart ID.
	 * @return mixed
	 */
	public function drop_one_time_json_schedules( $schedules ) {
		if ( ! is_array( $schedules ) ) {
			return $schedules;
		}
		foreach ( array_keys( $schedules ) as $chart_id ) {
			$hours = get_post_meta( (int) $chart_id, Visualizer_Plugin::CF_JSON_SCHEDULE, true );
			if ( is_numeric( $hours ) && (float) $hours < 0 ) {
				unset( $schedules[ $chart_id ] );
			}
		}
		return $schedules;
	}

	/**
	 * Keeps every scheduled JSON chart that is in the stored schedule list in a list that is saved.
	 *
	 * A scheduler saves the list it read when its run started. A chart put back in the list in the
	 * meantime, such as by Cancel after One-time was chosen, stays in it. A chart leaves the list only
	 * when it is deleted, switched to One-time or has no schedule.
	 *
	 * @param mixed $schedules The schedule list to save, keyed by chart ID.
	 * @return mixed
	 */
	public function keep_scheduled_json_charts( $schedules ) {
		if ( ! is_array( $schedules ) ) {
			return $schedules;
		}
		global $wpdb;
		// The stored list, not the one cached when this request started.
		$stored = maybe_unserialize( $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", Visualizer_Plugin::CF_JSON_SCHEDULE ) ) );
		if ( ! is_array( $stored ) ) {
			return $schedules;
		}
		foreach ( $stored as $chart_id => $time ) {
			if ( ! isset( $schedules[ $chart_id ] ) && self::is_scheduled_json_chart( (int) $chart_id ) ) {
				$schedules[ $chart_id ] = $time;
			}
		}
		return $schedules;
	}

	/**
	 * Puts a scheduled JSON chart back in the schedule list, for example after a restored revision
	 * brought its schedule back.
	 *
	 * @param int $chart_id The chart ID.
	 * @return void
	 */
	public static function keep_json_schedule_listed( $chart_id ) {
		if ( ! self::is_scheduled_json_chart( $chart_id ) ) {
			return;
		}
		$schedules = get_option( Visualizer_Plugin::CF_JSON_SCHEDULE, array() );
		$schedules = is_array( $schedules ) ? $schedules : array();
		if ( isset( $schedules[ $chart_id ] ) ) {
			return;
		}
		$hours                  = (float) get_post_meta( $chart_id, Visualizer_Plugin::CF_JSON_SCHEDULE, true );
		$schedules[ $chart_id ] = time() + (int) ( $hours * HOUR_IN_SECONDS );
		update_option( Visualizer_Plugin::CF_JSON_SCHEDULE, $schedules );
	}

	/**
	 * Tells whether a chart is a JSON chart with a schedule, which the scheduler refreshes.
	 *
	 * @param int $chart_id The chart ID.
	 * @return bool
	 */
	private static function is_scheduled_json_chart( $chart_id ) {
		if ( Visualizer_Plugin::CPT_VISUALIZER !== get_post_type( $chart_id ) || 'Visualizer_Source_Json' !== get_post_meta( $chart_id, Visualizer_Plugin::CF_SOURCE, true ) ) {
			return false;
		}
		$hours = get_post_meta( $chart_id, Visualizer_Plugin::CF_JSON_SCHEDULE, true );
		return is_numeric( $hours ) && (float) $hours >= 0;
	}

	/**
	 * Deletes the stored refresh error of a chart whose rows were replaced, since it described the old rows.
	 *
	 * A write that keeps the rows keeps the error.
	 *
	 * @param int     $post_id     The post ID.
	 * @param WP_Post $post_after  The post after the update.
	 * @param WP_Post $post_before The post before the update.
	 * @return void
	 */
	public function forget_error_of_replaced_rows( $post_id, $post_after, $post_before ) {
		if ( Visualizer_Plugin::CPT_VISUALIZER === $post_after->post_type && $post_after->post_content !== $post_before->post_content ) {
			delete_post_meta( $post_id, Visualizer_Plugin::CF_ERROR );
		}
	}

	/**
	 * Reads a chart's stored rows from the database, past any cache.
	 *
	 * @param int $chart_id The chart ID.
	 * @return string|null
	 */
	private static function stored_rows( $chart_id ) {
		global $wpdb;
		return $wpdb->get_var( $wpdb->prepare( "SELECT post_content FROM {$wpdb->posts} WHERE ID = %d", $chart_id ) );
	}

	/**
	 * Deletes the saved image of an unpublished chart that gets a post-type query.
	 *
	 * A restored revision brings the query and the image in any order.
	 *
	 * @param int    $meta_id  The meta ID.
	 * @param int    $chart_id The post ID.
	 * @param string $meta_key The meta key.
	 * @return void
	 */
	public function delete_image_after_query_change( $meta_id, $chart_id, $meta_key ) {
		if ( in_array( $meta_key, array( Visualizer_Plugin::CF_FILTER_CONFIG, Visualizer_Plugin::CF_CHART_IMAGE ), true ) ) {
			self::delete_image_of_private_rows( $chart_id );
		}
	}

	/**
	 * Marks the chart meta as protected.
	 *
	 * Chart meta selects the data source and holds its query, URL and credentials. A protected key
	 * cannot be written through the Custom Fields panel, XML-RPC or the REST API, so only the plugin sets it.
	 *
	 * @param bool   $is_protected Whether the key is protected.
	 * @param string $meta_key     Meta key.
	 * @param string $meta_type    Type of the object the meta belongs to.
	 *
	 * @return bool
	 */
	public function protect_chart_meta( $is_protected, $meta_key, $meta_type ) {
		return $is_protected || ( 'post' === $meta_type && 0 === strpos( (string) $meta_key, 'visualizer-' ) );
	}

	/**
	 * Refuses the meta capabilities for the JSON headers of a chart, which hold the saved credentials.
	 *
	 * A super administrator of a network passes the capability of every other protected key, and XML-RPC
	 * returns the custom fields that its user can edit.
	 *
	 * @param list<string>      $caps    The primitive capabilities that the user needs.
	 * @param string            $cap     The capability that is checked.
	 * @param int               $user_id The user ID.
	 * @param array<int, mixed> $args    The arguments of the check: the post ID, then the meta key.
	 * @return list<string>
	 */
	public function deny_json_headers_meta_caps( $caps, $cap, $user_id, $args ) {
		$is_meta_cap = in_array( $cap, array( 'edit_post_meta', 'add_post_meta', 'delete_post_meta' ), true );
		if ( $is_meta_cap && isset( $args[1] ) && Visualizer_Plugin::CF_JSON_HEADERS === $args[1] ) {
			return array( 'do_not_allow' );
		}
		return $caps;
	}

	/**
	 * Leaves the JSON headers of a chart, which hold the saved credentials, out of a WordPress export.
	 *
	 * @param bool   $skip     Whether the export leaves the meta out.
	 * @param string $meta_key The meta key.
	 * @return bool
	 */
	public function skip_json_headers_in_export( $skip, $meta_key ) {
		return $skip || Visualizer_Plugin::CF_JSON_HEADERS === $meta_key;
	}

	/**
	 * Refresh the specific chart from the db.
	 *
	 * @param WP_Post|null $chart The chart object.
	 * @param int          $chart_id The chart id.
	 * @param bool         $force If this is true, then the chart data will be force refreshed. If false, data will be refreshed only if the chart requests live data.
	 *
	 * @access public
	 */
	public function refresh_db_for_chart( $chart, $chart_id, $force = false ) {
		if ( ! $chart_id ) {
			return $chart;
		}

		if ( ! $chart ) {
			$chart = get_post( $chart_id );
		}

		if ( ! $chart ) {
			return $chart;
		}

		// check if the source is correct.
		$source     = get_post_meta( $chart_id, Visualizer_Plugin::CF_SOURCE, true );
		$load_series = false;
		$report_rows = false;
		$editable    = get_post_meta( $chart_id, Visualizer_Plugin::CF_EDITABLE_TABLE, true );
		$rows_before = null;
		$version_before = null;
		switch ( $source ) {
			case 'Visualizer_Source_Query':
				// check if its a live-data chart or a cached-data chart.
				if ( ! $force ) {
					$hours = get_post_meta( $chart_id, Visualizer_Plugin::CF_DB_SCHEDULE, true );
					if ( ! empty( $hours ) ) {
						// cached, bail!
						return $chart;
					}
				}

				$params     = get_post_meta( $chart_id, Visualizer_Plugin::CF_DB_QUERY, true );
				$source     = new Visualizer_Source_Query( $params, $chart_id );
				$source->fetch( false );
				$load_series = true;
				break;
			case 'Visualizer_Source_Json':
				// check if its a live-data chart or a cached-data chart.
				if ( ! $force ) {
					$hours = get_post_meta( $chart_id, Visualizer_Plugin::CF_JSON_SCHEDULE, true );
					if ( ! empty( $hours ) ) {
						// cached, bail!
						return $chart;
					}
					if ( ! $this->claim_live_json_refresh( $chart_id ) ) {
						// refreshed recently, show the stored rows.
						return $chart;
					}
				}

				$rows_before = self::stored_rows( $chart_id );
				$version_before = self::render_version( $chart_id );
				$url        = get_post_meta( $chart_id, Visualizer_Plugin::CF_JSON_URL, true );
				$root       = get_post_meta( $chart_id, Visualizer_Plugin::CF_JSON_ROOT, true );
				$paging     = get_post_meta( $chart_id, Visualizer_Plugin::CF_JSON_PAGING, true );
				$series     = get_post_meta( $chart_id, Visualizer_Plugin::CF_SERIES, true );
				$source     = new Visualizer_Source_Json( array( 'url' => $url, 'root' => $root, 'paging' => $paging ) );
				$source->refresh( $series, $editable );
				// refresh() already read the rows of an editable table.
				$editable    = false;
				// A report chosen in the WooCommerce tab stores report rows, while the chart still reads that report.
				$report_rows = ! empty( get_post_meta( $chart_id, Visualizer_Plugin::CF_JSON_WOOCOMMERCE_SOURCE, true ) ) && $source->isWooCommerceReport();
				break;
			case 'Visualizer_Source_Csv_Remote':
				// check if its a live-data chart or a cached-data chart.
				if ( ! $force ) {
					// The scheduled import runs from cron, not inside a view.
					return $chart;
				}
				do_action( 'visualizer_schedule_import' );
				return get_post( $chart_id );
			default:
				return $chart;
		}

		// Editable-table query charts fetch again here, so check the error after this read.
		$content    = $source->getData( $editable );
		$error      = $source->get_error();
		if ( empty( $error ) ) {
			$this->disableRevisionsTemporarily();
			if ( $load_series ) {
				update_post_meta( $chart_id, Visualizer_Plugin::CF_SERIES, $source->getSeries() );
			}

			$allow_html = false;
			$settings   = get_post_meta( $chart_id, Visualizer_Plugin::CF_SETTINGS, true );
			if ( isset( $settings['allowHtml'] ) && intval( $settings['allowHtml'] ) === 1 ) {
				$allow_html = true;
			}

			$allow_html = apply_filters( 'visualizer_allow_html_content', $allow_html, $chart_id, $chart );

			if ( $allow_html ) {
				kses_remove_filters();
			}

			wp_update_post(
				array(
					'ID'            => $chart_id,
					'post_content'  => $content,
				)
			);

			if ( $allow_html ) {
				kses_init_filters();
			}

			$chart = get_post( $chart_id );
			delete_post_meta( $chart_id, Visualizer_Plugin::CF_ERROR );
			delete_transient( Visualizer_Plugin::CF_CHART_CACHE . '_' . $chart_id );
			if ( $report_rows ) {
				self::store_woocommerce_report_marker( $chart_id, true );
			}
		} elseif ( null === $version_before || self::render_version( $chart_id ) === $version_before ) {
			// A chart written while the JSON fetch ran, even with the same rows, is not what this error is about.
			update_post_meta( $chart_id, Visualizer_Plugin::CF_ERROR, sprintf( 'Error while updating chart: %s', $error ) );
			// Rows stored while the error was written drop it too; an import after this drops it itself.
			if ( null !== $rows_before && self::stored_rows( $chart_id ) !== $rows_before ) {
				delete_post_meta( $chart_id, Visualizer_Plugin::CF_ERROR );
			}
		}

		return $chart;
	}

	/**
	 * Claims the live refresh of a JSON chart that has no schedule, at most once per interval.
	 *
	 * The claim is stored before the fetch, so concurrent views and failed fetches also wait.
	 * It is an option row rather than a transient, so it can be claimed atomically.
	 *
	 * @param int $chart_id The chart ID.
	 * @return bool Whether this view may refresh the chart.
	 */
	private function claim_live_json_refresh( $chart_id ) {
		/**
		 * Filters how often a JSON chart without a schedule is refreshed when it is viewed.
		 *
		 * @param int $seconds  Minimum seconds between two refreshes. Less than 1 refreshes on every view.
		 * @param int $chart_id The chart ID.
		 */
		$interval = (int) apply_filters( 'visualizer_json_live_refresh_interval', 10 * MINUTE_IN_SECONDS, $chart_id );
		if ( $interval < 1 ) {
			return true;
		}

		global $wpdb;
		$name  = self::JSON_LIVE_REFRESH_CLAIM . $chart_id;
		$now   = time();
		$until = $now + $interval;

		// Each statement either claims the refresh or changes nothing, so only one of
		// several concurrent views gets it. The option cache is bypassed on purpose.
		$inserted = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'off')", $name, $until ) );
		if ( 1 === $inserted ) {
			return true;
		}
		$held = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) );
		if ( null === $held || (int) $held > $now ) {
			return false;
		}
		$taken = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", $until, $name, $held ) );
		return 1 === $taken;
	}

	/**
	 * Refresh the Database chart type.
	 *
	 * @access public
	 */
	public function refreshDbChart() {
		// NOTE: This use a different key from normal schedule. Updated only by Database chart. Check `visualizer_schedule_import` action.
		$chart_schedules = get_option( Visualizer_Plugin::CF_DB_SCHEDULE, array() );
		if ( ! $chart_schedules ) {
			return;
		}

		if ( ! defined( 'VISUALIZER_DO_NOT_DIE' ) ) {
			// define this so that the ajax call does not die
			// this means that if the new version of pro and the old version of free are installed, only the first chart will be updated
			define( 'VISUALIZER_DO_NOT_DIE', true );
		}

		$new_schedules = array();
		$current_time  = time();
		foreach ( $chart_schedules as $chart_id => $scheduled_time ) {

			// Skip deleted charts.
			if ( false === get_post_status( $chart_id ) ) {
				continue;
			}

			$new_schedules[ $chart_id ] = $scheduled_time;

			// Should we do an update?
			if ( $scheduled_time > $current_time ) {
				continue;
			}

			$this->refresh_db_for_chart( null, $chart_id, true );

			// Clear existing chart cache.
			$cache_key = Visualizer_Plugin::CF_CHART_CACHE . '_' . $chart_id;
			if ( get_transient( $cache_key ) ) {
				delete_transient( $cache_key );
			}

			$scheduled_hours            = get_post_meta( $chart_id, Visualizer_Plugin::CF_DB_SCHEDULE, true );
			$new_schedules[ $chart_id ] = $current_time + $scheduled_hours * HOUR_IN_SECONDS;
		}
		update_option( Visualizer_Plugin::CF_DB_SCHEDULE, $new_schedules );
	}

	/**
	 * Save flag for existing users.
	 */
	public function checkIsExistingUser() {
		$chart_exists = get_option( 'visualizer-new-user', '' );
		if ( '' === $chart_exists ) {
			$charts = get_posts(
				array(
					'post_type' => Visualizer_Plugin::CPT_VISUALIZER,
					'fields' => 'ids',
				)
			);
			update_option( 'visualizer-new-user', ! empty( $charts ) ? 'no' : 'yes' );
		}
	}

	/**
	 * Add custom cron schedules.
	 *
	 * @param array $schedules The current schedules options.
	 * @return array The modified schedules options.
	 */
	public function custom_cron_schedules( $schedules ) {
		$schedules['visualizer_ten_minutes'] = array(
			'interval' => 600,
			'display'  => __( 'Every 10 minutes', 'visualizer' ),
		);

		return $schedules;
	}

	/**
	 * Schedule the recurring DB refresh action.
	 */
	private function schedule_refresh_db_action(): void {
		$hook         = self::REFRESH_DB_HOOK;
		$group        = self::REFRESH_DB_GROUP;
		$schedules    = wp_get_schedules();
		$interval_key = apply_filters( 'visualizer_chart_schedule_interval', 'visualizer_ten_minutes' );

		// wp_schedule_event() refuses an unregistered schedule.
		if ( ! isset( $schedules[ $interval_key ]['interval'] ) ) {
			$interval_key = 'visualizer_ten_minutes';
		}

		$interval = isset( $schedules[ $interval_key ]['interval'] ) ? (int) $schedules[ $interval_key ]['interval'] : 600;
		// gmt_offset can be fractional, and WP-Cron keys its array by this value.
		$timestamp = (int) ( strtotime( 'midnight' ) - get_option( 'gmt_offset' ) * HOUR_IN_SECONDS );

		// West of UTC that midnight is still ahead; start from the previous one.
		if ( $timestamp > time() ) {
			$timestamp -= DAY_IN_SECONDS;
		}

		if (
			visualizer_can_use_action_scheduler()
			&& function_exists( 'as_next_scheduled_action' )
			&& function_exists( 'as_schedule_recurring_action' )
		) {
			$next = as_next_scheduled_action( $hook, array(), $group );
			if ( false === $next ) {
				// Unique: a concurrent request can arrive while nothing is pending.
				as_schedule_recurring_action( $timestamp, $interval, $hook, array(), $group, true );

				// Returns 0 on failure, so ask the store.
				$next = as_next_scheduled_action( $hook, array(), $group );
			}

			// Drop the WP-Cron fallback only once the action exists.
			if ( false !== $next ) {
				wp_clear_scheduled_hook( $hook );
				return;
			}
		}

		// Re-arming a live event would pin it to a past timestamp and keep it due.
		$event = wp_get_scheduled_event( $hook );
		if ( $event && $event->schedule === $interval_key ) {
			return;
		}

		// Schedule first so a refused replacement keeps the old event, then remove the old one
		// by its timestamp: wp_clear_scheduled_hook() would take the new one too.
		if ( false === wp_schedule_event( $timestamp, $interval_key, $hook ) ) {
			return;
		}

		// A matching timestamp was already overwritten in place.
		if ( $event && $event->timestamp !== $timestamp ) {
			wp_unschedule_event( $event->timestamp, $hook );
		}
	}

	/**
	 * Check once per window, on init, that something still fires the refresh.
	 */
	public function maybe_reschedule_refresh_db(): void {
		if ( get_transient( self::REFRESH_DB_CHECK_TRANSIENT ) ) {
			return;
		}

		$this->ensure_refresh_db_action();

		// Cache only a check that left a trigger; a failed one retries next request.
		if ( $this->has_refresh_db_trigger() ) {
			set_transient( self::REFRESH_DB_CHECK_TRANSIENT, 1, self::REFRESH_DB_CHECK_WINDOW );
		}
	}

	/**
	 * Keep the DB refresh scheduled.
	 *
	 * A killed run never reaches schedule_next_instance(), so Action Scheduler's chain ends there.
	 */
	public function ensure_refresh_db_action(): void {
		if ( ! $this->refresh_db_is_settled() ) {
			$this->schedule_refresh_db_action();
		}
	}

	/**
	 * Whether the refresh is on Action Scheduler with no WP-Cron event beside it.
	 *
	 * @return bool
	 */
	private function refresh_db_is_settled(): bool {
		$hook = self::REFRESH_DB_HOOK;

		if (
			visualizer_can_use_action_scheduler()
			&& function_exists( 'as_next_scheduled_action' )
			&& function_exists( 'as_schedule_recurring_action' )
		) {
			return false !== as_next_scheduled_action( $hook, array(), self::REFRESH_DB_GROUP )
				&& ! wp_next_scheduled( $hook );
		}

		return (bool) wp_next_scheduled( $hook );
	}

	/**
	 * Whether anything will fire the refresh hook again.
	 *
	 * @return bool
	 */
	private function has_refresh_db_trigger(): bool {
		$hook = self::REFRESH_DB_HOOK;

		if ( visualizer_can_use_action_scheduler() && function_exists( 'as_next_scheduled_action' ) ) {
			if ( false !== as_next_scheduled_action( $hook, array(), self::REFRESH_DB_GROUP ) ) {
				return true;
			}
		}

		return (bool) wp_next_scheduled( $hook );
	}

	/**
	 * Unschedule the recurring DB refresh action.
	 */
	private function unschedule_refresh_db_action(): void {
		$hook  = self::REFRESH_DB_HOOK;
		$group = self::REFRESH_DB_GROUP;
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( $hook, array(), $group );
		}
		wp_clear_scheduled_hook( $hook );
	}
}

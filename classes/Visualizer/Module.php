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
 * Base class for all modules. Implements routine methods required by all modules.
 *
 * @category Visualizer
 * @package Module
 *
 * @since 1.0.0
 */
class Visualizer_Module {

	/**
	 * The CSS properties the chart sidebars offer for customcss.
	 *
	 * @var string[]
	 */
	const CSS_PROPERTIES = array( 'color', 'background-color', 'transform' );

	/**
	 * The CSS colour keywords accepted in customcss: the named colours, transparent and currentcolor.
	 *
	 * @var string[]
	 */
	const COLOR_KEYWORDS = array(
		'aliceblue', 'antiquewhite', 'aqua', 'aquamarine', 'azure', 'beige', 'bisque', 'black',
		'blanchedalmond', 'blue', 'blueviolet', 'brown', 'burlywood', 'cadetblue', 'chartreuse',
		'chocolate', 'coral', 'cornflowerblue', 'cornsilk', 'crimson', 'cyan', 'darkblue', 'darkcyan',
		'darkgoldenrod', 'darkgray', 'darkgreen', 'darkgrey', 'darkkhaki', 'darkmagenta', 'darkolivegreen',
		'darkorange', 'darkorchid', 'darkred', 'darksalmon', 'darkseagreen', 'darkslateblue',
		'darkslategray', 'darkslategrey', 'darkturquoise', 'darkviolet', 'deeppink', 'deepskyblue',
		'dimgray', 'dimgrey', 'dodgerblue', 'firebrick', 'floralwhite', 'forestgreen', 'fuchsia',
		'gainsboro', 'ghostwhite', 'gold', 'goldenrod', 'gray', 'green', 'greenyellow', 'grey', 'honeydew',
		'hotpink', 'indianred', 'indigo', 'ivory', 'khaki', 'lavender', 'lavenderblush', 'lawngreen',
		'lemonchiffon', 'lightblue', 'lightcoral', 'lightcyan', 'lightgoldenrodyellow', 'lightgray',
		'lightgreen', 'lightgrey', 'lightpink', 'lightsalmon', 'lightseagreen', 'lightskyblue',
		'lightslategray', 'lightslategrey', 'lightsteelblue', 'lightyellow', 'lime', 'limegreen', 'linen',
		'magenta', 'maroon', 'mediumaquamarine', 'mediumblue', 'mediumorchid', 'mediumpurple',
		'mediumseagreen', 'mediumslateblue', 'mediumspringgreen', 'mediumturquoise', 'mediumvioletred',
		'midnightblue', 'mintcream', 'mistyrose', 'moccasin', 'navajowhite', 'navy', 'oldlace', 'olive',
		'olivedrab', 'orange', 'orangered', 'orchid', 'palegoldenrod', 'palegreen', 'paleturquoise',
		'palevioletred', 'papayawhip', 'peachpuff', 'peru', 'pink', 'plum', 'powderblue', 'purple',
		'rebeccapurple', 'red', 'rosybrown', 'royalblue', 'saddlebrown', 'salmon', 'sandybrown', 'seagreen',
		'seashell', 'sienna', 'silver', 'skyblue', 'slateblue', 'slategray', 'slategrey', 'snow',
		'springgreen', 'steelblue', 'tan', 'teal', 'thistle', 'tomato', 'turquoise', 'violet', 'wheat',
		'white', 'whitesmoke', 'yellow', 'yellowgreen', 'transparent', 'currentcolor',
	);

	/**
	 * The instance of wpdb class.
	 *
	 * @since 1.0.0
	 *
	 * @access protected
	 * @var wpdb
	 */
	protected $_wpdb = null;

	/**
	 * The plugin instance.
	 *
	 * @since 1.0.0
	 *
	 * @access protected
	 * @var Visualizer_Plugin
	 */
	protected $_plugin = null;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 * @global wpdb $wpdb Current database connection.
	 *
	 * @access public
	 * @param Visualizer_Plugin $plugin The instance of the plugin.
	 */
	public function __construct( Visualizer_Plugin $plugin ) {
		global $wpdb;

		$this->_wpdb = $wpdb;
		$this->_plugin = $plugin;

		$this->_addFilter( Visualizer_Plugin::FILTER_UNDO_REVISIONS, 'undoRevisions', 10, 2 );
		$this->_addFilter( Visualizer_Plugin::FILTER_HANDLE_REVISIONS, 'handleExistingRevisions', 10, 2 );
		$this->_addFilter( Visualizer_Plugin::FILTER_GET_CHART_DATA_AS, 'getDataAs', 10, 3 );
		$this->_addAction( 'pre_get_posts', 'PreGetPosts' );
		register_shutdown_function( array( $this, 'onShutdown' ) );
	}

	/**
	 * Register a shutdown hook to catch fatal errors.
	 *
	 * @since ?
	 *
	 * @access public
	 */
	public function onShutdown() {
		$error = error_get_last();
		if ( $error && $error['type'] === E_ERROR && false !== strpos( $error['file'], 'Visualizer/' ) ) {
			do_action( 'themeisle_log_event', Visualizer_Plugin::NAME, sprintf( 'Critical error %s', print_r( $error, true ) ), 'error', __FILE__, __LINE__ );
		}
	}

	/**
	 * Registers an action hook.
	 *
	 * @since 1.0.0
	 * @uses add_action() To register action hook.
	 *
	 * @access protected
	 * @param string $tag The name of the action to which the $method is hooked.
	 * @param string $method The name of the method to be called.
	 * @param bool   $methodClass The root of the method.
	 * @param int    $priority optional. Used to specify the order in which the functions associated with a particular action are executed (default: 10). Lower numbers correspond with earlier execution, and functions with the same priority are executed in the order in which they were added to the action.
	 * @param int    $accepted_args optional. The number of arguments the function accept (default 1).
	 * @return Visualizer_Module
	 */
	protected function _addAction( $tag, $method, $methodClass = null, $priority = 10, $accepted_args = 1 ) {
		add_action( $tag, array( $methodClass ? $methodClass : $this, $method ), $priority, $accepted_args );
		return $this;
	}

	/**
	 * Registers AJAX action hook.
	 *
	 * @since 1.0.0
	 *
	 * @access public
	 * @param string  $tag The name of the AJAX action to which the $method is hooked.
	 * @param string  $method Optional. The name of the method to be called. If the name of the method is not provided, tag name will be used as method name.
	 * @param bool    $methodClass The root of the method.
	 * @param boolean $logged_in Optional. Determines if we should register hook for logged in users.
	 * @param boolean $logged_out Optional. Determines if we should register hook for not logged in users.
	 * @return Visualizer_Module
	 */
	protected function _addAjaxAction( $tag, $method = '', $methodClass = null, $logged_in = true, $logged_out = false ) {
		if ( $logged_in ) {
			$this->_addAction( 'wp_ajax_' . $tag, $method, $methodClass );
		}

		if ( $logged_out ) {
			$this->_addAction( 'wp_ajax_nopriv_' . $tag, $method, $methodClass );
		}

		return $this;
	}

	/**
	 * Registers a filter hook.
	 *
	 * @since 1.0.0
	 * @uses add_filter() To register filter hook.
	 *
	 * @access protected
	 * @param string $tag The name of the filter to hook the $method to.
	 * @param string $method The name of the method to be called when the filter is applied.
	 * @param int    $priority optional. Used to specify the order in which the functions associated with a particular action are executed (default: 10). Lower numbers correspond with earlier execution, and functions with the same priority are executed in the order in which they were added to the action.
	 * @param int    $accepted_args optional. The number of arguments the function accept (default 1).
	 * @return Visualizer_Module
	 */
	protected function _addFilter( $tag, $method, $priority = 10, $accepted_args = 1 ) {
		add_filter( $tag, array( $this, $method ), $priority, $accepted_args );
		return $this;
	}

	/**
	 * Registers a hook for shortcode tag.
	 *
	 * @since 1.0.0
	 * @uses add_shortcode() To register shortcode hook.
	 *
	 * @access protected
	 * @param string $tag Shortcode tag to be searched in post content.
	 * @param string $method Hook to run when shortcode is found.
	 * @return Visualizer_Module
	 */
	protected function _addShortcode( $tag, $method ) {
		add_shortcode( $tag, array( $this, $method ) );
		return $this;
	}

	/**
	 * Snapshot revision IDs of the charts shown as saved in this request, keyed by chart ID.
	 *
	 * @var array<int, int>
	 */
	private static $saved_snapshots = array();

	/**
	 * The post meta key of a chart's render version, which changes whenever its rows or report marker change.
	 */
	const RENDER_VERSION = '_visualizer_render_version';

	/**
	 * The meta key that marks the revision the classic editor takes when it opens. Only that
	 * snapshot starts an edit session: other writers can leave revisions of a chart behind.
	 * The key does not start with "visualizer", so it is never copied to the chart.
	 */
	const EDIT_SNAPSHOT = '_visualizer_edit_snapshot';

	/**
	 * A wrapper around the actual function _getDataAs. This function is invoked as a filter.
	 *
	 * @since 3.2.0
	 */
	public function getDataAs( $data, $chart_id, $type ) {
		return $this->_getDataAs( $chart_id, $type );
	}

	/**
	 * Extracts the data for a chart and prepares it for the given type.
	 *
	 * @access public
	 * @param int    $chart_id The chart id.
	 * @param string $type The exported type.
	 */
	public function _getDataAs( $chart_id, $type ) {
		$final       = null;
		$success    = false;
		if ( $chart_id ) {
			$chart   = get_post( $chart_id );
			$success = $chart && $chart->post_type === Visualizer_Plugin::CPT_VISUALIZER;
		}
		if ( $success ) {
			// Serve the rows the page shows, not an edit that is not saved.
			$chart = self::saved_chart( $chart );
			$settings = get_post_meta( $chart_id, Visualizer_Plugin::CF_SETTINGS, true );
			$rows   = array();
			$series = get_post_meta( $chart_id, Visualizer_Plugin::CF_SERIES, true );
			$data = self::get_chart_data( $chart, $type, false, 'print' === $type );
			if ( ! empty( $series ) ) {
				$row = array();
				foreach ( $series as $array ) {
					$row[] = $array['label'];
				}
				$rows[] = $row;
				$row    = array();
				foreach ( $series as $array ) {
					$row[] = $array['type'];
				}
				$rows[] = $row;
			}
			if ( ! empty( $data ) ) {
				foreach ( $data as $array ) {
					// ignore strings
					if ( ! is_array( $array ) ) {
						continue;
					}
					// if this is an array of arrays...
					if ( is_array( $array[0] ) ) {
						foreach ( $array as $arr ) {
							$rows[] = $arr;
						}
					} else {
						// just an array
						$rows[] = $array;
					}
				}
			}

			$title       = 'visualizer#' . $chart_id;
			if ( ! empty( $settings['title'] ) ) {
				$title  = $settings['title'];
			}
			// for ChartJS, title is an array.
			if ( is_array( $title ) && isset( $title['text'] ) ) {
				$title = $title['text'];
			}
			if ( empty( $title ) ) {
				$title  = 'visualizer#' . $chart_id;
			}

			$filename   = $title;
			switch ( $type ) {
				case 'csv':
					$final   = $this->_getCSV( $rows, $filename, false );
					break;
				case 'csv-display':
					$final   = $this->_getCSV( $rows, $filename, true );
					break;
				case 'xls':
					$final   = $this->_getExcel( $rows, $filename );
					break;
				case 'print':
					$final   = $this->_getHTML( $rows );
					break;
				case 'image':
					$final   = $this->_getImage( $chart );
					break;
			}
		}
		return $final;
	}

	/**
	 * Prepares a CSV.
	 *
	 * @access private
	 * @param array  $rows The array of data.
	 * @param string $filename The name of the file to use.
	 * @param bool   $enclose Enclose strings that have commas in them in double quotes.
	 */
	private function _getCSV( $rows, $filename, $enclose ) {
		$filename .= '.csv';

		$bom = chr( 0xEF ) . chr( 0xBB ) . chr( 0xBF );
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$fp = function_exists( 'tmpfile' ) ? @tmpfile() : null;
		if ( ! $fp ) {
			if ( ! function_exists( 'wp_tempnam' ) ) {
				require_once ABSPATH . 'wp-admin/includes/file.php';
			}
			$fp = fopen( wp_tempnam(), 'w+' );
		}
		if ( ! $fp ) {
			return array( 'csv' => '', 'name' => $filename, 'string' => '' );
		}
		if ( ! apply_filters( 'vizualizer_export_include_series_type', true ) ) {
			unset( $rows[1] );
			$rows = array_values( $rows );
		}
		// support for MS Excel
		fprintf( $fp, $bom );
		foreach ( $rows as $row ) {
			fputcsv( $fp, $row, ',', '"', VISUALIZER_CSV_ESCAPE );
		}
		rewind( $fp );
		$csv = '';
		$array = fgetcsv( $fp, 0, ',', '"', VISUALIZER_CSV_ESCAPE );
		while ( $array !== false ) {
			if ( strlen( $csv ) > 0 ) {
				$csv .= PHP_EOL;
			}
			// if enclosure is required, check every item of this line
			// if a comma exists in the item, add enclosure.
			if ( $enclose ) {
				$temp_array = array();
				foreach ( $array as $item ) {
					if ( strpos( $item, ',' ) !== false ) {
						$item = VISUALIZER_CSV_ENCLOSURE . $item . VISUALIZER_CSV_ENCLOSURE;
					}
					$temp_array[] = $item;
				}
				$array = $temp_array;
			}
			$csv  .= implode( ',', $array );
			$array = fgetcsv( $fp, 0, ',', '"', VISUALIZER_CSV_ESCAPE );
		}
		fclose( $fp );

		return array(
			'csv'  => $csv,
			'name' => $filename,
			'string' => str_replace( $bom, '', $csv ),
		);
	}

	/**
	 * Prepares an Excel file.
	 *
	 * @access private
	 * @param array  $rows The array of data.
	 * @param string $filename The name of the file to use.
	 */
	private function _getExcel( $rows, $filename ) {
		// OpenSpout allows for long sheet names, but let's keep the same limit for compatibility.
		$chart     = substr( $filename, 0, 30 );
		$filename .= '.xlsx';
		if ( ! apply_filters( 'vizualizer_export_include_series_type', true ) ) {
			unset( $rows[1] );
			$rows = array_values( $rows );
			$rows = array_map(
				function ( $r ) {
					return array_map( 'strval', $r );
				},
				$rows
			);
		}
		$vendor_file = VISUALIZER_ABSPATH . '/vendor/autoload.php';
		if ( is_readable( $vendor_file ) ) {
			include_once $vendor_file;
		}
		$xlsData = '';
		if ( class_exists( 'OpenSpout\Writer\Common\Creator\WriterEntityFactory' ) ) {
			try {
				// Use OpenSpout to create the XLSX file in memory.
				$writer = \OpenSpout\Writer\Common\Creator\WriterEntityFactory::createXLSXWriter();
				$writer->openToFile( 'php://output' ); // Open to output instead of a file.
				$writer->getCurrentSheet()->setName( sanitize_title( $chart ) );

				// Write rows.
				foreach ( $rows as $row ) {
					$rowFromValues = \OpenSpout\Writer\Common\Creator\WriterEntityFactory::createRowFromArray( $row );
					$writer->addRow( $rowFromValues );
				}

				ob_start();
				$writer->close(); // Saves and closes the file in the output buffer.
				$xlsData = ob_get_clean();
			} catch ( Exception $e ) {
				do_action( 'themeisle_log_event', Visualizer_Plugin::NAME, 'OpenSpout writer error: ' . $e->getMessage(), 'error', __FILE__, __LINE__ );
				error_log( 'OpenSpout writer error: ' . $e->getMessage() );
			}
		} else {
			do_action( 'themeisle_log_event', Visualizer_Plugin::NAME, 'Class OpenSpout\Writer\Common\Creator\WriterEntityFactory does not exist!', 'error', __FILE__, __LINE__ );
			error_log( 'Class OpenSpout\Writer\Common\Creator\WriterEntityFactory does not exist!' );
		}
		return array(
			'csv'  => 'data:application/vnd.ms-excel;base64,' . base64_encode( $xlsData ),
			'name' => $filename,
			'raw' => base64_encode( $xlsData ),
		);
	}

	/**
	 * Prepares an HTML table.
	 *
	 * @access private
	 * @param array $rows The array of data.
	 */
	private function _getHTML( $rows ) {
		$css        = '
					table.visualizer-print {
						border-collapse: collapse;
					}
					table.visualizer-print, table.visualizer-print th, table.visualizer-print td {
						border: 1px solid #000;
					}
		';
		$html       = '';
		$html       .= '
		<html>
			<head>
				<style>
					' . apply_filters( 'visualizer_print_css', $css ) . '
				</style>
			</head>
			<body>';

		$table      = '<table class="visualizer-print">';
		$index      = 0;
		foreach ( $rows as $row ) {
			// skip the data type row.
			if ( 1 === $index ) {
				++$index;
				continue;
			}

			$table  .= '<tr>';
			foreach ( $row as $col ) {
				if ( $index === 0 ) {
					$table  .= '<th>' . $col . '</th>';
				} else {
					$table  .= '<td>' . $col . '</td>';
				}
			}
			$table  .= '</tr>';
			++$index;
		}
		$table      .= '</table>';

		$html       .= apply_filters( 'visualizer_print_table', $table ) . '
			</body>
		</html>';
		return array(
			'csv'  => $html,
		);
	}

	/**
	 * Disable revisions temporarily for visualizer post type.
	 *
	 * @return callable(int, WP_Post): int The filter that was added, so the caller can remove it again.
	 */
	final protected function disableRevisionsTemporarily() {
		$keep_none = function ( $num, $post ) {
			if ( $post->post_type === Visualizer_Plugin::CPT_VISUALIZER ) {
				return 0;
			}
			return $num;
		};
		add_filter( 'wp_revisions_to_keep', $keep_none, 10, 2 );
		return $keep_none;
	}

	/**
	 * Ends an edit session of the classic editor: discards the edit (restoring the
	 * snapshot taken when the editor opened) or keeps it, then deletes every revision.
	 *
	 * The revisions only hold that snapshot and the edits made since, so none is kept:
	 * the next editor open takes a fresh snapshot of the saved chart.
	 *
	 * @param int  $chart_id     The chart ID.
	 * @param bool $restore      Whether to discard the edit.
	 * @param bool $lone_snapshot Whether to end a session that holds only its snapshot, as Cancel does
	 *                            after settings such as the schedule changed without new rows.
	 * @param bool $from_editor   Whether the classic editor ends its own session, so its oldest revision
	 *                            is restored even without the snapshot mark.
	 * @return bool If an edit session was found.
	 */
	final public function undoRevisions( $chart_id, $restore = false, $lone_snapshot = false, $from_editor = false ) {
		do_action( 'themeisle_log_event', Visualizer_Plugin::NAME, sprintf( 'undoRevisions for %d with%s restore', $chart_id, ( $restore ? '' : 'out' ) ), 'debug', __FILE__, __LINE__ );
		if ( get_post_type( $chart_id ) !== Visualizer_Plugin::CPT_VISUALIZER ) {
			return false;
		}
		$revisions = self::chartRevisions( $chart_id );
		if ( $restore && ! $from_editor && $revisions && ! self::isEditSnapshot( reset( $revisions ) ) ) {
			// Revisions left by other writers are not an edit, so the chart is not rolled back to them.
			return false;
		}
		if ( count( $revisions ) > ( $lone_snapshot ? 0 : 1 ) ) {
			$revision_ids = array_keys( $revisions );

			do_action( 'themeisle_log_event', Visualizer_Plugin::NAME, sprintf( 'found %d revisions = %s', count( $revisions ), print_r( $revision_ids, true ) ), 'debug', __FILE__, __LINE__ );

			// The edit ends here, so the chart is no longer shown from its snapshot.
			unset( self::$saved_snapshots[ (int) $chart_id ] );

			// when we restore, a new revision is likely to be created. so, let's disable revisions for the time being.
			$keep_none = $this->disableRevisionsTemporarily();

			if ( $restore ) {
				// restore to the oldest one i.e. the snapshot taken when the editor opened.
				wp_restore_post_revision( reset( $revision_ids ) );
			}

			// delete all revisions, the snapshot included. Listing them again here would find none while they are disabled.
			foreach ( $revision_ids as $id ) {
				wp_delete_post_revision( $id );
			}
			remove_filter( 'wp_revisions_to_keep', $keep_none, 10 );

			return true;
		}
		return false;
	}

	/**
	 * Lists the revisions of a chart, oldest first, whatever revision filters are active.
	 *
	 * WordPress' wp_get_post_revisions() returns none while revisions are disabled, which several
	 * chart writes do for the rest of the request.
	 *
	 * @param int $chart_id The chart ID.
	 * @return array<int, WP_Post> The revisions, keyed by ID.
	 */
	private static function chartRevisions( $chart_id ) {
		$revisions = get_children(
			array(
				'post_parent' => $chart_id,
				'post_type'   => 'revision',
				'post_status' => 'inherit',
				'orderby'     => 'date ID',
				'order'       => 'ASC',
			)
		);
		foreach ( $revisions as $id => $revision ) {
			if ( wp_is_post_autosave( $revision ) ) {
				unset( $revisions[ $id ] );
			}
		}
		return $revisions;
	}

	/**
	 * Returns the snapshot taken when the classic editor opened, while the chart holds an edit that is not saved.
	 *
	 * AI Builder (D3) charts keep revisions outside the classic editor, so they never have an open edit.
	 *
	 * @param int $chart_id The chart ID.
	 * @return WP_Post|null The snapshot, or null when no edit is open.
	 */
	final protected static function getUnsavedEditSnapshot( $chart_id ) {
		if ( 'd3' === get_post_meta( $chart_id, Visualizer_Plugin::CF_CHART_LIBRARY, true ) ) {
			return null;
		}
		$revisions = self::chartRevisions( $chart_id );
		if ( count( $revisions ) < 2 || ! self::isEditSnapshot( reset( $revisions ) ) ) {
			return null;
		}
		return reset( $revisions );
	}

	/**
	 * Tells whether a revision is the snapshot the classic editor took when it opened.
	 *
	 * @param WP_Post $revision The revision.
	 * @return bool
	 */
	private static function isEditSnapshot( $revision ) {
		return '' !== get_metadata( 'post', $revision->ID, self::EDIT_SNAPSHOT, true );
	}

	/**
	 * Shows a chart as it was saved for the rest of the request, while it holds an edit that is not saved.
	 *
	 * The classic editor writes an edit to the chart before it is saved. Its snapshot revision
	 * holds the saved rows and the saved visualizer* meta, so reads of that meta are served
	 * from the snapshot. Nothing is written to the chart.
	 *
	 * @param int $chart_id The chart ID.
	 * @return WP_Post|null The snapshot, whose post_content holds the saved rows, or null when no edit is open.
	 */
	final public static function show_saved_chart( $chart_id ) {
		$chart_id = (int) $chart_id;
		unset( self::$saved_snapshots[ $chart_id ] );
		$snapshot = self::getUnsavedEditSnapshot( $chart_id );
		if ( ! $snapshot ) {
			return null;
		}
		// Adding the same filter again changes nothing.
		add_filter( 'get_post_metadata', array( __CLASS__, 'read_saved_meta' ), 10, 4 );
		self::$saved_snapshots[ $chart_id ] = $snapshot->ID;
		return $snapshot;
	}

	/**
	 * Returns a chart as it was saved, for any view of it: its saved rows while an edit is open
	 * (see show_saved_chart()), or the chart itself.
	 *
	 * @param WP_Post $chart The chart.
	 * @return WP_Post
	 */
	final public static function saved_chart( WP_Post $chart ) {
		$snapshot = self::show_saved_chart( $chart->ID );
		if ( ! $snapshot ) {
			return $chart;
		}
		$chart               = clone $chart;
		$chart->post_content = $snapshot->post_content;
		return $chart;
	}

	/**
	 * Returns the rows a chart is shown with in this request: its saved rows once show_saved_chart()
	 * has shown it as saved, or its own rows. Unlike saved_chart(), it changes no later read.
	 *
	 * @param WP_Post $chart The chart.
	 * @return string
	 */
	final public static function shown_rows( WP_Post $chart ) {
		if ( ! isset( self::$saved_snapshots[ $chart->ID ] ) ) {
			return $chart->post_content;
		}
		return (string) get_post_field( 'post_content', self::$saved_snapshots[ $chart->ID ], 'raw' );
	}

	/**
	 * Serves the visualizer* meta of a chart shown as saved from its snapshot.
	 *
	 * @param mixed  $value     The value to return, or null to read the chart's own meta.
	 * @param int    $object_id The post ID.
	 * @param string $meta_key  The meta key.
	 * @param bool   $single    Whether a single value is read.
	 * @return mixed
	 */
	public static function read_saved_meta( $value, $object_id, $meta_key, $single ) {
		$object_id = (int) $object_id;
		if ( null !== $value || ! isset( self::$saved_snapshots[ $object_id ] ) || 0 !== strpos( $meta_key, 'visualizer' ) ) {
			return $value;
		}
		$saved = get_metadata( 'post', self::$saved_snapshots[ $object_id ], $meta_key, false );
		if ( $single && empty( $saved ) ) {
			// A key the saved chart did not have reads as empty, as for any missing meta.
			return array( '' );
		}
		return $saved;
	}

	/**
	 * Deletes every revision of a chart.
	 *
	 * @param int $chart_id The chart ID.
	 * @return void
	 */
	final protected function deleteRevisions( $chart_id ) {
		foreach ( array_keys( self::chartRevisions( $chart_id ) ) as $id ) {
			wp_delete_post_revision( $id );
		}
	}

	/**
	 * If existing revisions exist for the chart, restore the earliest version and then create a new revision to initiate editing.
	 */
	final public function handleExistingRevisions( $chart_id, $chart ) {

		do_action( 'themeisle_log_event', Visualizer_Plugin::NAME, sprintf( 'handleExistingRevisions for %d', $chart_id ), 'debug', __FILE__, __LINE__ );
		if ( get_post_type( $chart_id ) !== Visualizer_Plugin::CPT_VISUALIZER ) {
			return $chart_id;
		}
		// AI Builder (D3) charts use their own publish flow — skip the classic revision-restore
		// mechanism, which would otherwise overwrite the saved title and settings.
		if ( 'd3' === get_post_meta( $chart_id, Visualizer_Plugin::CF_CHART_LIBRARY, true ) ) {
			return $chart;
		}
		// undo revisions.
		$revisions_found    = $this->undoRevisions( $chart_id, true );

		// A lone snapshot left by an editor closed without changes can be older than the saved chart.
		$this->deleteRevisions( $chart_id );

		// create revision for the edit action, and mark it as the snapshot of this edit.
		$snapshot_id = wp_save_post_revision( $chart_id );
		if ( $snapshot_id && ! is_wp_error( $snapshot_id ) ) {
			// add_post_meta() would write to the chart, not to its revision.
			add_metadata( 'post', $snapshot_id, self::EDIT_SNAPSHOT, '1' );
		}

		if ( $revisions_found ) {
			// fetch chart data again in case it was updated by an earlier revision.
			$chart = get_post( $chart_id );
		}
		return $chart;
	}

	/**
	 * Returns the language of the locale.
	 *
	 * @access protected
	 */
	protected function get_language() {
		$locale = get_locale();
		if ( empty( $locale ) ) {
			return '';
		}
		$array  = explode( '_', $locale );
		if ( count( $array ) < 2 ) {
			return '';
		}
		return reset( $array );
	}

	/**
	 * Gets/creates the JS where user-specific customizations can be/have been added.
	 */
	protected function get_user_customization_js() {
		// use this as the JS file in case we are not able to create the file in uploads.
		$default    = VISUALIZER_ABSURL . 'js/customization.js';

		$uploads    = wp_get_upload_dir();
		$specific   = $uploads['baseurl'] . '/visualizer/customization.js';

		// for testing on user sites (before we send them the correctly customized file).
		if ( VISUALIZER_TEST_JS_CUSTOMIZATION ) {
			return $default;
		}

		try {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			WP_Filesystem();
			global $wp_filesystem;
			if ( ! is_a( $wp_filesystem, 'WP_Filesystem_Base' ) ) {
				return $default;
			}

			$multisite_arg = '/';
			if ( is_multisite() && ! is_main_site() ) {
				$multisite_arg = '/sites/' . get_current_blog_id() . '/';
			}

			$dir    = $wp_filesystem->wp_content_dir() . 'uploads' . $multisite_arg . 'visualizer';
			$file   = $wp_filesystem->wp_content_dir() . 'uploads' . $multisite_arg . 'visualizer/customization.js';

			if ( $wp_filesystem->is_readable( $file ) ) {
				return $specific;
			}

			if ( $wp_filesystem->exists( $file ) && ! $wp_filesystem->is_readable( $file ) ) {
				do_action( 'themeisle_log_event', Visualizer_Plugin::NAME, sprintf( 'Unable to read file %s', $file ), 'error', __FILE__, __LINE__ );
				return $default;
			}

			if ( ! $wp_filesystem->exists( $dir ) ) {
				$done = $wp_filesystem->mkdir( $dir );
				if ( $done === false ) {
					do_action( 'themeisle_log_event', Visualizer_Plugin::NAME, sprintf( 'Unable to create directory %s', $dir ), 'error', __FILE__, __LINE__ );
					return $default;
				}
			}

			// if file does not exist, copy.
			if ( ! $wp_filesystem->exists( $file ) ) {
				$src  = str_replace( ABSPATH, $wp_filesystem->abspath(), VISUALIZER_ABSPATH . '/js/customization.js' );
				$done = $wp_filesystem->copy( $src, $file );
				if ( $done === false ) {
					do_action( 'themeisle_log_event', Visualizer_Plugin::NAME, sprintf( 'Unable to copy file %s to %s', $src, $file ), 'error', __FILE__, __LINE__ );
					return $default;
				}
			}

			return $specific;
		} catch ( \Throwable $e ) {
			return $default;
		}
	}

	/**
	 * Load the class for the given chart's chart type so that its assets can be loaded.
	 */
	protected function load_chart_type( $chart_id ) {
		// D3/AI charts have no traditional type class — return the library string directly.
		$lib = get_post_meta( $chart_id, Visualizer_Plugin::CF_CHART_LIBRARY, true );
		if ( 'd3' === $lib ) {
			return 'd3';
		}

		$name   = $this->load_chart_class_name( $chart_id );
		$class  = null;
		// A filter can answer true without defining the class, so check the class again.
		if ( class_exists( $name ) || ( true === apply_filters( 'visualizer_load_chart', false, $name ) && class_exists( $name, false ) ) ) {
			$class  = new $name();
		}

		if ( is_null( $class ) && Visualizer_Module::is_pro() ) {
			// lets see if this type exists in pro. New Lite(3.1.0+) & old Pro(1.8.0-).
			$type   = get_post_meta( $chart_id, Visualizer_Plugin::CF_CHART_TYPE, true );
			$class  = apply_filters( 'visualizer_pro_chart_type_sidebar', null, array( 'id' => $chart_id, 'type' => $type, 'settings' => get_post_meta( $chart_id, Visualizer_Plugin::CF_SETTINGS, true ) ) );
		}

		return is_object( $class ) && method_exists( $class, 'getLibrary' ) ? $class->getLibrary() : null;
	}

	/**
	 * Returns the class name for the given chart's chart type.
	 */
	protected function load_chart_class_name( $chart_id ) {
		$type   = get_post_meta( $chart_id, Visualizer_Plugin::CF_CHART_TYPE, true );
		$lib    = get_post_meta( $chart_id, Visualizer_Plugin::CF_CHART_LIBRARY, true );

		// backward compatibility.
		if ( empty( $lib ) ) {
			$lib = 'GoogleCharts';
			if ( 'dataTable' === $type ) {
				$lib = 'DataTable';
			}
		}
		$name   = 'Visualizer_Render_Sidebar_Type_' . $lib . '_' . ucwords( $type );
		return $name;
	}

	/**
	 * Generates the inline CSS to apply to the chart and adds these classes to the settings.
	 *
	 * @access public
	 * @param int   $id         The id of the chart.
	 * @param array $settings   The settings of the chart.
	 */
	protected function get_inline_custom_css( $id, $settings ) {
		$css        = '';

		$classes    = array();
		$css        = '<style type="text/css" name="visualizer-custom-css" id="customcss-' . $id . '">';

		// Class names are generated here from customcss only; a stored list is never used.
		if ( isset( $settings['cssClassNames'] ) ) {
			unset( $settings['cssClassNames'] );
		}
		if ( ! empty( $settings['customcss'] ) ) {
			foreach ( self::sanitize_custom_css( $settings['customcss'] ) as $name => $element ) {
				$attributes = array();
				foreach ( $element as $property => $value ) {
					$attributes[]   = $this->handle_css_property( $property, $value );
				}
				$class_name = $id . $name;
				$properties = implode( ' !important; ', array_filter( $attributes ) );
				if ( ! empty( $properties ) ) {
					$css    .= wp_strip_all_tags( '.' . $class_name . ' {' . $properties . ' !important;}' );
					$classes[ $name ] = $class_name;
				}
			}
			if ( ! empty( $classes ) ) {
				$settings['cssClassNames']  = $classes;
			}
		}

		$img_path = VISUALIZER_ABSURL . 'images';
		$css     .= ".locker,.locker-loader{position:absolute;top:0;left:0;width:100%;height:100%}.locker{z-index:1000;opacity:.8;background-color:#fff;-ms-filter:\"progid:DXImageTransform.Microsoft.Alpha(Opacity=80)\";filter:alpha(opacity=80)}.locker-loader{z-index:1001;background:url($img_path/ajax-loader.gif) no-repeat center center}.dt-button{display:none!important}.visualizer-front-container.visualizer-lazy-render{content-visibility: auto;}.google-visualization-controls-categoryfilter label.google-visualization-controls-label {vertical-align: middle;}.google-visualization-controls-categoryfilter li.goog-inline-block {margin: 0 0.2em;}.google-visualization-controls-categoryfilter li {padding: 0 0.2em;}.visualizer-front-container .dataTables_scrollHeadInner{margin: 0 auto;}";
		$css     .= '</style>';

		$arguments = array( $css, $settings );
		apply_filters_ref_array( 'visualizer_inline_css', array( &$arguments ) );

		return $arguments;
	}

	/**
	 * Handles CSS properties that might need special syntax.
	 *
	 * @access private
	 * @param string           $property The name of the css property.
	 * @param string|int|float $value The value of the css property.
	 * @return string
	 */
	private function handle_css_property( $property, $value ) {
		if ( empty( $property ) || '' === $value ) {
			return '';
		}

		$value = trim( (string) $value );
		switch ( $property ) {
			case 'transform':
				$value  = 'rotate(' . $value . 'deg)';
				break;
		}
		return $property . ': ' . $value;
	}

	/**
	 * Keeps only the customcss entries the chart sidebars write: element names made of
	 * class characters, the color, background-color and transform properties, and
	 * values in a colour format (or a number for transform). Empty values are kept.
	 *
	 * @param mixed $customcss The customcss setting.
	 * @return array<string, array<string, string|int|float>>
	 */
	public static function sanitize_custom_css( $customcss ) {
		$clean = array();
		if ( ! is_array( $customcss ) ) {
			return $clean;
		}
		foreach ( $customcss as $name => $element ) {
			if ( ! is_string( $name ) || ! preg_match( '/^[A-Za-z0-9_-]+$/', $name ) || ! is_array( $element ) ) {
				continue;
			}
			$properties = array();
			foreach ( $element as $property => $value ) {
				if ( ! in_array( $property, self::CSS_PROPERTIES, true ) || ! ( is_string( $value ) || is_int( $value ) || is_float( $value ) ) ) {
					continue;
				}
				if ( '' === $value || self::is_valid_css_value( $property, $value ) ) {
					$properties[ $property ] = $value;
				}
			}
			if ( ! empty( $properties ) ) {
				$clean[ $name ] = $properties;
			}
		}
		return $clean;
	}

	/**
	 * Whether a customcss value has the format its property expects.
	 *
	 * @param string           $property A property from CSS_PROPERTIES.
	 * @param string|int|float $value    The value.
	 * @return bool
	 */
	private static function is_valid_css_value( $property, $value ) {
		$value = trim( (string) $value );
		if ( 'transform' === $property ) {
			// A number as the rotation field (an HTML number input) saves it, e.g. 45, -12.5, .5 or 1e2.
			return (bool) preg_match( '/^-?(?:\d+|\d*\.\d+)(?:e[-+]?\d+)?$/i', $value );
		}
		// Hex, rgb()/rgba()/hsl()/hsla() with three components and an optional alpha, as the colour pickers save them, or a colour keyword.
		$part     = '[-+]?(?:\d+|\d*\.\d+)(?:e[-+]?\d+)?(?:%|deg|grad|rad|turn)?';
		$commas   = $part . '\s*,\s*' . $part . '\s*,\s*' . $part . '(?:\s*,\s*' . $part . ')?';
		$spaces   = $part . '\s+' . $part . '\s+' . $part . '(?:\s*\/\s*' . $part . ')?';
		$function = '(?:rgba?|hsla?)\(\s*(?:' . $commas . '|' . $spaces . ')\s*\)';
		return (bool) preg_match( '/^(?:#(?:[0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})|' . $function . ')$/i', $value )
			|| in_array( strtolower( $value ), self::COLOR_KEYWORDS, true );
	}

	/**
	 * Sanitizes chart settings received from a settings form or the upsert-chart ability.
	 *
	 * Strips tags from every value, drops the generated cssClassNames list and keeps
	 * only well-formed customcss entries.
	 *
	 * @param array<string, mixed> $settings The received settings.
	 * @return array<string, mixed>
	 */
	public static function sanitize_settings_input( array $settings ) {
		return self::remove_invalid_css_settings( map_deep( $settings, 'sanitize_textarea_field' ) );
	}

	/**
	 * Drops the generated cssClassNames list and keeps only well-formed customcss entries.
	 *
	 * @param array<string, mixed> $settings Chart settings.
	 * @return array<string, mixed>
	 */
	public static function remove_invalid_css_settings( array $settings ) {
		unset( $settings['cssClassNames'] );
		if ( array_key_exists( 'customcss', $settings ) ) {
			$settings['customcss'] = self::sanitize_custom_css( $settings['customcss'] );
		}
		return $settings;
	}

	/**
	 * Determines if charts have been created of the particular chart type.
	 */
	protected static function hasChartType( $type ) {
		$args = array(
			'post_type'      => Visualizer_Plugin::CPT_VISUALIZER,
			'fields'        => 'ids',
			'post_status'   => 'publish',
			'meta_query'    => array(
				array(
					'key'       => Visualizer_Plugin::CF_CHART_TYPE,
					'value'     => $type,
				),
			),
		);

		$q = new WP_Query( $args );
		return $q->found_posts > 0;
	}

	/**
	 * Determines how many charts have been created.
	 */
	protected static function numberOfCharts() {
		$args = array(
			'post_type'      => Visualizer_Plugin::CPT_VISUALIZER,
			'fields'        => 'ids',
			'post_status'   => 'publish',
			'posts_per_page'    => 300,
		);

		$q = new WP_Query( $args );
		return $q->found_posts;
	}

	/**
	 * Checks whether the current user may edit a specific chart.
	 *
	 * @param int $chart_id Chart ID.
	 * @return bool
	 */
	public static function can_edit_chart( $chart_id ) {
		$chart_id = absint( $chart_id );
		if ( ! $chart_id ) {
			return false;
		}

		$chart = get_post( $chart_id );
		return $chart
			&& Visualizer_Plugin::CPT_VISUALIZER === $chart->post_type
			&& (
				current_user_can( 'edit_post', $chart_id )
				|| ( (int) $chart->post_author === get_current_user_id() && current_user_can( 'edit_posts' ) )
			);
	}

	/**
	 * Address of the script of the sandboxed D3 frame.
	 *
	 * It carries the plugin version, so a browser does not keep the script of an older version.
	 *
	 * @return string
	 */
	public static function d3_iframe_js_url() {
		return add_query_arg( 'ver', Visualizer_Plugin::VERSION, VISUALIZER_ABSURL . 'classes/Visualizer/D3Renderer/build/iframe.js' );
	}

	/**
	 * Checks if the PRO version is active.
	 *
	 * @since 3.3.0
	 */
	public static function is_pro() {
		// versions of pro before 1.9.0 will use the constant VISUALIZER_PRO
		// versions of pro 1.9.0 onwards will use the filter
		return apply_filters( 'visualizer_is_pro', VISUALIZER_PRO );
	}

	/**
	 * Checks if the PRO version is older than a particular version.
	 *
	 * @since 3.3.0
	 */
	public static function is_pro_older_than( $version ) {
		return version_compare( VISUALIZER_PRO_VERSION, $version, '<' );
	}

	/**
	 * Should we show some specific feature on the basis of the version?
	 *
	 * @since 3.4.0
	 */
	public static function can_show_feature( $feature ) {
		switch ( $feature ) {
			case 'simple-editor':
				// if user has pro but an older version, then don't load the simple editor functionality
				// as the select box will not behave as expected because the pro editor's functionality will supercede.
				return ! Visualizer_Module::is_pro() || ! Visualizer_Module::is_pro_older_than( '1.9.2' );
		}
		return false;
	}

	/**
	 * Gets the features for the provided license type.
	 */
	final public static function get_features_for_license( $plan ) {
		$is_new_personal = apply_filters( 'visualizer_is_new_personal', false );
		switch ( $plan ) {
			case 1:
				$features = array( 'import-wp', 'import-wc-report', 'import-file', 'import-url' );
				if ( ! $is_new_personal ) {
					$features[] = 'db-query';
				}
				return $features;
			case 2:
				$features = array( 'schedule-chart', 'chart-permissions', 'import-chart', 'data-filter-configuration', 'frontend-actions' );
				if ( $is_new_personal ) {
					$features[] = 'db-query';
				}
				return $features;
		}
	}

	/**
	 * Safely unserialize chart/source content, blocking PHP object injection.
	 *
	 * Single guarded chokepoint shared by chart/source content sinks so the
	 * allowed_classes guard cannot be dropped from one call site independently.
	 *
	 * @param mixed $content The serialized content (only strings are decoded).
	 * @return mixed The decoded value (array for valid chart data), or false.
	 */
	public static function decode_content( $content ) {
		if ( ! is_string( $content ) ) {
			return false;
		}
		$value = unserialize( trim( $content ), array( 'allowed_classes' => false ) );
		if ( self::contains_references( $value ) ) {
			return false;
		}
		return self::strip_incomplete_objects( $value );
	}

	/**
	 * Check decoded arrays for references before recursively processing them.
	 *
	 * Cyclic serialized arrays necessarily contain a reference. Rejecting all
	 * references also prevents shared references from becoming cycles later,
	 * so strip_incomplete_objects() cannot recurse without terminating.
	 *
	 * @param mixed $value The decoded value.
	 * @return bool Whether the value contains an array reference.
	 */
	private static function contains_references( $value ) {
		if ( ! is_array( $value ) ) {
			return false;
		}
		foreach ( array_keys( $value ) as $key ) {
			if ( null !== ReflectionReference::fromArrayElement( $value, $key ) ) {
				return true;
			}
			if ( is_array( $value[ $key ] ) && self::contains_references( $value[ $key ] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Remove the __PHP_Incomplete_Class stubs the allowed_classes guard leaves
	 * behind; they crash map_deep() when the decoded value is written back to
	 * post meta. Legitimate chart content is nested arrays/scalars only.
	 *
	 * @param mixed $value The decoded value.
	 * @return mixed The value without object stubs; false for a top-level stub.
	 */
	private static function strip_incomplete_objects( $value ) {
		if ( $value instanceof __PHP_Incomplete_Class ) {
			return false;
		}
		if ( is_array( $value ) ) {
			foreach ( $value as $key => $item ) {
				if ( $item instanceof __PHP_Incomplete_Class ) {
					unset( $value[ $key ] );
				} elseif ( is_array( $item ) ) {
					$value[ $key ] = self::strip_incomplete_objects( $item );
				}
			}
		}
		return $value;
	}

	/**
	 * Object-injection-safe drop-in for maybe_unserialize().
	 *
	 * @param mixed $value Raw meta/content value.
	 * @return mixed The decoded value for serialized input, the value unchanged otherwise.
	 */
	public static function maybe_decode_content( $value ) {
		return is_serialized( $value ) ? self::decode_content( $value ) : $value;
	}

	/**
	 * Tells whether the current user can read the stored rows of a chart.
	 *
	 * A post-type chart of the Pro plugin stores post titles and meta values of posts in any status.
	 * A published chart shows its rows to everyone who can see it. The rows of an unpublished chart are for
	 * users who can read every post of the type: the post type has an admin screen, and the user can edit
	 * its posts of other users and read its private posts. This is the rule the Pro plugin has for the query.
	 *
	 * @param int $chart_id The chart ID, or the ID of a chart revision.
	 * @return bool
	 */
	public static function can_read_chart_rows( $chart_id ) {
		if ( self::has_public_rows( $chart_id ) ) {
			return true;
		}

		$filter_config = get_post_meta( $chart_id, Visualizer_Plugin::CF_FILTER_CONFIG, true );
		$post_type = is_array( $filter_config ) && isset( $filter_config['type'] ) && is_string( $filter_config['type'] ) ? get_post_type_object( $filter_config['type'] ) : null;
		return $post_type instanceof WP_Post_Type
			&& $post_type->show_ui
			&& current_user_can( $post_type->cap->edit_others_posts )
			&& current_user_can( $post_type->cap->read_private_posts );
	}

	/**
	 * Tells whether everyone who can see a chart can read its stored rows: the chart has no post-type query, or it is published.
	 *
	 * @param int $chart_id The chart ID, or the ID of a chart revision.
	 * @return bool
	 */
	public static function has_public_rows( $chart_id ) {
		$parent_id = wp_is_post_revision( $chart_id );
		return empty( get_post_meta( $chart_id, Visualizer_Plugin::CF_FILTER_CONFIG, true ) ) || 'publish' === get_post_status( $parent_id ? $parent_id : $chart_id );
	}

	/**
	 * Marks a chart as a WooCommerce report, or unmarks it, in the request that stores its rows.
	 *
	 * Report rows are only for users who can view the reports, so the marker must follow the rows
	 * that are stored. Only a user who can view the reports may unmark a chart: for anyone else the
	 * stored rows may still be a report's.
	 *
	 * @param int  $chart_id  The chart ID.
	 * @param bool $is_report Whether the rows just stored come from a WooCommerce report.
	 * @return void
	 */
	public static function store_woocommerce_report_marker( $chart_id, $is_report ) {
		if ( $is_report ) {
			update_post_meta( $chart_id, Visualizer_Plugin::CF_IS_WOOCOMMERCE_SOURCE, true );
			if ( ! get_post_meta( $chart_id, Visualizer_Plugin::CF_WOOCOMMERCE_REPORT_USER, true ) ) {
				update_post_meta( $chart_id, Visualizer_Plugin::CF_WOOCOMMERCE_REPORT_USER, get_current_user_id() );
			}
		} elseif ( current_user_can( 'view_woocommerce_reports' ) ) {
			delete_post_meta( $chart_id, Visualizer_Plugin::CF_IS_WOOCOMMERCE_SOURCE );
		}
		// Pages decide from the cached marker whether to show the chart.
		self::forget_rendered_chart( $chart_id );
	}

	/**
	 * Drops the render cache of a chart and changes its render version, after its rows or report marker changed.
	 *
	 * A page render that read the chart before the change can still store its result afterwards. It stores the
	 * render version it read first, so pages discard that result (see render_version()).
	 *
	 * @param int $chart_id The chart ID.
	 * @return void
	 */
	public static function forget_rendered_chart( $chart_id ) {
		update_post_meta( $chart_id, self::RENDER_VERSION, wp_generate_uuid4() );
		delete_transient( Visualizer_Plugin::CF_CHART_CACHE . '_' . $chart_id );
	}

	/**
	 * Reads the render version of a chart from the database, past any cached copy of the chart.
	 *
	 * @param int $chart_id The chart ID.
	 * @return string
	 */
	public static function render_version( $chart_id ) {
		global $wpdb;
		return (string) $wpdb->get_var( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = %s LIMIT 1", $chart_id, self::RENDER_VERSION ) );
	}

	/**
	 * Deletes the saved image of a chart whose rows are not public.
	 *
	 * The image shows the rows, and each visitor can read a file in the uploads folder.
	 *
	 * @param int $chart_id The chart ID. A revision has no image of its own.
	 * @return void
	 */
	public static function delete_image_of_private_rows( $chart_id ) {
		if ( wp_is_post_revision( $chart_id ) || self::has_public_rows( $chart_id ) ) {
			return;
		}
		$image_id = self::get_chart_image_id( $chart_id );
		// An image that WordPress did not delete keeps its meta, so a later call finds it.
		if ( $image_id && ! wp_delete_attachment( $image_id, true ) ) {
			return;
		}
		delete_post_meta( $chart_id, Visualizer_Plugin::CF_CHART_IMAGE );
	}

	/**
	 * Gets the chart content after common manipulations.
	 *
	 * @param WP_Post|object $chart      The chart post.
	 * @param string         $type       The chart type passed to the data filter.
	 * @param bool           $run_filter Whether to run the chart data filter.
	 * @param bool           $sanitize   Whether to prepare the cells for HTML-capable renderers; exports and editors need the stored values.
	 * @return mixed The chart data; an empty array when the current user cannot read the stored rows.
	 */
	public static function get_chart_data( $chart, $type, $run_filter = true, $sanitize = true ) {
		// A chart object that is not a saved post has no ID and no saved post-type query.
		if ( isset( $chart->ID ) && ! self::can_read_chart_rows( $chart->ID ) ) {
			return array();
		}

		// change HTML entities
		$post_content = html_entity_decode( htmlentities( $chart->post_content ) );
		$post_content = preg_replace_callback(
			'!s:(\d+):"(.*?)";!s',
			function ( $matches ) {
				if ( isset( $matches[2] ) ) {
					return 's:' . strlen( $matches[2] ) . ':"' . $matches[2] . '";';
				}
			},
			$post_content
		);
		$data = self::decode_content( $post_content );
		$altered = array();
		if ( ! empty( $data ) ) {
			foreach ( $data as $index => $array ) {
				if ( ! is_array( $index ) && is_array( $array ) ) {
					foreach ( $array as &$datum ) {
						if ( is_string( $datum ) ) {
							$datum = stripslashes( $datum );
						}
					}
					$altered[ $index ] = $array;
				}
			}
		}
		// if something goes wrong and the end result is empty, be safe and use the original data
		if ( empty( $altered ) ) {
			$altered = $data;
		}
		if ( $run_filter ) {
			$altered = apply_filters( Visualizer_Plugin::FILTER_GET_CHART_DATA, $altered, $chart->ID, $type );
		}

		return $sanitize ? self::sanitize_chart_data( $altered ) : $altered;
	}

	/**
	 * Returns the saved credentials of a JSON chart for a request to the endpoint they were saved for.
	 *
	 * A user who does not know the credentials can then not send them to another address, or read them
	 * back from an address that returns its request headers. A save writes that endpoint beside the
	 * credentials as `auth_url`, so a later change of the chart endpoint does not move them. Headers of an
	 * older version have no `auth_url`; their credentials belong to the chart endpoint.
	 *
	 * @param int    $chart_id The chart ID.
	 * @param string $url      The JSON endpoint of the request.
	 * @return array{username: string, password: string}|string|null The credentials, or null when the chart has none for that endpoint.
	 */
	public static function get_saved_json_auth( $chart_id, $url ) {
		$headers   = get_post_meta( $chart_id, Visualizer_Plugin::CF_JSON_HEADERS, true );
		$saved_url = is_array( $headers ) && isset( $headers['auth_url'] ) ? $headers['auth_url'] : get_post_meta( $chart_id, Visualizer_Plugin::CF_JSON_URL, true );
		$saved_url = is_string( $saved_url ) ? trim( $saved_url ) : '';
		if ( ! is_array( $headers ) || empty( $headers['auth'] ) || ! self::is_json_endpoint( $saved_url, $url ) ) {
			return null;
		}
		$auth = $headers['auth'];
		if ( is_string( $auth ) || ( is_array( $auth ) && isset( $auth['username'], $auth['password'] ) && is_string( $auth['username'] ) && is_string( $auth['password'] ) ) ) {
			return $auth;
		}
		return null;
	}

	/**
	 * Tells whether a request address is the saved JSON endpoint of a chart.
	 *
	 * The chart editor prints the saved endpoint with esc_url(), which encodes some characters, and the browser
	 * decodes the HTML entities. The form then sends that address, so it counts as the saved endpoint too.
	 *
	 * @param string $saved_url The saved JSON endpoint.
	 * @param string $url       The address of the request.
	 * @return bool
	 */
	private static function is_json_endpoint( $saved_url, $url ) {
		$url = trim( $url );
		return '' !== $saved_url && ( $url === $saved_url || $url === html_entity_decode( esc_url( $saved_url ), ENT_QUOTES ) );
	}

	/**
	 * Saves a chart's JSON endpoint, recording the user who changes it as the WooCommerce report user.
	 *
	 * A scheduled refresh of the endpoint then uses this user's report access,
	 * not the access of whoever authorized an earlier endpoint. Saved credentials belong to the endpoint
	 * they were saved for, so a new endpoint removes them.
	 *
	 * @param int    $chart_id The chart ID.
	 * @param string $url      The JSON endpoint, with slashes.
	 * @return void
	 */
	public static function update_json_url( $chart_id, $url ) {
		$saved_url = trim( (string) get_post_meta( $chart_id, Visualizer_Plugin::CF_JSON_URL, true ) );
		if ( $saved_url !== $url ) {
			update_post_meta( $chart_id, Visualizer_Plugin::CF_WOOCOMMERCE_REPORT_USER, get_current_user_id() );
		}
		$headers = get_post_meta( $chart_id, Visualizer_Plugin::CF_JSON_HEADERS, true );
		if ( is_array( $headers ) && isset( $headers['auth'] ) && ! self::is_json_endpoint( $saved_url, wp_unslash( $url ) ) ) {
			unset( $headers['auth'], $headers['auth_url'] );
			update_post_meta( $chart_id, Visualizer_Plugin::CF_JSON_HEADERS, wp_slash( $headers ) );
		}
		update_post_meta( $chart_id, Visualizer_Plugin::CF_JSON_URL, $url );
	}

	/**
	 * Sanitize chart data before passing it to HTML-capable renderers.
	 *
	 * @param mixed $data Chart data.
	 * @return mixed Sanitized chart data.
	 */
	public static function sanitize_chart_data( $data ) {
		// Preserve normal text and supported formatting while removing active
		// markup from imports, scheduled remote sources, and filtered data.
		return map_deep(
			$data,
			static function ( $value ) {
				if ( ! is_string( $value ) || ! preg_match( '/<\s*\/?\s*[a-zA-Z!]/', $value ) ) {
					return $value;
				}
				return wp_kses_post( $value );
			}
		);
	}

	/**
	 * Returns the name of the file that holds the saved image of a chart.
	 *
	 * @param int $chart_id The chart ID.
	 * @return string
	 */
	protected static function chart_image_filename( $chart_id ) {
		return 'visualization-' . $chart_id . '.png';
	}

	/**
	 * Returns the ID of the image that was saved for a chart.
	 *
	 * A chart copied by an older version can point to the image of its source chart, also after that image is deleted.
	 * The file of an image keeps the name it was saved with. WordPress adds a suffix for a name that is in use, for an
	 * image that a user edits, and for a large image that it scales or rotates.
	 *
	 * @param int $chart_id The chart ID.
	 * @return int The attachment ID, or 0 when the chart has no image of its own.
	 */
	public static function get_chart_image_id( $chart_id ) {
		$attachment_id = (int) get_post_meta( $chart_id, Visualizer_Plugin::CF_CHART_IMAGE, true );
		$saved_name    = preg_quote( pathinfo( self::chart_image_filename( $chart_id ), PATHINFO_FILENAME ), '/' );
		if ( $attachment_id && preg_match( '/^' . $saved_name . '(-(\d+|e\d+|scaled|rotated))*\.png\z/', basename( (string) get_attached_file( $attachment_id ) ) ) ) {
			return $attachment_id;
		}
		return 0;
	}

	/**
	 * Get chart image.
	 *
	 * @param WP_Post|null $chart The chart post.
	 * @return array{csv: string} The `csv` value is the image tag of the saved chart image, or an empty string.
	 */
	public function _getImage( $chart = null ) {
		$image = '';
		if ( $chart ) {
			$chart_image = self::get_chart_image_id( $chart->ID );
			if ( $chart_image ) {
				$image = wp_get_attachment_image( $chart_image, 'full' );
			}
		}
		return array(
			'csv'  => $image,
		);
	}

	/**
	 * Filter chart title if visualizer post type.
	 *
	 * @param object $query WP Query object.
	 * @return void
	 */
	public function PreGetPosts( $query ) {
		if ( ! $query->is_main_query() ) {
			$post_type = $query->get( 'post_type' );
			if ( 'visualizer' === $post_type ) {
				$this->_addFilter( Visualizer_Plugin::FILTER_CHART_TITLE, 'filterChartTitle', 10, 2 );
			}
		}
	}

	/**
	 * Filter chart title.
	 *
	 * @access public
	 * @param string $post_title Post title.
	 * @param int    $post_id Post ID.
	 * @return string
	 */
	public function filterChartTitle( $post_title, $post_id ) {
		$post_type = get_post_type( $post_id );
		$post_title     = trim( $post_title );
		if ( 'visualizer' === $post_type && 'Visualization' === $post_title ) {
			return sprintf( '%s #%d', $post_title, $post_id );
		}
		return $post_title;
	}
}

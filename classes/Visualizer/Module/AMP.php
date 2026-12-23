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
 * The module for all AMP stuff.
 *
 * @category Visualizer
 * @package Module
 *
 * @since 1.0.0
 */
class Visualizer_Module_AMP extends Visualizer_Module {

	const NAME = __CLASS__;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 *
	 * @access public
	 *
	 * @param Visualizer_Plugin $plugin The instance of the plugin.
	 */
	public function __construct( Visualizer_Plugin $plugin ) {
		$this->_addFilter( 'amp_post_template_data', 'addToHeader' );
	}

	/**
	 * Add the iframe component to the header.
	 */
	public function addToHeader( $data ) {
		$data['amp_component_scripts'] = array_merge(
			$data['amp_component_scripts'],
			array(
				'amp-iframe' => 'https://cdn.ampproject.org/v0/amp-iframe-latest.js',
			)
		);
		return $data;
	}

	/**
	 * Is this an AMP request?
	 */
	public static function is_amp() {
		return function_exists( 'is_amp_endpoint' ) && is_amp_endpoint();
	}

	/**
	 * Loads the alternate view of the chart.
	 */
	public function get_chart( $chart, $data, $series, $settings ) {
		$image = $this->get_view_image_url();
		if ( '' !== $image ) {
			return '<img src="' . esc_url( $image ) . '">';
		}

		$view = apply_filters( 'visualizer_amp_view', null, $chart, $data, $series, $settings );
		if ( ! is_null( $view ) ) {
			return $view;
		}
		$output = $this->_getDataAs( $chart->ID, 'image' );
		if ( empty( $output['csv'] ) ) {
			$output = $this->_getDataAs( $chart->ID, 'print' );
		}
		return $output['csv'];
	}

	/**
	 * Returns the image URL that the `view` query parameter asks for, or an empty string.
	 *
	 * The parameter takes an image attachment ID, or the URL or site path of an image file.
	 *
	 * @return string
	 */
	private function get_view_image_url() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display option on a public page.
		if ( ! isset( $_GET['view'] ) || ! is_string( $_GET['view'] ) ) {
			return '';
		}
		// The value is only used as a URL, which esc_url() encodes on output. Keep percent-encoded characters intact.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Read-only display option on a public page; validated below and escaped on output.
		$view = trim( wp_unslash( $_GET['view'] ) );
		if ( '' === $view ) {
			return '';
		}

		if ( ctype_digit( $view ) ) {
			$attachment_id = absint( $view );
			if ( ! wp_attachment_is_image( $attachment_id ) ) {
				return '';
			}
			$url = wp_get_attachment_url( $attachment_id );
			return is_string( $url ) ? $url : '';
		}

		$parts = wp_parse_url( $view );
		if ( ! is_array( $parts ) || empty( $parts['path'] ) ) {
			return '';
		}
		$scheme = isset( $parts['scheme'] ) ? strtolower( $parts['scheme'] ) : '';
		if ( '' !== $scheme && ( ! in_array( $scheme, array( 'http', 'https' ), true ) || empty( $parts['host'] ) ) ) {
			return '';
		}

		$attributes = wp_check_filetype( $parts['path'] );
		if ( ! is_string( $attributes['type'] ) || 0 !== strpos( $attributes['type'], 'image/' ) ) {
			return '';
		}

		$url = '' !== $scheme ? $view : site_url( $view );
		return (string) esc_url_raw( $url, array( 'http', 'https' ) );
	}
}

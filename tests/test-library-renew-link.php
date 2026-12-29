<?php
/**
 * License key tests.
 *
 * @package Visualizer
 */

/**
 * Tests who gets the license key in the renew license notice, the survey data and the sale link.
 */
class Test_Visualizer_Library_Renew_Link extends WP_UnitTestCase {

	/**
	 * A stored license that is not valid.
	 */
	public function set_up() {
		parent::set_up();
		update_option(
			'visualizer_pro_license_data',
			(object) array(
				'license'     => 'expired',
				'key'         => 'TEST-LICENSE-KEY-0000',
				'download_id' => 111,
			)
		);
	}

	/**
	 * Render the notice for the current user.
	 *
	 * @return string
	 */
	private function render_notice() {
		$method = new ReflectionMethod( 'Visualizer_Render_Library', '_renderProPopupBlocker' );
		$method->setAccessible( true );

		ob_start();
		$method->invoke( new Visualizer_Render_Library() );
		return (string) ob_get_clean();
	}

	/**
	 * Only administrators, who can manage the license, get the renew link with the license filled in.
	 */
	public function test_only_administrators_get_the_license_in_the_link() {
		// Roles that can open the library page but not the license settings.
		foreach ( array( 'contributor', 'author', 'editor' ) as $role ) {
			wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );

			$output = $this->render_notice();

			$this->assertStringContainsString( 'vizualizer-renew-notice-popup', $output, $role );
			$this->assertStringNotContainsString( 'TEST-LICENSE-KEY-0000', $output, $role );
			$this->assertStringNotContainsString( 'download_id=111', $output, $role );
		}

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$output = $this->render_notice();
		$this->assertStringContainsString( 'edd_license_key=TEST-LICENSE-KEY-0000', $output );
		$this->assertStringContainsString( 'download_id=111', $output );
	}

	/**
	 * Only administrators get the license key in the survey data of the plugin's pages.
	 */
	public function test_only_administrators_get_the_license_in_the_survey_data() {
		$license_key = static function () {
			return 'TEST-LICENSE-KEY-0000';
		};
		add_filter( 'product_visualizer_license_key', $license_key );
		$admin = new Visualizer_Module_Admin( Visualizer_Plugin::instance() );

		foreach ( array( 'contributor', 'author', 'editor' ) as $role ) {
			wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );

			$data = $admin->get_survey_metadata( array(), 'visualizer' );

			$this->assertArrayNotHasKey( 'license_key', $data['attributes'], $role );
		}

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$data = $admin->get_survey_metadata( array(), 'visualizer' );

		remove_filter( 'product_visualizer_license_key', $license_key );
		$this->assertArrayHasKey( 'license_key', $data['attributes'] );
		$this->assertStringEndsWith( 'KEY-0000', $data['attributes']['license_key'] );
	}

	/**
	 * Only administrators get the license key in the sale link.
	 */
	public function test_only_administrators_get_the_license_in_the_sale_link() {
		$license_key = static function () {
			return 'TEST-LICENSE-KEY-0000';
		};
		add_filter( 'product_visualizer_license_key', $license_key );
		// A role that can open the plugins page, where the sale link shows, but cannot manage options.
		add_role( 'viz_plugin_manager', 'Plugin manager', array( 'read' => true, 'activate_plugins' => true ) );
		$admin = new Visualizer_Module_Admin( Visualizer_Plugin::instance() );

		foreach ( array( 'viz_plugin_manager', 'editor' ) as $role ) {
			wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );

			$configs = $admin->add_black_friday_data( array( 'default' => array() ) );

			$this->assertStringNotContainsString( 'TEST-LICENSE-KEY-0000', $configs[ VISUALIZER_DIRNAME ]['sale_url'], $role );
		}

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$configs = $admin->add_black_friday_data( array( 'default' => array() ) );

		remove_role( 'viz_plugin_manager' );
		remove_filter( 'product_visualizer_license_key', $license_key );
		$this->assertStringContainsString( 'lkey=TEST-LICENSE-KEY-0000', $configs[ VISUALIZER_DIRNAME ]['sale_url'] );
	}
}

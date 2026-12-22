<?php
/**
 * Renew license link tests.
 *
 * @package Visualizer
 */

/**
 * Tests the renew license notice on the chart library page.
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
}

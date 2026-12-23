<?php
/**
 * Support page tests.
 *
 * @package Visualizer
 */

/**
 * Tests the usage data setting on the Support page.
 */
class Test_Visualizer_Support_Page extends WP_UnitTestCase {

	/**
	 * The request method before the test.
	 *
	 * @var string|null
	 */
	private $request_method;

	/**
	 * Remember the request method.
	 */
	public function set_up() {
		parent::set_up();
		$this->request_method = isset( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : null;
	}

	/**
	 * Restore the request.
	 */
	public function tear_down() {
		$_POST = array();
		if ( null === $this->request_method ) {
			unset( $_SERVER['REQUEST_METHOD'] );
		} else {
			$_SERVER['REQUEST_METHOD'] = $this->request_method;
		}
		parent::tear_down();
	}

	/**
	 * Render the help tab of the Support page for the current user.
	 *
	 * @param array<string, string>|null $post The form fields to post, or null for a page view.
	 * @return string
	 */
	private function render( $post = null ) {
		if ( null !== $post ) {
			$_SERVER['REQUEST_METHOD'] = 'POST';
			$_POST                     = wp_slash( $post );
		} else {
			$_SERVER['REQUEST_METHOD'] = 'GET';
			$_POST                     = array();
		}

		ob_start();
		include VISUALIZER_ABSPATH . '/templates/docs.php';
		return (string) ob_get_clean();
	}

	/**
	 * Log in a user with the given role.
	 *
	 * @param string $role The user role.
	 */
	private function log_in( $role ) {
		wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
	}

	/**
	 * Only administrators can change the setting, and only with a valid nonce.
	 */
	public function test_only_administrators_can_change_the_setting() {
		// Roles that can open the Support page but not the settings, with a valid nonce.
		foreach ( array( 'contributor', 'author', 'editor' ) as $role ) {
			$this->log_in( $role );

			update_option( 'visualizer_logger_flag', 'no' );
			$this->render(
				array(
					'_wpnonce'               => wp_create_nonce( 'visualizer-feature-usage' ),
					'visualizer_logger_flag' => '1',
				)
			);
			$this->assertSame( 'no', get_option( 'visualizer_logger_flag' ), $role );

			update_option( 'visualizer_logger_flag', 'yes' );
			$this->render( array( '_wpnonce' => wp_create_nonce( 'visualizer-feature-usage' ) ) );
			$this->assertSame( 'yes', get_option( 'visualizer_logger_flag' ), $role );
		}

		$this->log_in( 'administrator' );
		update_option( 'visualizer_logger_flag', 'no' );

		$this->render(
			array(
				'_wpnonce'               => 'not-a-nonce',
				'visualizer_logger_flag' => '1',
			)
		);
		$this->assertSame( 'no', get_option( 'visualizer_logger_flag' ), 'administrator without a valid nonce' );

		$this->render(
			array(
				'_wpnonce'               => wp_create_nonce( 'visualizer-feature-usage' ),
				'visualizer_logger_flag' => '1',
			)
		);
		$this->assertSame( 'yes', get_option( 'visualizer_logger_flag' ) );

		$this->render( array( '_wpnonce' => wp_create_nonce( 'visualizer-feature-usage' ) ) );
		$this->assertSame( 'no', get_option( 'visualizer_logger_flag' ) );
	}

	/**
	 * Only administrators see the setting; everyone who can open the page sees the help.
	 */
	public function test_only_administrators_see_the_setting() {
		foreach ( array( 'contributor', 'author', 'editor' ) as $role ) {
			$this->log_in( $role );

			$output = $this->render();

			$this->assertStringNotContainsString( 'visualizer_logger_flag', $output, $role );
			$this->assertStringContainsString( 'Need help?', $output, $role );
		}

		$this->log_in( 'administrator' );
		$this->assertStringContainsString( 'name="visualizer_logger_flag"', $this->render() );
	}
}

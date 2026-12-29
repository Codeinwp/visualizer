<?php
/**
 * Tests for safe remote chart imports.
 *
 * @package Visualizer
 */

/**
 * Test the shared remote fetch policy.
 */
class Test_Visualizer_Remote_Fetch extends WP_UnitTestCase {

	/**
	 * Non-public destinations must be rejected before the HTTP transport runs.
	 *
	 * @dataProvider blocked_urls
	 * @param string $url URL under test.
	 */
	public function test_blocks_non_public_destinations_before_request( $url ) {
		$requests = 0;
		$filter   = function ( $preempt ) use ( &$requests ) {
			$requests++;
			return $preempt;
		};
		add_filter( 'pre_http_request', $filter );

		$response = Visualizer_Remote_Fetch::request( $url );

		remove_filter( 'pre_http_request', $filter );
		$this->assertWPError( $response );
		$this->assertSame( 0, $requests );
	}

	/**
	 * Non-public URL examples.
	 *
	 * @return array[]
	 */
	public function blocked_urls() {
		return array(
			'loopback'       => array( 'http://127.0.0.1/' ),
			'private'        => array( 'http://10.0.0.1/' ),
			'link-local'     => array( 'http://169.254.169.254/latest/meta-data/' ),
			'carrier-grade'  => array( 'http://100.64.0.1/' ),
			'documentation'  => array( 'http://192.0.2.1/' ),
			'multicast'      => array( 'http://224.0.0.1/' ),
			'reserved'       => array( 'http://240.0.0.1/' ),
			'blocked-port'   => array( 'http://93.184.216.34:8443/' ),
			'ipv4-mapped'    => array( 'http://[::ffff:169.254.169.254]/' ),
		);
	}

	/**
	 * A validated public destination reaches the WordPress HTTP transport.
	 */
	public function test_allows_public_destination() {
		$filter = function ( $preempt, $args, $url ) {
			$this->assertSame( 'http://93.184.216.34/data.json', $url );
			$this->assertTrue( $args['reject_unsafe_urls'] );
			return $this->response( 200, array(), '{"ok":true}' );
		};
		add_filter( 'pre_http_request', $filter, 10, 3 );

		$response = Visualizer_Remote_Fetch::request( 'http://93.184.216.34/data.json' );

		remove_filter( 'pre_http_request', $filter, 10 );
		$this->assertNotWPError( $response );
		$this->assertSame( '{"ok":true}', wp_remote_retrieve_body( $response ) );
	}

	/**
	 * Every redirect target must pass the same destination policy.
	 */
	public function test_blocks_redirect_to_link_local_destination() {
		$requests = 0;
		$filter   = function () use ( &$requests ) {
			$requests++;
			return $this->response( 302, array( 'location' => 'http://169.254.169.254/latest/meta-data/' ) );
		};
		add_filter( 'pre_http_request', $filter );

		$response = Visualizer_Remote_Fetch::request( 'http://93.184.216.34/start' );

		remove_filter( 'pre_http_request', $filter );
		$this->assertWPError( $response );
		$this->assertSame( 'visualizer_unsafe_remote_url', $response->get_error_code() );
		$this->assertSame( 1, $requests );
	}

	/**
	 * Sensitive headers must not follow a redirect to another origin.
	 */
	public function test_strips_sensitive_headers_on_cross_origin_redirect() {
		$requests = array();
		$filter   = function ( $preempt, $args, $url ) use ( &$requests ) {
			$requests[] = array( $url, $args['headers'] );
			if ( 1 === count( $requests ) ) {
				return $this->response( 302, array( 'location' => 'http://93.184.216.35/data' ) );
			}
			return $this->response( 200 );
		};
		add_filter( 'pre_http_request', $filter, 10, 3 );

		$response = Visualizer_Remote_Fetch::request(
			'http://93.184.216.34/start',
			array(
				'headers' => array(
					'Accept'        => 'application/json',
					'Authorization' => 'Bearer secret',
					'X-Api-Key'     => 'secret',
				),
			)
		);

		remove_filter( 'pre_http_request', $filter, 10 );
		$this->assertNotWPError( $response );
		$this->assertCount( 2, $requests );
		$this->assertSame( array( 'Accept' => 'application/json' ), $requests[1][1] );
	}

	/**
	 * Cookies must not follow a redirect to another origin.
	 */
	public function test_drops_cookies_on_cross_origin_redirect() {
		$requests = array();
		$filter   = function ( $preempt, $args, $url ) use ( &$requests ) {
			$requests[] = array( $url, $args['cookies'] );
			if ( 1 === count( $requests ) ) {
				$cookie = new WP_Http_Cookie( 'redirect=secret; Path=/', 'http://93.184.216.34/start' );
				return $this->response( 302, array( 'location' => 'http://93.184.216.35/data' ), '', array( $cookie ) );
			}
			return $this->response( 200 );
		};
		add_filter( 'pre_http_request', $filter, 10, 3 );

		$response = Visualizer_Remote_Fetch::request(
			'http://93.184.216.34/start',
			array( 'cookies' => array( 'session' => 'secret' ) )
		);

		remove_filter( 'pre_http_request', $filter, 10 );
		$this->assertNotWPError( $response );
		$this->assertCount( 2, $requests );
		$this->assertNotEmpty( $requests[0][1] );
		$this->assertSame( array(), $requests[1][1] );
	}

	/**
	 * Cookies set by a response must be available to its same-origin redirect target.
	 */
	public function test_carries_response_cookies_on_same_origin_redirect() {
		$requests = array();
		$filter   = function ( $preempt, $args ) use ( &$requests ) {
			$requests[] = $args['cookies'];
			if ( 1 === count( $requests ) ) {
				$cookie = new WP_Http_Cookie( 'session=secret; Path=/', 'http://93.184.216.34/start' );
				return $this->response( 302, array( 'location' => '/next' ), '', array( $cookie ) );
			}
			return $this->response( 200 );
		};
		add_filter( 'pre_http_request', $filter, 10, 2 );

		$response = Visualizer_Remote_Fetch::request( 'http://93.184.216.34/start' );

		remove_filter( 'pre_http_request', $filter, 10 );
		$this->assertNotWPError( $response );
		$this->assertCount( 2, $requests );
		$this->assertCount( 1, $requests[1] );
		$this->assertSame( 'session', $requests[1][0]->name );
	}

	/**
	 * WordPress accepts request headers as a string, including across redirects.
	 */
	public function test_normalizes_string_headers_before_cross_origin_redirect() {
		$requests = array();
		$filter   = function ( $preempt, $args ) use ( &$requests ) {
			$requests[] = $args['headers'];
			if ( 1 === count( $requests ) ) {
				return $this->response( 302, array( 'location' => 'http://93.184.216.35/next' ) );
			}
			return $this->response( 200 );
		};
		add_filter( 'pre_http_request', $filter, 10, 2 );

		$response = Visualizer_Remote_Fetch::request(
			'http://93.184.216.34/start',
			array( 'headers' => "Accept: application/json\r\nAuthorization: Bearer secret" )
		);

		remove_filter( 'pre_http_request', $filter, 10 );
		$this->assertNotWPError( $response );
		$this->assertCount( 2, $requests );
		$this->assertSame( array( 'accept' => 'application/json' ), $requests[1] );
	}

	/**
	 * The validated addresses are pinned on the cURL transport only while the request dispatches.
	 */
	public function test_pins_validated_addresses_during_dispatch() {
		$pinned_during = null;
		$filter        = function () use ( &$pinned_during ) {
			$pinned_during = has_action( 'http_api_curl' );
			return $this->response( 200 );
		};
		add_filter( 'pre_http_request', $filter );

		$response = Visualizer_Remote_Fetch::request( 'http://example.com/data.json' );

		remove_filter( 'pre_http_request', $filter );
		$this->assertNotWPError( $response );
		$this->assertTrue( $pinned_during );
		$this->assertFalse( has_action( 'http_api_curl' ) );
	}

	/**
	 * Addresses use syntax supported by the installed cURL version.
	 *
	 * @dataProvider curl_resolve_entries
	 * @param string   $curl_version cURL version.
	 * @param string[] $ips          Validated addresses.
	 * @param string   $expected     Expected resolve entry.
	 */
	public function test_formats_addresses_for_curl_resolve( $curl_version, $ips, $expected ) {
		$method = new ReflectionMethod( Visualizer_Remote_Fetch::class, 'pin_validated_addresses' );
		$method->setAccessible( true );
		$pin = $method->invoke(
			null,
			'https://example.com/data.json',
			$ips,
			$curl_version
		);

		$this->assertIsCallable( $pin );
		$reflection = new ReflectionFunction( $pin );
		$this->assertSame( $expected, $reflection->getStaticVariables()['entry'] );
		remove_action( 'http_api_curl', $pin );
	}

	/**
	 * Resolve entries for supported cURL syntax generations.
	 *
	 * @return array[]
	 */
	public function curl_resolve_entries() {
		return array(
			'modern mixed addresses' => array(
				'7.59.0',
				array( '93.184.216.34', '2606:2800:220:1:248:1893:25c8:1946' ),
				'example.com:443:93.184.216.34,[2606:2800:220:1:248:1893:25c8:1946]',
			),
			'legacy mixed addresses' => array(
				'7.58.0',
				array( '2606:2800:220:1:248:1893:25c8:1946', '93.184.216.34' ),
				'example.com:443:93.184.216.34',
			),
			'pre-IPv6 mixed addresses' => array(
				'7.56.0',
				array( '2606:2800:220:1:248:1893:25c8:1946', '93.184.216.34' ),
				'example.com:443:93.184.216.34',
			),
			'legacy IPv6 address'    => array(
				'7.57.0',
				array( '2606:2800:220:1:248:1893:25c8:1946' ),
				'example.com:443:[2606:2800:220:1:248:1893:25c8:1946]',
			),
		);
	}

	/**
	 * cURL versions without bracketed IPv6 resolve support fail closed for IPv6-only hosts.
	 */
	public function test_rejects_ipv6_pinning_on_unsupported_curl() {
		$method = new ReflectionMethod( Visualizer_Remote_Fetch::class, 'pin_validated_addresses' );
		$method->setAccessible( true );
		$response = $method->invoke(
			null,
			'https://example.com/data.json',
			array( '2606:2800:220:1:248:1893:25c8:1946' ),
			'7.56.0'
		);

		$this->assertWPError( $response );
		$this->assertSame( 'visualizer_remote_transport', $response->get_error_code() );
	}

	/**
	 * A host written with a trailing dot is refused before the transport runs.
	 *
	 * @dataProvider trailing_dot_urls
	 * @param string $url URL under test.
	 */
	public function test_refuses_trailing_dot_host_before_request( $url ) {
		$requests = 0;
		$filter   = function ( $preempt ) use ( &$requests ) {
			$requests++;
			return $this->response( 200, array(), '{}' );
		};
		add_filter( 'pre_http_request', $filter );

		$response = Visualizer_Remote_Fetch::request( $url );

		remove_filter( 'pre_http_request', $filter );
		$this->assertWPError( $response );
		$this->assertSame( 'visualizer_invalid_remote_url', $response->get_error_code() );
		$this->assertSame( 0, $requests );
	}

	/**
	 * Trailing-dot URL examples.
	 *
	 * @return array[]
	 */
	public function trailing_dot_urls() {
		return array(
			'single dot'    => array( 'http://93.184.216.34./data.json' ),
			'double dot'    => array( 'http://93.184.216.34../data.json' ),
			'with port'     => array( 'http://93.184.216.34.:8080/data.json' ),
			'https'         => array( 'https://93.184.216.34./data.json' ),
		);
	}

	/**
	 * A redirect to a trailing-dot host is refused before it is followed.
	 */
	public function test_refuses_redirect_to_trailing_dot_host() {
		$requests = 0;
		$filter   = function () use ( &$requests ) {
			$requests++;
			return $this->response( 302, array( 'location' => 'http://93.184.216.34./next.json' ) );
		};
		add_filter( 'pre_http_request', $filter );

		$response = Visualizer_Remote_Fetch::request( 'http://93.184.216.34/start.json' );

		remove_filter( 'pre_http_request', $filter );
		$this->assertWPError( $response );
		$this->assertSame( 'visualizer_invalid_remote_url', $response->get_error_code() );
		$this->assertSame( 1, $requests );
	}

	/**
	 * The remote CSV source refuses a trailing-dot host without requesting it.
	 */
	public function test_remote_csv_refuses_trailing_dot_host() {
		$requests = 0;
		$filter   = function ( $preempt, $args ) use ( &$requests ) {
			$requests++;
			file_put_contents( $args['filename'], "name,value\nstring,number\nrow,1\n" );
			return $this->response( 200 );
		};
		add_filter( 'pre_http_request', $filter, 10, 2 );

		$source = new Visualizer_Source_Csv_Remote( 'http://93.184.216.34.:8080/data.csv' );
		$source->fetch();

		remove_filter( 'pre_http_request', $filter, 10 );
		$this->assertSame( 0, $requests );
		$this->assertNotEmpty( $source->get_error() );
	}

	/**
	 * The resolve entry names the host exactly as the dispatched URL writes it.
	 */
	public function test_pin_entry_uses_dispatched_host_text() {
		$method = new ReflectionMethod( Visualizer_Remote_Fetch::class, 'pin_validated_addresses' );
		$method->setAccessible( true );
		$pin = $method->invoke( null, 'https://Data.Example.COM/data.json', array( '93.184.216.34' ), '8.0.0' );

		$this->assertIsCallable( $pin );
		$reflection = new ReflectionFunction( $pin );
		$this->assertSame( 'Data.Example.COM:443:93.184.216.34', $reflection->getStaticVariables()['entry'] );
		remove_action( 'http_api_curl', $pin );
	}

	/**
	 * The connection check accepts a response from a validated address.
	 *
	 * @dataProvider validated_connections
	 * @param string[] $ips        Validated addresses.
	 * @param string   $primary_ip Address cURL connected to.
	 */
	public function test_connection_check_accepts_validated_address( $ips, $primary_ip ) {
		$checks   = $this->register_connection_check( $ips );
		$requests = $this->start_request( $ips );
		$headers  = '';
		$info     = array( 'primary_ip' => $primary_ip );

		$requests->dispatch( 'curl.after_request', array( &$headers, &$info ) );

		$this->remove_connection_check( $checks );
		$this->assertSame( '', $headers );
	}

	/**
	 * Connections that match a validated address.
	 *
	 * @return array[]
	 */
	public function validated_connections() {
		return array(
			'ipv4'                 => array( array( '93.184.216.34' ), '93.184.216.34' ),
			'second address'       => array( array( '93.184.216.34', '93.184.216.35' ), '93.184.216.35' ),
			'ipv6 other notation'  => array( array( '2606:2800:220:1:248:1893:25c8:1946' ), '2606:2800:0220:0001:0248:1893:25C8:1946' ),
		);
	}

	/**
	 * The connection check refuses a response from any other address, or without one,
	 * and leaves no WordPress action marked as running.
	 *
	 * @dataProvider unvalidated_connections
	 * @param array<string, mixed> $info cURL transfer information.
	 */
	public function test_connection_check_refuses_other_address( $info ) {
		$checks   = $this->register_connection_check( array( '93.184.216.34' ) );
		$requests = $this->start_request( array( '93.184.216.34' ) );
		$headers  = 'HTTP/1.1 200 OK';
		$error    = null;

		try {
			$requests->dispatch( 'curl.after_request', array( &$headers, &$info ) );
		} catch ( Exception $e ) {
			$error = $e;
		}

		$this->remove_connection_check( $checks );
		$this->assertInstanceOf( $this->requests_exception_class(), $error );
		$this->assertFalse( doing_action( 'requests-curl.after_request' ) );
	}

	/**
	 * Connections that do not match a validated address.
	 *
	 * @return array[]
	 */
	public function unvalidated_connections() {
		return array(
			'loopback'   => array( array( 'primary_ip' => '127.0.0.1' ) ),
			'empty'      => array( array( 'primary_ip' => '' ) ),
			'no address' => array( array() ),
		);
	}

	/**
	 * A transport that cannot be pinned is stopped before it connects.
	 */
	public function test_connection_check_refuses_unpinned_transport() {
		$checks   = $this->register_connection_check( array( '93.184.216.34' ) );
		$requests = $this->start_request( array( '93.184.216.34' ) );
		$error    = null;

		try {
			$requests->dispatch( 'fsockopen.before_request' );
		} catch ( Exception $e ) {
			$error = $e;
		}

		$this->remove_connection_check( $checks );
		$this->assertInstanceOf( $this->requests_exception_class(), $error );
		$this->assertFalse( doing_action( 'requests-fsockopen.before_request' ) );
	}

	/**
	 * A request sent through a proxy connects to the proxy, so the connection check is not registered.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_connection_check_is_skipped_through_proxy() {
		define( 'WP_PROXY_HOST', '192.0.2.10' );
		define( 'WP_PROXY_PORT', '3128' );

		$method = new ReflectionMethod( Visualizer_Remote_Fetch::class, 'check_connected_address' );
		$method->setAccessible( true );

		$this->assertSame( array(), $method->invoke( null, 'http://93.184.216.34/data.json', array( '93.184.216.34' ) ) );
	}

	/**
	 * The connection check is registered only while the request dispatches.
	 */
	public function test_connection_check_is_active_only_during_dispatch() {
		$active_during = null;
		$filter        = function () use ( &$active_during ) {
			$active_during = has_action( 'requests-requests.before_request' );
			return $this->response( 200 );
		};
		add_filter( 'pre_http_request', $filter );

		$response = Visualizer_Remote_Fetch::request( 'http://93.184.216.34/data.json' );

		remove_filter( 'pre_http_request', $filter );
		$this->assertNotWPError( $response );
		$this->assertNotFalse( $active_during );
		$this->assertFalse( has_action( 'requests-requests.before_request' ) );
	}

	/**
	 * Registers the connection check for a set of validated addresses.
	 *
	 * @param string[] $ips Validated addresses.
	 * @return array<string, callable>
	 */
	private function register_connection_check( $ips ) {
		$method = new ReflectionMethod( Visualizer_Remote_Fetch::class, 'check_connected_address' );
		$method->setAccessible( true );
		$checks = $method->invoke( null, $this->url_for( $ips ), $ips );
		$this->assertIsArray( $checks );
		return $checks;
	}

	/**
	 * Starts a request the way the WordPress HTTP API does, and returns its Requests hooks.
	 *
	 * @param string[] $ips Validated addresses.
	 * @return WP_HTTP_Requests_Hooks
	 */
	private function start_request( $ips ) {
		$url      = $this->url_for( $ips );
		$requests = new WP_HTTP_Requests_Hooks( $url, array() );
		$headers  = array();
		$data     = array();
		$type     = 'GET';
		$options  = array( 'hooks' => $requests );
		$requests->dispatch( 'requests.before_request', array( &$url, &$headers, &$data, &$type, &$options ) );
		return $requests;
	}

	/**
	 * Builds the URL of the first validated address.
	 *
	 * @param string[] $ips Validated addresses.
	 * @return string
	 */
	private function url_for( $ips ) {
		return 'http://' . ( false !== strpos( $ips[0], ':' ) ? '[' . $ips[0] . ']' : $ips[0] ) . '/data.json';
	}

	/**
	 * Removes a registered connection check.
	 *
	 * @param array<string, callable> $checks Hooks returned by the check.
	 */
	private function remove_connection_check( $checks ) {
		foreach ( $checks as $hook => $callback ) {
			remove_action( $hook, $callback );
		}
	}

	/**
	 * The exception class the WordPress HTTP API turns into an error.
	 *
	 * @return string
	 */
	private function requests_exception_class() {
		return class_exists( 'WpOrg\Requests\Exception' ) ? 'WpOrg\Requests\Exception' : 'Requests_Exception';
	}

	/**
	 * JSON imports retain the established extended request methods.
	 *
	 * @dataProvider extended_json_request_methods
	 * @param string $method HTTP method.
	 */
	public function test_allows_extended_json_request_methods( $method ) {
		$filter = function ( $preempt, $args ) use ( $method ) {
			$this->assertSame( $method, $args['method'] );
			return $this->response( 200 );
		};
		add_filter( 'pre_http_request', $filter, 10, 2 );

		$response = Visualizer_Remote_Fetch::request( 'http://93.184.216.34/', array( 'method' => $method ) );

		remove_filter( 'pre_http_request', $filter, 10 );
		$this->assertNotWPError( $response );
	}

	/**
	 * Extended JSON request methods.
	 *
	 * @return array[]
	 */
	public function extended_json_request_methods() {
		return array(
			'PUT'      => array( 'PUT' ),
			'PATCH'    => array( 'PATCH' ),
			'DELETE'   => array( 'DELETE' ),
			'HEAD'     => array( 'HEAD' ),
			'OPTIONS'  => array( 'OPTIONS' ),
			'PROPFIND' => array( 'PROPFIND' ),
		);
	}

	/**
	 * Header and method policy is applied before dispatch.
	 */
	public function test_rejects_unsupported_method_before_request() {
		$requests  = 0;
		$responses = array();
		$filter    = function ( $preempt ) use ( &$requests ) {
			$requests++;
			return $this->response( 200 );
		};
		add_filter( 'pre_http_request', $filter );

		foreach ( array( 'CONNECT', 'TRACE', "GET\r\nX-Injected: true" ) as $method ) {
			$responses[] = Visualizer_Remote_Fetch::request( 'http://93.184.216.34/', array( 'method' => $method ) );
		}

		remove_filter( 'pre_http_request', $filter );

		foreach ( $responses as $response ) {
			$this->assertWPError( $response );
			$this->assertSame( 'visualizer_remote_method', $response->get_error_code() );
		}
		$this->assertSame( 0, $requests );
	}

	/**
	 * URLs on the site's own host skip the public-address check, matching core.
	 */
	public function test_allows_same_host_destination_without_dns_check() {
		// A filter beats the WP_HOME constant pinned by some test configs (e.g. wp-env), which makes update_option() a no-op.
		add_filter(
			'option_home',
			function () {
				return 'http://visualizer.internal';
			},
			100
		);

		$requests = 0;
		$filter   = function ( $preempt ) use ( &$requests ) {
			$requests++;
			return $this->response( 200, array(), 'a,b' );
		};
		add_filter( 'pre_http_request', $filter );

		$response = Visualizer_Remote_Fetch::request( 'http://visualizer.internal/wp-content/uploads/data.csv' );

		remove_filter( 'pre_http_request', $filter );
		$this->assertNotWPError( $response );
		$this->assertSame( 1, $requests );
	}

	/**
	 * A same-origin redirect (relative Location) keeps request headers and resolves the target URL.
	 */
	public function test_same_origin_redirect_keeps_headers_and_resolves_relative_location() {
		$requests = array();
		$filter   = function ( $preempt, $args, $url ) use ( &$requests ) {
			$requests[] = array( $url, $args['headers'] );
			if ( 1 === count( $requests ) ) {
				return $this->response( 302, array( 'location' => '/next' ) );
			}
			return $this->response( 200 );
		};
		add_filter( 'pre_http_request', $filter, 10, 3 );

		$headers  = array(
			'Accept'        => 'application/json',
			'Authorization' => 'Bearer secret',
		);
		$response = Visualizer_Remote_Fetch::request( 'http://93.184.216.34/start', array( 'headers' => $headers ) );

		remove_filter( 'pre_http_request', $filter, 10 );
		$this->assertNotWPError( $response );
		$this->assertCount( 2, $requests );
		$this->assertSame( 'http://93.184.216.34/next', $requests[1][0] );
		$this->assertSame( $headers, $requests[1][1] );
	}

	/**
	 * A 301 redirect preserves the request method and body, matching WordPress Requests.
	 */
	public function test_301_redirect_preserves_post_method_and_body() {
		$requests = array();
		$filter   = function ( $preempt, $args ) use ( &$requests ) {
			$requests[] = array( $args['method'], isset( $args['body'] ) ? $args['body'] : null );
			return 1 === count( $requests )
				? $this->response( 301, array( 'location' => '/next' ) )
				: $this->response( 200 );
		};
		add_filter( 'pre_http_request', $filter, 10, 2 );

		$response = Visualizer_Remote_Fetch::request(
			'http://93.184.216.34/start',
			array(
				'method' => 'POST',
				'body'   => '{"query":"data"}',
			)
		);

		remove_filter( 'pre_http_request', $filter, 10 );
		$this->assertNotWPError( $response );
		$this->assertSame(
			array(
				array( 'POST', '{"query":"data"}' ),
				array( 'POST', '{"query":"data"}' ),
			),
			$requests
		);
	}

	/**
	 * Browser-compatible redirects switch extended methods to GET without a body.
	 *
	 * @dataProvider get_redirect_statuses
	 * @param int $status Redirect status.
	 */
	public function test_browser_redirect_switches_extended_method_to_get( $status ) {
		$requests = array();
		$filter   = function ( $preempt, $args ) use ( &$requests, $status ) {
			$requests[] = array( $args['method'], isset( $args['body'] ) ? $args['body'] : null );
			return 1 === count( $requests )
				? $this->response( $status, array( 'location' => '/next' ) )
				: $this->response( 200 );
		};
		add_filter( 'pre_http_request', $filter, 10, 2 );

		$response = Visualizer_Remote_Fetch::request(
			'http://93.184.216.34/start',
			array(
				'method' => 'PATCH',
				'body'   => '{"query":"data"}',
			)
		);

		remove_filter( 'pre_http_request', $filter, 10 );
		$this->assertNotWPError( $response );
		$this->assertSame( array( 'GET', null ), $requests[1] );
	}

	/**
	 * Redirect statuses that WordPress follows with GET.
	 *
	 * @return array[]
	 */
	public function get_redirect_statuses() {
		return array(
			'302' => array( 302 ),
			'303' => array( 303 ),
		);
	}

	/**
	 * The redirect chain must stop after MAX_REDIRECTS hops.
	 */
	public function test_stops_after_max_redirects() {
		$requests = 0;
		$filter   = function () use ( &$requests ) {
			$requests++;
			return $this->response( 302, array( 'location' => 'http://93.184.216.34/hop' . $requests ) );
		};
		add_filter( 'pre_http_request', $filter );

		$response = Visualizer_Remote_Fetch::request( 'http://93.184.216.34/start' );

		remove_filter( 'pre_http_request', $filter );
		$this->assertWPError( $response );
		$this->assertSame( 'visualizer_too_many_redirects', $response->get_error_code() );
		$this->assertSame( Visualizer_Remote_Fetch::MAX_REDIRECTS + 1, $requests );
	}

	/**
	 * A successful download streams to a temporary file and returns its path.
	 */
	public function test_download_returns_temp_file_with_body() {
		$filter = function ( $preempt, $args ) {
			$this->assertTrue( $args['stream'] );
			$this->assertNotEmpty( $args['filename'] );
			file_put_contents( $args['filename'], 'col1,col2' );
			return $this->response( 200 );
		};
		add_filter( 'pre_http_request', $filter, 10, 2 );

		$tmpfile = Visualizer_Remote_Fetch::download( 'http://93.184.216.34/data.csv' );

		remove_filter( 'pre_http_request', $filter, 10 );
		$this->assertNotWPError( $tmpfile );
		$this->assertSame( 'col1,col2', file_get_contents( $tmpfile ) );
		wp_delete_file( $tmpfile );
	}

	/**
	 * A failed download must not leave the temporary file behind.
	 */
	public function test_download_removes_temp_file_on_error_status() {
		$tmpfile = null;
		$filter  = function ( $preempt, $args ) use ( &$tmpfile ) {
			$tmpfile = $args['filename'];
			file_put_contents( $tmpfile, 'not found' );
			return $this->response( 404 );
		};
		add_filter( 'pre_http_request', $filter, 10, 2 );

		$response = Visualizer_Remote_Fetch::download( 'http://93.184.216.34/data.csv' );

		remove_filter( 'pre_http_request', $filter, 10 );
		$this->assertWPError( $response );
		$this->assertSame( 'visualizer_remote_status', $response->get_error_code() );
		$this->assertNotEmpty( $tmpfile );
		$this->assertFileDoesNotExist( $tmpfile );
	}

	/**
	 * Downloads are size-capped during transfer and possibly-truncated files are rejected.
	 */
	public function test_download_rejects_file_over_size_limit() {
		$tmpfile = null;
		$filter  = function ( $preempt, $args ) use ( &$tmpfile ) {
			$this->assertSame( Visualizer_Remote_Fetch::MAX_DOWNLOAD_BYTES + 1, $args['limit_response_size'] );
			$tmpfile = $args['filename'];
			file_put_contents( $tmpfile, str_repeat( 'a', Visualizer_Remote_Fetch::MAX_DOWNLOAD_BYTES + 1 ) );
			return $this->response( 200 );
		};
		add_filter( 'pre_http_request', $filter, 10, 2 );

		$response = Visualizer_Remote_Fetch::download( 'http://93.184.216.34/data.csv' );

		remove_filter( 'pre_http_request', $filter, 10 );
		$this->assertWPError( $response );
		$this->assertSame( 'visualizer_remote_size', $response->get_error_code() );
		$this->assertNotEmpty( $tmpfile );
		$this->assertFileDoesNotExist( $tmpfile );
	}

	/**
	 * A complete file exactly at the configured limit remains valid.
	 */
	public function test_download_accepts_file_at_size_limit() {
		$filter = function ( $preempt, $args ) {
			$this->assertSame( 5, $args['limit_response_size'] );
			file_put_contents( $args['filename'], '1234' );
			return $this->response( 200 );
		};
		add_filter( 'pre_http_request', $filter, 10, 2 );

		$tmpfile = Visualizer_Remote_Fetch::download(
			'http://93.184.216.34/data.csv',
			array( 'limit_response_size' => 4 )
		);

		remove_filter( 'pre_http_request', $filter, 10 );
		$this->assertNotWPError( $tmpfile );
		$this->assertSame( '1234', file_get_contents( $tmpfile ) );
		wp_delete_file( $tmpfile );
	}

	/**
	 * Callers may provide a smaller or larger download limit.
	 */
	public function test_download_honors_custom_size_limit() {
		$tmpfile = null;
		$filter  = function ( $preempt, $args ) use ( &$tmpfile ) {
			$this->assertSame( 5, $args['limit_response_size'] );
			$tmpfile = $args['filename'];
			file_put_contents( $tmpfile, '12345' );
			return $this->response( 200 );
		};
		add_filter( 'pre_http_request', $filter, 10, 2 );

		$response = Visualizer_Remote_Fetch::download(
			'http://93.184.216.34/data.csv',
			array( 'limit_response_size' => 4 )
		);

		remove_filter( 'pre_http_request', $filter, 10 );
		$this->assertWPError( $response );
		$this->assertSame( 'visualizer_remote_size', $response->get_error_code() );
		$this->assertNotEmpty( $tmpfile );
		$this->assertFileDoesNotExist( $tmpfile );
	}

	/**
	 * XLSX probes only need the four-byte ZIP magic number.
	 *
	 * @dataProvider xlsx_probe_callbacks
	 * @param string $class Probe owner.
	 */
	public function test_xlsx_probes_limit_response_to_magic_bytes( $class ) {
		$filter = function ( $preempt, $args ) {
			$this->assertSame( 4, $args['limit_response_size'] );
			file_put_contents( $args['filename'], "PK\x03\x04" );
			return $this->response( 200 );
		};
		add_filter( 'pre_http_request', $filter, 10, 2 );

		$method = new ReflectionMethod( $class, '_url_is_xlsx' );
		$method->setAccessible( true );
		$result = $method->invoke( null, 'http://93.184.216.34/download' );

		remove_filter( 'pre_http_request', $filter, 10 );
		$this->assertTrue( $result );
	}

	/**
	 * XLSX probe owners.
	 *
	 * @return array[]
	 */
	public function xlsx_probe_callbacks() {
		return array(
			'classic'    => array( Visualizer_Module_Chart::class ),
			'ai builder' => array( Visualizer_Module_AIBuilder::class ),
		);
	}

	/**
	 * The XLSX-specific filter controls the gateway download limit.
	 */
	public function test_xlsx_download_uses_filtered_size_limit() {
		$max_bytes = 12 * 1024 * 1024;
		$limit     = function () use ( $max_bytes ) {
			return $max_bytes;
		};
		add_filter( 'visualizer_xlsx_max_filesize', $limit );

		$filter = function ( $preempt, $args ) use ( $max_bytes ) {
			$this->assertSame( $max_bytes + 1, $args['limit_response_size'] );
			file_put_contents( $args['filename'], 'xlsx' );
			return $this->response( 200 );
		};
		add_filter( 'pre_http_request', $filter, 10, 2 );

		$source = new Visualizer_Source_Xlsx_Remote( 'http://93.184.216.34/data.xlsx' );
		$method = new ReflectionMethod( $source, '_get_file_path' );
		$method->setAccessible( true );
		$path = $method->invoke( $source );

		remove_filter( 'visualizer_xlsx_max_filesize', $limit );
		remove_filter( 'pre_http_request', $filter, 10 );
		$this->assertIsString( $path );
		wp_delete_file( $path );
	}

	/**
	 * Downloads enforce the same destination policy as plain requests.
	 */
	public function test_download_blocks_non_public_destination() {
		$requests = 0;
		$filter   = function ( $preempt ) use ( &$requests ) {
			$requests++;
			return $preempt;
		};
		add_filter( 'pre_http_request', $filter );

		$response = Visualizer_Remote_Fetch::download( 'http://169.254.169.254/latest/meta-data/' );

		remove_filter( 'pre_http_request', $filter );
		$this->assertWPError( $response );
		$this->assertSame( 0, $requests );
	}

	/**
	 * Chart editors without WooCommerce report access must not receive the internal token.
	 */
	public function test_json_source_does_not_mint_woocommerce_token_for_contributor() {
		$user_id = self::factory()->user->create( array( 'role' => 'contributor' ) );
		wp_set_current_user( $user_id );

		$headers = $this->capture_woocommerce_request_headers();

		$this->assertArrayNotHasKey( 'X-Visualizer-Token', $headers );
	}

	/**
	 * Shop users with report access retain the WooCommerce chart source feature.
	 */
	public function test_json_source_mints_woocommerce_token_for_authorized_user() {
		$user_id = self::factory()->user->create( array( 'role' => 'contributor' ) );
		$user    = new WP_User( $user_id );
		$user->add_cap( 'view_woocommerce_reports' );
		wp_set_current_user( $user_id );

		$headers = $this->capture_woocommerce_request_headers();

		$this->assertArrayHasKey( 'X-Visualizer-Token', $headers );
		$this->assertNotSame( '', $headers['X-Visualizer-Token'] );
		delete_transient( 'visualizer_wc_token_' . $headers['X-Visualizer-Token'] );
	}

	/**
	 * The report access filter can grant the token to a user without the capability.
	 */
	public function test_report_access_filter_can_grant_token() {
		$user_id = self::factory()->user->create( array( 'role' => 'contributor' ) );
		wp_set_current_user( $user_id );
		add_filter( 'visualizer_can_fetch_woocommerce_reports', '__return_true' );

		$headers = $this->capture_woocommerce_request_headers();

		remove_filter( 'visualizer_can_fetch_woocommerce_reports', '__return_true' );
		$this->assertArrayHasKey( 'X-Visualizer-Token', $headers );
		delete_transient( 'visualizer_wc_token_' . $headers['X-Visualizer-Token'] );
	}

	/**
	 * The report access filter can withhold the token from a user with the capability.
	 */
	public function test_report_access_filter_can_withhold_token() {
		$user_id = self::factory()->user->create( array( 'role' => 'contributor' ) );
		$user    = new WP_User( $user_id );
		$user->add_cap( 'view_woocommerce_reports' );
		wp_set_current_user( $user_id );
		add_filter( 'visualizer_can_fetch_woocommerce_reports', '__return_false' );

		$headers = $this->capture_woocommerce_request_headers();

		remove_filter( 'visualizer_can_fetch_woocommerce_reports', '__return_false' );
		$this->assertArrayNotHasKey( 'X-Visualizer-Token', $headers );
	}

	/**
	 * A failed WooCommerce report fetch is reported as a failure.
	 */
	public function test_failed_woocommerce_fetch_returns_false() {
		$filter = function () {
			return $this->response( 401, array(), '{"code":"woocommerce_rest_cannot_view"}' );
		};
		add_filter( 'pre_http_request', $filter );

		$source = new Visualizer_Source_Json(
			array(
				'url'  => home_url( '/wp-json/wc/v3/reports/sales' ),
				'root' => 'root',
			)
		);
		$result = $source->fetch();

		remove_filter( 'pre_http_request', $filter );
		$this->assertFalse( $result );
		$this->assertNotEmpty( $source->get_error() );
	}

	/**
	 * A visitor's live refresh of a WooCommerce report chart keeps the stored data when the fetch fails.
	 */
	public function test_visitor_refresh_keeps_stored_woocommerce_data() {
		$admin_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin_id );
		$content  = serialize( array( array( '10.00' ) ) );
		$chart_id = self::factory()->post->create(
			array(
				'post_type'    => Visualizer_Plugin::CPT_VISUALIZER,
				'post_status'  => 'publish',
				'post_content' => wp_slash( $content ),
			)
		);
		update_post_meta( $chart_id, Visualizer_Plugin::CF_SOURCE, 'Visualizer_Source_Json' );
		update_post_meta( $chart_id, Visualizer_Plugin::CF_JSON_URL, home_url( '/wp-json/wc/v3/reports/sales' ) );
		update_post_meta( $chart_id, Visualizer_Plugin::CF_JSON_ROOT, 'root' );
		update_post_meta(
			$chart_id,
			Visualizer_Plugin::CF_SERIES,
			array(
				array(
					'label' => 'total_sales',
					'type'  => 'number',
				),
			)
		);
		wp_set_current_user( 0 );
		$filter = function () {
			return $this->response( 401, array(), '{"code":"woocommerce_rest_cannot_view"}' );
		};
		add_filter( 'pre_http_request', $filter );

		apply_filters( 'visualizer_schedule_refresh_chart', get_post( $chart_id ), $chart_id, false );

		remove_filter( 'pre_http_request', $filter );
		$this->assertSame( $content, get_post_field( 'post_content', $chart_id, 'raw' ) );
		$this->assertNotEmpty( get_post_meta( $chart_id, Visualizer_Plugin::CF_ERROR, true ) );
	}

	/**
	 * An editable-table chart keeps its stored data when its WooCommerce read fails.
	 */
	public function test_refresh_keeps_stored_data_when_second_woocommerce_read_fails() {
		$admin_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin_id );
		$content  = serialize( array( array( '10.00' ) ) );
		$chart_id = self::factory()->post->create(
			array(
				'post_type'    => Visualizer_Plugin::CPT_VISUALIZER,
				'post_status'  => 'publish',
				'post_content' => wp_slash( $content ),
			)
		);
		update_post_meta( $chart_id, Visualizer_Plugin::CF_SOURCE, 'Visualizer_Source_Json' );
		update_post_meta( $chart_id, Visualizer_Plugin::CF_JSON_URL, home_url( '/wp-json/wc/v3/reports/sales' ) );
		update_post_meta( $chart_id, Visualizer_Plugin::CF_JSON_ROOT, 'root' );
		update_post_meta( $chart_id, Visualizer_Plugin::CF_EDITABLE_TABLE, true );
		update_post_meta(
			$chart_id,
			Visualizer_Plugin::CF_SERIES,
			array(
				array(
					'label' => 'total_sales',
					'type'  => 'number',
				),
			)
		);
		$requests = 0;
		$filter   = function () use ( &$requests ) {
			++$requests;
			return $this->response( 401, array(), '{"code":"woocommerce_rest_cannot_view"}' );
		};
		add_filter( 'pre_http_request', $filter );

		apply_filters( 'visualizer_schedule_refresh_chart', get_post( $chart_id ), $chart_id, false );

		remove_filter( 'pre_http_request', $filter );
		$this->assertSame( 1, $requests );
		$this->assertSame( $content, get_post_field( 'post_content', $chart_id, 'raw' ) );
	}

	/**
	 * A refresh whose endpoint gives no rows keeps the stored rows and records the error.
	 *
	 * @dataProvider unreadable_endpoint_responses
	 *
	 * @param int    $status   The response status.
	 * @param string $body     The response body.
	 * @param bool   $editable Whether the chart is an editable table.
	 */
	public function test_refresh_keeps_stored_rows_when_endpoint_gives_no_rows( $status, $body, $editable ) {
		$content  = serialize( array( array( 'stored', 1 ) ) );
		$chart_id = self::factory()->post->create(
			array(
				'post_type'    => Visualizer_Plugin::CPT_VISUALIZER,
				'post_status'  => 'publish',
				'post_content' => $content,
			)
		);
		update_post_meta( $chart_id, Visualizer_Plugin::CF_SOURCE, 'Visualizer_Source_Json' );
		update_post_meta( $chart_id, Visualizer_Plugin::CF_JSON_URL, 'http://93.184.216.34/data.json' );
		update_post_meta( $chart_id, Visualizer_Plugin::CF_JSON_ROOT, 'root' );
		update_post_meta( $chart_id, Visualizer_Plugin::CF_EDITABLE_TABLE, $editable );
		update_post_meta(
			$chart_id,
			Visualizer_Plugin::CF_SERIES,
			array(
				array(
					'label' => 'name',
					'type'  => 'string',
				),
				array(
					'label' => 'value',
					'type'  => 'number',
				),
			)
		);
		$filter = function () use ( $status, $body ) {
			return $this->response( $status, array(), $body );
		};
		add_filter( 'pre_http_request', $filter );

		apply_filters( 'visualizer_schedule_refresh_chart', get_post( $chart_id ), $chart_id, false );

		remove_filter( 'pre_http_request', $filter );
		$this->assertSame( $content, get_post_field( 'post_content', $chart_id, 'raw' ) );
		$this->assertNotEmpty( get_post_meta( $chart_id, Visualizer_Plugin::CF_ERROR, true ) );
	}

	/**
	 * Endpoint responses that give no rows.
	 *
	 * @return array<string, array{int, string, bool}>
	 */
	public function unreadable_endpoint_responses() {
		return array(
			'server error'                 => array( 500, '{"error":"down"}', false ),
			'server error, editable table' => array( 500, '{"error":"down"}', true ),
			'body that is not JSON'        => array( 200, '<html>maintenance</html>', false ),
		);
	}

	/**
	 * A refresh of an editable-table JSON chart reads the endpoint once and keeps the columns in the order of the series.
	 */
	public function test_editable_table_refresh_reads_endpoint_once() {
		$chart_id = self::factory()->post->create(
			array(
				'post_type'    => Visualizer_Plugin::CPT_VISUALIZER,
				'post_status'  => 'publish',
				'post_content' => serialize( array( array( 0, 0 ) ) ),
			)
		);
		update_post_meta( $chart_id, Visualizer_Plugin::CF_SOURCE, 'Visualizer_Source_Json' );
		update_post_meta( $chart_id, Visualizer_Plugin::CF_JSON_URL, 'http://93.184.216.34/data.json' );
		update_post_meta( $chart_id, Visualizer_Plugin::CF_JSON_ROOT, 'root' );
		update_post_meta( $chart_id, Visualizer_Plugin::CF_EDITABLE_TABLE, true );
		update_post_meta(
			$chart_id,
			Visualizer_Plugin::CF_SERIES,
			array(
				array(
					'label' => 'b',
					'type'  => 'number',
				),
				array(
					'label' => 'a',
					'type'  => 'number',
				),
			)
		);
		$requests = 0;
		$filter   = function () use ( &$requests ) {
			++$requests;
			return $this->response( 200, array(), '[{"a":' . $requests . ',"b":' . ( 10 * $requests ) . '}]' );
		};
		add_filter( 'pre_http_request', $filter );

		apply_filters( 'visualizer_schedule_refresh_chart', get_post( $chart_id ), $chart_id, false );

		remove_filter( 'pre_http_request', $filter );
		$this->assertSame( 1, $requests );
		$this->assertEquals( array( array( 10, 1 ) ), unserialize( get_post_field( 'post_content', $chart_id, 'raw' ) ) );
	}

	/**
	 * Captures the headers generated for a same-site WooCommerce reports request.
	 *
	 * @return array<string, mixed>
	 */
	private function capture_woocommerce_request_headers() {
		$headers = array();
		$filter  = function ( $preempt, $args ) use ( &$headers ) {
			$headers = $args['headers'];
			return $this->response( 200, array(), '[{"total_sales":"10.00"}]' );
		};
		add_filter( 'pre_http_request', $filter, 10, 2 );

		$source = new Visualizer_Source_Json(
			array(
				'url'  => home_url( '/wp-json/wc/v3/reports/sales' ),
				'root' => 'root',
			)
		);
		$source->fetchRoots();

		remove_filter( 'pre_http_request', $filter, 10 );
		return $headers;
	}

	/**
	 * Builds a WordPress HTTP response fixture.
	 *
	 * @param int    $code    Status code.
	 * @param array  $headers Response headers.
	 * @param string $body    Response body.
	 * @param array  $cookies Response cookies.
	 * @return array
	 */
	private function response( $code, $headers = array(), $body = '', $cookies = array() ) {
		return array(
			'headers'  => $headers,
			'body'     => $body,
			'response' => array(
				'code'    => $code,
				'message' => '',
			),
			'cookies'  => $cookies,
			'filename' => null,
		);
	}
}

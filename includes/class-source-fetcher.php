<?php
/**
 * Source Fetcher service.
 *
 * @package AI_Markdown_Generator
 */

namespace AI_Markdown_Generator;

defined( 'ABSPATH' ) || exit;

/**
 * Class Source_Fetcher
 *
 * Safely fetches the HTML content of a given canonical URL via loopback request.
 */
class Source_Fetcher {

	/**
	 * Maximum allowed response body size (5 MB).
	 */
	const MAX_BODY_SIZE = 5242880;

	/**
	 * Plugin version for User-Agent.
	 *
	 * @var string
	 */
	private $version;

	/**
	 * Constructor.
	 *
	 * @param string $version Plugin version.
	 */
	public function __construct( $version = '0.1.0' ) {
		$this->version = (string) $version;
	}

	/**
	 * Fetch the source HTML.
	 *
	 * @param string $url Canonical URL to fetch.
	 * @return Source_Response
	 * @throws \RuntimeException If fetch fails, is blocked, or returns invalid content.
	 */
	public function fetch( $url ) {
		$this->validate_url( $url );

		$args = array(
			'timeout'             => 10,
			'redirection'         => 3,
			'reject_unsafe_urls'  => true,
			'sslverify'           => $this->get_sslverify( $url ),
			'limit_response_size' => self::MAX_BODY_SIZE + 1,
			'user-agent'          => 'AI-Markdown-Generator/' . $this->version,
			'headers'             => array(
				'Accept'                         => 'text/html,application/xhtml+xml',
				'X-AI-Markdown-Generator-Source' => '1',
			),
			'cookies'             => array(),
		);

		// Ensure WordPress does not leak current auth headers.
		add_filter( 'http_request_args', array( $this, 'strip_auth_headers' ), 100, 2 );
		$response = wp_safe_remote_get( $url, $args );
		remove_filter( 'http_request_args', array( $this, 'strip_auth_headers' ), 100 );

		if ( is_wp_error( $response ) ) {
			$code      = $response->get_error_code();
			$raw_msg   = $response->get_error_message();
			$clean_msg = function_exists( 'sanitize_text_field' )
				? sanitize_text_field( (string) $raw_msg )
				: wp_strip_all_tags( (string) $raw_msg );

			throw new \RuntimeException( sprintf( 'Source fetch WP_Error [%s]: %s', esc_html( (string) $code ), esc_html( $clean_msg ) ) );
		}

		$status_code = wp_remote_retrieve_response_code( $response );
		if ( $status_code < 200 || $status_code > 299 ) {
			throw new \RuntimeException( 'Source fetch returned unsuccessful status code.' );
		}

		$content_type = wp_remote_retrieve_header( $response, 'content-type' );
		if ( $content_type ) {
			if ( ! is_string( $content_type ) || ( false === strpos( $content_type, 'text/html' ) && false === strpos( $content_type, 'application/xhtml+xml' ) ) ) {
				throw new \RuntimeException( 'Source fetch returned non-HTML content type.' );
			}
		}

		$body = wp_remote_retrieve_body( $response );
		if ( ! is_string( $body ) ) {
			throw new \RuntimeException( 'Source fetch returned invalid body type.' );
		}
		if ( strlen( $body ) > self::MAX_BODY_SIZE ) {
			throw new \RuntimeException( 'Source fetch returned oversized body.' );
		}

		$headers_raw = wp_remote_retrieve_headers( $response );
		$headers     = array();

		if ( is_array( $headers_raw ) ) {
			$headers = $headers_raw;
		} elseif ( is_object( $headers_raw ) ) {
			if ( method_exists( $headers_raw, 'getAll' ) ) {
				$headers = $headers_raw->getAll();
			} elseif ( $headers_raw instanceof \Traversable ) {
				foreach ( $headers_raw as $k => $v ) {
					$headers[ $k ] = $v;
				}
			}
		}

		return new Source_Response( $status_code, $headers, $body, $url );
	}

	/**
	 * Determine the sslverify setting for the fetch request.
	 *
	 * Defaults to true for production/staging/development environments.
	 * Defaults to false ONLY when environment type is 'local' AND target URL is verified same host.
	 *
	 * @param string $url Target URL.
	 * @return bool
	 */
	public function get_sslverify( $url ) {
		$env_type  = function_exists( 'wp_get_environment_type' ) ? wp_get_environment_type() : 'production';
		$sslverify = true;

		if ( 'local' === $env_type && $this->is_same_host( $url ) ) {
			$sslverify = false;
		}

		$filtered = apply_filters( 'ai_markdown_generator_source_sslverify', $sslverify, $url, $this );

		if ( is_bool( $filtered ) ) {
			return $filtered;
		}

		return $sslverify;
	}

	/**
	 * Check if target URL belongs to the same host and port as home_url().
	 *
	 * @param string $url Target URL.
	 * @return bool
	 */
	public function is_same_host( $url ) {
		$parsed_target = wp_parse_url( $url );
		$parsed_site   = wp_parse_url( home_url() );

		if ( empty( $parsed_target['host'] ) || empty( $parsed_site['host'] ) ) {
			return false;
		}

		if ( strtolower( $parsed_target['host'] ) !== strtolower( $parsed_site['host'] ) ) {
			return false;
		}

		$target_port = isset( $parsed_target['port'] ) ? $parsed_target['port'] : null;
		$site_port   = isset( $parsed_site['port'] ) ? $parsed_site['port'] : null;

		return $target_port === $site_port;
	}

	/**
	 * Strip authorization headers from the outgoing request.
	 *
	 * @param array  $r   HTTP request arguments.
	 * @param string $url The request URL.
	 * @return array
	 */
	public function strip_auth_headers( $r, $url ) {
		if ( isset( $r['headers']['Authorization'] ) ) {
			unset( $r['headers']['Authorization'] );
		}
		if ( isset( $r['headers']['authorization'] ) ) {
			unset( $r['headers']['authorization'] );
		}
		return $r;
	}

	/**
	 * Validate that the requested URL is safe and belongs to the same host.
	 *
	 * @param string $url Target URL.
	 * @throws \RuntimeException If URL is invalid or unsafe.
	 */
	protected function validate_url( $url ) {
		$parsed_target = wp_parse_url( $url );
		$parsed_site   = wp_parse_url( home_url() );

		if ( empty( $parsed_target['scheme'] ) || ! in_array( strtolower( $parsed_target['scheme'] ), array( 'http', 'https' ), true ) ) {
			throw new \RuntimeException( 'Invalid URL scheme for source fetch.' );
		}

		if ( isset( $parsed_target['user'] ) || isset( $parsed_target['pass'] ) ) {
			throw new \RuntimeException( 'URL credentials are not permitted in source fetch.' );
		}

		if ( empty( $parsed_target['host'] ) || empty( $parsed_site['host'] ) ) {
			throw new \RuntimeException( 'Invalid URL format for source fetch.' );
		}

		if ( strtolower( $parsed_target['host'] ) !== strtolower( $parsed_site['host'] ) ) {
			throw new \RuntimeException( 'Cross-host source fetch is not permitted.' );
		}

		$target_port = isset( $parsed_target['port'] ) ? $parsed_target['port'] : null;
		$site_port   = isset( $parsed_site['port'] ) ? $parsed_site['port'] : null;

		if ( $target_port !== $site_port ) {
			throw new \RuntimeException( 'Cross-port source fetch is not permitted.' );
		}
	}
}

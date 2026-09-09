<?php
/**
 * Markdown Request value object.
 *
 * @package AI_Markdown_Generator
 */

namespace AI_Markdown_Generator;

defined( 'ABSPATH' ) || exit;

/**
 * Class Markdown_Request
 *
 * Represents an incoming request and determines if it is intended for Markdown rendering.
 */
class Markdown_Request {

	/**
	 * HTTP Method.
	 *
	 * @var string
	 */
	private $method;

	/**
	 * Is this a loopback source request?
	 *
	 * @var bool
	 */
	private $is_source_request;

	/**
	 * Markdown_Request constructor.
	 *
	 * @param string $method            HTTP method (e.g., GET, POST).
	 * @param bool   $is_source_request True if the request has X-AI-Markdown-Generator-Source header.
	 */
	public function __construct( $method, $is_source_request = false ) {
		$this->method            = strtoupper( (string) $method );
		$this->is_source_request = (bool) $is_source_request;
	}

	/**
	 * Create from global server variables.
	 *
	 * @return self
	 */
	public static function from_globals() {
		$raw_method        = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : 'GET';
		$method            = strtoupper( trim( $raw_method ) );
		$is_source_request = isset( $_SERVER['HTTP_X_AI_MARKDOWN_GENERATOR_SOURCE'] ) && '1' === sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_AI_MARKDOWN_GENERATOR_SOURCE'] ) );

		return new self( $method, $is_source_request );
	}

	/**
	 * Check if the request method is allowed for Markdown delivery.
	 *
	 * Only GET and HEAD are allowed.
	 *
	 * @return bool
	 */
	public function is_method_allowed() {
		return in_array( $this->method, array( 'GET', 'HEAD' ), true );
	}

	/**
	 * Check if the current request is a HEAD request.
	 *
	 * @return bool
	 */
	public function is_head() {
		return 'HEAD' === $this->method;
	}

	/**
	 * Check if this is an internal source fetch loopback request.
	 *
	 * Source requests should not trigger content negotiation or alternative Markdown rendering
	 * to prevent infinite recursion.
	 *
	 * @return bool
	 */
	public function is_source_request() {
		return $this->is_source_request;
	}
}

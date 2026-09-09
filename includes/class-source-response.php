<?php
/**
 * Source Response value object.
 *
 * @package AI_Markdown_Generator
 */

namespace AI_Markdown_Generator;

defined( 'ABSPATH' ) || exit;

/**
 * Class Source_Response
 *
 * Secure value object representing the HTTP loopback response.
 * Exposes only safe string/array data without raw objects or resources.
 */
class Source_Response {

	/**
	 * HTTP status code.
	 *
	 * @var int
	 */
	private $status_code;

	/**
	 * HTTP headers.
	 *
	 * @var array
	 */
	private $headers;

	/**
	 * Response body.
	 *
	 * @var string
	 */
	private $body;

	/**
	 * Canonical HTML URL that was requested.
	 *
	 * @var string
	 */
	private $canonical_url;

	/**
	 * Constructor.
	 *
	 * @param int    $status_code   HTTP status code.
	 * @param array  $headers       HTTP headers array.
	 * @param string $body          Response body string.
	 * @param string $canonical_url Original URL requested.
	 */
	public function __construct( $status_code, array $headers, $body, $canonical_url ) {
		$this->status_code   = (int) $status_code;
		$this->headers       = $headers;
		$this->body          = (string) $body;
		$this->canonical_url = (string) $canonical_url;
	}

	/**
	 * Get HTTP status code.
	 *
	 * @return int
	 */
	public function get_status_code() {
		return $this->status_code;
	}

	/**
	 * Get HTTP headers.
	 *
	 * @return array
	 */
	public function get_headers() {
		return $this->headers;
	}

	/**
	 * Get response body.
	 *
	 * @return string
	 */
	public function get_body() {
		return $this->body;
	}

	/**
	 * Get canonical URL.
	 *
	 * @return string
	 */
	public function get_canonical_url() {
		return $this->canonical_url;
	}

	/**
	 * Check if the response indicates success (200-299).
	 *
	 * @return bool
	 */
	public function is_success() {
		return $this->status_code >= 200 && $this->status_code < 300;
	}
}

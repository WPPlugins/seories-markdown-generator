<?php
/**
 * Representation Decision value object.
 *
 * @package AI_Markdown_Generator
 */

namespace AI_Markdown_Generator;

defined( 'ABSPATH' ) || exit;

/**
 * Class Representation_Decision
 *
 * Immutable value object holding content negotiation outcome.
 */
class Representation_Decision {

	/**
	 * Is Markdown representation requested and accepted?
	 *
	 * @var bool
	 */
	private $is_markdown;

	/**
	 * Negotiated media type ('text/markdown' or 'text/html').
	 *
	 * @var string
	 */
	private $media_type;

	/**
	 * Reason code for negotiation decision.
	 *
	 * @var string
	 */
	private $reason;

	/**
	 * Constructor.
	 *
	 * @param bool   $is_markdown Whether decision is Markdown.
	 * @param string $reason      Decision reason code.
	 * @param string $media_type  Negotiated media type.
	 */
	public function __construct( $is_markdown, $reason = '', $media_type = '' ) {
		$this->is_markdown = (bool) $is_markdown;
		$this->reason      = (string) $reason;
		$this->media_type  = $media_type ? (string) $media_type : ( $this->is_markdown ? 'text/markdown' : 'text/html' );
	}

	/**
	 * Factory method for Markdown decision.
	 *
	 * @param string $reason     Decision reason code.
	 * @param string $media_type Media type string.
	 * @return self
	 */
	public static function markdown( $reason = 'negotiated_markdown', $media_type = 'text/markdown' ) {
		return new self( true, $reason, $media_type );
	}

	/**
	 * Factory method for HTML decision.
	 *
	 * @param string $reason     Decision reason code.
	 * @param string $media_type Media type string.
	 * @return self
	 */
	public static function html( $reason = 'default_html', $media_type = 'text/html' ) {
		return new self( false, $reason, $media_type );
	}

	/**
	 * Check if decision is Markdown.
	 *
	 * @return bool
	 */
	public function is_markdown() {
		return $this->is_markdown;
	}

	/**
	 * Get negotiated media type.
	 *
	 * @return string
	 */
	public function get_media_type() {
		return $this->media_type;
	}

	/**
	 * Get decision reason code.
	 *
	 * @return string
	 */
	public function get_reason() {
		return $this->reason;
	}
}

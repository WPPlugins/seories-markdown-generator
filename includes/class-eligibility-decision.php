<?php
/**
 * Eligibility decision value object.
 *
 * @package AI_Markdown_Generator
 */

namespace AI_Markdown_Generator;

defined( 'ABSPATH' ) || exit;

/**
 * Class Eligibility_Decision
 *
 * Represents an immutable evaluation result indicating whether content
 * is eligible for Markdown representation, along with reason codes and context.
 *
 * Reason codes are always machine-readable: lowercase, underscore-separated,
 * alphanumeric characters only (a-z, 0-9, _). Context is always scalar-safe.
 */
class Eligibility_Decision {

	/**
	 * Maximum recursion depth for context normalization.
	 */
	const MAX_CONTEXT_DEPTH = 5;

	/**
	 * Whether the content is eligible.
	 *
	 * @var bool
	 */
	protected $is_allowed;

	/**
	 * List of machine-readable reason codes.
	 *
	 * @var string[]
	 */
	protected $reasons;

	/**
	 * Optional contextual metadata for debugging and tests.
	 * Only contains scalar values and nested arrays of scalars.
	 *
	 * @var array
	 */
	protected $context;

	/**
	 * Constructor.
	 *
	 * @param bool  $is_allowed Whether the content is eligible.
	 * @param array $reasons    List of reason codes.
	 * @param array $context    Optional contextual information (scalars only).
	 */
	public function __construct( $is_allowed, array $reasons, array $context = array() ) {
		$this->is_allowed = (bool) $is_allowed;
		$this->reasons    = $this->normalize_reasons( $reasons, $this->is_allowed );
		$this->context    = $this->normalize_context( $context, 0 );
	}

	/**
	 * Create an allowed decision.
	 *
	 * @param array $reasons Optional reason codes (defaults to ['allowed']).
	 * @param array $context Optional contextual information.
	 * @return self
	 */
	public static function allow( array $reasons = array( 'allowed' ), array $context = array() ) {
		return new self( true, $reasons, $context );
	}

	/**
	 * Create a denied decision.
	 *
	 * @param array $reasons List of reason codes explaining why eligibility failed.
	 * @param array $context Optional contextual information.
	 * @return self
	 */
	public static function deny( array $reasons, array $context = array() ) {
		return new self( false, $reasons, $context );
	}

	/**
	 * Check if content is allowed.
	 *
	 * @return bool
	 */
	public function is_allowed() {
		return $this->is_allowed;
	}

	/**
	 * Check if content is denied.
	 *
	 * @return bool
	 */
	public function is_denied() {
		return ! $this->is_allowed;
	}

	/**
	 * Get the list of reason codes.
	 *
	 * @return string[]
	 */
	public function get_reasons() {
		return $this->reasons;
	}

	/**
	 * Check if a specific reason code exists in the decision.
	 *
	 * The given reason is normalized before comparison.
	 *
	 * @param string $reason Reason code to check.
	 * @return bool
	 */
	public function has_reason( $reason ) {
		if ( ! is_string( $reason ) ) {
			return false;
		}

		$normalized = $this->normalize_reason_code( $reason );
		if ( '' === $normalized ) {
			return false;
		}

		return in_array( $normalized, $this->reasons, true );
	}

	/**
	 * Get a safe copy of contextual metadata.
	 *
	 * @return array
	 */
	public function get_context() {
		return $this->context;
	}

	/**
	 * Normalize a single reason code to machine-readable format.
	 *
	 * Rules: lowercase, trim, replace whitespace/hyphens with underscore,
	 * keep only [a-z0-9_], collapse multiple underscores, trim edge underscores.
	 *
	 * @param string $reason Raw reason string.
	 * @return string Normalized reason code, or empty string if invalid.
	 */
	protected function normalize_reason_code( $reason ) {
		if ( ! is_string( $reason ) ) {
			return '';
		}

		$code = strtolower( trim( $reason ) );

		// Replace spaces and hyphens with underscores.
		$code = str_replace( array( ' ', '-' ), '_', $code );

		// Remove any character that is not alphanumeric or underscore.
		$code = preg_replace( '/[^a-z0-9_]/', '', $code );

		// Collapse multiple consecutive underscores.
		$code = preg_replace( '/_+/', '_', $code );

		// Trim leading and trailing underscores.
		$code = trim( $code, '_' );

		return $code;
	}

	/**
	 * Normalize, clean, and deduplicate reason codes.
	 *
	 * @param array $reasons    Raw reason codes.
	 * @param bool  $is_allowed Allowed status.
	 * @return string[]
	 */
	protected function normalize_reasons( array $reasons, $is_allowed ) {
		$normalized = array();

		foreach ( $reasons as $reason ) {
			$clean = $this->normalize_reason_code( (string) $reason );
			if ( '' !== $clean && ! in_array( $clean, $normalized, true ) ) {
				$normalized[] = $clean;
			}
		}

		if ( empty( $normalized ) ) {
			$normalized[] = $is_allowed ? 'allowed' : 'denied';
		}

		return $normalized;
	}

	/**
	 * Normalize context to contain only scalar values and nested arrays of scalars.
	 * Objects, resources, and callables are excluded.
	 *
	 * @param array $context Raw context array.
	 * @param int   $depth   Current recursion depth.
	 * @return array
	 */
	protected function normalize_context( array $context, $depth ) {
		if ( $depth >= self::MAX_CONTEXT_DEPTH ) {
			return array();
		}

		$safe = array();

		foreach ( $context as $key => $value ) {
			$safe_key = is_string( $key ) ? $key : (string) $key;

			if ( is_null( $value ) || is_bool( $value ) || is_int( $value ) || is_float( $value ) || is_string( $value ) ) {
				$safe[ $safe_key ] = $value;
			} elseif ( is_array( $value ) ) {
				$safe[ $safe_key ] = $this->normalize_context( $value, $depth + 1 );
			}
			// Objects, resources, callables are silently excluded.
		}

		return $safe;
	}
}

<?php
/**
 * Robots evaluation decision value object.
 *
 * @package AI_Markdown_Generator
 */

namespace AI_Markdown_Generator;

defined( 'ABSPATH' ) || exit;

/**
 * Class Robots_Decision
 *
 * Immutable value object representing the outcome of a robots directives evaluation.
 *
 * Carries:
 *   - allowed/denied outcome
 *   - reason codes
 *   - general directives (from the general scope)
 *   - bot-specific directives (all non-general scopes)
 *   - source labels (where directives were found)
 *   - parse warnings (from the parser)
 */
class Robots_Decision {

	/**
	 * Whether Markdown publication is permitted.
	 *
	 * @var bool
	 */
	protected $is_allowed;

	/**
	 * Machine-readable reason codes (normalized: lowercase, underscore).
	 *
	 * @var string[]
	 */
	protected $reasons;

	/**
	 * General-scope directives (name => true|string).
	 *
	 * @var array<string, true|string>
	 */
	protected $general_directives;

	/**
	 * Bot-specific directives: scope => [name => true|string].
	 *
	 * @var array<string, array<string, true|string>>
	 */
	protected $bot_directives;

	/**
	 * Source labels (e.g. 'meta_robots', 'x_robots_tag').
	 *
	 * @var string[]
	 */
	protected $sources;

	/**
	 * Parse warnings collected during evaluation.
	 *
	 * @var string[]
	 */
	protected $warnings;

	/**
	 * Constructor (private — use named constructors).
	 *
	 * @param bool              $is_allowed  Whether publication is permitted.
	 * @param array             $reasons     Reason codes.
	 * @param Robots_Directives $directives  Parsed directives.
	 * @param string[]          $warnings    Parse warnings.
	 */
	private function __construct( $is_allowed, array $reasons, Robots_Directives $directives = null, array $warnings = array() ) {
		$this->is_allowed = (bool) $is_allowed;
		$this->reasons    = $this->normalize_reasons( $reasons, $this->is_allowed );
		$this->warnings   = $this->normalize_warnings( $warnings );

		if ( null !== $directives ) {
			$this->general_directives = $directives->get_all( 'general' );
			$this->bot_directives     = $this->extract_bot_directives( $directives );
			$this->sources            = $directives->get_sources();
		} else {
			$this->general_directives = array();
			$this->bot_directives     = array();
			$this->sources            = array();
		}
	}

	// -------------------------------------------------------------------------
	// Named constructors
	// -------------------------------------------------------------------------

	/**
	 * Create an allowed decision.
	 *
	 * @param string[]          $reasons    Reason codes.
	 * @param Robots_Directives $directives Parsed directives.
	 * @param string[]          $warnings   Parse warnings.
	 * @return self
	 */
	public static function allow( array $reasons, Robots_Directives $directives = null, array $warnings = array() ) {
		return new self( true, $reasons, $directives, $warnings );
	}

	/**
	 * Create a denied decision.
	 *
	 * @param string[]          $reasons    Reason codes.
	 * @param Robots_Directives $directives Parsed directives.
	 * @param string[]          $warnings   Parse warnings.
	 * @return self
	 */
	public static function deny( array $reasons, Robots_Directives $directives = null, array $warnings = array() ) {
		return new self( false, $reasons, $directives, $warnings );
	}

	// -------------------------------------------------------------------------
	// Query API
	// -------------------------------------------------------------------------

	/**
	 * Check if Markdown publication is permitted.
	 *
	 * @return bool
	 */
	public function is_allowed() {
		return $this->is_allowed;
	}

	/**
	 * Check if Markdown publication is denied.
	 *
	 * @return bool
	 */
	public function is_denied() {
		return ! $this->is_allowed;
	}

	/**
	 * Get all reason codes.
	 *
	 * @return string[]
	 */
	public function get_reasons() {
		return $this->reasons;
	}

	/**
	 * Check if a specific reason code is present. Normalizes the lookup.
	 *
	 * @param string $reason Reason code to check.
	 * @return bool
	 */
	public function has_reason( $reason ) {
		if ( ! is_string( $reason ) ) {
			return false;
		}
		$normalized = $this->normalize_reason_code( $reason );
		return '' !== $normalized && in_array( $normalized, $this->reasons, true );
	}

	/**
	 * Get general-scope directives.
	 *
	 * @return array<string, true|string>
	 */
	public function get_general_directives() {
		return $this->general_directives;
	}

	/**
	 * Build normalized X-Robots-Tag header value for general scope.
	 *
	 * Returns empty string if there are no non-default directives to emit.
	 *
	 * @return string X-Robots-Tag value (e.g. 'noindex, follow', 'noindex, nofollow, noarchive').
	 */
	public function get_x_robots_tag_header_value() {
		if ( empty( $this->general_directives ) ) {
			return '';
		}

		$parts           = array();
		$has_non_default = false;

		foreach ( $this->general_directives as $name => $value ) {
			if ( 'index' === $name || 'follow' === $name ) {
				$parts[] = $name;
			} elseif ( true === $value ) {
				$parts[]         = $name;
				$has_non_default = true;
			} elseif ( is_scalar( $value ) && '' !== (string) $value ) {
				$parts[]         = $name . ':' . (string) $value;
				$has_non_default = true;
			}
		}

		if ( ! $has_non_default ) {
			return '';
		}

		return implode( ', ', $parts );
	}

	/**
	 * Get bot-specific directives for a given scope, or all bot scopes.
	 *
	 * @param string|null $scope Bot scope name (e.g. 'googlebot'), or null to get all.
	 * @return array
	 */
	public function get_bot_directives( $scope = null ) {
		if ( null === $scope ) {
			return $this->bot_directives;
		}
		$sc = is_string( $scope ) ? strtolower( trim( $scope ) ) : '';
		return isset( $this->bot_directives[ $sc ] ) ? $this->bot_directives[ $sc ] : array();
	}

	/**
	 * Get the source labels for the parsed directives.
	 *
	 * @return string[]
	 */
	public function get_sources() {
		return $this->sources;
	}

	/**
	 * Get parse warnings collected during evaluation.
	 *
	 * @return string[]
	 */
	public function get_warnings() {
		return $this->warnings;
	}

	// -------------------------------------------------------------------------
	// Internal helpers
	// -------------------------------------------------------------------------

	/**
	 * Extract all non-general scopes from parsed directives.
	 *
	 * @param Robots_Directives $directives Parsed directives.
	 * @return array<string, array<string, true|string>>
	 */
	protected function extract_bot_directives( Robots_Directives $directives ) {
		$bot = array();
		foreach ( $directives->get_scopes() as $scope ) {
			if ( 'general' === $scope ) {
				continue;
			}
			$bot[ $scope ] = $directives->get_all( $scope );
		}
		return $bot;
	}

	/**
	 * Normalize a reason code to lowercase-underscore format.
	 *
	 * @param string $reason Raw reason.
	 * @return string
	 */
	protected function normalize_reason_code( $reason ) {
		$code = strtolower( trim( (string) $reason ) );
		$code = str_replace( array( ' ', '-' ), '_', $code );
		$code = preg_replace( '/[^a-z0-9_]/', '', $code );
		$code = preg_replace( '/_+/', '_', $code );
		return trim( $code, '_' );
	}

	/**
	 * Normalize a list of reason codes.
	 *
	 * @param array $reasons    Raw reason codes.
	 * @param bool  $is_allowed Outcome flag for default fallback.
	 * @return string[]
	 */
	protected function normalize_reasons( array $reasons, $is_allowed ) {
		$normalized = array();
		foreach ( $reasons as $r ) {
			$clean = $this->normalize_reason_code( (string) $r );
			if ( '' !== $clean && ! in_array( $clean, $normalized, true ) ) {
				$normalized[] = $clean;
			}
		}
		if ( empty( $normalized ) ) {
			$normalized[] = $is_allowed ? 'robots_allowed' : 'robots_denied';
		}
		return $normalized;
	}

	/**
	 * Normalize parse warnings to scalar strings.
	 *
	 * @param array $warnings Raw warnings.
	 * @return string[]
	 */
	protected function normalize_warnings( array $warnings ) {
		$result = array();
		foreach ( $warnings as $w ) {
			if ( is_string( $w ) && '' !== trim( $w ) ) {
				$result[] = trim( $w );
			}
		}
		return $result;
	}
}

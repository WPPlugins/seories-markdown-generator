<?php
/**
 * Parsed robots directives container.
 *
 * @package AI_Markdown_Generator
 */

namespace AI_Markdown_Generator;

defined( 'ABSPATH' ) || exit;

/**
 * Class Robots_Directives
 *
 * Represents a parsed, normalized set of robots directives extracted from HTML
 * meta elements and/or HTTP response headers. Instances are immutable after
 * construction.
 *
 * Scope model
 * -----------
 * Directives are grouped into scopes:
 *   - 'general'    — from <meta name="robots"> or unscoped X-Robots-Tag entries
 *   - 'googlebot'  — from <meta name="googlebot"> or "googlebot: ..." X-Robots-Tag
 *   - 'bingbot'    — from <meta name="bingbot"> or "bingbot: ..." X-Robots-Tag
 *   - any other bot-specific names follow the same pattern
 *
 * Conflict resolution
 * -------------------
 * When the same scope contains both 'index' and 'noindex', noindex wins.
 * When the same scope contains both 'follow' and 'nofollow', nofollow wins.
 * 'none' expands to 'noindex' + 'nofollow' before conflict resolution.
 */
class Robots_Directives {

	/**
	 * Recognized directives that carry no parameter.
	 *
	 * @var string[]
	 */
	const KNOWN_BOOLEAN_DIRECTIVES = array(
		'index',
		'noindex',
		'follow',
		'nofollow',
		'none',
		'noarchive',
		'nosnippet',
		'noimageindex',
		'notranslate',
	);

	/**
	 * Recognized directives that may carry a parameter value.
	 *
	 * @var string[]
	 */
	const KNOWN_VALUE_DIRECTIVES = array(
		'max-snippet',
		'max-image-preview',
		'max-video-preview',
		'unavailable_after',
	);

	/**
	 * Scope → directive name → value (true for boolean, string for parametered).
	 * 'general' is the default scope; bot names are additional scopes.
	 *
	 * @var array<string, array<string, true|string>>
	 */
	protected $directives = array();

	/**
	 * Unknown directive tokens preserved per scope for forward compatibility.
	 *
	 * @var array<string, string[]>
	 */
	protected $unknown = array();

	/**
	 * Source labels indicating where directives were found.
	 * Values are one of: 'meta_robots', 'meta_googlebot', 'meta_bingbot',
	 * 'meta_googlebot_news', 'meta_adsbot_google', 'x_robots_tag'.
	 *
	 * @var string[]
	 */
	protected $sources = array();

	/**
	 * Scope → directive name → source label mapping.
	 *
	 * @var array<string, array<string, string>>
	 */
	protected $sources_map = array();

	/**
	 * Constructor.
	 *
	 * @param array $directives  Scope → [name => value] map.
	 * @param array $unknown     Scope → string[] of unknown tokens.
	 * @param array $sources     List of source labels.
	 * @param array $sources_map Scope → [name => source] map.
	 */
	public function __construct( array $directives, array $unknown = array(), array $sources = array(), array $sources_map = array() ) {
		$this->directives  = $this->resolve_conflicts( $this->normalize_directives( $directives ) );
		$this->unknown     = $this->normalize_unknown( $unknown );
		$this->sources     = $this->normalize_sources( $sources );
		$this->sources_map = $this->normalize_sources_map( $sources_map );
	}

	// -------------------------------------------------------------------------
	// Public query API
	// -------------------------------------------------------------------------

	/**
	 * Check if a directive is present in a given scope.
	 *
	 * @param string $directive Directive name (case-insensitive).
	 * @param string $scope     Scope ('general', 'googlebot', etc.). Default 'general'.
	 * @return bool
	 */
	public function has( $directive, $scope = 'general' ) {
		if ( ! is_string( $directive ) || ! is_string( $scope ) ) {
			return false;
		}
		$key = strtolower( trim( $directive ) );
		$sc  = strtolower( trim( $scope ) );
		return isset( $this->directives[ $sc ][ $key ] );
	}

	/**
	 * Get the value of a parametered directive in a given scope.
	 *
	 * Returns the string value for parametered directives (e.g. 'max-snippet:50' → '50'),
	 * true for boolean directives that are present, or null if absent.
	 *
	 * @param string $directive Directive name.
	 * @param string $scope     Scope. Default 'general'.
	 * @return string|true|null
	 */
	public function get_value( $directive, $scope = 'general' ) {
		if ( ! is_string( $directive ) || ! is_string( $scope ) ) {
			return null;
		}
		$key = strtolower( trim( $directive ) );
		$sc  = strtolower( trim( $scope ) );
		return isset( $this->directives[ $sc ][ $key ] ) ? $this->directives[ $sc ][ $key ] : null;
	}

	/**
	 * Get all resolved directives for a given scope.
	 *
	 * @param string $scope Scope. Default 'general'.
	 * @return array<string, true|string>
	 */
	public function get_all( $scope = 'general' ) {
		$sc = is_string( $scope ) ? strtolower( trim( $scope ) ) : 'general';
		return isset( $this->directives[ $sc ] ) ? $this->directives[ $sc ] : array();
	}

	/**
	 * Get all scopes that have at least one directive.
	 *
	 * @return string[]
	 */
	public function get_scopes() {
		return array_keys( $this->directives );
	}

	/**
	 * Get unknown directive tokens for a given scope.
	 *
	 * @param string $scope Scope. Default 'general'.
	 * @return string[]
	 */
	public function get_unknown( $scope = 'general' ) {
		$sc = is_string( $scope ) ? strtolower( trim( $scope ) ) : 'general';
		return isset( $this->unknown[ $sc ] ) ? $this->unknown[ $sc ] : array();
	}

	/**
	 * Get all source labels for these directives.
	 *
	 * @return string[]
	 */
	public function get_sources() {
		return $this->sources;
	}

	/**
	 * Get the specific source label that contributed a directive to a scope.
	 *
	 * @param string $directive Directive name.
	 * @param string $scope     Scope name. Default 'general'.
	 * @return string|null Source label, or null if not found.
	 */
	public function get_directive_source( $directive, $scope = 'general' ) {
		$key = strtolower( trim( $directive ) );
		$sc  = strtolower( trim( $scope ) );
		return isset( $this->sources_map[ $sc ][ $key ] ) ? $this->sources_map[ $sc ][ $key ] : null;
	}

	/**
	 * Get the sources mapping array.
	 *
	 * @return array
	 */
	public function get_sources_map() {
		return $this->sources_map;
	}

	/**
	 * Check if general scope contains a noindex directive (including 'none' expansion).
	 *
	 * @param string $scope Scope to check. Default 'general'.
	 * @return bool
	 */
	public function contains_noindex( $scope = 'general' ) {
		return $this->has( 'noindex', $scope );
	}

	/**
	 * Check if general scope contains a nofollow directive (including 'none' expansion).
	 *
	 * @param string $scope Scope to check. Default 'general'.
	 * @return bool
	 */
	public function contains_nofollow( $scope = 'general' ) {
		return $this->has( 'nofollow', $scope );
	}

	// -------------------------------------------------------------------------
	// Internal normalization
	// -------------------------------------------------------------------------

	/**
	 * Normalize a raw directives map: lowercase scope and directive keys,
	 * expand 'none', sanitize values.
	 *
	 * @param array $directives Raw scope → [name => value] map.
	 * @return array
	 */
	protected function normalize_directives( array $directives ) {
		$normalized = array();

		foreach ( $directives as $scope => $scope_directives ) {
			if ( ! is_string( $scope ) || ! is_array( $scope_directives ) ) {
				continue;
			}

			$sc = strtolower( trim( $scope ) );
			if ( '' === $sc ) {
				continue;
			}

			if ( ! isset( $normalized[ $sc ] ) ) {
				$normalized[ $sc ] = array();
			}

			foreach ( $scope_directives as $name => $value ) {
				if ( ! is_string( $name ) ) {
					continue;
				}

				$key = strtolower( trim( $name ) );
				if ( '' === $key ) {
					continue;
				}

				// Expand 'none' into its constituent directives.
				if ( 'none' === $key ) {
					$normalized[ $sc ]['noindex']  = true;
					$normalized[ $sc ]['nofollow'] = true;
					continue;
				}

				// Value directives carry a sanitized string; boolean directives store true.
				if ( in_array( $key, self::KNOWN_VALUE_DIRECTIVES, true ) ) {
					$safe_value                = is_string( $value ) ? $this->sanitize_directive_value( $value ) : '';
					$normalized[ $sc ][ $key ] = $safe_value;
				} elseif ( in_array( $key, self::KNOWN_BOOLEAN_DIRECTIVES, true ) ) {
					$normalized[ $sc ][ $key ] = true;
				} else {
					// Unknown — skip here, handled separately via $unknown.
					$normalized[ $sc ][ $key ] = true;
				}
			}
		}

		return $normalized;
	}

	/**
	 * Resolve index/noindex and follow/nofollow conflicts per scope.
	 * noindex always wins over index; nofollow always wins over follow.
	 *
	 * @param array $directives Normalized scope → [name => value] map.
	 * @return array
	 */
	protected function resolve_conflicts( array $directives ) {
		foreach ( $directives as $scope => $scope_directives ) {
			// noindex wins over index.
			if ( isset( $scope_directives['noindex'] ) && isset( $scope_directives['index'] ) ) {
				unset( $directives[ $scope ]['index'] );
				if ( isset( $this->sources_map[ $scope ]['index'] ) ) {
					unset( $this->sources_map[ $scope ]['index'] );
				}
			}
			// nofollow wins over follow.
			if ( isset( $scope_directives['nofollow'] ) && isset( $scope_directives['follow'] ) ) {
				unset( $directives[ $scope ]['follow'] );
				if ( isset( $this->sources_map[ $scope ]['follow'] ) ) {
					unset( $this->sources_map[ $scope ]['follow'] );
				}
			}
		}
		return $directives;
	}

	/**
	 * Normalize unknown directives map.
	 *
	 * @param array $unknown Raw scope → string[] map.
	 * @return array
	 */
	protected function normalize_unknown( array $unknown ) {
		$normalized = array();
		foreach ( $unknown as $scope => $tokens ) {
			if ( ! is_string( $scope ) || ! is_array( $tokens ) ) {
				continue;
			}
			$sc = strtolower( trim( $scope ) );
			if ( '' === $sc ) {
				continue;
			}
			$clean_tokens = array();
			foreach ( $tokens as $token ) {
				if ( is_string( $token ) && '' !== trim( $token ) ) {
					$clean_tokens[] = trim( $token );
				}
			}
			if ( ! empty( $clean_tokens ) ) {
				$normalized[ $sc ] = array_values( array_unique( $clean_tokens ) );
			}
		}
		return $normalized;
	}

	/**
	 * Normalize source labels to known safe strings.
	 *
	 * @param array $sources Raw source labels.
	 * @return string[]
	 */
	protected function normalize_sources( array $sources ) {
		$valid = array(
			'meta_robots',
			'meta_googlebot',
			'meta_bingbot',
			'meta_googlebot_news',
			'meta_adsbot_google',
			'x_robots_tag',
		);

		$normalized = array();
		foreach ( $sources as $source ) {
			if ( is_string( $source ) && in_array( $source, $valid, true ) && ! in_array( $source, $normalized, true ) ) {
				$normalized[] = $source;
			}
		}
		return $normalized;
	}

	/**
	 * Normalize and clean the sources mapping.
	 *
	 * @param array $sources_map Raw sources mapping.
	 * @return array
	 */
	protected function normalize_sources_map( array $sources_map ) {
		$clean = array();
		foreach ( $sources_map as $scope => $map ) {
			if ( ! is_string( $scope ) || ! is_array( $map ) ) {
				continue;
			}
			$sc = strtolower( trim( $scope ) );
			if ( '' === $sc ) {
				continue;
			}
			$clean[ $sc ] = array();
			foreach ( $map as $dir => $src ) {
				if ( is_string( $dir ) && is_string( $src ) ) {
					$clean[ $sc ][ strtolower( trim( $dir ) ) ] = trim( $src );
				}
			}
		}
		return $clean;
	}

	/**
	 * Sanitize a directive parameter value: strip control characters, limit length.
	 *
	 * @param string $value Raw directive value.
	 * @return string
	 */
	protected function sanitize_directive_value( $value ) {
		// Remove control characters except space.
		$value = preg_replace( '/[\x00-\x1F\x7F]/', '', (string) $value );
		// Limit length.
		return substr( trim( $value ), 0, 255 );
	}
}

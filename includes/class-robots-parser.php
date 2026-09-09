<?php
/**
 * Robots directives parser from HTML and HTTP headers.
 *
 * @package AI_Markdown_Generator
 */

namespace AI_Markdown_Generator;

defined( 'ABSPATH' ) || exit;

/**
 * Class Robots_Parser
 *
 * Parses robots directives from:
 *   - HTML <meta> elements using DOMDocument + DOMXPath (no regex on HTML)
 *   - HTTP X-Robots-Tag response headers
 *
 * Does not make any network requests. All input must be provided by the caller.
 *
 * Bot-scoped directives (googlebot, bingbot, etc.) are separated from general
 * robots directives so that policy decisions can be made independently per scope.
 *
 * Parse warnings are collected and surfaced via get_last_warnings().
 */
class Robots_Parser {

	/**
	 * Mapping from meta name attribute (lowercase) to source label and scope.
	 *
	 * @var array<string, array{source: string, scope: string}>
	 */
	const META_NAME_MAP = array(
		'robots'         => array(
			'source' => 'meta_robots',
			'scope'  => 'general',
		),
		'googlebot'      => array(
			'source' => 'meta_googlebot',
			'scope'  => 'googlebot',
		),
		'bingbot'        => array(
			'source' => 'meta_bingbot',
			'scope'  => 'bingbot',
		),
		'googlebot-news' => array(
			'source' => 'meta_googlebot_news',
			'scope'  => 'googlebot_news',
		),
		'adsbot-google'  => array(
			'source' => 'meta_adsbot_google',
			'scope'  => 'adsbot_google',
		),
	);

	/**
	 * Warnings collected during the most recent parse operation.
	 *
	 * @var string[]
	 */
	protected $last_warnings = array();

	/**
	 * Get warnings from the most recent parse_html() or parse_headers() call.
	 *
	 * @return string[]
	 */
	public function get_last_warnings() {
		return $this->last_warnings;
	}

	// -------------------------------------------------------------------------
	// HTML parsing
	// -------------------------------------------------------------------------

	/**
	 * Parse robots meta directives from an HTML string.
	 *
	 * Uses DOMDocument + DOMXPath. Does not use regex to find meta tags.
	 * Preserves libxml error state. Does not emit PHP warnings or libxml errors
	 * to any output buffer.
	 *
	 * @param string   $html      Raw HTML content.
	 * @param int|null $max_bytes Maximum byte size for HTML input.
	 * @return Robots_Directives
	 */
	public function parse_html( $html, $max_bytes = null ) {
		$this->last_warnings = array();

		if ( ! is_string( $html ) ) {
			$this->last_warnings[] = 'invalid_html_input';
			return $this->make_empty_directives();
		}

		if ( '' === trim( $html ) ) {
			$this->last_warnings[] = 'empty_html_input';
			return $this->make_empty_directives();
		}

		if ( null !== $max_bytes && strlen( $html ) > $max_bytes ) {
			$this->last_warnings[] = 'html_too_large';
			return $this->make_empty_directives();
		}

		if ( ! class_exists( 'DOMDocument' ) ) {
			$this->last_warnings[] = 'dom_extension_unavailable';
			return $this->make_empty_directives();
		}

		return $this->extract_meta_directives( $html );
	}

	/**
	 * Use DOMDocument and DOMXPath to extract meta robots directives from HTML.
	 *
	 * @param string $html Valid HTML string.
	 * @return Robots_Directives
	 */
	protected function extract_meta_directives( $html ) {
		// Preserve libxml error state.
		$prev_use_errors = libxml_use_internal_errors( true );

		$doc = new \DOMDocument();

		// Prepend UTF-8 charset declaration to help DOMDocument handle encoding correctly.
		$charset_hint = '<?xml encoding="UTF-8">';

		// Suppress all output; load with encoding hint.
		$load_result = $doc->loadHTML( $charset_hint . $html, LIBXML_NONET | LIBXML_COMPACT );

		if ( ! $load_result ) {
			$this->last_warnings[] = 'dom_parse_failed';
		}

		// Discard libxml errors without surfacing them.
		libxml_clear_errors();
		libxml_use_internal_errors( $prev_use_errors );

		if ( ! $load_result ) {
			return $this->make_empty_directives();
		}

		$xpath = new \DOMXPath( $doc );

		// Select all <meta> elements anywhere in the document.
		$meta_nodes = $xpath->query( '//meta[@name and @content]' );

		if ( false === $meta_nodes || 0 === $meta_nodes->length ) {
			return $this->make_empty_directives();
		}

		$directives_map = array();
		$unknown_map    = array();
		$sources        = array();
		$sources_map    = array();

		foreach ( $meta_nodes as $meta ) {
			$name    = strtolower( trim( $meta->getAttribute( 'name' ) ) );
			$content = trim( $meta->getAttribute( 'content' ) );

			// Only process recognized meta name values.
			if ( ! isset( self::META_NAME_MAP[ $name ] ) ) {
				continue;
			}

			// Skip empty content.
			if ( '' === $content ) {
				continue;
			}

			$entry  = self::META_NAME_MAP[ $name ];
			$scope  = $entry['scope'];
			$source = $entry['source'];

			if ( ! in_array( $source, $sources, true ) ) {
				$sources[] = $source;
			}

			if ( ! isset( $directives_map[ $scope ] ) ) {
				$directives_map[ $scope ] = array();
			}

			// Parse comma-separated directives from content attribute.
			$parsed  = $this->parse_directive_string( $content );
			$known   = $parsed['known'];
			$unknown = $parsed['unknown'];

			foreach ( $known as $directive_name => $directive_value ) {
				$directives_map[ $scope ][ $directive_name ] = $directive_value;
				$sources_map[ $scope ][ $directive_name ]    = $source;
			}

			if ( ! empty( $unknown ) ) {
				if ( ! isset( $unknown_map[ $scope ] ) ) {
					$unknown_map[ $scope ] = array();
				}
				foreach ( $unknown as $u ) {
					if ( ! in_array( $u, $unknown_map[ $scope ], true ) ) {
						$unknown_map[ $scope ][] = $u;
					}
				}
			}
		}

		return new Robots_Directives( $directives_map, $unknown_map, $sources, $sources_map );
	}

	// -------------------------------------------------------------------------
	// HTTP header parsing
	// -------------------------------------------------------------------------

	/**
	 * Parse X-Robots-Tag directives from HTTP response headers.
	 *
	 * Accepts:
	 *   - A string (single header value or full header line)
	 *   - An array of header values or associative array
	 *   - Any Traversable / iterable object yielding header lines/keys
	 *
	 * Header name matching is case-insensitive. Values containing CR or LF
	 * characters are rejected (header injection protection).
	 *
	 * @param mixed $headers Raw response headers.
	 * @return Robots_Directives
	 */
	public function parse_headers( $headers ) {
		$this->last_warnings = array();

		$raw_values = $this->extract_x_robots_tag_values( $headers );

		if ( empty( $raw_values ) ) {
			return $this->make_empty_directives();
		}

		$directives_map = array();
		$unknown_map    = array();
		$sources_map    = array();

		foreach ( $raw_values as $value ) {
			$this->process_x_robots_value( $value, $directives_map, $unknown_map, $sources_map );
		}

		$sources = empty( $directives_map ) ? array() : array( 'x_robots_tag' );

		return new Robots_Directives( $directives_map, $unknown_map, $sources, $sources_map );
	}

	/**
	 * Extract raw X-Robots-Tag header values from various input formats.
	 *
	 * Supports Traversable/Iterables, associative arrays, multiple values,
	 * and single values.
	 *
	 * @param mixed $headers Raw headers input.
	 * @return string[] Flat list of raw header values.
	 */
	protected function extract_x_robots_tag_values( $headers ) {
		$values = array();

		if ( is_object( $headers ) && $headers instanceof \Traversable ) {
			$headers = iterator_to_array( $headers );
		}

		if ( is_string( $headers ) ) {
			$extracted = $this->extract_values_from_string( $headers );
			$values    = array_merge( $values, $extracted );
		} elseif ( is_array( $headers ) ) {
			foreach ( $headers as $key => $val ) {
				if ( is_string( $key ) ) {
					// Associative: key is header name, val is value/array of values.
					if ( ! $this->is_x_robots_tag_name( $key ) ) {
						continue;
					}
					if ( is_object( $val ) && $val instanceof \Traversable ) {
						$val = iterator_to_array( $val );
					}
					if ( is_string( $val ) ) {
						$values[] = $val;
					} elseif ( is_array( $val ) ) {
						foreach ( $val as $v ) {
							if ( is_string( $v ) ) {
								$values[] = $v;
							}
						}
					}
				} else {
					// Numeric index: value could be full header line or bare value or subarray.
					if ( is_object( $val ) && $val instanceof \Traversable ) {
						$val = iterator_to_array( $val );
					}
					if ( is_string( $val ) ) {
						$extracted = $this->extract_values_from_string( $val );
						$values    = array_merge( $values, $extracted );
					} elseif ( is_array( $val ) ) {
						// Subarray structure (e.g. ['X-Robots-Tag', 'noindex']).
						foreach ( $val as $v ) {
							if ( is_string( $v ) ) {
								$extracted = $this->extract_values_from_string( $v );
								$values    = array_merge( $values, $extracted );
							}
						}
					}
				}
			}
		}

		// Filter values containing CR/LF (header injection protection).
		$safe = array();
		foreach ( $values as $v ) {
			if ( ! preg_match( '/[\r\n]/', $v ) ) {
				$safe[] = trim( $v );
			} else {
				$this->last_warnings[] = 'rejected_crlf_header_value';
			}
		}

		return array_filter( $safe, 'strlen' );
	}

	/**
	 * Check if a header name is X-Robots-Tag (case-insensitive).
	 *
	 * @param string $name Header name.
	 * @return bool
	 */
	protected function is_x_robots_tag_name( $name ) {
		return 0 === strcasecmp( trim( $name ), 'X-Robots-Tag' );
	}

	/**
	 * Extract value(s) from a raw string.
	 *
	 * If the string contains a colon and starts with X-Robots-Tag, extract the value.
	 * If the string contains a colon but is NOT X-Robots-Tag (e.g. Content-Type: text/html),
	 * ignore it to prevent false positive parsing of header lines.
	 *
	 * @param string $raw Raw header string.
	 * @return string[]
	 */
	protected function extract_values_from_string( $raw ) {
		// Check for "Header-Name: value" format.
		if ( preg_match( '/^X-Robots-Tag\s*:\s*(.+)$/i', $raw, $matches ) ) {
			return array( trim( $matches[1] ) );
		}

		// If string contains a colon, but did not match X-Robots-Tag, it is a non-robots header line.
		if ( false !== strpos( $raw, ':' ) ) {
			return array();
		}

		// Otherwise treat as a bare value.
		return array( $raw );
	}

	/**
	 * Parse a single X-Robots-Tag value and populate directive maps.
	 *
	 * @param string $value          Raw header value.
	 * @param array  &$directives_map Directives accumulator by scope.
	 * @param array  &$unknown_map    Unknown tokens accumulator by scope.
	 * @param array  &$sources_map    Sources mapping by scope.
	 * @return void
	 */
	protected function process_x_robots_value( $value, array &$directives_map, array &$unknown_map, array &$sources_map ) {
		$value = trim( $value );
		if ( '' === $value ) {
			return;
		}

		$scope = 'general';

		if ( preg_match( '/^([a-zA-Z][a-zA-Z0-9_\-]*)\s*:\s*(.+)$/', $value, $bot_matches ) ) {
			$candidate_scope = strtolower( trim( $bot_matches[1] ) );

			$all_directives = array_merge( Robots_Directives::KNOWN_BOOLEAN_DIRECTIVES, Robots_Directives::KNOWN_VALUE_DIRECTIVES );
			if ( ! in_array( $candidate_scope, $all_directives, true ) ) {
				$scope = $candidate_scope;
				$value = trim( $bot_matches[2] );
			}
		}

		if ( ! isset( $directives_map[ $scope ] ) ) {
			$directives_map[ $scope ] = array();
		}

		$parsed = $this->parse_directive_string( $value );

		foreach ( $parsed['known'] as $name => $val ) {
			$directives_map[ $scope ][ $name ] = $val;
			$sources_map[ $scope ][ $name ]    = 'x_robots_tag';
		}

		if ( ! empty( $parsed['unknown'] ) ) {
			if ( ! isset( $unknown_map[ $scope ] ) ) {
				$unknown_map[ $scope ] = array();
			}
			foreach ( $parsed['unknown'] as $u ) {
				if ( ! in_array( $u, $unknown_map[ $scope ], true ) ) {
					$unknown_map[ $scope ][] = $u;
				}
			}
		}
	}

	/**
	 * Parse a comma-separated directive string into known and unknown tokens.
	 *
	 * @param string $content Raw directive string.
	 * @return array{known: array<string, true|string>, unknown: string[]}
	 */
	protected function parse_directive_string( $content ) {
		$known   = array();
		$unknown = array();

		$tokens = explode( ',', $content );

		foreach ( $tokens as $token ) {
			$token = trim( $token );
			if ( '' === $token ) {
				continue;
			}

			// Check for "directive:value" or "directive=value" forms.
			if ( preg_match( '/^([a-zA-Z][a-zA-Z0-9_\-]*)[\s]*[:\=][\s]*(.*)$/', $token, $param_matches ) ) {
				$name  = strtolower( trim( $param_matches[1] ) );
				$value = trim( $param_matches[2] );

				if ( in_array( $name, Robots_Directives::KNOWN_VALUE_DIRECTIVES, true ) ) {
					$known[ $name ] = $value;
					continue;
				}

				// Boolean directives that happen to have a colon suffix (ignore value).
				if ( in_array( $name, Robots_Directives::KNOWN_BOOLEAN_DIRECTIVES, true ) ) {
					$known[ $name ] = true;
					continue;
				}

				$unknown[] = $token;
				continue;
			}

			// Plain token (no colon or equals).
			$name = strtolower( $token );

			if ( in_array( $name, Robots_Directives::KNOWN_BOOLEAN_DIRECTIVES, true ) ) {
				$known[ $name ] = true;
			} elseif ( in_array( $name, Robots_Directives::KNOWN_VALUE_DIRECTIVES, true ) ) {
				// Parametered directive without a value — store empty.
				$known[ $name ] = '';
			} else {
				$unknown[] = $token;
			}
		}

		return array(
			'known'   => $known,
			'unknown' => $unknown,
		);
	}

	/**
	 * Create an empty Robots_Directives instance.
	 *
	 * @return Robots_Directives
	 */
	protected function make_empty_directives() {
		return new Robots_Directives( array(), array(), array() );
	}
}

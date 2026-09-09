<?php
/**
 * CSS Selector Validator and XPath converter service.
 *
 * @package AI_Markdown_Generator
 */

namespace AI_Markdown_Generator;

defined( 'ABSPATH' ) || exit;

/**
 * Class Selector_Validator
 *
 * Validates, sanitizes, and safely converts user-defined CSS selectors into XPath expressions.
 * Strictly prevents XPath injection, broad selector abuse, and unsupported pseudo-syntax.
 */
class Selector_Validator {

	/**
	 * Maximum allowed character length for a single CSS selector.
	 *
	 * @var int
	 */
	const MAX_SELECTOR_LENGTH = 200;

	/**
	 * Maximum allowed selectors per configuration level.
	 *
	 * @var int
	 */
	const MAX_SELECTORS_PER_LEVEL = 50;

	/**
	 * Maximum allowed selectors in total aggregation.
	 *
	 * @var int
	 */
	const MAX_TOTAL_SELECTORS = 100;

	/**
	 * Validate if a single CSS selector string satisfies the supported safe syntax subset.
	 *
	 * Supported syntax:
	 * - #id
	 * - .class
	 * - tag
	 * - tag.class
	 * - tag#id
	 * - .parent .child (descendant)
	 * - .parent > .child (child)
	 * - [attr]
	 * - [attr="value"], [attr='value']
	 * - Comma-separated groups: selector-one, selector-two
	 *
	 * @param string $selector Raw CSS selector.
	 * @return bool True if valid and safe, false otherwise.
	 */
	public function is_valid_selector( $selector ) {
		if ( ! is_string( $selector ) ) {
			return false;
		}

		$trimmed = trim( $selector );
		if ( '' === $trimmed ) {
			return false;
		}

		// Length check.
		if ( strlen( $trimmed ) > self::MAX_SELECTOR_LENGTH ) {
			return false;
		}

		// Reject standalone asterisk wildcard.
		if ( '*' === $trimmed ) {
			return false;
		}

		// Reject null bytes and non-printable control characters.
		if ( preg_match( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $trimmed ) ) {
			return false;
		}

		// Reject raw XPath indicators.
		if ( 0 === strpos( $trimmed, '/' ) || false !== strpos( $trimmed, '//' ) || false !== strpos( $trimmed, '::' ) ) {
			return false;
		}

		// Reject XPath functions and syntax.
		if ( preg_match( '/\b(text|concat|contains|normalize-space|substring|count|position|last)\s*\(/i', $trimmed ) ) {
			return false;
		}

		// Reject HTML/Script injection patterns.
		if ( preg_match( '/<[^>]*>|javascript:|data:\s*text\/html|on[a-z]+\s*=/i', $trimmed ) ) {
			return false;
		}

		// Reject unsupported pseudo-classes / pseudo-elements (any unescaped colon).
		if ( false !== strpos( $trimmed, ':' ) ) {
			return false;
		}

		// Reject parentheses.
		if ( false !== strpos( $trimmed, '(' ) || false !== strpos( $trimmed, ')' ) ) {
			return false;
		}

		// Check balanced brackets and quotes.
		if ( ! $this->has_balanced_brackets_and_quotes( $trimmed ) ) {
			return false;
		}

		// Split comma-separated selector groups and validate each branch.
		$branches = $this->split_comma_group( $trimmed );
		if ( empty( $branches ) ) {
			return false;
		}

		foreach ( $branches as $branch ) {
			if ( ! $this->validate_single_branch( $branch ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Tokenize a single selector branch into steps and combinators (> or descendant).
	 *
	 * Preserves spaces inside quotes and attribute brackets.
	 *
	 * @param string $str Selector branch string.
	 * @return string[] List of tokens (e.g. ['div.main', '>', 'article']).
	 */
	public function tokenize_combinators( $str ) {
		$tokens          = array();
		$current         = '';
		$len             = strlen( $str );
		$in_single_quote = false;
		$in_double_quote = false;
		$bracket_depth   = 0;

		for ( $i = 0; $i < $len; $i++ ) {
			$char = $str[ $i ];

			if ( "'" === $char && ! $in_double_quote ) {
				$in_single_quote = ! $in_single_quote;
				$current        .= $char;
			} elseif ( '"' === $char && ! $in_single_quote ) {
				$in_double_quote = ! $in_double_quote;
				$current        .= $char;
			} elseif ( '[' === $char && ! $in_single_quote && ! $in_double_quote ) {
				++$bracket_depth;
				$current .= $char;
			} elseif ( ']' === $char && ! $in_single_quote && ! $in_double_quote ) {
				--$bracket_depth;
				$current .= $char;
			} elseif ( ( ' ' === $char || "\t" === $char || '>' === $char ) && 0 === $bracket_depth && ! $in_single_quote && ! $in_double_quote ) {
				$trimmed = trim( $current );
				if ( '' !== $trimmed ) {
					$tokens[] = $trimmed;
				}
				$current = '';
				if ( '>' === $char ) {
					$tokens[] = '>';
				}
			} else {
				$current .= $char;
			}
		}

		$trimmed = trim( $current );
		if ( '' !== $trimmed ) {
			$tokens[] = $trimmed;
		}

		return $tokens;
	}

	/**
	 * Validate a single selector branch without commas.
	 *
	 * @param string $branch Selector branch string.
	 * @return bool True if valid.
	 */
	protected function validate_single_branch( $branch ) {
		$branch = trim( $branch );
		if ( '' === $branch || '*' === $branch ) {
			return false;
		}

		$tokens = $this->tokenize_combinators( $branch );

		if ( empty( $tokens ) ) {
			return false;
		}

		$prev_is_combinator = true; // Cannot start with combinator.

		foreach ( $tokens as $token ) {
			$token = trim( $token );
			if ( '' === $token ) {
				continue;
			}

			if ( '>' === $token ) {
				if ( $prev_is_combinator ) {
					return false; // Cannot have consecutive combinators or start with >.
				}
				$prev_is_combinator = true;
				continue;
			}

			// Validate compound selector token (e.g. tag.class#id[attr="val"]).
			if ( ! $this->validate_compound_token( $token ) ) {
				return false;
			}

			$prev_is_combinator = false;
		}

		// Cannot end with combinator.
		return ! $prev_is_combinator;
	}

	/**
	 * Validate a compound selector token.
	 *
	 * Pattern supports:
	 * - Optional tag name: [a-zA-Z][a-zA-Z0-9_-]*
	 * - Class modifiers: \.[a-zA-Z0-9_-]+
	 * - ID modifiers: #[a-zA-Z0-9_-]+
	 * - Attribute modifiers: \[[a-zA-Z0-9_-]+(?:[~|^$*]?=(?:"[^"\\\\]*"|'[^'\\\\]*'|[a-zA-Z0-9_-]+))?\]
	 *
	 * @param string $token Single compound token.
	 * @return bool True if valid.
	 */
	protected function validate_compound_token( $token ) {
		if ( '' === $token || '*' === $token ) {
			return false;
		}

		$regex          = '/^(?:[a-zA-Z][a-zA-Z0-9_-]*)?(?:#[a-zA-Z0-9_-]+|\.[a-zA-Z0-9_-]+|\[[a-zA-Z0-9_-]+(?:[~|^$*]?=(?:"[^"\\\\]*"|\'[^\'\\\\]*\'|[a-zA-Z0-9_-]+))?\])+$/';
		$tag_only_regex = '/^[a-zA-Z][a-zA-Z0-9_-]*$/';

		if ( preg_match( $tag_only_regex, $token ) ) {
			return true;
		}

		return (bool) preg_match( $regex, $token );
	}

	/**
	 * Check if square brackets and quotes are properly balanced.
	 *
	 * @param string $str Input string.
	 * @return bool True if balanced.
	 */
	protected function has_balanced_brackets_and_quotes( $str ) {
		$len             = strlen( $str );
		$bracket_depth   = 0;
		$in_single_quote = false;
		$in_double_quote = false;

		for ( $i = 0; $i < $len; $i++ ) {
			$char = $str[ $i ];

			if ( "'" === $char && ! $in_double_quote ) {
				$in_single_quote = ! $in_single_quote;
			} elseif ( '"' === $char && ! $in_single_quote ) {
				$in_double_quote = ! $in_double_quote;
			} elseif ( '[' === $char && ! $in_single_quote && ! $in_double_quote ) {
				++$bracket_depth;
				if ( $bracket_depth > 1 ) {
					return false; // No nested brackets.
				}
			} elseif ( ']' === $char && ! $in_single_quote && ! $in_double_quote ) {
				--$bracket_depth;
				if ( $bracket_depth < 0 ) {
					return false;
				}
			}
		}

		return ( 0 === $bracket_depth && ! $in_single_quote && ! $in_double_quote );
	}

	/**
	 * Split a selector string by top-level commas (ignoring commas inside quotes or brackets).
	 *
	 * @param string $str Input string.
	 * @return string[] Array of selector branches.
	 */
	public function split_comma_group( $str ) {
		$branches        = array();
		$current         = '';
		$len             = strlen( $str );
		$bracket_depth   = 0;
		$in_single_quote = false;
		$in_double_quote = false;

		for ( $i = 0; $i < $len; $i++ ) {
			$char = $str[ $i ];

			if ( "'" === $char && ! $in_double_quote ) {
				$in_single_quote = ! $in_single_quote;
				$current        .= $char;
			} elseif ( '"' === $char && ! $in_single_quote ) {
				$in_double_quote = ! $in_double_quote;
				$current        .= $char;
			} elseif ( '[' === $char && ! $in_single_quote && ! $in_double_quote ) {
				++$bracket_depth;
				$current .= $char;
			} elseif ( ']' === $char && ! $in_single_quote && ! $in_double_quote ) {
				--$bracket_depth;
				$current .= $char;
			} elseif ( ',' === $char && 0 === $bracket_depth && ! $in_single_quote && ! $in_double_quote ) {
				$trimmed = trim( $current );
				if ( '' !== $trimmed ) {
					$branches[] = $trimmed;
				}
				$current = '';
			} else {
				$current .= $char;
			}
		}

		$trimmed = trim( $current );
		if ( '' !== $trimmed ) {
			$branches[] = $trimmed;
		}

		return $branches;
	}

	/**
	 * Sanitize a single CSS selector string. Returns empty string if invalid.
	 *
	 * @param string $selector Raw selector.
	 * @return string Cleaned valid selector or empty string.
	 */
	public function sanitize_selector( $selector ) {
		if ( ! is_string( $selector ) ) {
			return '';
		}

		$cleaned = trim( $selector );
		if ( '' === $cleaned ) {
			return '';
		}

		// Normalize internal whitespace.
		$cleaned = preg_replace( '/\s+/', ' ', $cleaned );

		if ( $this->is_valid_selector( $cleaned ) ) {
			return $cleaned;
		}

		return '';
	}

	/**
	 * Validate and sanitize a list of selectors (from textarea, array, or multiline string).
	 *
	 * @param array|string $selectors  Raw selectors.
	 * @param int          $max_limit  Maximum number of selectors to accept.
	 * @return string[] Array of unique, valid CSS selector strings.
	 */
	public function validate_and_sanitize_selector_list( $selectors, $max_limit = self::MAX_SELECTORS_PER_LEVEL ) {
		if ( is_string( $selectors ) ) {
			$lines = preg_split( '/[\r\n]+/', $selectors );
		} elseif ( is_array( $selectors ) ) {
			$lines = $selectors;
		} else {
			return array();
		}

		$valid_selectors = array();

		foreach ( $lines as $line ) {
			if ( ! is_string( $line ) ) {
				continue;
			}

			$line_branches = $this->split_comma_group( trim( $line ) );
			foreach ( $line_branches as $branch ) {
				$sanitized = $this->sanitize_selector( $branch );
				if ( '' !== $sanitized ) {
					$valid_selectors[] = $sanitized;
				}
			}

			if ( count( $valid_selectors ) >= $max_limit ) {
				$valid_selectors = array_slice( $valid_selectors, 0, $max_limit );
				break;
			}
		}

		return array_values( array_unique( $valid_selectors ) );
	}

	/**
	 * Convert a valid CSS selector to a safe XPath query string.
	 *
	 * Supports tag, class, ID, attribute, descendant (' '), direct child ('>'), and comma lists.
	 *
	 * @param string $selector CSS selector.
	 * @param bool   $relative Produce relative XPath (.// or ./) if true.
	 * @return string XPath expression or empty string if invalid.
	 */
	public function css_selector_to_xpath( $selector, $relative = false ) {
		if ( ! $this->is_valid_selector( $selector ) ) {
			return '';
		}

		$branches = $this->split_comma_group( $selector );
		$xpaths   = array();

		foreach ( $branches as $branch ) {
			$branch_xpath = $this->convert_single_branch_to_xpath( $branch, $relative );
			if ( '' !== $branch_xpath ) {
				$xpaths[] = $branch_xpath;
			}
		}

		return implode( ' | ', $xpaths );
	}

	/**
	 * Convert a single selector branch to an XPath expression.
	 *
	 * @param string $branch   Single branch without top-level commas.
	 * @param bool   $relative Produce relative XPath if true.
	 * @return string XPath expression string.
	 */
	protected function convert_single_branch_to_xpath( $branch, $relative = false ) {
		$tokens = $this->tokenize_combinators( trim( $branch ) );

		if ( empty( $tokens ) ) {
			return '';
		}

		$xpath_parts     = array();
		$is_direct_child = false;
		$is_first        = true;

		foreach ( $tokens as $token ) {
			if ( '>' === $token ) {
				$is_direct_child = true;
				continue;
			}

			$step_predicate = $this->convert_compound_token_to_predicate( $token );
			if ( '' === $step_predicate ) {
				return '';
			}

			if ( $is_first ) {
				$prefix        = $relative ? './/' : '//';
				$xpath_parts[] = $prefix . $step_predicate;
				$is_first      = false;
			} elseif ( $is_direct_child ) {
				$xpath_parts[]   = '/' . $step_predicate;
				$is_direct_child = false;
			} else {
				$xpath_parts[] = '//' . $step_predicate;
			}
		}

		return implode( '', $xpath_parts );
	}

	/**
	 * Convert a compound token (e.g. tag.class#id[attr="val"]) to an XPath step predicate.
	 *
	 * @param string $token Compound token.
	 * @return string XPath step predicate (e.g. `div[@id='foo'][contains(...)][@attr='val']`).
	 */
	protected function convert_compound_token_to_predicate( $token ) {
		// Extract leading tag name if present.
		$tag = '*';
		if ( preg_match( '/^[a-zA-Z][a-zA-Z0-9_-]*/', $token, $tag_match ) ) {
			$tag  = strtolower( $tag_match[0] );
			$rest = substr( $token, strlen( $tag ) );
		} else {
			$rest = $token;
		}

		// Handle HTML4 libxml preprocessing for <main>.
		if ( 'main' === $tag ) {
			$tag_expr = '(self::main or (self::div and @data-tag="main"))';
		} else {
			$tag_expr = ( '*' === $tag ) ? '' : '';
		}

		$predicates = array();

		if ( 'main' === $tag ) {
			$predicates[] = '(self::main or (self::div and @data-tag="main"))';
			$tag          = '*';
		}

		// Match all modifiers: #[id], .[class], [[attr...]].
		preg_match_all( '/(#[a-zA-Z0-9_-]+|\.[a-zA-Z0-9_-]+|\[[a-zA-Z0-9_-]+(?:[~|^$*]?=(?:"[^"\\\\]*"|\'[^\'\\\\]*\'|[a-zA-Z0-9_-]+))?\])/', $rest, $mod_matches );

		if ( ! empty( $mod_matches[0] ) ) {
			foreach ( $mod_matches[0] as $modifier ) {
				if ( 0 === strpos( $modifier, '#' ) ) {
					// ID modifier.
					$id_val       = substr( $modifier, 1 );
					$predicates[] = "@id='" . addcslashes( $id_val, "'" ) . "'";
				} elseif ( 0 === strpos( $modifier, '.' ) ) {
					// Class modifier (W3C full token match).
					$class_val    = substr( $modifier, 1 );
					$predicates[] = "contains(concat(' ', normalize-space(@class), ' '), ' " . addcslashes( $class_val, "'" ) . " ')";
				} elseif ( 0 === strpos( $modifier, '[' ) ) {
					// Attribute modifier.
					$attr_pred = $this->convert_attribute_modifier_to_predicate( $modifier );
					if ( '' !== $attr_pred ) {
						$predicates[] = $attr_pred;
					}
				}
			}
		}

		$predicate_str = '';
		if ( ! empty( $predicates ) ) {
			$predicate_str = '[' . implode( ' and ', $predicates ) . ']';
		}

		return $tag . $predicate_str;
	}

	/**
	 * Convert attribute modifier `[attr operator "val"]` to XPath predicate.
	 *
	 * @param string $modifier Attribute modifier string.
	 * @return string Predicate string without outer brackets.
	 */
	protected function convert_attribute_modifier_to_predicate( $modifier ) {
		if ( preg_match( '/^\[([a-zA-Z0-9_-]+)(?:([~|^$*]?=)["\']?([^"\']*)["\']?)?\]$/', $modifier, $matches ) ) {
			$attr     = strtolower( $matches[1] );
			$operator = isset( $matches[2] ) ? $matches[2] : '';
			$val      = isset( $matches[3] ) ? addcslashes( $matches[3], "'" ) : '';

			if ( '' === $operator ) {
				return '@' . $attr;
			} elseif ( '=' === $operator ) {
				return "@{$attr}='{$val}'";
			} elseif ( '~=' === $operator ) {
				return "contains(concat(' ', normalize-space(@{$attr}), ' '), ' {$val} ')";
			} elseif ( '^=' === $operator ) {
				return "starts-with(@{$attr}, '{$val}')";
			} elseif ( '$=' === $operator ) {
				return "substring(@{$attr}, string-length(@{$attr}) - string-length('{$val}') + 1) = '{$val}'";
			} else { // *=
				return "contains(@{$attr}, '{$val}')";
			}
		}

		return '';
	}
}

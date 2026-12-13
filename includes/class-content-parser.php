<?php
/**
 * HTML content to Markdown parser service.
 *
 * @package AI_Markdown_Generator
 */

namespace AI_Markdown_Generator;

defined( 'ABSPATH' ) || exit;

/**
 * Class Content_Parser
 *
 * Converts HTML content into standard Markdown. Uses DOMDocument for safe,
 * memory-efficient element traversal without external dependencies.
 * Follows a conservative visible content preservation policy.
 */
class Content_Parser {

	/**
	 * Clear raw text before libxml can misinterpret closing tags in JS or CSS
	 * strings as the end of a surrounding content element.
	 *
	 * @param string $html Source document or HTML fragment.
	 * @return string
	 */
	public static function clear_raw_text( $html ) {
		if ( false === stripos( $html, '<script' ) && false === stripos( $html, '<style' ) ) {
			return $html;
		}

		if ( method_exists( 'WP_HTML_Tag_Processor', 'set_modifiable_text' ) ) {
			$tags = new \WP_HTML_Tag_Processor( $html );
			while ( $tags->next_tag() ) {
				if ( in_array( $tags->get_tag(), array( 'SCRIPT', 'STYLE' ), true ) ) {
					$tags->set_modifiable_text( '' );
				}
			}
			return $tags->get_updated_html();
		}

		// WordPress 6.4–6.6 lacks the text setter. Skip comments and quoted
		// attributes, matching only complete script/style elements.
		$attributes = '(?:"[^"]*"|\'[^\']*\'|[^\'"<>]++)*';
		$pattern    = '~<!--.*?-->(*SKIP)(*F)|<(script|style)(?=[\s/>])' . $attributes . '>.*?</\1\s*>|<[a-z]' . $attributes . '>(*SKIP)(*F)~is';
		$clean      = preg_replace( $pattern, '', $html );
		return null === $clean ? $html : $clean;
	}

	/**
	 * Convert an HTML string into standard Markdown.
	 *
	 * @param string $html Raw HTML content.
	 * @return string Markdown content.
	 *
	 * @throws \RuntimeException When DOM extension is missing or HTML loading fails.
	 */
	public function parse( $html ) {
		if ( ! is_string( $html ) || '' === trim( $html ) ) {
			return '';
		}

		if ( ! class_exists( 'DOMDocument' ) ) {
			throw new \RuntimeException( 'DOM extension is required for Markdown rendering.' );
		}

		// Safely remove null bytes and invalid control characters to prevent C-level truncation,
		// while preserving normal whitespace characters (\n, \r, \t).
		$html = preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $html );

		$html = self::clear_raw_text( $html );

		// Save previous libxml error state.
		$prev_use_errors = libxml_use_internal_errors( true );

		$doc = $this->create_dom_document();

		// Use UTF-8 encoding hint to preserve unicode characters.
		$charset_hint = '<?xml encoding="UTF-8">';
		$load_result  = $doc->loadHTML( $charset_hint . $html, LIBXML_NONET | LIBXML_COMPACT );

		libxml_clear_errors();
		libxml_use_internal_errors( $prev_use_errors );

		if ( ! $load_result ) {
			throw new \RuntimeException( 'Failed to parse HTML content.' );
		}

		$xpath = new \DOMXPath( $doc );
		$body  = $xpath->query( '//body' )->item( 0 );

		if ( ! $body ) {
			$body = $doc->documentElement;
		}

		if ( ! $body ) {
			return '';
		}

		$markdown = $this->convert_node( $body );

		return $this->normalize_markdown( $markdown );
	}

	/**
	 * Create a DOMDocument instance (helper for test mocking).
	 *
	 * @return \DOMDocument
	 */
	protected function create_dom_document() {
		return new \DOMDocument();
	}

	/**
	 * Normalize and clean raw Markdown output.
	 *
	 * - Standardizes line breaks to \n.
	 * - Protects YAML frontmatter and fenced code blocks.
	 * - Strips line-trailing whitespace.
	 * - Normalizes consecutive blank lines to at most one blank line (\n\n).
	 *
	 * @param string $markdown Raw Markdown text.
	 * @return string Cleaned and normalized Markdown.
	 */
	public function normalize_markdown( $markdown ) {
		if ( ! is_string( $markdown ) || '' === trim( $markdown ) ) {
			return '';
		}

		// 1. Standardize line endings
		$markdown = str_replace( array( "\r\n", "\r" ), "\n", $markdown );

		// 2. Separate YAML frontmatter if present
		$frontmatter = '';
		$body        = $markdown;

		if ( 0 === strpos( $markdown, "---\n" ) ) {
			$end_pos = strpos( $markdown, "\n---\n", 4 );
			if ( false !== $end_pos ) {
				$frontmatter = substr( $markdown, 0, $end_pos + 5 );
				$body        = substr( $markdown, $end_pos + 5 );
			}
		}

		// 3. Protect fenced code blocks with unique placeholders
		$code_blocks = array();
		$body        = preg_replace_callback(
			'/```[^\n]*\n.*?\n```/s',
			function ( $matches ) use ( &$code_blocks ) {
				$placeholder                 = '%%CODEBLOCK_' . count( $code_blocks ) . '%%';
				$code_blocks[ $placeholder ] = $matches[0];
				return $placeholder;
			},
			$body
		);

		// 4. Strip line-trailing whitespace and accidental 1-3 space indents on root block lines
		$lines         = explode( "\n", $body );
		$cleaned_lines = array();
		foreach ( $lines as $line ) {
			$trimmed = rtrim( $line );
			if ( preg_match( '/^[ ]{1,3}(\S.*)$/', $trimmed, $matches ) ) {
				$trimmed = $matches[1];
			}
			$cleaned_lines[] = $trimmed;
		}
		$body = implode( "\n", $cleaned_lines );

		// 5. Normalize multiple blank lines (3+ newlines -> 2 newlines)
		$body = preg_replace( "/\n{3,}/", "\n\n", $body );
		$body = trim( $body );

		// 6. Restore protected fenced code blocks
		if ( ! empty( $code_blocks ) ) {
			$body = strtr( $body, $code_blocks );
		}

		// 7. Recombine with frontmatter
		if ( '' !== $frontmatter ) {
			$result = rtrim( $frontmatter ) . "\n\n" . $body;
		} else {
			$result = $body;
		}

		return trim( $result );
	}

	/**
	 * Clean tracking parameters from URLs while preserving functional parameters and fragments.
	 *
	 * @param string $url URL to clean.
	 * @return string Cleaned URL.
	 */
	public function clean_url( $url ) {
		if ( ! is_string( $url ) || '' === trim( $url ) ) {
			return '';
		}

		$url = trim( $url );
		if ( 0 === strpos( $url, '#' ) || 0 === strpos( $url, 'mailto:' ) || 0 === strpos( $url, 'tel:' ) ) {
			return $url;
		}

		$tracking_params = array(
			'utm_source',
			'utm_medium',
			'utm_campaign',
			'utm_content',
			'utm_term',
			'gclid',
			'fbclid',
			'msclkid',
		);

		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'ai_markdown_generator_tracking_query_parameters', $tracking_params );
			if ( is_array( $filtered ) ) {
				$tracking_params = $filtered;
			}
		}

		$tracking_params = array_map( 'strtolower', $tracking_params );

		// Separate fragment anchor.
		$fragment_pos = strpos( $url, '#' );
		$fragment     = '';
		if ( false !== $fragment_pos ) {
			$fragment = substr( $url, $fragment_pos );
			$url      = substr( $url, 0, $fragment_pos );
		}

		// Separate query string.
		$query_pos = strpos( $url, '?' );
		if ( false === $query_pos ) {
			return $url . $fragment;
		}

		$base_url  = substr( $url, 0, $query_pos );
		$query_str = substr( $url, $query_pos + 1 );

		if ( '' === $query_str ) {
			return $base_url . $fragment;
		}

		parse_str( $query_str, $params );
		if ( ! is_array( $params ) || empty( $params ) ) {
			return $base_url . $fragment;
		}

		$filtered_params = array();
		foreach ( $params as $key => $val ) {
			if ( ! in_array( strtolower( (string) $key ), $tracking_params, true ) ) {
				$filtered_params[ $key ] = $val;
			}
		}

		if ( empty( $filtered_params ) ) {
			return $base_url . $fragment;
		}

		$new_query = http_build_query( $filtered_params );
		return $base_url . '?' . $new_query . $fragment;
	}

	/**
	 * Recursively convert a DOM node into Markdown.
	 *
	 * @param \DOMNode $node    DOMNode to convert.
	 * @param array    $context Parser traversal context.
	 * @return string Markdown representation of the node.
	 */
	protected function convert_node( \DOMNode $node, array $context = array() ) {
		$output = '';

		if ( $node instanceof \DOMComment ) {
			return '';
		}

		if ( $node instanceof \DOMText ) {
			$text = $node->textContent;
			if ( ! empty( $context['pre'] ) ) {
				return $text;
			}
			if ( ! empty( $context['table_cell'] ) ) {
				$text = preg_replace( '/[ \t\r]+/', ' ', $text );
				return $text;
			}
			// Collapse multiple whitespace characters inside standard text blocks.
			$text = preg_replace( '/\s+/', ' ', $text );
			return $text;
		}

		if ( $node instanceof \DOMElement ) {
			$tag = strtolower( $node->tagName );

			switch ( $tag ) {
				case 'p':
					$inner = trim( $this->convert_children( $node, $context ) );
					if ( '' !== $inner ) {
						$output .= "\n\n" . $inner . "\n\n";
					}
					break;

				case 'div':
				case 'details':
				case 'summary':
				case 'dl':
				case 'section':
				case 'article':
				case 'header':
				case 'aside':
				case 'footer':
				case 'main':
					$inner = trim( $this->convert_children( $node, $context ) );
					if ( '' !== $inner ) {
						$output .= "\n\n" . $inner . "\n\n";
					}
					break;

				case 'dt':
					$output .= "\n\n" . trim( $this->convert_children( $node, $context ) );
					break;

				case 'dd':
					$inner = trim( $this->convert_children( $node, $context ) );
					if ( '' !== $inner ) {
						$output .= ' ' . $inner . "\n\n";
					}
					break;

				case 'title':
					// SVG data points often carry their own accessible title.
					$output .= "\n\n" . trim( $this->convert_children( $node, $context ) ) . "\n\n";
					break;

				case 'span':
					$output .= $this->convert_children( $node, $context );
					break;

				case 'br':
					if ( ! empty( $context['table_cell'] ) ) {
						$output .= '<br>';
					} else {
						$output .= "\n";
					}
					break;

				case 'h1':
				case 'h2':
				case 'h3':
				case 'h4':
				case 'h5':
				case 'h6':
					$level  = (int) substr( $tag, 1 );
					$prefix = str_repeat( '#', $level ) . ' ';
					$inner  = trim( $this->convert_children( $node, $context ) );
					if ( '' !== $inner ) {
						$output .= "\n\n" . $prefix . $inner . "\n\n";
					}
					break;

				case 'strong':
				case 'b':
					$inner = $this->convert_children( $node, $context );
					if ( '' !== trim( $inner ) ) {
						$output .= '**' . $inner . '**';
					}
					break;

				case 'em':
				case 'i':
					$inner = $this->convert_children( $node, $context );
					if ( '' !== trim( $inner ) ) {
						$output .= '*' . $inner . '*';
					}
					break;

				case 'a':
					$href  = trim( (string) $node->getAttribute( 'href' ) );
					$inner = trim( $this->convert_children( $node, $context ) );

					if ( '' === $inner ) {
						break;
					}

					// Strip pure UI action links.
					$ui_actions = array( 'reply', 'cancel reply', 'edit', 'print', 'copy', 'share', 'leave a comment' );
					if ( in_array( strtolower( $inner ), $ui_actions, true ) ) {
						if ( empty( $href ) || '#' === $href || 0 === strpos( $href, 'javascript:' ) || 0 === strpos( $href, '#respond' ) ) {
							break;
						}
					}

					// Render empty or javascript href as plain text.
					if ( empty( $href ) || '#' === $href || 0 === strpos( $href, 'javascript:' ) ) {
						$output .= $inner;
						break;
					}

					if ( $this->is_safe_url( $href ) ) {
						$clean_href = $this->clean_url( $href );
						$output    .= '[' . $this->escape_link_text( $inner ) . '](' . $this->escape_url( $clean_href ) . ')';
					} else {
						$output .= $inner;
					}
					break;

				case 'img':
					$src   = trim( (string) $node->getAttribute( 'src' ) );
					$alt   = trim( (string) $node->getAttribute( 'alt' ) );
					$class = (string) $node->getAttribute( 'class' );

					// Skip decorative empty-alt images or avatars.
					if ( '' === $alt || '' === $src ) {
						break;
					}

					if ( preg_match( '/\b(avatar|gravatar|user-avatar|author-avatar)\b/i', $class ) || false !== strpos( $src, 'gravatar.com' ) ) {
						break;
					}

					if ( $this->is_safe_url( $src ) ) {
						$clean_src = $this->clean_url( $src );
						$output   .= '![' . $this->escape_link_text( $alt ) . '](' . $this->escape_url( $clean_src ) . ')';
					}
					break;

				case 'blockquote':
					$inner = trim( $this->convert_children( $node, $context ) );
					if ( '' !== $inner ) {
						$lines          = explode( "\n", $inner );
						$prefixed_lines = array();
						foreach ( $lines as $line ) {
							$prefixed_lines[] = '> ' . $line;
						}
						$output .= "\n\n" . implode( "\n", $prefixed_lines ) . "\n\n";
					}
					break;

				case 'pre':
					$has_code_child = false;
					foreach ( $node->childNodes as $child ) {
						if ( $child instanceof \DOMElement && 'code' === strtolower( $child->tagName ) ) {
							$has_code_child = true;
							break;
						}
					}

					if ( $has_code_child ) {
						$new_context        = $context;
						$new_context['pre'] = true;
						$output            .= "\n\n" . $this->convert_children( $node, $new_context ) . "\n\n";
					} else {
						$code    = $node->textContent;
						$output .= "\n\n" . $this->format_code_block( $code ) . "\n\n";
					}
					break;

				case 'code':
					if ( ! empty( $context['pre'] ) ) {
						$code  = $node->textContent;
						$class = $node->getAttribute( 'class' );
						$lang  = '';

						if ( ! empty( $class ) ) {
							if ( preg_match( '/\blanguage-([a-zA-Z0-9_\-]+)\b/', $class, $matches ) ) {
								$lang = $matches[1];
							} elseif ( preg_match( '/\blang-([a-zA-Z0-9_\-]+)\b/', $class, $matches ) ) {
								$lang = $matches[1];
							}
						}

						$output .= $this->format_code_block( $code, $lang );
					} else {
						$code    = $node->textContent;
						$output .= $this->format_inline_code( $code );
					}
					break;

				case 'ul':
					$new_context               = $context;
					$new_context['list_type']  = 'ul';
					$new_context['list_depth'] = isset( $context['list_depth'] ) ? $context['list_depth'] + 1 : 0;
					$output                   .= "\n\n" . $this->convert_children( $node, $new_context ) . "\n\n";
					break;

				case 'ol':
					$new_context               = $context;
					$new_context['list_type']  = 'ol';
					$new_context['list_depth'] = isset( $context['list_depth'] ) ? $context['list_depth'] + 1 : 0;
					$output                   .= "\n\n" . $this->convert_children( $node, $new_context ) . "\n\n";
					break;

				case 'li':
					$depth  = isset( $context['list_depth'] ) ? $context['list_depth'] : 0;
					$indent = str_repeat( '    ', $depth );
					$inner  = trim( $this->convert_children( $node, $context ) );

					if ( '' !== $inner ) {
						if ( isset( $context['list_type'] ) && 'ol' === $context['list_type'] ) {
							$index   = $this->get_li_index( $node );
							$output .= $indent . $index . '. ' . $inner . "\n";
						} else {
							// Ensure proper spacing between multi-line block list items (such as post cards).
							if ( false !== strpos( $inner, "\n" ) ) {
								$output .= $indent . '- ' . $inner . "\n\n";
							} else {
								$output .= $indent . '- ' . $inner . "\n";
							}
						}
					}
					break;

				case 'table':
					$output .= "\n\n" . $this->convert_table( $node, $context ) . "\n\n";
					break;

				case 'script':
				case 'style':
				case 'template':
				case 'iframe':
				case 'noscript':
				case 'form':
				case 'button':
				case 'input':
				case 'textarea':
				case 'select':
					// Exclude UI controls.
					break;

				default:
					$output .= $this->convert_children( $node, $context );
					break;
			}
		}

		return $output;
	}

	/**
	 * Convert child nodes recursively.
	 *
	 * @param \DOMNode $node    Parent DOMNode.
	 * @param array    $context Traversal context.
	 * @return string Converted children content.
	 */
	protected function convert_children( \DOMNode $node, array $context ) {
		$output   = '';
		$previous = null;
		foreach ( $node->childNodes as $child ) {
			$part = $this->convert_node( $child, $context );
			if ( '' === $part ) {
				continue;
			}

			if ( $previous instanceof \DOMElement && $child instanceof \DOMElement
				&& ! preg_match( '/\s$/', $output ) && ! preg_match( '/^\s/', $part ) ) {
				$output .= $this->field_separator( $node, $previous, $child );
			}
			$output  .= $part;
			$previous = $child;
		}
		return $output;
	}

	/**
	 * Separate adjacent structured fields, leaving inline prose and punctuation intact.
	 *
	 * @param \DOMNode    $container Container of the fields.
	 * @param \DOMElement $left   Previous visible element.
	 * @param \DOMElement $right  Next visible element.
	 * @return string
	 */
	private function field_separator( \DOMNode $container, \DOMElement $left, \DOMElement $right ) {
		if ( ! in_array( $container->nodeName, array( 'div', 'section', 'aside', 'figure', 'time' ), true ) ) {
			return '';
		}

		$fields = array( 'span', 'strong', 'b', 'time', 'small', 'data' );
		if ( ! in_array( $left->nodeName, $fields, true ) || ! in_array( $right->nodeName, $fields, true ) ) {
			return '';
		}

		$before = trim( $left->textContent );
		$after  = trim( $right->textContent );
		if ( '' === $before || '' === $after ) {
			return '';
		}

		$date = '/^\d{4}-\d{2}-\d{2}$/D';
		if ( preg_match( $date, $before ) && preg_match( $date, $after ) ) {
			return "\n\n";
		}
		if ( preg_match( '/^[\p{L}][^:\n]{0,60}:\s+\S/u', $after ) ) {
			return "\n\n";
		}

		// Numeric values next to their labels, including independently bold chart summaries.
		if ( in_array( $right->nodeName, array( 'strong', 'b', 'data', 'time' ), true )
			&& preg_match( '/^[+%$€£₺−-]*\d/u', $after ) && preg_match( '/\p{L}/u', $before ) ) {
			return ' ';
		}
		if ( 'small' === $right->nodeName && preg_match( '/\d/u', $before ) && preg_match( '/^[\p{L}\d+%-]/u', $after ) ) {
			return ' ';
		}
		return '';
	}

	/**
	 * Verify if a URL is safe to render as a Markdown link.
	 *
	 * @param string $url URL candidate.
	 * @return bool True if safe.
	 */
	protected function is_safe_url( $url ) {
		if ( ! is_string( $url ) ) {
			return false;
		}

		$url = trim( $url );

		// Reject control characters.
		if ( preg_match( '/[\x00-\x1F\x7F]/', $url ) ) {
			return false;
		}

		// Anchor fragment check.
		if ( 0 === strpos( $url, '#' ) ) {
			return true;
		}

		// Relative URL check: no colon before first slash.
		$colon_pos = strpos( $url, ':' );
		$slash_pos = strpos( $url, '/' );
		if ( false === $colon_pos || ( false !== $slash_pos && $slash_pos < $colon_pos ) ) {
			return true;
		}

		// Extract protocol.
		$protocol = strtolower( substr( $url, 0, $colon_pos ) );

		$allowed = array( 'http', 'https', 'mailto', 'tel' );
		if ( function_exists( 'wp_allowed_protocols' ) ) {
			$wp_allowed = wp_allowed_protocols();
			if ( is_array( $wp_allowed ) ) {
				$allowed = array_map( 'strtolower', $wp_allowed );
			}
		}

		$protocol = preg_replace( '/[^a-z0-9_\-]/', '', $protocol );
		return in_array( $protocol, $allowed, true );
	}

	/**
	 * Escape brackets in Markdown link text.
	 *
	 * @param string $text Raw link text.
	 * @return string Escaped link text.
	 */
	protected function escape_link_text( $text ) {
		return str_replace( array( '[', ']' ), array( '\[', '\]' ), $text );
	}

	/**
	 * Escape parentheses and format spaces inside Markdown URLs.
	 *
	 * @param string $url Raw URL.
	 * @return string Safely formatted URL.
	 */
	protected function escape_url( $url ) {
		$url = str_replace( ' ', '%20', $url );
		return str_replace( array( '(', ')' ), array( '\(', '\)' ), $url );
	}

	/**
	 * Escape pipeline characters and format newlines in table cells.
	 *
	 * @param string $text Raw cell content.
	 * @return string Escaped cell content.
	 */
	protected function escape_cell_content( $text ) {
		$text = str_replace( '|', '\|', $text );
		// Convert literal newlines in cell to <br>.
		$text = str_replace( array( "\r\n", "\r", "\n" ), '<br>', $text );
		// Collapse multiple consecutive <br> inside table cells to at most one <br>.
		$text = preg_replace( '/(<br\s*\/?>\s*)+/i', '<br>', $text );
		$text = preg_replace( '/^(<br\s*\/?>)+|(<br\s*\/?>)+$/i', '', trim( $text ) );
		return $text;
	}

	/**
	 * Format inline code using dynamic backtick fences to prevent conflicts.
	 *
	 * @param string $code Raw inline code.
	 * @return string Fenced inline code.
	 */
	protected function format_inline_code( $code ) {
		if ( '' === $code ) {
			return '``';
		}

		preg_match_all( '/`+/', $code, $matches );
		$max = 0;
		if ( ! empty( $matches[0] ) ) {
			foreach ( $matches[0] as $match ) {
				$max = max( $max, strlen( $match ) );
			}
		}

		$delim = str_repeat( '`', $max + 1 );
		$pad   = '';
		if ( 0 === strpos( $code, '`' ) || '`' === substr( $code, -1 ) ) {
			$pad = ' ';
		}

		return $delim . $pad . $code . $pad . $delim;
	}

	/**
	 * Format block code using dynamic backtick fences to prevent conflicts.
	 *
	 * @param string $code Raw block code.
	 * @param string $lang Syntax highlighting language name.
	 * @return string Fenced code block.
	 */
	protected function format_code_block( $code, $lang = '' ) {
		preg_match_all( '/`+/', $code, $matches );
		$max = 2; // Keep at least 3 backticks.
		if ( ! empty( $matches[0] ) ) {
			foreach ( $matches[0] as $match ) {
				$max = max( $max, strlen( $match ) );
			}
		}

		$fence = str_repeat( '`', $max + 1 );
		return $fence . $lang . "\n" . rtrim( $code ) . "\n" . $fence;
	}

	/**
	 * Find the index of an list item (li) relative to its peers.
	 *
	 * @param \DOMElement $li List item element.
	 * @return int 1-based list item index.
	 */
	protected function get_li_index( \DOMElement $li ) {
		$index = 1;
		$prev  = $li->previousSibling;
		while ( $prev ) {
			if ( $prev instanceof \DOMElement && 'li' === strtolower( $prev->tagName ) ) {
				++$index;
			}
			$prev = $prev->previousSibling;
		}
		return $index;
	}

	/**
	 * Convert an HTML table into a Markdown table structure.
	 *
	 * Preserves all table data cells while normalizing column count and Markdown syntax.
	 *
	 * @param \DOMElement $table   Table element.
	 * @param array       $context Traversal context.
	 * @return string Markdown table representation.
	 */
	protected function convert_table( \DOMElement $table, array $context ) {
		$rows  = array();
		$xpath = new \DOMXPath( $table->ownerDocument );
		$trs   = $xpath->query( './/tr', $table );

		if ( ! $trs ) {
			return '';
		}

		foreach ( $trs as $tr ) {
			$row_data = array();
			$cells    = $xpath->query( './td|./th', $tr );
			if ( $cells ) {
				$new_context               = $context;
				$new_context['table_cell'] = true;
				foreach ( $cells as $cell ) {
					$cell_text  = trim( $this->convert_children( $cell, $new_context ) );
					$row_data[] = $this->escape_cell_content( $cell_text );
				}
			}
			if ( ! empty( $row_data ) ) {
				$rows[] = $row_data;
			}
		}

		if ( empty( $rows ) ) {
			return '';
		}

		// Find the maximum columns across all rows to pad cells uniformly.
		$max_cols = 0;
		foreach ( $rows as $row ) {
			$max_cols = max( $max_cols, count( $row ) );
		}

		if ( $max_cols <= 0 ) {
			return '';
		}

		$markdown = '';
		$header   = array_shift( $rows );

		while ( count( $header ) < $max_cols ) {
			$header[] = '';
		}

		$markdown .= '| ' . implode( ' | ', $header ) . " |\n";

		$separator = array();
		for ( $i = 0; $i < $max_cols; $i++ ) {
			$separator[] = '---';
		}
		$markdown .= '| ' . implode( ' | ', $separator ) . " |\n";

		foreach ( $rows as $row ) {
			while ( count( $row ) < $max_cols ) {
				$row[] = '';
			}
			$markdown .= '| ' . implode( ' | ', $row ) . " |\n";
		}

		return rtrim( $markdown );
	}
}
